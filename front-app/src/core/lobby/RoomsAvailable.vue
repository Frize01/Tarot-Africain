<script setup lang="ts">
import { ref } from 'vue'
import VButton from '@/components/VButton.vue'
import VInput from '@/components/VInput.vue'
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'
import VIcon from '@/components/VIcon.vue'

interface Player {
  id: number
  firstname: string
  lastname: string | null
  email: string
  pivot: {
    room_id: string
    user_id: number
    position: number
    is_ready: boolean
    is_host: boolean
  }
}

interface Room {
  id: string
  code: string
  status: string
  game_id: number
  players: Player[]
  is_public: boolean
  /** réglages choisis par l'hôte (ex. { lives: 10 }) */
  settings?: Record<string, number>
  game: {
    id: number
    name: string
    slug: string
    min_players: number
    max_players: number
    url: string
    description: string
  }
}

const props = defineProps<{
  rooms: Room[] | null
  /** Requête en cours : squelettes au lieu de « Aucun salon disponible » */
  loading?: boolean
  /** Actions en cours (spinner sur le bouton concerné) */
  creating?: boolean
  joiningCode?: boolean
  joiningRoom?: string | null
}>()

const emit = defineEmits<{
  (e: 'create'): void
  (e: 'joinCode', code: string): void
  (e: 'joinRoom', id: string): void
  (e: 'refresh'): void
}>()

const roomCode = ref('')
const isRefreshing = ref(false)

// evite le spamclic
const handleRefreshClick = () => {
  if (isRefreshing.value) {
    return
  }
  isRefreshing.value = true
  emit('refresh')

  setTimeout(() => {
    isRefreshing.value = false
  }, 1500)
}

const handleJoinByCode = () => {
  if (roomCode.value.trim()) {
    emit('joinCode', roomCode.value)
    roomCode.value = ''
  }
}

const getHostName = (room: Room) => {
  if (!room.players) return 'Inconnu'
  const hostPlayer = room.players.find(player => player.pivot?.is_host)
  if (!hostPlayer) return 'Salon Public'
  // invité sans compte : pas de nom de famille (null), on n'affiche que ce qui existe
  const name = [hostPlayer.firstname, hostPlayer.lastname].filter(Boolean).join(' ')
  return name ? `Room de "${name}"` : 'Salon Public'
}
</script>

<template>
  <div class="cst-panel overflow-hidden backdrop-blur-md">
    <div class="px-5 py-3 border-b border-gold-300/15 flex flex-wrap justify-between items-center gap-4">
      <h3 class="font-luckiest text-gold-300 text-[16px] tracking-[0.3em] uppercase">Salons</h3>

      <div class="flex flex-col sm:flex-row items-end sm:items-center gap-3 w-full sm:w-auto">
        <div class="flex items-center gap-2 w-full sm:w-auto">

          <VButton
            @click="handleRefreshClick"
            :loading="props.loading"
            aria-label="Actualiser la liste des salons"
            class="whitespace-nowrap !py-1 !px-4 !text-[10px] uppercase tracking-wider bg-transparent hover:bg-gold-300/10 border border-gold-300/40 text-gold-200 transition-all !h-9"
          >
            <VIcon v-if="!props.loading" name="refresh" class="h-4 w-4" />
          </VButton>

          <VInput
            v-model="roomCode"
            placeholder="Code privé..."
            class="min-w-0 grow border border-gold-300/30 bg-ink-975/50 text-parchment-50 focus-within:border-gold-300 transition-colors !h-9"
          />

          <VButton
            @click="handleJoinByCode"
            :loading="props.joiningCode"
            class="whitespace-nowrap !py-1 !px-4 !text-[10px] uppercase tracking-wider bg-transparent hover:bg-gold-300/10 border border-gold-300/40 text-gold-200 transition-all !h-9"
          >
            Rejoindre
          </VButton>
        </div>

        <VButton
          @click="emit('create')"
          :loading="props.creating"
          class="w-full sm:w-auto !py-1 !px-6 !text-[10px] uppercase tracking-wider bg-gold-300 hover:bg-gold-200 border border-gold-300 text-ink-900 transition-all !h-9"
        >
          Créer
        </VButton>
      </div>
    </div>

    <div class="p-4 flex flex-col gap-2">
      <template v-for="room in props.rooms" :key="room.id">
        <button
          v-if="room && room.is_public"
          @click="emit('joinRoom', room.code)"
          :aria-busy="props.joiningRoom === room.code || undefined"
          class="relative flex items-center justify-between px-4 py-3 rounded-lg border border-gold-300/10 bg-gold-300/[0.03] text-left transition-all overflow-hidden group hover:border-gold-300/40 hover:bg-gold-300/[0.07]"
        >
          <div class="relative">
            <p class="text-sm font-bold text-parchment-50/90"><TypeText :text="getHostName(room)" /></p>

            <p class="reveal mt-1 flex items-center gap-2 text-[10px] font-mono">
              <span class="opacity-40">{{ room.players ? room.players.length : 0 }}/{{ room.game.max_players }} Joueurs</span>
              <!-- Vies au départ (réglage de l'hôte), comme dans l'onglet Réglages du lobby -->
              <span v-if="room.settings?.lives" class="inline-flex items-center gap-1 rounded-full border border-gold-300/30 bg-gold-300/10 px-2 py-px text-[11px] font-bold tabular-nums text-gold-200"
                    :title="`Vies au départ : ${room.settings.lives}`" :aria-label="`${room.settings.lives} vies au départ`">
                <VIcon name="heart" class="h-3 w-3" />{{ room.settings.lives }}
              </span>
            </p>
          </div>
          <!-- Salon en cours d'ouverture -->
          <span v-if="props.joiningRoom === room.code"
                class="h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-gold-300 border-r-transparent"
                aria-label="Connexion au salon…" />
        </button>
      </template>

      <template v-if="props.loading && (!props.rooms || props.rooms.length === 0)">
        <div v-for="i in 3" :key="'sk-' + i"
             class="flex flex-col gap-2 px-4 py-3 rounded-lg border border-gold-300/10 bg-gold-300/[0.03]">
          <VSkeleton class="h-4 w-48 max-w-full" />
          <VSkeleton class="h-2.5 w-16" />
        </div>
      </template>

      <div v-else-if="!props.rooms || props.rooms.length === 0" class="py-8 text-center text-parchment-50/35 text-xs italic">
        Aucun salon disponible...
      </div>
    </div>
  </div>
</template>
