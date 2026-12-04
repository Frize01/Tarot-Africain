<script lang="ts">
import { ref as moduleRef } from 'vue'
import type { MyStats as Stats } from '@/types/game'
/** Stats de « Mon compte », gardées au niveau du module : revenir sur la page ne refait pas le chargement. */
const statsCache = moduleRef<{ userId: unknown; data: Stats } | null>(null)
</script>

<script setup lang="ts">
import { computed, ref, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import apiMethods from '@/api/appApi'
import { useLogout } from '@/composables/useLogout'
import type { MyStats } from '@/types/game'
import { useToast } from 'vue-toastification'

import { AchievementShowcase, TitlePicker, useMyRewards } from '@/rewards'
import GamesTab from '@/components/account/GamesTab.vue'
import GameSummaryDialog, { type SummaryTarget } from '@/components/account/GameSummaryDialog.vue'
import '@/components/account/theme.css'
import VSkeleton from '@/components/VSkeleton.vue'
import logoEmblem from '@/asset/logo_emblem.webp'

const { user, isLoggedIn, isGuest, loginUser } = useAuth()

const router = useRouter()
const route = useRoute()
const toast = useToast()
// succès (blasons) et titres : module @/rewards
const rewards = useMyRewards()

onMounted(() => {
  if (!isLoggedIn.value) return router.replace('/auth')
  if (isGuest.value) return router.replace('/')
  loadStats()
  rewards.load()
})

/* ───────── Identité ───────── */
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

/* ───────── Stats du joueur (tous jeux confondus, GET /api/me/stats) ─────────
   Gardées entre deux visites (cf. statsCache) : on les affiche tout de suite, puis on les rafraîchit. */
const myStats = computed<MyStats | null>(() =>
  statsCache.value && statsCache.value.userId === user.value?.id ? statsCache.value.data : null,
)
async function loadStats() {
  const userId = user.value?.id
  const res = await apiMethods.getMyStats()
  if (res.success) statsCache.value = { userId, data: res.data }
}

const stats = computed(() => [
  { key: 'played', label: 'Parties', value: myStats.value?.played ?? 0 },
  { key: 'wins', label: 'Gagnées', value: myStats.value?.wins ?? 0 },
  { key: 'winRate', label: 'Victoires', value: myStats.value?.winRate ?? 0 },
])

const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
const recentGames = computed(() =>
  (myStats.value?.recent ?? []).map((g) => ({
    // bilan de la partie, revu dans une fenêtre (« Détails »)
    target: g.hasSummary ? { roomId: g.roomId, slug: g.slug, game: g.game, finishedAt: g.finishedAt } : null,
    title: g.game,
    date: dateFmt.format(new Date(g.finishedAt)),
    win: g.won,
    // place obtenue : « 1er/4 », « 3e/5 »
    place: `${g.rank}${g.rank === 1 ? 'er' : 'e'}/${g.players}`,
  })),
)
const summaryTarget = ref<SummaryTarget | null>(null)
const myId = computed(() => String(user.value?.id ?? ''))

const fmt = (n: number) => n.toLocaleString('fr-FR')

/* ───────── Navigation (onglets + pastille glissante) ─────────
   La section est dans l'URL (/account?onglet=parties) : la navbar y mène directement. */
const SLUGS: Record<string, string> = { dashboard: '', games: 'parties', profile: 'profil', security: 'securite' }
const keyFromQuery = () => Object.keys(SLUGS).find((k) => SLUGS[k] && SLUGS[k] === route.query.onglet) ?? 'dashboard'
const activeNav = ref(keyFromQuery())
watch(() => route.query.onglet, () => { activeNav.value = keyFromQuery() })

// « Voir tous les blasons » : /account?blasons
const showAllBadges = computed({
  get: () => route.query.blasons !== undefined,
  set: (open: boolean) => {
    const query = Object.fromEntries(Object.entries(route.query).filter(([k]) => k !== 'blasons'))
    router.replace({ query: open ? { ...query, blasons: null } : query })
  },
})
const nav = [
  { key: 'dashboard', label: 'Aperçu', icon: ['M3 10.5 12 3l9 7.5', 'M5 9v11h5v-6h4v6h5V9'] },
  { key: 'games', label: 'Parties', icon: ['M8 6h13', 'M8 12h13', 'M8 18h13', 'M3 6h.01', 'M3 12h.01', 'M3 18h.01'] },
  { key: 'profile', label: 'Profil', icon: ['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z', 'M4 21a8 8 0 0 1 16 0'] },
  { key: 'security', label: 'Sécurité', icon: ['M6 11h12a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-8a1 1 0 0 1 1-1Z', 'M8 11V7a4 4 0 0 1 8 0v4'] },
]
const sections: Record<string, { title: string; desc: string }> = {
  dashboard: { title: 'Tableau de bord', desc: 'Ton activité et ta progression en un coup d’œil.' },
  games: { title: 'Mes parties', desc: 'Tout ton historique : retrouve et revois chacune de tes parties.' },
  profile: { title: 'Mon Profil', desc: 'Ce que les autres joueurs voient de toi.' },
  security: { title: 'Sécurité & Accès', desc: 'Garde ton compte bien protégé.' },
}
const section = computed(() => sections[activeNav.value] ?? sections.dashboard!)

function selectNav(key: string) {
  activeNav.value = key
  router.replace({ query: SLUGS[key] ? { onglet: SLUGS[key] } : {} })
}

/* ───────── Déconnexion ───────── */
const { logout: handleLogout, loggingOut } = useLogout()

/* ───────── Styles partagés (univers « Cartes sur Table ») ─────────
   Matières plutôt qu'interface : carte à jouer en parchemin, table en bois + tapis bleu nuit,
   sceaux de cire, blasons, boutons « jeu vidéo » épais qui s'enfoncent au clic.        */
const display = 'font-display'
const inkLabel = 'mb-1 block text-[11px] font-bold uppercase tracking-[0.18em] text-[#8a5a2b]'
const inkInput = 'w-full border-0 border-b-2 border-dashed border-[#b8925f] bg-transparent px-1 py-2 text-base font-semibold text-[#2b1d0e] placeholder-[#a88a63] outline-none transition focus:border-solid focus:border-[#7a4a1f]'
const btnGold = 'rounded-xl border-b-4 border-[#9a5a1c] bg-[#f2a65a] px-6 py-3 text-sm font-black uppercase tracking-wider text-[#2a1606] shadow-[0_6px_14px_-4px_rgba(0,0,0,0.6)] transition hover:brightness-110 active:translate-y-[3px] active:border-b disabled:pointer-events-none disabled:opacity-40'
const btnNight = 'rounded-xl border-b-4 border-black/70 bg-[#1f2a3a] px-6 py-3 text-sm font-black uppercase tracking-wider text-white shadow-[0_6px_14px_-4px_rgba(0,0,0,0.6)] transition hover:bg-[#26344a] active:translate-y-[3px] active:border-b'
</script>

<template>


  <main class="relative min-h-screen text-white">
    <div class="mx-auto grid max-w-[1200px] items-start gap-8 px-3 pb-20 pt-24 sm:px-6 sm:pt-28 lg:grid-cols-[300px_1fr] lg:gap-[56px]">

      <!-- ═════════ La carte du joueur ═════════ -->
      <!-- z-20 : la bulle du titre passe par-dessus les onglets (en dessous sur mobile) ;
           lg:mt : la carte s'aligne sur le haut du panneau, sous les onglets -->
      <aside class="relative z-20 pt-[62px] lg:sticky lg:top-28 lg:mt-[16px]">
        <div class="wood-panel relative mx-auto flex min-h-[320px] w-full max-w-[300px] flex-col items-center px-8 pb-8 pt-[74px] text-[#ebdfbd]">
          <!-- Emblème, à cheval sur le haut de la carte -->
          <img
            :src="logoEmblem" alt=""
            class="absolute left-1/2 top-0 size-[124px] -translate-x-1/2 -translate-y-1/2 rounded-[28px] border-[3px] border-[#a37746] object-cover"
          />

          <h1 class="w-full truncate text-center text-[36px] font-light leading-tight">{{ fullName }}</h1>
          <!-- titre : un clic ouvre la bulle pour le choisir -->
          <TitlePicker class="player-title" />

          <div class="my-4 flex w-full items-center gap-2" aria-hidden="true">
            <span class="h-px flex-1 bg-[#ebdfbd]/40" /><span class="text-[10px] text-[#a37746]">◆</span><span class="h-px flex-1 bg-[#ebdfbd]/40" />
          </div>

          <dl class="grid w-full grid-cols-3 text-center">
            <div v-for="s in stats" :key="s.key" class="flex flex-col-reverse">
              <dt class="text-[10px] font-bold uppercase">{{ s.label }}</dt>
              <dd class="text-2xl leading-tight tabular-nums">{{ fmt(s.value) }}{{ s.key === 'winRate' ? '%' : '' }}</dd>
            </div>
          </dl>

          <button
            class="mt-auto flex items-center gap-1.5 text-sm font-bold underline-offset-4 transition hover:underline disabled:opacity-50"
            :disabled="loggingOut"
            @click="handleLogout()"
          >
            <span v-if="loggingOut" class="h-3 w-3 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
            {{ loggingOut ? 'Déconnexion…' : 'Se déconnecter' }}
          </button>
        </div>
      </aside>

      <div class="min-w-0">
        <!-- ═════════ Onglets : glissés derrière le haut du panneau ═════════ -->
        <nav class="relative z-0 -mb-12 flex h-[124px] items-start justify-center gap-3 sm:gap-10" aria-label="Sections du compte">
          <button
            v-for="item in nav"
            :key="item.key"
            class="flex h-[124px] w-[116px] tab-plaque flex-col items-center gap-1 pt-3.5 text-[#2a1606] transition-transform duration-300 ease-out"
            :class="activeNav === item.key ? 'translate-y-0' : 'translate-y-[28px] hover:translate-y-[20px]'"
            :aria-current="activeNav === item.key ? 'page' : undefined"
            :aria-label="item.label"
            @click="selectNav(item.key)"
          >
            <svg
              viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
              class="size-9 transition-transform duration-300"
              :class="activeNav === item.key ? '' : 'scale-[0.8]'" aria-hidden="true"
            >
              <path v-for="(d, j) in item.icon" :key="j" :d="d" />
            </svg>
            <span class="font-luckiest text-lg leading-none uppercase transition-opacity duration-300" :class="activeNav === item.key ? '' : 'opacity-0'">{{ item.label }}</span>
          </button>
        </nav>

        <!-- ═════════ Le panneau ═════════ -->
        <div class="wood-panel relative z-10 min-h-[510px] px-8 pb-12 pt-[60px] text-[#ebdfbd] sm:px-[50px]">

            <div class="mb-10 text-center">
              <h2 class="font-luckiest text-3xl uppercase sm:text-[42px]">{{ section.title }}</h2>
              <p class="mt-1 text-base font-light">{{ section.desc }}</p>
            </div>

            <!-- ───── Aperçu ───── -->
            <div v-if="activeNav === 'dashboard'" class="grid items-start gap-[50px] lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
              <!-- Registre des parties -->
              <!-- feuille de parchemin clouée sur la pancarte : marges assez larges pour dégager les clous des coins -->
              <section class="paper-sheet px-10 pb-14 pt-12 text-[#191e24] sm:px-12">
                <div class="mb-3 flex items-baseline justify-between gap-2 px-1">
                  <h3 class="font-luckiest text-base uppercase">Registre des parties</h3>
                  <button
                    v-if="recentGames.length" type="button"
                    class="text-[10px] font-bold uppercase underline transition hover:text-[#a37746]"
                    @click="selectNav('games')"
                  >Historique &gt;</button>
                </div>

                <ul v-if="recentGames.length" class="flex flex-col">
                  <li
                    v-for="(g, i) in recentGames"
                    :key="i"
                    class="flex items-center gap-3 border-b border-dashed border-[#a37746]/70 px-1 py-2 last:border-0"
                  >
                    <span
                      class="seal grid size-7 shrink-0 place-items-center rounded-full border border-[#a37746] pt-0.5 font-luckiest text-base text-[#ebdfbd]"
                      :class="g.win ? 'bg-[#2fb231]' : 'bg-[#c13737]'"
                      :title="g.win ? 'Victoire' : 'Défaite'"
                    >{{ g.win ? 'V' : 'D' }}</span>
                    <div class="min-w-0 flex-1 leading-tight">
                      <p class="truncate text-[10px] font-bold uppercase">{{ g.title }}</p>
                      <p class="pl-0.5 text-[9px]">{{ g.date }} · {{ g.win ? 'Victoire' : 'Défaite' }}</p>
                    </div>
                    <span class="text-sm leading-none tabular-nums">{{ g.place }}</span>
                    <button
                      v-if="g.target"
                      class="w-[48px] shrink-0 text-[10px] font-bold uppercase transition hover:text-[#a37746] hover:underline"
                      aria-label="Revoir le bilan de la partie"
                      @click="summaryTarget = g.target"
                    >Bilan &gt;</button>
                    <span v-else class="w-[48px] shrink-0" />
                  </li>
                </ul>

                <!-- chargement : silhouettes des lignes du registre -->
                <ul v-else-if="!myStats" class="flex flex-col" aria-busy="true" aria-label="Chargement du registre">
                  <li v-for="i in 4" :key="i" class="flex h-11 items-center gap-3 border-b border-dashed border-[#a37746]/70 px-1 last:border-0">
                    <VSkeleton class="!bg-[#8a5a2b]/20 size-7 shrink-0 rounded-full" />
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                      <VSkeleton class="!bg-[#8a5a2b]/20 h-3 w-24 max-w-full" />
                      <VSkeleton class="!bg-[#8a5a2b]/20 h-2 w-28 max-w-full" />
                    </div>
                    <VSkeleton class="!bg-[#8a5a2b]/20 h-3 w-9 shrink-0" />
                  </li>
                </ul>

                <div v-else class="flex flex-col items-center px-3 py-8 text-center">
                  <span class="mb-2 text-4xl" aria-hidden="true">🂠</span>
                  <p class="font-luckiest text-lg uppercase">La table est encore vide</p>
                  <p class="mt-1 text-sm font-light">Lance ta première partie pour écrire la première ligne du registre.</p>
                  <button :class="btnNight" class="mt-5" @click="router.push('/')">Commencer maintenant</button>
                </div>
              </section>

              <!-- Blasons -->
              <AchievementShowcase v-model:show-all="showAllBadges" :preview="8" />
            </div>

            <!-- ───── Parties ───── -->
            <GamesTab v-else-if="activeNav === 'games'" :my-id="myId" />

            <!-- ───── Profil ───── -->
            <div v-else-if="activeNav === 'profile'">
              <section class="paper-sheet px-10 pb-14 pt-12 text-[#2b1d0e] sm:px-12">
                <h3 :class="display" class="text-xl">Informations personnelles</h3>
                <p class="mb-5 text-sm text-[#7a5530]">Ces informations te représentent auprès des autres joueurs.</p>

                <form class="flex flex-col gap-5" @submit.prevent="saveProfile">
                  <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                      <label for="acc-firstname" :class="inkLabel">Prénom</label>
                      <input id="acc-firstname" v-model="firstname" type="text" autocomplete="given-name" :class="inkInput" />
                    </div>
                    <div>
                      <label for="acc-lastname" :class="inkLabel">Nom</label>
                      <input id="acc-lastname" v-model="lastname" type="text" autocomplete="family-name" :class="inkInput" />
                    </div>
                  </div>
                  <div>
                    <label for="acc-email" :class="inkLabel">Email</label>
                    <input id="acc-email" v-model="email" type="email" autocomplete="email" :class="inkInput" />
                  </div>

                  <div class="mt-1 flex flex-wrap items-center gap-4">
                    <button type="submit" :class="btnGold" class="flex items-center gap-2" :disabled="!isProfileDirty || savingProfile">
                      <span v-if="savingProfile" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
                      {{ savingProfile ? 'Enregistrement…' : 'Enregistrer' }}
                    </button>
                    <span v-if="isProfileDirty" class="text-xs italic text-[#8a2f22]">Modifications non enregistrées</span>
                  </div>
                </form>
              </section>

            </div>

            <!-- ───── Sécurité ───── -->
            <section v-else-if="activeNav === 'security'" class="paper-sheet px-10 pb-14 pt-12 text-[#2b1d0e] sm:px-12">
              <div class="mb-5 flex items-center gap-3">
                <!-- <span class="acc-seal acc-seal-red grid h-11 w-11 shrink-0 place-items-center text-lg" aria-hidden="true">🔒</span> -->
                <div>
                  <h3 :class="display" class="text-xl">Changer le mot de passe</h3>
                  <p class="text-sm text-[#7a5530]">Au moins 8 caractères. Tu resteras connecté après le changement.</p>
                </div>
              </div>

              <form class="flex flex-col gap-5" @submit.prevent="savePassword">
                <div>
                  <label for="acc-current" :class="inkLabel">Mot de passe actuel</label>
                  <input id="acc-current" v-model="currentPassword" type="password" autocomplete="current-password" :class="inkInput" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                  <div>
                    <label for="acc-new" :class="inkLabel">Nouveau mot de passe</label>
                    <input id="acc-new" v-model="newPassword" type="password" autocomplete="new-password" :class="inkInput" />
                  </div>
                  <div>
                    <label for="acc-confirm" :class="inkLabel">Confirmation</label>
                    <input id="acc-confirm" v-model="confirmPassword" type="password" autocomplete="new-password" :class="inkInput" />
                  </div>
                </div>

                <button type="submit" :class="btnGold" class="flex w-full items-center justify-center gap-2 sm:w-fit" :disabled="savingPassword">
                  <span v-if="savingPassword" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
                  {{ savingPassword ? 'Mise à jour…' : 'Enregistrer' }}
                </button>
              </form>
            </section>
        </div>
      </div>
    </div>
  </main>

  <!-- ═════════ Bilan d'une partie du registre ═════════ -->
  <GameSummaryDialog :target="summaryTarget" :my-id="myId" @close="summaryTarget = null" />
</template>

<style scoped>
/* Onglets : plaque de bois, icône et titre gravés (creux sombre + reflet clair en dessous) */
.tab-plaque {
  background: url('@/asset/wood_plaque.webp') center / 100% 100% no-repeat;
  filter: drop-shadow(0 6px 8px rgba(0, 0, 0, 0.5));
}
.tab-plaque > svg {
  filter: drop-shadow(0 1px 0 rgba(255, 214, 160, 0.3));
}
.tab-plaque > span {
  text-shadow: 0 1px 0 rgba(255, 214, 160, 0.3), 0 -1px 0 rgba(0, 0, 0, 0.35);
}

/* Panneau principal : la pancarte en bois ; coins (clous) non étirés, centre étiré */
.wood-panel {
  border: 0 solid transparent;
  border-image: url('@/asset/wood_board.webp') 120 fill / 70px stretch;
  filter: drop-shadow(0 10px 18px rgba(0, 0, 0, 0.55));
}

/* Sceau V / D du registre : léger creux intérieur */
.seal {
  box-shadow: inset 0 4px 4px rgba(0, 0, 0, 0.25);
}
/* Titre sous le pseudo, en clair sur la carte sombre */
.player-title :deep(> button) {
  color: rgba(235, 223, 189, 0.85);
}
.player-title :deep(> button:hover) {
  color: #f6c27f;
}
</style>
