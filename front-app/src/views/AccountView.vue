<script setup lang="ts">
import { computed, ref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { useViewPreference } from '@/composables/useViewPreference'
import apiMethods from '@/api/appApi'
import type { MyStats } from '@/types/game'
import { useToast } from 'vue-toastification'

import AppNavbar from '@/components/AppNavbar.vue'
import bushCastle from '@/asset/bushCastle.webp'
import only_castle from '@/asset/only_castle.webp'
import only_background from '@/asset/only_background.webp'

const { user, isLoggedIn, isGuest, loginUser, logoutUser } = useAuth()

/* ───────── Préférences de jeu ───────── */
const { mode: gameView, setMode: setGameView } = useViewPreference()
const is3D = computed({
  get: () => gameView.value === '3d',
  set: (on: boolean) => setGameView(on ? '3d' : '2d'),
})
const router = useRouter()
const toast = useToast()

onMounted(() => {
  if (!isLoggedIn.value) return router.replace('/auth')
  if (isGuest.value) return router.replace('/')
  loadStats()
})

/* ───────── Identité ───────── */
const initials = computed(() => {
  const f = user.value?.firstname?.[0] ?? ''
  const l = user.value?.lastname?.[0] ?? ''
  return (f + l).toUpperCase() || '?'
})
const fullName = computed(() =>
  [user.value?.firstname, user.value?.lastname].filter(Boolean).join(' ') || 'Joueur',
)

/* ───────── Mon Profil ───────── */
const firstname = ref(user.value?.firstname ?? '')
const lastname = ref(user.value?.lastname ?? '')
const email = ref(user.value?.email ?? '')

watch(user, (u) => {
  firstname.value = u?.firstname ?? ''
  lastname.value = u?.lastname ?? ''
  email.value = u?.email ?? ''
})

const isProfileDirty = computed(
  () =>
    firstname.value !== (user.value?.firstname ?? '') ||
    lastname.value !== (user.value?.lastname ?? '') ||
    email.value !== (user.value?.email ?? ''),
)

const savingProfile = ref(false)
async function saveProfile() {
  if (!isProfileDirty.value || savingProfile.value) return
  savingProfile.value = true
  try {
    const res = await apiMethods.updateProfile({
      firstname: firstname.value.trim(),
      lastname: lastname.value.trim(),
      email: email.value.trim(),
    })
    if (res.success) {
      loginUser(res.data.user)
      toast.success('Profil mis à jour ✅')
    } else {
      toast.error(res.message || 'Impossible de mettre à jour le profil')
    }
  } finally {
    savingProfile.value = false
  }
}

/* ───────── Sécurité & Accès ───────── */
const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const savingPassword = ref(false)

async function savePassword() {
  if (savingPassword.value) return
  if (newPassword.value.length < 8) {
    toast.error('Le nouveau mot de passe doit faire au moins 8 caractères.')
    return
  }
  if (newPassword.value !== confirmPassword.value) {
    toast.error('La confirmation ne correspond pas.')
    return
  }
  savingPassword.value = true
  try {
    const res = await apiMethods.updatePassword({
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: confirmPassword.value,
    })
    if (res.success) {
      currentPassword.value = newPassword.value = confirmPassword.value = ''
      toast.success('Mot de passe mis à jour ✅')
    } else {
      toast.error(res.message || 'Mot de passe actuel incorrect')
    }
  } finally {
    savingPassword.value = false
  }
}

/* ───────── Stats du joueur (tous jeux confondus, GET /api/me/stats) ───────── */
const myStats = ref<MyStats | null>(null)
async function loadStats() {
  const res = await apiMethods.getMyStats()
  if (res.success) myStats.value = res.data
}

const stats = computed(() => [
  { key: 'played', label: 'Parties', value: myStats.value?.played ?? 0 },
  { key: 'wins', label: 'Victoires', value: myStats.value?.wins ?? 0 },
  { key: 'winRate', label: '% victoires', value: myStats.value?.winRate ?? 0 },
])

const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
const recentGames = computed(() =>
  (myStats.value?.recent ?? []).map((g) => ({
    title: g.game,
    date: dateFmt.format(new Date(g.finishedAt)),
    win: g.won,
    // place obtenue : « 1er / 4 », « 3e / 5 »
    place: `${g.rank}${g.rank === 1 ? 'er' : 'e'} / ${g.players}`,
  })),
)

// Succès calculés à partir des stats ; ceux qui demandent des données propres à un jeu restent à venir
const achievements = computed(() => {
  const s = myStats.value
  return [
    { title: 'Première partie', desc: 'Terminer ta première partie', emoji: '🃏', unlocked: (s?.played ?? 0) >= 1 },
    { title: 'Baptême du feu', desc: 'Remporter une partie', emoji: '🏆', unlocked: (s?.wins ?? 0) >= 1 },
    { title: 'Habitué', desc: 'Jouer 10 parties', emoji: '🎴', unlocked: (s?.played ?? 0) >= 10 },
    { title: 'Invincible', desc: "Gagner 3 parties d'affilée", emoji: '⚔️', unlocked: (s?.bestWinStreak ?? 0) >= 3 },
    { title: 'Vétéran', desc: 'Jouer 50 parties', emoji: '🥇', unlocked: (s?.played ?? 0) >= 50 },
    { title: 'Légende', desc: 'Remporter 25 parties', emoji: '👑', unlocked: (s?.wins ?? 0) >= 25 },
  ]
})
const unlockedCount = computed(() => achievements.value.filter((a) => a.unlocked).length)
const selectedAchievement = ref<(typeof achievements.value)[number] | null>(null)

const fmt = (n: number) => n.toLocaleString('fr-FR')

/* ───────── Navigation (onglets + indicateur glissant) ───────── */
const activeNav = ref('dashboard')
const nav = [
  { key: 'dashboard', label: 'Aperçu', icon: ['M3 10.5 12 3l9 7.5', 'M5 9v11h5v-6h4v6h5V9'] },
  { key: 'games', label: 'Parties', icon: ['M8 6h13', 'M8 12h13', 'M8 18h13', 'M3 6h.01', 'M3 12h.01', 'M3 18h.01'] },
  { key: 'profile', label: 'Profil', icon: ['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z', 'M4 21a8 8 0 0 1 16 0'] },
  { key: 'security', label: 'Sécurité', icon: ['M6 11h12a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-8a1 1 0 0 1 1-1Z', 'M8 11V7a4 4 0 0 1 8 0v4'] },
]
const sections: Record<string, { title: string; desc: string }> = {
  dashboard: { title: 'Tableau de bord', desc: 'Ton activité et ta progression en un coup d’œil.' },
  profile: { title: 'Mon Profil', desc: 'Ce que les autres joueurs voient de toi, et tes réglages de jeu.' },
  security: { title: 'Sécurité & Accès', desc: 'Garde ton compte bien protégé.' },
}
const section = computed(() => sections[activeNav.value] ?? sections.dashboard)
const activeIndex = computed(() => Math.max(0, nav.findIndex((n) => n.key === activeNav.value)))

function selectNav(key: string) {
  if (['dashboard', 'profile', 'security'].includes(key)) activeNav.value = key
  else toast.info('Fonctionnalité à venir 🙂')
}

/* ───────── Déconnexion ───────── */
const loggingOut = ref(false)
async function handleLogout() {
  if (loggingOut.value) return
  loggingOut.value = true
  try {
    await apiMethods.logout()
    logoutUser()
    toast.success('À bientôt !')
    router.push('/')
  } finally {
    loggingOut.value = false
  }
}

/* ───────── Styles partagés (alignés sur la page /auth) ───────── */
// Verre fumé (comme la navbar transparente) + une seule couleur d'accent : le bleu-gris du ciel du fond (#283946).
const panel = 'rounded-2xl border border-white/10 bg-neutral-950/55 shadow-2xl shadow-black/40 backdrop-blur-md'
const tile = 'rounded-xl border border-white/10 bg-white/[0.03]'
const caption = 'text-[11px] font-medium uppercase tracking-[0.18em] text-neutral-500'
const label = 'mb-1.5 block text-xs font-medium text-neutral-400'
const input = 'w-full rounded-md border border-neutral-500/60 bg-transparent px-3.5 py-2.5 text-sm text-white placeholder-neutral-400 outline-none transition focus:border-white'
const btnPrimary = 'rounded-md bg-white text-sm font-semibold text-neutral-900 transition hover:bg-neutral-200 disabled:cursor-not-allowed disabled:opacity-50'
const btnOutline = 'rounded-md border border-neutral-500/60 text-xs font-semibold text-white transition hover:border-white hover:bg-white hover:text-neutral-900'
</script>

<template>
  <AppNavbar />

  <!-- Fond paysage château (fixe) -->
  <div class="fixed inset-0 -z-10 bg-[#0d1420]">
    <img :src="only_background" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom" />
    <img :src="only_castle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-75" />
    <img :src="bushCastle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-10" />
  </div>

  <main class="relative min-h-screen text-white">
    <div class="mx-auto max-w-4xl px-3 pb-16 pt-20 sm:px-4 sm:pt-24">
      <div :class="panel" class="overflow-hidden">

        <!-- ═════════ En-tête profil ═════════ -->
        <header class="relative">
          <!-- Bande de couverture : trame de points + léger dégradé -->
          <div
            class="h-20 bg-[radial-gradient(rgba(255,255,255,0.10)_1px,transparent_1px)] bg-[length:14px_14px] sm:h-28"
            aria-hidden="true"
          >
            <div class="h-full w-full bg-[radial-gradient(ellipse_at_top_left,rgba(74,106,133,0.45),transparent_60%)]" />
          </div>

          <!-- Déconnexion -->
          <button
            class="absolute right-3 top-3 flex items-center gap-2 rounded-full border border-white/10 bg-black/30 px-3 py-1.5 text-xs font-semibold text-neutral-300 backdrop-blur transition hover:border-red-400/40 hover:text-red-300 disabled:opacity-50"
            :disabled="loggingOut"
            aria-label="Déconnexion"
            @click="handleLogout"
          >
            <span v-if="loggingOut" class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
            <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5">
              <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><path d="m16 17 5-5-5-5" /><path d="M21 12H9" />
            </svg>
            <span class="hidden sm:inline">{{ loggingOut ? 'Déconnexion…' : 'Déconnexion' }}</span>
          </button>

          <div class="-mt-10 flex flex-col gap-5 px-4 pb-5 sm:-mt-12 sm:flex-row sm:items-end sm:justify-between sm:px-8 sm:pb-6">
            <!-- Identité -->
            <div class="flex items-end gap-4">
              <div class="grid h-20 w-20 shrink-0 place-items-center rounded-2xl border border-[#5b7d99]/50 bg-neutral-900 bg-gradient-to-br from-[#3d5a73]/80 via-[#283946]/40 to-transparent text-2xl font-bold tracking-tight text-white shadow-xl shadow-black/40 sm:h-24 sm:w-24 sm:text-3xl">
                {{ initials }}
              </div>
              <div class="min-w-0 pb-1">
                <p :class="caption">Mon compte</p>
                <h1 class="truncate text-2xl font-bold leading-tight tracking-tight sm:text-3xl">{{ fullName }}</h1>
                <!-- Titre du joueur -->
                <p class="mt-0.5 truncate text-sm text-[#a9c2d6]">Chevalier des Cartes</p>
              </div>
            </div>

            <!-- Statistiques : grands chiffres, séparateurs fins -->
            <dl class="grid grid-cols-3 divide-x divide-white/10 rounded-xl border border-white/10 sm:min-w-[300px]">
              <div v-for="s in stats" :key="s.key" class="px-3 py-2.5 text-center">
                <dd class="text-xl font-bold tabular-nums sm:text-2xl">{{ fmt(s.value) }}</dd>
                <dt class="mt-0.5 text-[10px] font-medium uppercase tracking-wider text-neutral-400">{{ s.label }}</dt>
              </div>
            </dl>
          </div>

          <!-- ═════════ Onglets avec indicateur glissant ═════════ -->
          <nav class="relative grid grid-cols-4 border-y border-white/10" aria-label="Sections du compte">
            <span
              class="absolute bottom-0 left-0 h-0.5 w-1/4 bg-[#6f93b0] transition-transform duration-300 ease-out"
              :style="{ transform: `translateX(${activeIndex * 100}%)` }"
              aria-hidden="true"
            />
            <button
              v-for="item in nav"
              :key="item.key"
              class="flex min-w-0 flex-col items-center justify-center gap-1 py-3 text-[11px] font-semibold transition-colors sm:flex-row sm:gap-2 sm:text-sm"
              :class="activeNav === item.key ? 'text-white' : 'text-neutral-400 hover:text-neutral-200'"
              :aria-current="activeNav === item.key ? 'page' : undefined"
              @click="selectNav(item.key)"
            >
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 shrink-0">
                <path v-for="(d, i) in item.icon" :key="i" :d="d" />
              </svg>
              <span class="truncate">{{ item.label }}</span>
            </button>
          </nav>
        </header>

        <!-- ═════════ Contenu ═════════ -->
        <div class="p-3 sm:p-6">
          <!-- Titre de la section active -->
          <div class="mb-4 px-1 sm:mb-5 sm:px-0">
            <h2 class="flex items-center gap-2.5 text-xl font-bold tracking-tight sm:text-2xl">
              <span class="h-5 w-1 rounded-full bg-[#6f93b0]" aria-hidden="true" />
              {{ section.title }}
            </h2>
            <p class="mt-1 pl-3.5 text-xs text-neutral-400 sm:text-sm">{{ section.desc }}</p>
          </div>

          <!-- ───── Aperçu ───── -->
          <div v-if="activeNav === 'dashboard'" class="grid gap-3 sm:gap-4 md:grid-cols-5">
            <!-- Dernières parties -->
            <section :class="tile" class="p-4 sm:p-5 md:col-span-3">
              <div class="mb-4 flex items-baseline justify-between">
                <h2 class="text-base font-bold">Dernières parties</h2>
                <span :class="caption">Historique</span>
              </div>

              <ul v-if="recentGames.length" class="flex flex-col divide-y divide-white/5">
                <li v-for="(g, i) in recentGames" :key="i" class="flex items-center gap-3 py-3">
                  <span class="h-8 w-1 shrink-0 rounded-full" :class="g.win ? 'bg-emerald-400' : 'bg-red-400'" aria-hidden="true" />
                  <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold">{{ g.title }}</p>
                    <p class="text-xs text-neutral-400">{{ g.date }} · {{ g.win ? 'Victoire' : 'Défaite' }}</p>
                  </div>
                  <span class="text-sm font-bold tabular-nums" :class="g.win ? 'text-emerald-400' : 'text-red-400'">
                    {{ g.place }}
                  </span>
                  <button :class="btnOutline" class="shrink-0 px-2.5 py-1.5" aria-label="Revoir les détails" @click="toast.info('Fonctionnalité à venir 🙂')">
                    <span class="hidden sm:inline">Détails</span>
                    <span class="sm:hidden" aria-hidden="true">›</span>
                  </button>
                </li>
              </ul>

              <div v-else class="flex flex-col items-center rounded-lg border border-dashed border-white/15 px-4 py-10 text-center">
                <span class="mb-3 grid h-11 w-11 place-items-center rounded-full bg-white/5 text-neutral-400" aria-hidden="true">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                    <path d="M5 3l14 9-14 9V3Z" />
                  </svg>
                </span>
                <p class="text-sm font-semibold">Aucune partie pour l'instant</p>
                <p class="mt-1 text-xs text-neutral-400">Lance ta première partie pour remplir ton historique.</p>
                <button :class="btnPrimary" class="mt-4 px-5 py-2.5" @click="router.push('/')">Lancer une partie</button>
              </div>
            </section>

            <!-- Succès -->
            <section :class="tile" class="p-4 sm:p-5 md:col-span-2">
              <div class="mb-3 flex items-baseline justify-between">
                <h2 class="text-base font-bold">Succès</h2>
                <span class="text-xs tabular-nums text-neutral-400">{{ unlockedCount }} / {{ achievements.length }}</span>
              </div>
              <!-- Progression en segments (un par succès) -->
              <div class="mb-4 flex gap-1" aria-hidden="true">
                <span v-for="a in achievements" :key="a.title" class="h-1 flex-1 rounded-full" :class="a.unlocked ? 'bg-[#6f93b0]' : 'bg-white/10'" />
              </div>

              <div class="grid grid-cols-6 gap-1.5 sm:gap-2 md:grid-cols-3">
                <button
                  v-for="a in achievements"
                  :key="a.title"
                  type="button"
                  class="group relative grid aspect-square place-items-center rounded-full border transition hover:border-white/30"
                  :class="[
                    a.unlocked ? 'border-[#5b7d99]/60 bg-[#283946]/60' : 'border-white/10 bg-white/[0.04]',
                    selectedAchievement?.title === a.title ? '!border-[#6f93b0] ring-2 ring-[#5b7d99]/30' : '',
                  ]"
                  :title="`${a.title} — ${a.desc}`"
                  :aria-label="`${a.title} : ${a.desc}${a.unlocked ? '' : ' (verrouillé)'}`"
                  :aria-pressed="selectedAchievement?.title === a.title"
                  @click="selectedAchievement = selectedAchievement?.title === a.title ? null : a"
                >
                  <span class="text-lg transition group-hover:scale-110 sm:text-2xl" :class="a.unlocked ? '' : 'opacity-50 grayscale'">{{ a.emoji }}</span>
                </button>
              </div>

              <p v-if="selectedAchievement" class="mt-4 text-center text-xs text-neutral-300">
                <span class="font-semibold text-white">{{ selectedAchievement.title }}</span> — {{ selectedAchievement.desc }}
              </p>
              <p v-else class="mt-4 text-center text-xs text-neutral-500">Touche un succès pour voir comment le débloquer.</p>
            </section>
          </div>

          <!-- ───── Profil ───── -->
          <div v-else-if="activeNav === 'profile'" class="grid gap-3 sm:gap-4 md:grid-cols-5">
            <section :class="tile" class="p-5 sm:p-6 md:col-span-3">
              <h2 class="mb-1 text-base font-bold">Informations personnelles</h2>
              <p class="mb-5 text-xs text-neutral-400">Ces informations te représentent auprès des autres joueurs.</p>

              <form class="flex flex-col gap-4" @submit.prevent="saveProfile">
                <div class="grid gap-4 sm:grid-cols-2">
                  <div>
                    <label for="acc-firstname" :class="label">Prénom</label>
                    <input id="acc-firstname" v-model="firstname" type="text" autocomplete="given-name" :class="input" />
                  </div>
                  <div>
                    <label for="acc-lastname" :class="label">Nom</label>
                    <input id="acc-lastname" v-model="lastname" type="text" autocomplete="family-name" :class="input" />
                  </div>
                </div>
                <div>
                  <label for="acc-email" :class="label">Email</label>
                  <input id="acc-email" v-model="email" type="email" autocomplete="email" :class="input" />
                </div>

                <div class="mt-1 flex flex-wrap items-center gap-3">
                  <button type="submit" :class="btnPrimary" class="flex items-center gap-2 px-5 py-2.5" :disabled="!isProfileDirty || savingProfile">
                    <span v-if="savingProfile" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
                    {{ savingProfile ? 'Enregistrement…' : 'Enregistrer' }}
                  </button>
                  <span v-if="isProfileDirty" class="flex items-center gap-1.5 text-xs text-neutral-400">
                    <span class="h-1.5 w-1.5 rounded-full bg-white" aria-hidden="true" /> Modifications non enregistrées
                  </span>
                </div>
              </form>
            </section>

            <section :class="tile" class="self-start p-5 sm:p-6 md:col-span-2">
              <h2 class="mb-1 text-base font-bold">Préférences de jeu</h2>
              <p class="mb-4 text-xs text-neutral-400">Appliquées à partir de ta prochaine partie.</p>

              <!-- Sélecteur segmenté 3D / 2D -->
              <div class="grid grid-cols-2 gap-1 rounded-lg bg-neutral-900/60 p-1" role="radiogroup" aria-label="Vue de la table">
                <button
                  v-for="opt in [{ v: true, t: 'Vue 3D' }, { v: false, t: 'Vue 2D' }]"
                  :key="opt.t"
                  type="button"
                  role="radio"
                  :aria-checked="is3D === opt.v"
                  class="rounded-md py-2 text-sm font-semibold transition"
                  :class="is3D === opt.v ? 'bg-white text-neutral-900 shadow' : 'text-neutral-400 hover:text-white'"
                  @click="is3D = opt.v"
                >
                  {{ opt.t }}
                </button>
              </div>
              <p class="mt-3 text-xs text-neutral-400">
                {{ is3D ? 'Table en 3D, plus immersive.' : 'Table en 2D, plus légère : idéale sur mobile ou petit ordinateur.' }}
                Tu peux jouer avec des joueurs dans l'autre vue.
              </p>
            </section>
          </div>

          <!-- ───── Sécurité ───── -->
          <section v-else-if="activeNav === 'security'" :class="tile" class="mx-auto max-w-xl p-5 sm:p-6">
            <h2 class="mb-1 text-base font-bold">Changer le mot de passe</h2>
            <p class="mb-5 text-xs text-neutral-400">Au moins 8 caractères. Tu resteras connecté après le changement.</p>

            <form class="flex flex-col gap-4" @submit.prevent="savePassword">
              <div>
                <label for="acc-current" :class="label">Mot de passe actuel</label>
                <input id="acc-current" v-model="currentPassword" type="password" autocomplete="current-password" :class="input" />
              </div>
              <div class="grid gap-4 sm:grid-cols-2">
                <div>
                  <label for="acc-new" :class="label">Nouveau mot de passe</label>
                  <input id="acc-new" v-model="newPassword" type="password" autocomplete="new-password" :class="input" />
                </div>
                <div>
                  <label for="acc-confirm" :class="label">Confirmation</label>
                  <input id="acc-confirm" v-model="confirmPassword" type="password" autocomplete="new-password" :class="input" />
                </div>
              </div>

              <button type="submit" :class="btnPrimary" class="flex w-full items-center justify-center gap-2 px-5 py-2.5 sm:w-fit" :disabled="savingPassword">
                <span v-if="savingPassword" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
                {{ savingPassword ? 'Mise à jour…' : 'Mettre à jour le mot de passe' }}
              </button>
            </form>
          </section>
        </div>
      </div>
    </div>
  </main>
</template>
