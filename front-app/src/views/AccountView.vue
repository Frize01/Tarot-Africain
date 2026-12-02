<script setup lang="ts">
import { computed, ref, watch, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { useViewPreference } from '@/composables/useViewPreference'
import apiMethods from '@/api/appApi'
import type { Achievement, MyAchievements, MyStats } from '@/types/game'
import { useToast } from 'vue-toastification'

import AppNavbar from '@/components/AppNavbar.vue'
import AchievementShield from '@/components/account/AchievementShield.vue'
import AchievementDetail from '@/components/account/AchievementDetail.vue'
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
  loadAchievements()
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
  { key: 'wins', label: 'Gagnées', value: myStats.value?.wins ?? 0 },
  { key: 'winRate', label: 'Victoires', value: myStats.value?.winRate ?? 0 },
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

/* ───────── Succès (blasons) et titres (GET /api/me/achievements) ───────── */
const mine = ref<MyAchievements | null>(null)
async function loadAchievements() {
  const res = await apiMethods.getMyAchievements()
  if (res.success) mine.value = res.data
}
const achievements = computed(() => mine.value?.achievements ?? [])
const unlockedCount = computed(() => achievements.value.filter((a) => a.earnedAt).length)
const selectedAchievement = ref<Achievement | null>(null)
const selectAchievement = (a: Achievement) =>
  (selectedAchievement.value = selectedAchievement.value?.code === a.code ? null : a)

// Aperçu : 6 blasons (les derniers obtenus, puis les plus avancés) ; le reste dans « Voir tout »
const PREVIEW_ACHIEVEMENTS = 6
const previewAchievements = computed(() => {
  const ratio = (a: Achievement) => (a.progress ? a.progress.current / a.progress.goal : 0)
  const earned = achievements.value.filter((a) => a.earnedAt)
    .sort((a, b) => String(b.earnedAt).localeCompare(String(a.earnedAt)))
  const locked = achievements.value.filter((a) => !a.earnedAt).sort((a, b) => ratio(b) - ratio(a))
  return [...earned, ...locked].slice(0, PREVIEW_ACHIEVEMENTS)
})

const titles = computed(() => mine.value?.titles ?? [])
const activeTitle = computed(() => titles.value.find((t) => t.id === mine.value?.activeTitleId)?.label ?? null)
// Bulle de choix du titre, ouverte depuis le libellé sous le pseudo : titres obtenus d'abord
const titleMenu = ref(false)
const titleMenuEl = ref<HTMLElement>()
const sortedTitles = computed(() => [...titles.value].sort((a, b) => Number(b.earned) - Number(a.earned)))
const earnedTitles = computed(() => titles.value.filter((t) => t.earned).length)
async function pickTitle(id: number | null) {
  await chooseTitle(id)
  titleMenu.value = false
}
// clic en dehors de la bulle : elle se ferme
function onPointerDown(e: PointerEvent) {
  if (titleMenu.value && !titleMenuEl.value?.contains(e.target as Node)) titleMenu.value = false
}

/* ───────── « Voir tout » : fenêtre avec tous les blasons ───────── */
const allAchievements = ref(false)
function onKeydown(e: KeyboardEvent) {
  if (e.key !== 'Escape') return
  allAchievements.value = false
  titleMenu.value = false
}
window.addEventListener('keydown', onKeydown)
document.addEventListener('pointerdown', onPointerDown)
onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  document.removeEventListener('pointerdown', onPointerDown)
  document.body.style.overflow = ''
})
// la page ne défile plus derrière la fenêtre
watch(allAchievements, (open) => { document.body.style.overflow = open ? 'hidden' : '' })
const savingTitle = ref(false)
async function chooseTitle(id: number | null) {
  if (savingTitle.value || id === (mine.value?.activeTitleId ?? null)) return
  savingTitle.value = true
  try {
    const res = await apiMethods.setMyTitle(id)
    if (res.success) {
      mine.value = res.data
      toast.success(id === null ? 'Titre retiré' : 'Titre mis à jour ✅')
    } else {
      toast.error(res.message || 'Impossible de changer de titre')
    }
  } finally {
    savingTitle.value = false
  }
}

const fmt = (n: number) => n.toLocaleString('fr-FR')

/* ───────── Navigation (onglets + pastille glissante) ───────── */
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

