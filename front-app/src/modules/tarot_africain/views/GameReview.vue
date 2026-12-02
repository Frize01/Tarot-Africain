<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'

import AppNavbar from '@/components/AppNavbar.vue'
import AppFooter from '@/components/AppFooter.vue'
import VButton from '@/components/VButton.vue'
// import GameLeaderboard from '@/modules/components/Leaderboard.vue'
import RoomsAvailable from '@/modules/components/RoomsAvailable.vue'

import DungeonSection from '@/components/DungeonSection.vue'
import ReturnBtn from '@/components/ReturnBtn.vue'
import VSkeleton from '@/components/VSkeleton.vue'

import { useLobbyStore } from '../stores/useLobbyStore'
import { useGuestIdentity } from '@/composables/useGuestIdentity'
import { useToast } from 'vue-toastification'

const router = useRouter()
const lobbyStore = useLobbyStore()
const { ensureIdentity } = useGuestIdentity()
const toast = useToast()
import apiMethods from '@/api'

const game = ref([])
const rooms = ref([])
const gameLoading = ref(true)
const roomsLoading = ref(true)

// information du tarot afriacain
const getGameDetails = async () => {
  try {
    const response = await apiMethods.getGameDetails(1)
    game.value = response.data
  } catch (error) {
    console.error('Erreur lors de la récupération des jeux :', error)
  } finally {
    gameLoading.value = false
  }
}

// liste les rooms
const getAvailableRooms = async () => {
  roomsLoading.value = true
  try {
    const response = await apiMethods.getAvailableRooms(1)
    rooms.value = response.data
  } catch (error) {
    console.error('Erreur lors de la récupération des salles disponibles :', error)
  } finally {
    roomsLoading.value = false
  }
}

// creer room (verrou : un clic répété créerait plusieurs rooms)
// (ref : le bouton « Créer » affiche aussi un spinner tant que c'est en cours)
const creatingRoom = ref(false)
async function handleCreateRoom() {
  if (creatingRoom.value) return
  creatingRoom.value = true
  try {
    if (!(await ensureIdentity())) { creatingRoom.value = false; return }
    const response = await apiMethods.createTarotRoom(1)

    if (response.success) {
      console.log('infos reçues du back :', response.data)

      lobbyStore.roomId = response.data.id
      lobbyStore.roomCode = response.data.code

      router.push(`/tarot_africain/lobby/${response.data.code}`)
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

    const response = await apiMethods.joinTarotRoom(code)
    if (response.success) {
      lobbyStore.roomId = response.data.id
      lobbyStore.roomCode = response.data.code
      router.push(`/tarot_africain/lobby/${code}`)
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
  await router.push(`/tarot_africain/lobby/${code}`)
  joiningRoom.value = null // (navigation refusée : on libère)
}

onMounted(() => {
  getGameDetails()
  getAvailableRooms()
})

</script>

<template>
  <AppNavbar />

  <DungeonSection top-fade vignette>
    <div class="relative z-20 container mx-auto px-6 md:px-12 lg:px-20 xl:px-32 py-32">
      <div class="grid lg:grid-cols-[1fr_320px] gap-12">
        <section>
          <ReturnBtn routeName="home" class="mb-5"/>
          <p class="font-serif text-orange-700/60 tracking-[0.4em] text-xs mb-3 uppercase">ᚠ ᚨ ᚱ ᛏ ᛟ</p>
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
          <h1 class="font-luckiest text-6xl md:text-8xl leading-none drop-shadow-2xl">{{ game.name }}</h1>

          <div class="flex items-center gap-4 mt-6">
            <span v-for="tag in game?.tags" :key="tag.id"
              class="px-3 py-1 rounded-full text-[10px] font-bold border border-white/20"
              :style="{ color: tag.color,
                backgroundColor: `color-mix(in srgb, ${tag.color}, #000000 80%)`, }">
              {{ tag.name }}
            </span>
          </div>

          <p class="mt-8 text-white leading-relaxed italic max-w-xl">{{ game.description }}</p>
          </template>

        </section>
      </div>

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
        @refresh="getAvailableRooms"
      />
    </div>
  </DungeonSection>

  <!-- <AppFooter /> -->

</template>
