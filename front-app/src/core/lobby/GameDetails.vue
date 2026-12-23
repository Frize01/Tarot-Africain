<script setup lang="ts">
/**
 * Fiche d'un jeu, commune à tous les jeux (/jeux/:slug) : présentation, salons publics,
 * création d'un salon et accès par code. Mène au lobby (/jeux/:slug/salon/:code).
 */
import { ref, onMounted } from 'vue'
import { onBeforeRouteLeave, useRouter } from 'vue-router'

import GameLeaderboard from './Leaderboard.vue'
import RoomsAvailable from './RoomsAvailable.vue'
import VIcon from '@/components/VIcon.vue'
import RunningGames from './RunningGames.vue'

import { liftCurtain } from '@/composables/pageCurtain'
import { endPassage, lockNavigation, playSmokeExit, reducedMotion, takePassage } from '@/composables/pagePassage'
import { openSmoke, resetSmoke, thickenSmoke } from '@/composables/smoke'
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'

import { useLobbyStore } from './useLobbyStore'
import { useAvailableRooms } from './useAvailableRooms'
import { useGuestIdentity } from '@/composables/useGuestIdentity'
import { useToast } from 'vue-toastification'

const props = defineProps<{ slug: string }>()

// arrivée par un tableau de la galerie : on sort du noir pendant que la fumée (App.vue) s'ouvre
if (takePassage() === 'painting') {
  openSmoke()
  onMounted(() => {
    liftCurtain(1100, 150)
    endPassage()
  })
} else resetSmoke()

// la page s'efface dans la fumée qui s'épaissit, puis :
//  - vers la galerie (Retour, navbar, retour du navigateur) : elle recule depuis le tableau de ce jeu ;
//  - vers l'accueil (navbar) : il recule depuis une fenêtre éclairée du château
const page = ref<HTMLElement | null>(null)
let leaving = false
onBeforeRouteLeave(async (to) => {
  const toGallery = to.name === 'games'
  if ((!toGallery && to.name !== 'home') || leaving || reducedMotion() || !page.value) return true
  leaving = true
  lockNavigation(to.fullPath)
  await playSmokeExit(page.value, toGallery ? 'painting' : 'window', toGallery ? props.slug : null, thickenSmoke)
  return true
})

const router = useRouter()
const lobbyStore = useLobbyStore()
const { ensureIdentity } = useGuestIdentity()
const toast = useToast()
import roomsApi from '@/core/api/rooms'
import { lobbyPath } from '@/core/games/registry'
import type { GameInfo, LeaderboardRow } from '@/types/game'

const game = ref<GameInfo | null>(null)
const gameLoading = ref(true)
// Salons publics : rafraîchis en continu (cf. useAvailableRooms) — un nouveau salon apparaît
// sans que le joueur ait à recharger. `refreshRooms` sert aussi au bouton « rafraîchir » manuel.
const { rooms, loading: roomsLoading, refetch: refreshRooms } = useAvailableRooms(props.slug)

// présentation du jeu
const getGameDetails = async () => {
  try {
    const response = await roomsApi.getGame(props.slug)
    game.value = response.data
  } catch (error) {
    console.error('Erreur lors de la récupération des jeux :', error)
  } finally {
    gameLoading.value = false
  }
}

// classement du jeu (masqué tant que personne n'a terminé de partie)
const leaderboard = ref<LeaderboardRow[]>([])
const getLeaderboard = async () => {
  const response = await roomsApi.getLeaderboard(props.slug)
  if (response.success) leaderboard.value = response.data
}

// creer room (verrou : un clic répété créerait plusieurs rooms)
// (ref : le bouton « Créer » affiche aussi un spinner tant que c'est en cours)
const creatingRoom = ref(false)
async function handleCreateRoom() {
  if (creatingRoom.value) return
  creatingRoom.value = true
  try {
    if (!(await ensureIdentity())) { creatingRoom.value = false; return }
    const response = await roomsApi.createRoom(props.slug)

    if (response.success) {
      console.log('infos reçues du back :', response.data)

      lobbyStore.roomId = response.data.id
      lobbyStore.roomCode = response.data.code

      router.push(lobbyPath(props.slug, response.data.code))
      return // verrou conservé : on quitte la page (transition en cours)
    } else {
      toast.error("Impossible de créer la partie. Réessaie.")
      console.error("Erreur renvoyée par le serveur :", response.message)
    }
  } catch (error) {
    toast.error("Impossible de créer la partie. Réessaie.")
    console.error("Erreur lors de la création du salon :", error)
  }
  creatingRoom.value = false
}

