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

// information du tarot afriacain
const getGameDetails = async () => {
  try {
    const response = await apiMethods.getGameDetails(1)
    game.value = response.data
  } catch (error) {
    console.error('Erreur lors de la récupération des jeux :', error)
  }
}

// liste les rooms
const getAvailableRooms = async () => {
  try {
    const response = await apiMethods.getAvailableRooms(1)
    rooms.value = response.data
  } catch (error) {
    console.error('Erreur lors de la récupération des salles disponibles :', error)
  }
}

// creer room (verrou : un clic répété créerait plusieurs rooms)
let creatingRoom = false
async function handleCreateRoom() {
  if (creatingRoom) return
  creatingRoom = true
  try {
    if (!(await ensureIdentity())) { creatingRoom = false; return }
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
  creatingRoom = false
}

// join room
async function handleJoinRoomWithCode(joinCode: string) {
  if (!joinCode) return
  if (!(await ensureIdentity())) return
  const code = joinCode.trim().toUpperCase()

  const response = await apiMethods.joinTarotRoom(code)
  if (response.success) {
    lobbyStore.roomId = response.data.id
    lobbyStore.roomCode = response.data.code
    router.push(`/tarot_africain/lobby/${code}`)
  } else {
    toast.error(`La partie « ${code} » n'existe pas ou n'est plus disponible.`)
    console.error("Erreur join :", response.message)
  }
}

// join public room
async function handleJoinPublicRoom(id: string) {
  if (!(await ensureIdentity())) return
  router.push(`/tarot_africain/lobby/${id}`)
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

        </section>
      </div>

      <RoomsAvailable
        class="mt-16"
        :rooms="rooms"
        @create="handleCreateRoom"
        @joinCode="handleJoinRoomWithCode"
        @joinRoom="handleJoinPublicRoom"
        @refresh="getAvailableRooms"
      />
    </div>
  </DungeonSection>

  <!-- <AppFooter /> -->

</template>