/* ───────── Onglets en éventail (main de cartes) ───────── */
function fanStyle(i: number) {
  const mid = (nav.length - 1) / 2
  if (i === activeIndex.value) return { transform: 'translateY(-14px) rotate(0deg)', zIndex: 10 }
  return {
    transform: `translateY(${Math.abs(i - mid) * 5}px) rotate(${(i - mid) * 6}deg)`,
    zIndex: nav.length - Math.abs(Math.round(i - mid)),
  }
}

/* ───────── Styles partagés (univers « Cartes sur Table ») ─────────
   Matières plutôt qu'interface : carte à jouer en parchemin, table en bois + tapis bleu nuit,
   sceaux de cire, blasons, boutons « jeu vidéo » épais qui s'enfoncent au clic.        */
const display = 'font-display' // ⚠️ remplace par la classe de la police du titre du hero
const inkLabel = 'mb-1 block text-[11px] font-bold uppercase tracking-[0.18em] text-[#8a5a2b]'
const inkInput = 'w-full border-0 border-b-2 border-dashed border-[#b8925f] bg-transparent px-1 py-2 text-base font-semibold text-[#2b1d0e] placeholder-[#a88a63] outline-none transition focus:border-solid focus:border-[#7a4a1f]'
const btnGold = 'rounded-xl border-b-4 border-[#9a5a1c] bg-[#f2a65a] px-6 py-3 text-sm font-black uppercase tracking-wider text-[#2a1606] shadow-[0_6px_14px_-4px_rgba(0,0,0,0.6)] transition hover:brightness-110 active:translate-y-[3px] active:border-b disabled:pointer-events-none disabled:opacity-40'
const btnNight = 'rounded-xl border-b-4 border-black/70 bg-[#1f2a3a] px-6 py-3 text-sm font-black uppercase tracking-wider text-white shadow-[0_6px_14px_-4px_rgba(0,0,0,0.6)] transition hover:bg-[#26344a] active:translate-y-[3px] active:border-b'
</script>

