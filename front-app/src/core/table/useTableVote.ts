/**
 * Votes en cours de partie, communs à tous les jeux (cf. back-app App\Game\Support\Votes) :
 * suit le vote en cours (event VoteUpdated sur le canal game.{roomId}), propose et vote.
 * Un vote terminé reste affiché quelques secondes (résultat), puis disparaît.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { echo } from '@/api/echo'
import roomsApi from '@/core/api/rooms'
import type { TableVote } from './types'

const RESULT_MS = 3500

export function useTableVote(opts: {
  roomId: () => string
  /** vote lu dans /state (reprise après refresh) */
  initial: () => TableVote | null | undefined
}) {
  const toast = useToast()
  const vote = ref<TableVote | null>(null)
  // échéance en horloge CLIENT (réancrée sur la durée restante côté serveur)
  const endsAt = ref(0)
  const busy = ref(false)
  let clearTimer: ReturnType<typeof setTimeout> | undefined

  function apply(v: TableVote | null | undefined) {
    clearTimeout(clearTimer)
    if (!v) { vote.value = null; return }
    vote.value = v
    endsAt.value = Date.now() + Math.max(0, v.endsAt - v.serverNow)
    if (v.status !== 'pending') {
      clearTimer = setTimeout(() => { if (vote.value?.id === v.id) vote.value = null }, RESULT_MS)
    }
  }

  // reprise : vote déjà en cours à l'arrivée sur la table
  watch(opts.initial, (v) => { if (v && v.id !== vote.value?.id) apply(v) }, { immediate: true })

  // temps réel
  let roomId = ''
  const onUpdated = (data: { vote: TableVote }) => apply(data.vote)
  watch(opts.roomId, (id) => {
    if (roomId) echo.channel(`game.${roomId}`).stopListening('VoteUpdated', onUpdated)
    roomId = id
    if (id) echo.channel(`game.${id}`).listen('VoteUpdated', onUpdated)
  }, { immediate: true })
  onBeforeUnmount(() => {
    clearTimeout(clearTimer)
    if (roomId) echo.channel(`game.${roomId}`).stopListening('VoteUpdated', onUpdated)
  })

  async function call(fn: () => Promise<{ success: boolean; data?: { vote: TableVote }; message?: string }>) {
    if (busy.value) return
    busy.value = true
    try {
      const res = await fn()
      if (res.success && res.data) apply(res.data.vote)
      else toast.error(res.message || "Le vote n'a pas pu être pris en compte.")
    } catch {
      toast.error("Le vote n'a pas pu être pris en compte.")
    } finally {
      busy.value = false
    }
  }

  return {
    vote,
    endsAt,
    busy,
    pending: computed(() => vote.value?.status === 'pending'),
    /** proposer : arrêter la partie, ou passer l'absent `target` en IA */
    propose: (type: 'stop' | 'ai', target?: string) => call(() => roomsApi.startVote(opts.roomId(), type, target)),
    cast: (yes: boolean) => call(() => roomsApi.castVote(opts.roomId(), yes)),
  }
}
