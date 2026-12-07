<script setup lang="ts">
/**
 * « Tes parties en cours » sur la fiche d'un jeu : les parties du joueur (en pause ou non)
 * qu'il n'a pas abandonnées, depuis n'importe quel appareil. Masqué s'il n'y en a aucune.
 */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import roomsApi from '@/core/api/rooms'
import { getGameModule } from '@/core/games/registry'
import { useAuth } from '@/composables/useAuth'
import VIcon from '@/components/VIcon.vue'

interface RunningGame {
  id: string
  code: string
  pausedAt: string | null
  isHost: boolean
  players: string[]
  settings?: Record<string, number>
}

const props = defineProps<{ slug: string }>()
const router = useRouter()
const { isLoggedIn } = useAuth()

const games = ref<RunningGame[]>([])

onMounted(async () => {
  if (!isLoggedIn.value) return
  const res = await roomsApi.getRunningGames(props.slug)
  if (res.success) games.value = res.data ?? []
})

function resume(code: string) {
  const mod = getGameModule(props.slug)
  if (mod) router.push(mod.playPath(code))
}

const pausedSince = (iso: string) =>
  new Date(iso).toLocaleString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
</script>

<template>
  <div v-if="games.length" class="rounded-xl overflow-hidden bg-black/90 border border-ember-700/12 backdrop-blur-md">
    <div class="px-5 py-3 border-b border-white/5 bg-white/[0.02]">
      <h3 class="font-luckiest text-ember-700/60 text-[16px] tracking-[0.3em] uppercase">Tes parties en cours</h3>
    </div>

    <div class="p-4 flex flex-col gap-2">
      <button
        v-for="g in games" :key="g.id"
        class="flex items-center justify-between gap-4 px-4 py-3 rounded-lg border border-white/5 bg-white/[0.03] text-left transition-colors hover:border-ember-500/30 hover:bg-white/[0.06]"
        @click="resume(g.code)"
      >
        <div class="min-w-0">
          <p class="text-sm font-bold text-white/90 truncate">{{ g.players.join(', ') }}</p>
          <p class="mt-1 flex flex-wrap items-center gap-2 text-[10px] font-mono">
            <span class="opacity-50">
              {{ g.code }}<span v-if="g.isHost"> · tu es l'hôte</span>
              <template v-if="g.pausedAt"> · en pause depuis {{ pausedSince(g.pausedAt) }}</template>
            </span>
            <!-- Vies au départ (réglage de l'hôte), comme dans l'onglet Réglages du lobby -->
            <span v-if="g.settings?.lives" class="inline-flex items-center gap-1 rounded-full border border-ember-400/30 bg-ember-400/15 px-2 py-px text-[11px] font-bold tabular-nums text-gold-300"
                  :title="`Vies au départ : ${g.settings.lives}`" :aria-label="`${g.settings.lives} vies au départ`">
              <VIcon name="heart" class="h-3 w-3" color="var(--color-ruby-500)" />{{ g.settings.lives }}
            </span>
          </p>
        </div>
        <span class="flex shrink-0 items-center gap-3">
          <span
            class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider"
            :class="g.pausedAt ? 'bg-ember-400/15 text-gold-200' : 'bg-emerald-500/15 text-emerald-300'"
          >{{ g.pausedAt ? 'En pause' : 'En cours' }}</span>
          <span class="text-[10px] font-bold uppercase tracking-wider text-ember-400">Reprendre <VIcon name="arrow-right" /></span>
        </span>
      </button>
    </div>
  </div>
</template>
