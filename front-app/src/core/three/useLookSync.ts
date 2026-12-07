/**
 * Regard synchronisé : chaque joueur partage l'orientation de son regard (souris / doigt / flèches)
 * pour que son avatar tourne la tête chez les autres.
 *
 * Transport : « client events » Reverb (`whisper`) sur le canal de présence `table.{roomId}`
 * (autorisé dans routes/channels.php). Les messages vont de client à client via Reverb,
 * sans passer par Laravel ni la base.
 *
 * Débit : au plus 15 envois/s (un hochement de tête rapide doit passer), et rien tant que le regard bouge de moins d'environ 1°.
 */
import { echo } from '@/api/echo'

/** Regard relatif au regard neutre (radians). yaw > 0 = vers la gauche, pitch < 0 = vers le bas. */
export type LookPose = { yaw: number; pitch: number }

/** Ce dont la scène 3D a besoin : publier son regard, lire celui des autres (par siège). */
export interface LookSync {
  publish(yaw: number, pitch: number): void
  get(seat: number): LookPose | undefined
}

/** `off` : le joueur ne pilote plus son regard (vue 2D) → retour au comportement automatique chez les autres */
type LookMessage = { id: string; y?: number; p?: number; off?: boolean }

const SEND_INTERVAL_MS = 66
/** Zone morte ≈ 1° : en dessous, on n'envoie que pour « poser » la position finale. */
const DEAD_ZONE = 0.017
/** Précision transmise : 0,01 rad ≈ 0,6° */
const round = (v: number) => Math.round(v * 100) / 100

export function useLookSync(opts: {
  /** id de la room (pas son code) */
  roomId: () => string | number | null | undefined
  /** id utilisateur du joueur local */
  myId: () => string | number | null | undefined
  /** id utilisateur assis au siège donné (même ordre que GameState.players) */
  playerIdAt: (seat: number) => string | number | null | undefined
}): LookSync & { start(): void; stop(): void; setActive(active: boolean): void } {
  // Volontairement NON réactif : lu à chaque image par la boucle de rendu.
  const poses = new Map<string, LookPose>()
  const current = { y: 0, p: 0 }
  let lastSent: { y: number; p: number } | null = null
  let previousTick = { y: NaN, p: NaN }
  let channelName: string | null = null
  let channel: ReturnType<typeof echo.join> | null = null
  /** Abonnement confirmé (here) : Pusher refuse les client events avant. */
  let subscribed = false
  let timer: ReturnType<typeof setInterval> | undefined
  /** Faux en vue 2D : on ne publie plus de regard (on signale seulement « off » aux autres). */
  let active = true

  function send() {
    const me = opts.myId()
    if (!channel || !subscribed || me == null) return
    if (!active) { channel.whisper('look', { id: String(me), off: true } satisfies LookMessage); return }
    const msg: LookMessage = { id: String(me), y: current.y, p: current.p }
    channel.whisper('look', msg)
    lastSent = { y: current.y, p: current.p }
  }

  function tick() {
    if (!subscribed || !active) return
    const { y, p } = current
    const stable = y === previousTick.y && p === previousTick.p
    previousTick = { y, p }
    if (!lastSent) { send(); return }
    const moved = Math.max(Math.abs(y - lastSent.y), Math.abs(p - lastSent.p))
    if (moved >= DEAD_ZONE) send()
    // Le joueur s'est arrêté avec un petit écart non encore transmis → on pose la valeur exacte
    else if (moved > 0 && stable) send()
  }

  function start() {
    const roomId = opts.roomId()
    if (roomId == null || roomId === '' || channel) return
    channelName = `table.${roomId}`
    channel = echo.join(channelName)
      // À notre arrivée, et à chaque arrivée d'un autre joueur, on renvoie notre regard actuel :
      // sinon un nouveau venu ne le verrait qu'au prochain mouvement.
      .here(() => { subscribed = true; send() })
      .joining(() => send())
      .leaving((member: { id: string | number }) => poses.delete(String(member.id)))
      .listenForWhisper('look', (msg: LookMessage) => {
        if (!msg || msg.id == null || String(msg.id) === String(opts.myId())) return
        if (msg.off || msg.y == null || msg.p == null) poses.delete(String(msg.id))
        else poses.set(String(msg.id), { yaw: msg.y, pitch: msg.p })
      })
    timer = setInterval(tick, SEND_INTERVAL_MS)
  }

  function stop() {
    if (timer) clearInterval(timer)
    timer = undefined
    if (channelName) {
      try { echo.leave(channelName) } catch { /* ignore */ }
    }
    channel = null
    channelName = null
    subscribed = false
    lastSent = null
    poses.clear()
  }

  /** Vue 3D (actif) ou 2D (inactif). En passant en 2D, on prévient les autres une fois. */
  function setActive(next: boolean) {
    if (next === active) return
    active = next
    lastSent = null // en revenant en 3D, le prochain tick renvoie le regard courant
    if (!active) send()
  }

  return {
    start,
    stop,
    setActive,
    publish(yaw, pitch) {
      current.y = round(yaw)
      current.p = round(pitch)
    },
    get(seat) {
      const id = opts.playerIdAt(seat)
      return id == null ? undefined : poses.get(String(id))
    },
  }
}
