/**
 * Revanche (« Rejouer ») à la fin d'une partie, commune à tous les jeux (cf. back-app
 * RoomController::rematch) : le premier qui clique crée le salon de la revanche (même jeu, mêmes
 * réglages, mêmes IA) et en est l'hôte ; les suivants le rejoignent. Les autres voient en direct
 * combien de joueurs de la partie y sont déjà (event RematchUpdated sur le canal game.{roomId}).
 */
import { onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { echo } from '@/api/echo'
import roomsApi from '@/core/api/rooms'
import { lobbyPath } from '@/core/games/registry'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'

export interface RematchInfo {
  code: string
  /** joueurs (humains) de la partie déjà dans la revanche */
  joined: number
  /** joueurs (humains) de la partie */
  total: number
}

export function useRematch(opts: {
  roomId: () => string
  slug: () => string
  /** partie terminée : on regarde où en est la revanche (reprise après un rechargement) */
  over: () => boolean
}) {
  const router = useRouter()
  const toast = useToast()
  const lobby = useLobbyStore()
  const rematch = ref<RematchInfo | null>(null)
  const busy = ref(false)

  const onUpdated = (data: { rematch: RematchInfo | null }) => { rematch.value = data.rematch }
  let roomId = ''
  watch(opts.roomId, (id) => {
    if (roomId) echo.channel(`game.${roomId}`).stopListening('RematchUpdated', onUpdated)
    roomId = id
    rematch.value = null
    if (id) echo.channel(`game.${id}`).listen('RematchUpdated', onUpdated)
  }, { immediate: true })
  onBeforeUnmount(() => {
    if (roomId) echo.channel(`game.${roomId}`).stopListening('RematchUpdated', onUpdated)
  })

  watch(() => opts.over() && opts.roomId(), async (id) => {
    if (!id) return
    const res = await roomsApi.getRematch(id)
    if (res.success && id === opts.roomId()) rematch.value = res.data.rematch
  }, { immediate: true })

  /** « Rejouer » : crée ou rejoint la revanche, puis part dans son lobby. */
  async function join() {
    const id = opts.roomId()
    if (!id || busy.value) return
    busy.value = true
    try {
      const res = await roomsApi.rematch(id)
      if (!res.success) {
        toast.error(res.message || "Impossible de lancer la revanche.")
        busy.value = false
        return
      }
      // nouveau salon : le lobby le rejoint et en charge l'état
      lobby.$reset()
      await router.push(lobbyPath(opts.slug(), res.data.code))
    } catch {
      toast.error("Impossible de lancer la revanche.")
    }
    busy.value = false
  }

  return { rematch, busy, join }
}
