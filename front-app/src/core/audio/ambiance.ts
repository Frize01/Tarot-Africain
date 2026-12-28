/**
 * Ambiance sonore de la pièce où l'on joue (même pièce en 2D et en 3D) :
 *  - des boucles de fond continues (vent, grillons), sans coupure à la reprise ;
 *  - des ponctuations rares, à intervalle aléatoire, venant d'un côté au hasard (chouette, rafale,
 *    craquement de parquet, 10 s d'horloge).
 * Volume : réglage « Ambiance » × réglage « Volume » (0 = muet). Fondu à l'arrivée et au départ ;
 * l'app passe en arrière-plan → l'ambiance s'efface, et revient au retour. Seuls les sons de la
 * pièce choisie sont chargés. Sons CC0 (Freesound), cf. assets/sounds/LICENCE.md.
 */
import { watch } from 'vue'
import { usePlayerSettings } from '@/core/settings/usePlayerSettings'
import { sharedAudio } from './sfx'

const files = import.meta.glob('@/assets/sounds/ambiance/*.mp3', { eager: true, import: 'default', query: '?url' }) as Record<string, string>
const url = (name: string) => Object.entries(files).find(([path]) => path.endsWith(`/${name}.mp3`))?.[1]

interface Loop { file: string, gain: number }
interface Spot { files: string[], gain: number, /** intervalle entre deux, en secondes */ every: [number, number] }
interface RoomSound { loops: Loop[], spots: Spot[] }

const ROOMS: Record<string, RoomSound> = {
  salon: {
    loops: [],
    spots: [
      // l'horloge : 10 s de tic-tac de temps en temps (en continu, elle finissait par agacer)
      { files: ['salon-horloge'], gain: 0.3, every: [60, 120] },
      { files: ['salon-parquet-1', 'salon-parquet-2'], gain: 0.35, every: [35, 80] },
    ],
  },
  belvedere: {
    loops: [{ file: 'belvedere-vent', gain: 0.5 }, { file: 'belvedere-grillons', gain: 0.2 }],
    spots: [
      { files: ['belvedere-chouette'], gain: 0.3, every: [45, 100] },
      { files: ['belvedere-rafale'], gain: 0.4, every: [25, 60] },
    ],
  },
}
const FADE_IN = 2.5
const FADE_OUT = 1

const buffers = new Map<string, Promise<AudioBuffer | null>>()
function load(ctx: AudioContext, name: string) {
  let p = buffers.get(name)
  if (!p) {
    const src = url(name)
    p = src
      ? fetch(src).then((r) => r.arrayBuffer()).then((d) => ctx.decodeAudioData(d)).catch(() => null)
      : Promise.resolve(null)
    buffers.set(name, p)
  }
  return p
}

interface Running { bus: GainNode, sources: AudioBufferSourceNode[], timers: number[], stopped: boolean }
let current: Running | null = null
let stopVolumeWatch: (() => void) | null = null

/** niveau visé du bus d'ambiance (réglages × app visible) */
function level(): number {
  const s = usePlayerSettings()
  if (document.visibilityState === 'hidden') return 0
  return (s.volume / 100) ** 2 * (s.ambiance / 100) ** 2
}
function rampTo(bus: GainNode, value: number, seconds: number) {
  const t = bus.context.currentTime
  bus.gain.cancelScheduledValues(t)
  bus.gain.setValueAtTime(bus.gain.value, t)
  bus.gain.linearRampToValueAtTime(value, t + seconds)
}
const onVisibility = () => { if (current) rampTo(current.bus, level(), document.visibilityState === 'hidden' ? 0.4 : FADE_IN) }

/** Lance l'ambiance de la pièce `room` (remplace la précédente). Pièce inconnue ou vide : le salon. */
export async function startAmbiance(room: string | null | undefined) {
  stopAmbiance()
  const ctx = sharedAudio()
  if (!ctx) return
  const def = ROOMS[room || 'salon'] ?? ROOMS.salon!
  const bus = ctx.createGain()
  bus.gain.value = 0
  bus.connect(ctx.destination)
  const run: Running = { bus, sources: [], timers: [], stopped: false }
  current = run

  const s = usePlayerSettings()
  stopVolumeWatch = watch(() => [s.volume, s.ambiance], () => rampTo(bus, level(), 0.2))
  document.addEventListener('visibilitychange', onVisibility)

  // l'audio n'est peut-être pas encore débloqué (aucun geste) : on attend qu'il le soit
  if (ctx.state !== 'running') {
    await new Promise<void>((resolve) => {
      const check = () => { if (ctx.state === 'running' || run.stopped) { ctx.removeEventListener('statechange', check); resolve() } }
      ctx.addEventListener('statechange', check)
    })
  }
  const loops = await Promise.all(def.loops.map((l) => load(ctx, l.file)))
  if (run.stopped) return
  def.loops.forEach((l, i) => {
    const buffer = loops[i]
    if (!buffer) return
    const src = ctx.createBufferSource()
    src.buffer = buffer
    src.loop = true
    const g = ctx.createGain()
    g.gain.value = l.gain
    src.connect(g).connect(bus)
    src.start(0, Math.random() * buffer.duration) // chaque partie démarre ailleurs dans la boucle
    run.sources.push(src)
  })
  rampTo(bus, level(), FADE_IN)

  for (const spot of def.spots) {
    const schedule = () => {
      const [min, max] = spot.every
      run.timers.push(window.setTimeout(async () => {
        if (run.stopped) return
        const name = spot.files[Math.floor(Math.random() * spot.files.length)] ?? spot.files[0]!
        const buffer = await load(ctx, name)
        if (buffer && !run.stopped && ctx.state === 'running') {
          const src = ctx.createBufferSource()
          src.buffer = buffer
          src.playbackRate.value = 0.93 + Math.random() * 0.14
          const g = ctx.createGain()
          g.gain.value = spot.gain * (0.7 + Math.random() * 0.3)
          let out: AudioNode = g
          if (typeof ctx.createStereoPanner === 'function') {
            const p = ctx.createStereoPanner()
            p.pan.value = (Math.random() * 2 - 1) * 0.7
            g.connect(p)
            out = p
          }
          out.connect(bus)
          src.connect(g)
          src.start()
        }
        schedule()
      }, (min + Math.random() * (max - min)) * 1000))
    }
    schedule()
  }
}

/** Efface l'ambiance en cours (fondu court) et libère ses sons. */
export function stopAmbiance() {
  const run = current
  current = null
  stopVolumeWatch?.()
  stopVolumeWatch = null
  document.removeEventListener('visibilitychange', onVisibility)
  if (!run) return
  run.stopped = true
  run.timers.forEach((t) => window.clearTimeout(t))
  rampTo(run.bus, 0, FADE_OUT)
  window.setTimeout(() => {
    run.sources.forEach((s) => { try { s.stop() } catch { /* déjà arrêtée */ } })
    run.bus.disconnect()
  }, FADE_OUT * 1000 + 100)
}
