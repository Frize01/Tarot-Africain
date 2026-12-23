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
import CharacterMirror from '@/components/CharacterMirror.vue'
import GameSummaryDialog, { type SummaryTarget } from '@/components/account/GameSummaryDialog.vue'
import '@/components/account/theme.css'
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'
import logoEmblem from '@/assets/images/brand/logo-emblem.webp'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { formatGold } from '@/core/gold'
import VIcon from '@/components/VIcon.vue'
import { useSkyExit } from '@/composables/useSkyExit'

// vers l'accueil : on redescend du ciel vers le château
useSkyExit()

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

const nav = [
  { key: 'dashboard', label: 'Aperçu', icon: 'home' },
  { key: 'games', label: 'Parties', icon: 'list' },
  { key: 'profile', label: 'Profil', icon: 'user' },
  { key: 'security', label: 'Sécurité', icon: 'lock' },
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

/* ───────── Styles partagés (panneaux du donjon : brun sombre + liseré doré, cf. .cst-panel) ───────── */
const card = 'rounded-lg border border-gold-300/10 bg-gold-300/[0.03] p-5 sm:p-6'
const cardTitle = 'font-luckiest text-[15px] uppercase tracking-[0.25em] text-gold-300'
const label = 'mb-1.5 block text-[10px] font-bold uppercase tracking-[0.2em] text-gold-300/70'
const input = 'h-11 w-full rounded-md border border-gold-300/30 bg-ink-975/50 px-3 text-base text-parchment-50 placeholder-parchment-50/30 outline-none transition-colors focus:border-gold-300'
const btnGold = 'inline-flex h-11 items-center justify-center gap-2 rounded-md border border-gold-300 bg-gold-300 px-6 text-sm font-bold uppercase tracking-wider text-ink-900 transition hover:bg-gold-200 disabled:pointer-events-none disabled:opacity-40'
const btnGhost = 'inline-flex h-11 items-center justify-center gap-2 rounded-md border border-gold-300/40 bg-transparent px-6 text-sm font-bold uppercase tracking-wider text-gold-200 transition hover:bg-gold-300/10'
</script>

<template>
  <main class="relative min-h-screen text-parchment-50">
    <div class="mx-auto grid max-w-[1200px] items-start gap-8 px-3 pb-20 pt-4 sm:px-6 sm:pt-28 lg:grid-cols-[300px_1fr] lg:gap-10">

      <!-- ═════════ La carte du joueur ═════════ -->
      <!-- z-20 : la bulle du titre passe par-dessus le panneau (en dessous sur mobile).
           Téléphone : bandeau compact (emblème et nom côte à côte), le contenu arrive dès le premier écran -->
      <aside class="relative z-20 sm:pt-[62px] lg:sticky lg:top-28">
        <div class="cst-panel relative mx-auto flex w-full flex-col items-center px-4 pb-4 pt-4 backdrop-blur-md sm:max-w-[300px] sm:px-6 sm:pb-6 sm:pt-[74px]">
          <div class="flex w-full items-center gap-3 sm:flex-col sm:gap-0">
            <!-- Emblème : à côté du nom sur téléphone, à cheval sur le haut de la carte au-delà -->
            <img
              :src="logoEmblem" alt=""
              class="size-16 shrink-0 rounded-2xl border-2 border-gold-300/75 object-cover shadow-[0_10px_30px_color-mix(in_srgb,_var(--color-black)_60%,_transparent)] sm:absolute sm:left-1/2 sm:top-0 sm:size-[124px] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-[28px]"
            />
            <div class="min-w-0 flex-1 sm:flex sm:w-full sm:flex-col sm:items-center">
              <h1 class="w-full truncate font-luckiest text-2xl leading-tight text-parchment-50 [text-shadow:0_3px_0_var(--color-ink-975)] sm:text-center sm:text-3xl">{{ fullName }}</h1>
              <!-- titre : un clic ouvre la bulle pour le choisir -->
              <TitlePicker class="player-title" />
            </div>
            <!-- téléphone : les pièces d'or, tout à droite du nom (ailleurs, la plaque de la navbar les montre) -->
            <p class="flex shrink-0 items-center gap-1.5 self-start pt-1 sm:hidden" :aria-label="`${formatGold(user?.gold)} pièces d'or`">
              <img :src="goldCoin" alt="" class="size-7 drop-shadow-[0_0_3px_var(--color-black)]" />
              <span class="font-luckiest pt-[0.12em] text-base leading-none tabular-nums text-parchment-100">{{ formatGold(user?.gold) }}</span>
            </p>
          </div>

          <div class="my-5 hidden w-full items-center gap-2 sm:flex" aria-hidden="true">
            <span class="h-px flex-1 bg-gold-300/20" /><VIcon name="suit-diamond" class="text-[10px] text-gold-300/70" /><span class="h-px flex-1 bg-gold-300/20" />
          </div>

          <dl class="mt-3 grid w-full grid-cols-3 gap-2 text-center sm:mt-0">
            <div v-for="s in stats" :key="s.key" class="flex flex-col-reverse rounded-lg border border-gold-300/10 bg-gold-300/[0.03] py-2">
              <dt class="text-[9px] font-bold uppercase tracking-[0.15em] text-parchment-50/55">{{ s.label }}</dt>
              <dd class="text-xl font-bold leading-tight tabular-nums text-gold-200">{{ fmt(s.value) }}{{ s.key === 'winRate' ? '%' : '' }}</dd>
            </div>
          </dl>

          <button
            :class="btnGhost"
            class="mt-3 !h-9 w-full !px-4 !text-xs disabled:opacity-50 sm:mt-6"
            :disabled="loggingOut"
            @click="handleLogout()"
          >
            <span v-if="loggingOut" class="h-3 w-3 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
            <VIcon v-else name="logout" />
            {{ loggingOut ? 'Déconnexion…' : 'Se déconnecter' }}
          </button>
        </div>
      </aside>

      <!-- ═════════ Le panneau ═════════ -->
      <div class="cst-panel min-w-0 overflow-hidden backdrop-blur-md lg:mt-[62px]">
        <!-- Onglets -->
        <nav class="flex border-b border-gold-300/15" aria-label="Sections du compte">
          <button
            v-for="item in nav"
            :key="item.key"
            type="button"
            class="-mb-px flex min-h-[56px] flex-1 flex-col items-center justify-center gap-1 border-b-2 px-1 py-2.5 text-[10px] font-bold uppercase tracking-[0.06em] transition-colors sm:flex-row sm:gap-2 sm:px-2 sm:py-4 sm:text-xs sm:tracking-[0.2em]"
            :class="activeNav === item.key
              ? 'border-gold-300 bg-gold-300/[0.06] text-gold-200'
              : 'border-transparent text-parchment-50/50 hover:bg-gold-300/[0.03] hover:text-parchment-50/85'"
            :aria-current="activeNav === item.key ? 'page' : undefined"
            @click="selectNav(item.key)"
          >
            <VIcon :name="item.icon" class="size-5" />
            <span>{{ item.label }}</span>
          </button>
        </nav>

        <div class="min-h-[460px] px-4 pb-8 pt-7 sm:px-8">
          <div class="mb-7">
            <h2 class="font-luckiest text-3xl uppercase text-parchment-50 [text-shadow:0_3px_0_var(--color-ink-975)] sm:text-4xl">{{ section.title }}</h2>
            <p class="mt-1 text-sm italic text-parchment-50/65">{{ section.desc }}</p>
          </div>

          <!-- ───── Aperçu ───── -->
          <div v-if="activeNav === 'dashboard'" class="grid items-start gap-5 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <!-- Registre des parties -->
            <section :class="card">
              <div class="mb-3 flex items-baseline justify-between gap-2">
                <h3 :class="cardTitle">Registre</h3>
                <button
                  v-if="recentGames.length" type="button"
                  class="text-[10px] font-bold uppercase tracking-wider text-gold-200 transition hover:text-gold-100"
                  @click="selectNav('games')"
                >Historique <VIcon name="chevron-right" /></button>
              </div>

              <ul v-if="recentGames.length" class="flex flex-col">
                <li
                  v-for="(g, i) in recentGames"
                  :key="i"
                  class="flex items-center gap-3 border-b border-gold-300/10 py-2.5 last:border-0"
                >
                  <span
                    class="reveal acc-seal grid size-8 shrink-0 place-items-center text-xs font-black text-mist-50/90"
                    :class="g.win ? 'acc-seal-green' : 'acc-seal-red'"
                    :title="g.win ? 'Victoire' : 'Défaite'"
                  >{{ g.win ? 'V' : 'D' }}</span>
                  <div class="min-w-0 flex-1 leading-tight">
                    <p class="truncate text-sm font-bold text-parchment-50/90"><TypeText :text="g.title" /></p>
                    <p class="text-xs text-parchment-50/50"><TypeText :text="`${g.date} · ${g.win ? 'Victoire' : 'Défaite'}`" :delay="120" /></p>
                  </div>
                  <span class="text-sm font-bold tabular-nums text-gold-200"><TypeText :text="g.place" :delay="150" /></span>
                  <button
                    v-if="g.target"
                    class="w-[52px] shrink-0 text-right text-[10px] font-bold uppercase tracking-wider text-parchment-50/60 transition hover:text-gold-200"
                    aria-label="Revoir le bilan de la partie"
                    @click="summaryTarget = g.target"
                  >Bilan <VIcon name="chevron-right" /></button>
                  <span v-else class="w-[52px] shrink-0" />
                </li>
              </ul>

              <!-- chargement : silhouettes des lignes du registre -->
              <ul v-else-if="!myStats" class="flex flex-col" aria-busy="true" aria-label="Chargement du registre">
                <li v-for="i in 4" :key="i" class="flex h-[53px] items-center gap-3 border-b border-gold-300/10 last:border-0">
                  <VSkeleton class="size-8 shrink-0 rounded-full" />
                  <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                    <VSkeleton class="h-3 w-24 max-w-full" />
                    <VSkeleton class="h-2 w-28 max-w-full" />
                  </div>
                  <VSkeleton class="h-3 w-9 shrink-0" />
                </li>
              </ul>

              <div v-else class="flex flex-col items-center px-3 py-8 text-center">
                <VIcon name="card-back" class="mb-3 text-4xl text-gold-300/70" />
                <p class="font-luckiest text-lg uppercase text-parchment-50">La table est encore vide</p>
                <p class="mt-1 text-sm italic text-parchment-50/60">Lance ta première partie pour écrire la première ligne du registre.</p>
                <button :class="btnGold" class="mt-5" @click="router.push('/')">Commencer maintenant</button>
              </div>
            </section>

            <!-- Blasons -->
            <AchievementShowcase :preview="8" :class="card" />
          </div>

          <!-- ───── Parties ───── -->
          <GamesTab v-else-if="activeNav === 'games'" :my-id="myId" />

          <!-- ───── Profil ───── -->
          <section v-else-if="activeNav === 'profile'" :class="card">
            <!-- titre à gauche, bouton de personnalisation du personnage à droite -->
            <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
              <div>
                <h3 :class="cardTitle">Informations personnelles</h3>
                <p class="mt-1 text-sm text-parchment-50/55">Ces informations te représentent auprès des autres joueurs.</p>
              </div>
              <!-- ouvre l'éditeur d'apparence en plein écran (miroir de la crypte) -->
              <CharacterMirror v-slot="{ open }">
                <button type="button" :class="btnGhost" class="shrink-0 !h-10 !px-4 !text-xs" @click="open">
                  <VIcon name="user" /> Personnaliser l’apparence
                </button>
              </CharacterMirror>
            </div>

            <form class="flex flex-col gap-5" @submit.prevent="saveProfile">
              <div class="grid gap-5 sm:grid-cols-2">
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

              <div class="mt-1 flex flex-wrap items-center gap-4">
                <button type="submit" :class="btnGold" :disabled="!isProfileDirty || savingProfile">
                  <span v-if="savingProfile" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
                  {{ savingProfile ? 'Enregistrement…' : 'Enregistrer' }}
                </button>
                <span v-if="isProfileDirty" class="text-xs italic text-ember-300">Modifications non enregistrées</span>
              </div>
            </form>
          </section>

          <!-- ───── Sécurité ───── -->
          <section v-else-if="activeNav === 'security'" :class="card">
            <h3 :class="cardTitle">Changer le mot de passe</h3>
            <p class="mb-6 mt-1 text-sm text-parchment-50/55">Au moins 8 caractères. Tu resteras connecté après le changement.</p>

            <form class="flex flex-col gap-5" @submit.prevent="savePassword">
              <div>
                <label for="acc-current" :class="label">Mot de passe actuel</label>
                <input id="acc-current" v-model="currentPassword" type="password" autocomplete="current-password" :class="input" />
              </div>
              <div class="grid gap-5 sm:grid-cols-2">
                <div>
                  <label for="acc-new" :class="label">Nouveau mot de passe</label>
                  <input id="acc-new" v-model="newPassword" type="password" autocomplete="new-password" :class="input" />
                </div>
                <div>
                  <label for="acc-confirm" :class="label">Confirmation</label>
                  <input id="acc-confirm" v-model="confirmPassword" type="password" autocomplete="new-password" :class="input" />
                </div>
              </div>

              <button type="submit" :class="btnGold" class="w-full sm:w-fit" :disabled="savingPassword">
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
/* Titre sous le pseudo, en clair sur la carte sombre */
.player-title :deep(> button) {
  color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent);
}
.player-title :deep(> button:hover) {
  color: var(--color-gold-200);
}
</style>