<template>
  <AppNavbar />

  <!-- Fond paysage château (fixe) -->
  <div class="fixed inset-0 -z-10 bg-[#0d1420]">
    <img :src="only_background" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom" />
    <img :src="only_castle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-75" />
    <img :src="bushCastle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-10" />
    <div class="absolute inset-0 bg-gradient-to-b from-transparent via-[#0d1420]/20 to-[#05080d]/80" />
  </div>

  <main class="relative min-h-screen text-white">
    <div class="mx-auto grid max-w-6xl items-start gap-8 px-3 pb-20 pt-24 sm:px-6 sm:pt-28 lg:grid-cols-[300px_1fr] lg:gap-10">

      <!-- ═════════ La carte du joueur ═════════ -->
      <!-- z-20 : la bulle du titre passe par-dessus les onglets en cartes (en dessous sur mobile) -->
      <aside class="relative z-20 lg:sticky lg:top-28">
        <div class="player-card group relative mx-auto w-full max-w-[250px] rounded-[22px] p-2 transition duration-300 sm:max-w-[290px]">
          <div class="parchment relative flex aspect-[5/7] flex-col items-center rounded-[16px] border-2 border-[#b5823f] px-4 pb-4 pt-9 text-[#2b1d0e]">
            <!-- Coins façon carte à jouer -->
            <div class="absolute left-2.5 top-2 flex flex-col items-center leading-none text-[#8a2f22]">
              <span :class="display" class="text-lg">{{ initials }}</span><span class="text-sm">♥</span>
            </div>
            <div class="absolute bottom-2 right-2.5 flex rotate-180 flex-col items-center leading-none text-[#8a2f22]">
              <span :class="display" class="text-lg">{{ initials }}</span><span class="text-sm">♥</span>
            </div>

            <!-- Emblème -->
            <div class="rounded-full bg-gradient-to-br from-[#f8d594] via-[#c98a35] to-[#6e4219] p-[3px] shadow-lg shadow-black/40">
              <div :class="display" class="grid h-20 w-20 place-items-center rounded-full bg-[radial-gradient(circle_at_30%_25%,#2b3a4f,#111924_70%)] text-3xl text-[#f6c27f] sm:h-24 sm:w-24 sm:text-4xl">
                {{ initials }}
              </div>
            </div>

            <h1 :class="display" class="mt-3 w-full truncate text-center text-2xl leading-tight sm:text-3xl">{{ fullName }}</h1>
            <!-- titre : un clic ouvre la bulle pour le choisir -->
            <div ref="titleMenuEl" class="relative">
              <button
                type="button"
                class="inline-flex items-center gap-1 text-sm italic text-[#7a5530] underline-offset-4 transition hover:text-[#8a2f22] hover:underline"
                :aria-expanded="titleMenu" aria-haspopup="true" aria-controls="title-menu"
                title="Choisir mon titre"
                @click="titleMenu = !titleMenu"
              >
                {{ activeTitle ?? 'Sans titre' }}
                <svg viewBox="0 0 24 24" class="h-3 w-3 transition" :class="titleMenu ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
              </button>

              <Transition name="bubble">
                <div
                  v-if="titleMenu" id="title-menu"
                  class="title-bubble absolute left-1/2 top-full z-30 mt-3 w-60 -translate-x-1/2 rounded-xl border-2 border-[#b5823f] bg-[#1a2433] p-1.5 text-left not-italic text-[#f6e3bd] shadow-[0_18px_30px_-10px_rgba(0,0,0,0.8)]"
                  role="radiogroup" aria-label="Mon titre"
                >
                  <p class="px-2 pb-1.5 pt-1 text-[10px] font-bold uppercase tracking-[0.16em] text-[#d9a441]">
                    Mon titre <span class="tabular-nums">· {{ earnedTitles }} / {{ titles.length }}</span>
                  </p>
                  <div class="max-h-60 overflow-y-auto">
                    <button
                      v-for="t in [{ id: null, label: 'Sans titre', earned: true, from: null, how: null }, ...sortedTitles]" :key="t.id ?? 'none'"
                      type="button" role="radio"
                      :aria-checked="(mine?.activeTitleId ?? null) === t.id" :disabled="!t.earned || savingTitle"
                      class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm transition disabled:cursor-not-allowed"
                      :class="(mine?.activeTitleId ?? null) === t.id
                        ? 'bg-[#f2a65a]/15 font-bold text-[#f6c27f]'
                        : t.earned ? 'hover:bg-white/10' : 'text-[#5d6f84]'"
                      @click="pickTitle(t.id)"
                    >
                      <span class="w-4 shrink-0 text-center text-xs" aria-hidden="true">
                        {{ (mine?.activeTitleId ?? null) === t.id ? '✓' : t.earned ? '' : '' }}
                      </span>
                      <span class="min-w-0">
                        <span class="block truncate" :class="t.id === null ? 'italic' : ''">{{ t.label }}</span>
                        <span v-if="!t.earned" class="block truncate text-[11px]">{{ t.from ? `Succès « ${t.from} »` : t.how ?? 'Titre secret' }}</span>
                      </span>
                    </button>
                  </div>
                </div>
              </Transition>
            </div>

            <div class="my-3 flex w-full items-center gap-2 text-[#b5823f]" aria-hidden="true">
              <span class="h-px flex-1 bg-current" /><span class="text-xs">♦</span><span class="h-px flex-1 bg-current" />
            </div>

            <dl class="grid w-full grid-cols-3 text-center">
              <div v-for="s in stats" :key="s.key">
                <dd :class="display" class="text-xl tabular-nums sm:text-2xl">{{ fmt(s.value) }}{{ s.key === 'winRate' ? '%' : '' }}</dd>
                <dt class="text-[10px] font-bold uppercase tracking-wider text-[#8a5a2b]">{{ s.label }}</dt>
              </div>
            </dl>

            <button
              class="mt-auto flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-[#8a5a2b] underline-offset-4 transition hover:text-[#8a2f22] hover:underline disabled:opacity-50"
              :disabled="loggingOut"
              @click="handleLogout"
            >
              <span v-if="loggingOut" class="h-3 w-3 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
              {{ loggingOut ? 'Déconnexion…' : 'Se déconnecter' }}
            </button>
          </div>
        </div>
      </aside>

      <div class="min-w-0">
        <!-- ═════════ Onglets : une main de cartes ═════════ -->
        <nav class="relative z-10 -mb-6 flex items-end justify-center gap-1.5 sm:gap-3" aria-label="Sections du compte">
          <button
            v-for="(item, i) in nav"
            :key="item.key"
            class="flex h-24 w-[4.6rem] origin-bottom flex-col items-center justify-center gap-2 rounded-xl border-2 shadow-[0_10px_20px_-6px_rgba(0,0,0,0.7)] transition-all duration-300 ease-out sm:h-28 sm:w-24"
            :class="activeNav === item.key
              ? 'parchment border-[#b5823f] text-[#2b1d0e]'
              : 'border-[#3a4a60] bg-[#1a2433] text-[#9fb1c2] hover:-translate-y-1 hover:text-white'"
            :style="fanStyle(i)"
            :aria-current="activeNav === item.key ? 'page' : undefined"
            @click="selectNav(item.key)"
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6" :class="activeNav === item.key ? 'text-[#8a2f22]' : ''">
              <path v-for="(d, j) in item.icon" :key="j" :d="d" />
            </svg>
            <span class="text-[10px] font-black uppercase tracking-wider sm:text-xs">{{ item.label }}</span>
          </button>
        </nav>

        <!-- ═════════ La table : cadre bois + tapis ═════════ -->
        <div class="wood rounded-[28px] p-2.5 shadow-[0_30px_60px_-20px_rgba(0,0,0,0.8)] sm:p-3">
          <div class="felt rounded-[20px] px-3 pb-5 pt-10 sm:px-6 sm:pb-7 sm:pt-12">

            <div class="mb-6 text-center">
              <h2 :class="display" class="flex items-center justify-center gap-3 text-2xl text-[#f6e3bd] [text-shadow:0_3px_0_rgba(0,0,0,0.4)] sm:text-4xl">
                <span class="text-base text-[#d9a441]" aria-hidden="true">♠</span>
                {{ section.title }}
                <span class="text-base text-[#d9a441]" aria-hidden="true">♣</span>
              </h2>
              <p class="mt-1 text-sm text-[#9fb1c2]">{{ section.desc }}</p>
            </div>

            <!-- ───── Aperçu ───── -->
            <div v-if="activeNav === 'dashboard'" class="grid gap-5 xl:grid-cols-5">
              <!-- Registre des parties -->
              <section class="parchment rounded-lg p-4 text-[#2b1d0e] sm:p-5 xl:col-span-3">
                <h3 :class="display" class="mb-2 text-xl">Registre des parties</h3>

                <ul v-if="recentGames.length">
                  <li
                    v-for="(g, i) in recentGames"
                    :key="i"
                    class="flex items-center gap-3 border-b border-dashed border-[#c4a272] py-2.5 last:border-0"
                  >
                    <span
                      class="seal grid h-10 w-10 shrink-0 place-items-center text-sm font-black text-white/90"
                      :class="g.win ? 'seal-green' : 'seal-red'"
                      :title="g.win ? 'Victoire' : 'Défaite'"
                    >{{ g.win ? 'V' : 'D' }}</span>
                    <div class="min-w-0 flex-1">
                      <p class="truncate font-bold">{{ g.title }}</p>
                      <p class="text-xs text-[#7a5530]">{{ g.date }} · {{ g.win ? 'Victoire' : 'Défaite' }}</p>
                    </div>
                    <span :class="display" class="text-lg tabular-nums">{{ g.place }}</span>
                    <button
                      class="shrink-0 rounded-md px-2 py-1 text-xs font-bold uppercase tracking-wider text-[#8a5a2b] transition hover:bg-[#8a5a2b]/10"
                      aria-label="Revoir les détails"
                      @click="toast.info('Fonctionnalité à venir 🙂')"
                    >Détails ›</button>
                  </li>
                </ul>

                <div v-else class="flex flex-col items-center py-8 text-center">
                  <span class="mb-2 text-4xl" aria-hidden="true">🂠</span>
                  <p :class="display" class="text-lg">La table est encore vide</p>
                  <p class="mt-1 text-sm text-[#7a5530]">Lance ta première partie pour écrire la première ligne du registre.</p>
                  <button :class="btnNight" class="mt-5" @click="router.push('/')">Commencer maintenant</button>
                </div>
              </section>

              <!-- Blasons -->
              <section class="xl:col-span-2">
                <div class="mb-3 flex items-baseline justify-between px-1">
                  <h3 :class="display" class="text-xl text-[#f6e3bd]">Blasons</h3>
                  <span class="text-xs font-bold tabular-nums text-[#d9a441]">{{ unlockedCount }} / {{ achievements.length }}</span>
                </div>

                <div class="grid grid-cols-3 gap-3 sm:grid-cols-6 xl:grid-cols-3">
                  <AchievementShield
                    v-for="a in previewAchievements" :key="a.code"
                    :achievement="a" :selected="selectedAchievement?.code === a.code"
                    @select="selectAchievement(a)"
                  />
                </div>

                <AchievementDetail class="mt-4" :achievement="allAchievements ? null : selectedAchievement" />

                <div v-if="achievements.length > PREVIEW_ACHIEVEMENTS" class="mt-2 text-center">
                  <button :class="btnNight" class="!px-4 !py-2 !text-xs" @click="allAchievements = true">
                    Voir tous les blasons ({{ achievements.length }})
                  </button>
                </div>
              </section>
            </div>

            <!-- ───── Profil ───── -->
            <div v-else-if="activeNav === 'profile'" class="grid gap-5 xl:grid-cols-5">
              <section class="parchment rounded-lg p-5 text-[#2b1d0e] sm:p-6 xl:col-span-3">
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

              <section class="xl:col-span-2">
                <h3 :class="display" class="px-1 text-xl text-[#f6e3bd]">Vue de la table</h3>
                <p class="mb-4 px-1 text-sm text-[#9fb1c2]">Appliquée à partir de ta prochaine partie.</p>

                <div class="grid grid-cols-2 gap-3" role="radiogroup" aria-label="Vue de la table">
                  <button
                    v-for="opt in [{ v: true, t: '3D', d: 'Immersive' }, { v: false, t: '2D', d: 'Légère' }]"
                    :key="opt.t"
                    type="button"
                    role="radio"
                    :aria-checked="is3D === opt.v"
                    class="flex aspect-[5/6] flex-col items-center justify-center rounded-xl border-2 transition-all duration-300"
                    :class="is3D === opt.v
                      ? 'parchment -translate-y-1.5 border-[#b5823f] text-[#2b1d0e] shadow-[0_14px_24px_-8px_rgba(0,0,0,0.8)]'
                      : 'border-[#3a4a60] bg-[#1a2433] text-[#9fb1c2] hover:text-white'"
                    @click="is3D = opt.v"
                  >
                    <span :class="display" class="text-4xl">{{ opt.t }}</span>
                    <span class="mt-1 text-xs font-bold uppercase tracking-wider">{{ opt.d }}</span>
                  </button>
                </div>
                <p class="mt-4 px-1 text-sm text-[#9fb1c2]">
                  {{ is3D ? 'Table en 3D, plus immersive.' : 'Table en 2D, idéale sur mobile ou petit ordinateur.' }}
                  Tu peux jouer avec des joueurs dans l'autre vue.
                </p>
              </section>
            </div>

            <!-- ───── Sécurité ───── -->
            <section v-else-if="activeNav === 'security'" class="parchment mx-auto max-w-xl rounded-lg p-5 text-[#2b1d0e] sm:p-7">
              <div class="mb-5 flex items-center gap-3">
                <!-- <span class="seal seal-red grid h-11 w-11 shrink-0 place-items-center text-lg" aria-hidden="true">🔒</span> -->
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
    </div>
  </main>

  <!-- ═════════ « Voir tout » : tous les blasons ═════════ -->
  <Teleport to="body">
    <Transition name="coll">
      <div
        v-if="allAchievements" class="fixed inset-0 z-50 flex items-end justify-center bg-black/70 p-0 backdrop-blur-sm sm:items-center sm:p-6"
        @click.self="allAchievements = false"
      >
        <div
          class="wood coll-panel flex max-h-[88vh] w-full max-w-2xl flex-col rounded-t-[24px] p-2 sm:rounded-[24px] sm:p-2.5"
          role="dialog" aria-modal="true" aria-labelledby="coll-title"
        >
          <div class="felt flex min-h-0 flex-1 flex-col rounded-[18px] sm:rounded-[16px]">
            <div class="flex items-center justify-between gap-3 px-4 pb-2 pt-4 sm:px-6">
              <h2 id="coll-title" :class="display" class="text-2xl text-[#f6e3bd]">
                Mes blasons
                <span class="ml-1 align-middle font-sans text-sm font-bold tabular-nums text-[#d9a441]">{{ unlockedCount }} / {{ achievements.length }}</span>
              </h2>
              <button
                type="button" class="grid h-9 w-9 place-items-center rounded-full text-[#9fb1c2] transition hover:bg-white/10 hover:text-white"
                aria-label="Fermer" @click="allAchievements = false"
              >
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
              </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto border-t border-white/10 px-4 py-5 sm:px-6">
              <div class="grid grid-cols-3 gap-3 sm:grid-cols-6">
                <AchievementShield
                  v-for="a in achievements" :key="a.code"
                  :achievement="a" :selected="selectedAchievement?.code === a.code"
                  @select="selectAchievement(a)"
                />
              </div>
            </div>

            <!-- détail du blason sélectionné, toujours visible en bas -->
            <AchievementDetail class="border-t border-white/10 px-4 py-3 sm:px-6" :achievement="selectedAchievement" />
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
/* Papier vieilli : dégradé chaud + vignette intérieure */
.parchment {
  background:
    radial-gradient(circle at 18% 12%, rgba(255, 250, 235, 0.7), transparent 45%),
    radial-gradient(circle at 85% 90%, rgba(170, 120, 60, 0.18), transparent 50%),
    linear-gradient(160deg, #f4e7c9, #e7d3a8 60%, #dcc290);
  box-shadow: inset 0 0 36px rgba(120, 80, 30, 0.28);
}

/* Carte du joueur : liseré doré extérieur + ombre portée de carte posée */
.player-card {
  background: linear-gradient(145deg, #f8d594, #b5823f 45%, #6e4219);
  box-shadow: 0 30px 50px -18px rgba(0, 0, 0, 0.85), 0 0 0 1px rgba(0, 0, 0, 0.4);
}

/* Cadre de table en bois (veinage en dégradés répétés) */
.wood {
  background:
    repeating-linear-gradient(92deg, rgba(0, 0, 0, 0.12) 0 2px, transparent 2px 9px),
    repeating-linear-gradient(88deg, rgba(255, 210, 150, 0.06) 0 1px, transparent 1px 13px),
    linear-gradient(180deg, #7a4c27, #4a2c15);
  box-shadow: inset 0 2px 0 rgba(255, 210, 150, 0.25), inset 0 -3px 0 rgba(0, 0, 0, 0.4);
}

/* Tapis de jeu bleu nuit, avec le reflet orangé du ciel */
.felt {
  background:
    radial-gradient(ellipse 80% 50% at 50% 0%, rgba(242, 166, 90, 0.14), transparent 70%),
    radial-gradient(ellipse at 50% 120%, rgba(0, 0, 0, 0.45), transparent 60%),
    url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='2'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.07'/%3E%3C/svg%3E"),
    #142131;
  box-shadow: inset 0 0 50px rgba(0, 0, 0, 0.6);
}

/* Sceaux de cire */
.seal {
  border-radius: 46% 54% 50% 50% / 52% 48% 52% 48%;
  box-shadow: inset 0 -3px 0 rgba(0, 0, 0, 0.25), inset 0 2px 0 rgba(255, 255, 255, 0.25), 0 2px 4px rgba(0, 0, 0, 0.35);
}
.seal-green { background: radial-gradient(circle at 35% 30%, #4caf50, #2e7d32 70%); }
.seal-red  { background: radial-gradient(circle at 35% 30%, #c4483c, #7d1f1a 70%); }

/* Bulle du titre : pointe vers le libellé, s'ouvre en glissant */
.title-bubble::before {
  content: ''; position: absolute; left: 50%; top: -8px; width: 14px; height: 14px;
  transform: translateX(-50%) rotate(45deg);
  background: #1a2433; border-left: 2px solid #b5823f; border-top: 2px solid #b5823f;
}
.bubble-enter-active, .bubble-leave-active { transition: opacity 0.18s ease, transform 0.18s ease; }
.bubble-enter-from, .bubble-leave-to { opacity: 0; transform: translate(-50%, -6px); }

/* Fenêtre « Voir tout » : monte du bas sur mobile, apparaît au centre sinon */
.coll-enter-active, .coll-leave-active { transition: opacity 0.25s ease; }
.coll-enter-active .coll-panel, .coll-leave-active .coll-panel { transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.3, 1); }
.coll-enter-from, .coll-leave-to { opacity: 0; }
.coll-enter-from .coll-panel, .coll-leave-to .coll-panel { transform: translateY(40px); }
@media (prefers-reduced-motion: reduce) {
  .coll-enter-active .coll-panel, .coll-leave-active .coll-panel { transition: none; }
}
</style>
