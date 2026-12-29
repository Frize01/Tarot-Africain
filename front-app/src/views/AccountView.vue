<script lang="ts">
import { ref as moduleRef } from 'vue'
import type { MyStats as Stats } from '@/types/game'
/** Stats de la page « Joueur », gardées au niveau du module : revenir sur la page ne refait pas le chargement. */
const statsCache = moduleRef<{ userId: unknown; data: Stats } | null>(null)
</script>

<script setup lang="ts">
/**
 * « Joueur » (/account) : la vitrine du joueur, ce qui le représente aux yeux des autres.
 * Carte du joueur (nom, titre, pièces d'or, stats) et quatre onglets : Aperçu, Parties, Succès, Titres.
 * Les réglages du compte (identité, mot de passe) sont dans Paramètres › Compte ; l'apparence et
 * les cosmétiques dans la page « Personnage ».
 */
import { computed, ref, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import apiMethods from '@/api/appApi'
import { useSidePanel } from '@/composables/useSidePanel'
import type { MyStats } from '@/types/game'

import { AchievementDetail, AchievementGrid, AchievementShowcase, TitleList, TitlePicker, useMyRewards, type Achievement } from '@/rewards'
import GamesTab from '@/components/account/GamesTab.vue'
import GameSummaryDialog, { type SummaryTarget } from '@/components/account/GameSummaryDialog.vue'
import '@/components/account/theme.css'
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'
import logoEmblem from '@/assets/images/brand/logo-emblem.webp'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { formatGold } from '@/core/gold'
import VIcon from '@/components/VIcon.vue'

const { user, isLoggedIn, isGuest } = useAuth()

const router = useRouter()
const route = useRoute()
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
const SLUGS: Record<string, string> = { dashboard: '', games: 'parties', achievements: 'succes', titles: 'titres' }
const keyFromQuery = () => Object.keys(SLUGS).find((k) => SLUGS[k] && SLUGS[k] === route.query.onglet) ?? 'dashboard'
const activeNav = ref(keyFromQuery())
watch(() => route.query.onglet, () => { activeNav.value = keyFromQuery() })

// anciens liens (?onglet=profil / securite) : ces réglages sont désormais dans Paramètres › Compte
const panel = useSidePanel()
if (route.query.onglet === 'profil' || route.query.onglet === 'securite') {
  panel.open('settings', 'account')
  router.replace({ query: {} })
}

/* succès : tous les blasons, le détail de celui touché en dessous */
const selectedAchievement = ref<Achievement | null>(null)

const nav = [
  { key: 'dashboard', label: 'Aperçu', icon: 'home' },
  { key: 'games', label: 'Parties', icon: 'list' },
  { key: 'achievements', label: 'Succès', icon: 'badges' },
  { key: 'titles', label: 'Titres', icon: 'crown' },
]
const sections: Record<string, { title: string; desc: string }> = {
  dashboard: { title: 'Tableau de bord', desc: 'Ton activité et ta progression en un coup d’œil.' },
  games: { title: 'Mes parties', desc: 'Tout ton historique : retrouve et revois chacune de tes parties.' },
  achievements: { title: 'Mes succès', desc: 'Tous les blasons, obtenus ou à décrocher : touche-en un pour voir comment.' },
  titles: { title: 'Mes titres', desc: 'Choisis celui qui s’affiche sous ton nom.' },
}
const section = computed(() => sections[activeNav.value] ?? sections.dashboard!)

function selectNav(key: string) {
  activeNav.value = key
  router.replace({ query: SLUGS[key] ? { onglet: SLUGS[key] } : {} })
}

/* ───────── Styles partagés (panneaux du donjon : brun sombre + liseré doré, cf. .cst-panel) ───────── */
const card = 'rounded-lg border border-gold-300/10 bg-gold-300/[0.03] p-5 sm:p-6'
const btnGold = 'inline-flex h-11 items-center justify-center gap-2 rounded-md border border-gold-300 bg-gold-300 px-6 text-sm font-bold uppercase tracking-wider text-ink-900 transition hover:bg-gold-200 disabled:pointer-events-none disabled:opacity-40'
const cardTitle = 'font-luckiest text-[15px] uppercase tracking-[0.25em] text-gold-300'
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
        </div>
      </aside>

      <!-- ═════════ Le panneau ═════════ -->
      <div class="cst-panel min-w-0 overflow-hidden backdrop-blur-md lg:mt-[62px]">
        <!-- Onglets -->
        <nav class="flex border-b border-gold-300/15" aria-label="Sections de la page Joueur">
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

          <!-- ───── Succès ───── -->
          <section v-else-if="activeNav === 'achievements'" :class="card">
            <AchievementGrid v-if="rewards.loaded" v-model:selected="selectedAchievement" :achievements="rewards.achievements" class="reveal !grid-cols-4 !gap-x-4 !gap-y-3 sm:!grid-cols-6" />
            <div v-else class="grid grid-cols-4 gap-x-4 gap-y-3 sm:grid-cols-6" aria-busy="true" aria-label="Chargement des succès">
              <VSkeleton v-for="i in 12" :key="i" class="shield-sk mx-auto aspect-[54/67] w-full max-w-[62px]" />
            </div>
            <AchievementDetail class="mt-5" :achievement="selectedAchievement" />
          </section>

          <!-- ───── Titres ───── -->
          <TitleList v-else-if="activeNav === 'titles'" :class="card" />
        </div>
      </div>
    </div>
  </main>

  <!-- ═════════ Bilan d'une partie du registre ═════════ -->
  <GameSummaryDialog :target="summaryTarget" :my-id="myId" @close="summaryTarget = null" />
</template>

<style scoped>
/* même silhouette que les blasons (AchievementShield) */
.shield-sk { clip-path: polygon(0 0, 100% 0, 100% 64.5%, 50% 100%, 0 64.5%); }
/* Titre sous le pseudo, en clair sur la carte sombre */
.player-title :deep(> button) {
  color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent);
}
.player-title :deep(> button:hover) {
  color: var(--color-gold-200);
}
</style>