// join room (même principe : spinner + verrou contre les clics répétés)
const joiningByCode = ref(false)
async function handleJoinRoomWithCode(joinCode: string) {
  if (!joinCode || joiningByCode.value) return
  joiningByCode.value = true
  try {
    if (!(await ensureIdentity())) return
    const code = joinCode.trim().toUpperCase()

    const response = await roomsApi.joinRoom(code)
    if (response.success) {
      lobbyStore.roomId = response.data.id
      lobbyStore.roomCode = response.data.code
      // le code peut être celui d'une partie d'un autre jeu : on va au lobby de son jeu
      router.push(lobbyPath(response.data.game?.slug ?? props.slug, code))
      return // verrou conservé : on quitte la page
    }
    toast.error(`La partie « ${code} » n'existe pas ou n'est plus disponible.`)
    console.error("Erreur join :", response.message)
  } catch (error) {
    toast.error("Impossible de rejoindre la partie. Réessaie.")
    console.error("Erreur join :", error)
  }
  joiningByCode.value = false
}

// join public room
const joiningRoom = ref<string | null>(null)
async function handleJoinPublicRoom(code: string) {
  if (joiningRoom.value) return
  joiningRoom.value = code
  if (!(await ensureIdentity())) { joiningRoom.value = null; return }
  await router.push(lobbyPath(props.slug, code))
  joiningRoom.value = null // (navigation refusée : on libère)
}

onMounted(() => {
  getGameDetails()
  getLeaderboard()
})

</script>

<template>

  <!-- fond : une fumée noire épaisse (App.vue, commune avec le lobby) -->
  <div class="relative min-h-screen">
    <div ref="page" class="relative z-20 container mx-auto px-6 md:px-12 lg:px-20 xl:px-32 pt-8 pb-16 sm:py-32">
      <div class="grid lg:grid-cols-[1fr_320px] gap-12">
        <section>
          <RouterLink :to="{ name: 'games' }" class="v-btn mb-5 border border-gold-300/40 bg-ink-975/60 text-gold-200 backdrop-blur-sm hover:bg-gold-300/10"><VIcon name="chevron-left" /> Retour</RouterLink>
          <p class="font-serif text-gold-300/70 tracking-[0.4em] text-xs mb-3 uppercase">ᚠ ᚨ ᚱ ᛏ ᛟ</p>
          <!-- Squelette pendant le chargement du jeu -->
          <template v-if="gameLoading">
            <VSkeleton class="h-14 md:h-20 w-3/4 max-w-lg" />
            <div class="flex items-center gap-4 mt-6">
              <VSkeleton class="h-5 w-16 rounded-full" />
              <VSkeleton class="h-5 w-20 rounded-full" />
              <VSkeleton class="h-5 w-14 rounded-full" />
            </div>
            <div class="mt-8 flex max-w-xl flex-col gap-2">
              <VSkeleton class="h-4 w-full" />
              <VSkeleton class="h-4 w-11/12" />
              <VSkeleton class="h-4 w-2/3" />
            </div>
          </template>

          <template v-else>
          <h1 class="font-luckiest text-6xl md:text-8xl leading-none text-parchment-50 [text-shadow:0_5px_0_var(--color-ink-975),0_10px_30px_var(--color-black)]"><TypeText :text="game?.name" /></h1>

          <div class="flex items-center gap-4 mt-6">
            <!-- Étiquettes au style des panneaux ; la couleur propre à chaque tag reste en pastille -->
            <span v-for="(tag, i) in game?.tags" :key="tag.id"
              :style="{ animationDelay: `${300 + i * 90}ms` }"
              class="reveal inline-flex items-center gap-1.5 rounded-full border border-gold-300/30 bg-ink-975/70 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-parchment-50/85 backdrop-blur-sm">
              <span class="h-1.5 w-1.5 rounded-full" :style="{ background: tag.color }" aria-hidden="true" />
              {{ tag.name }}
            </span>
          </div>

          <p class="mt-8 text-parchment-50/90 leading-relaxed italic max-w-xl [text-shadow:0_1px_3px_var(--color-black)]"><TypeText :text="game?.description" :delay="350" :max="900" /></p>
          </template>

        </section>

        <aside v-if="leaderboard.length" class="self-start lg:mt-14">
          <GameLeaderboard :data="leaderboard" />
        </aside>
      </div>

      <RunningGames :slug="slug" class="mt-16" />

      <RoomsAvailable
        class="mt-16"
        :rooms="rooms"
        :loading="roomsLoading"
        :creating="creatingRoom"
        :joining-code="joiningByCode"
        :joining-room="joiningRoom"
        @create="handleCreateRoom"
        @joinCode="handleJoinRoomWithCode"
        @joinRoom="handleJoinPublicRoom"
        @refresh="refreshRooms"
      />
    </div>
  </div>

  <!-- <AppFooter /> -->

</template>
