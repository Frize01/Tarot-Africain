/**
 * Bruitages des parties (Web Audio), communs à tous les jeux.
 *  - sons courts en MP3 (lus partout, iPhone compris), banques libres CC0 (Kenney : Casino, Interface,
 *    RPG Audio), chargés une fois au début d'une partie (`preloadSfx`) puis joués sans délai ;
 *  - l'audio du navigateur ne démarre qu'après un geste du joueur (iPhone, Chrome) : on le débloque
 *    au premier toucher / clic / touche ; avant, les sons sont simplement ignorés ;
 *  - volume général : réglage « Volume » des préférences (0 = muet) ;
 *  - `pan` (-1 gauche … 1 droite) : un son vient du siège du joueur qui le produit ;
 *  - un nom peut avoir plusieurs variantes, tirées au hasard (cartes posées moins répétitives).
 * Hors partie, le site reste silencieux : rien n'appelle ce module ailleurs.
 */
import { watch } from 'vue'
import { usePlayerSettings } from '@/core/settings/usePlayerSettings'

const files = import.meta.glob('@/assets/sounds/*.mp3', { eager: true, import: 'default', query: '?url' }) as Record<string, string>
const url = (name: string) => Object.entries(files).find(([path]) => path.endsWith(`/${name}.mp3`))?.[1]

/** nom d'un bruitage → ses variantes (fichiers de assets/sounds) et son volume propre */
const SOUNDS = {
  shuffle: { files: ['card-shuffle'], gain: 0.7 },
  cardPlace: { files: ['card-place-1', 'card-place-2', 'card-place-3', 'card-place-4'], gain: 0.9 },
  cardFan: { files: ['card-fan'], gain: 0.8 },
  trickCollect: { files: ['card-slide-1', 'card-slide-2', 'card-slide-3'], gain: 0.6 },
  bet: { files: ['chip-lay-1', 'chip-lay-2', 'chip-lay-3'], gain: 0.8 },
  roundEnd: { files: ['chips-stack'], gain: 0.8 },
  lifeLost: { files: ['life-lost'], gain: 0.6 },
  tick: { files: ['tick'], gain: 0.5 },
  win: { files: ['coins'], gain: 0.9 },
  gameOver: { files: ['game-over'], gain: 0.7 },
  // Le Tonneau : synthétisés avec ffmpeg (création originale)
  kegStep: { files: ['keg-step'], gain: 0.5 },
  kegBoom: { files: ['keg-boom'], gain: 0.9 },
} as const satisfies Record<string, { files: readonly string[], gain: number }>
export type SfxName = keyof typeof SOUNDS

let ctx: AudioContext | null = null
let master: GainNode | null = null
const buffers = new Map<string, AudioBuffer>()
let loading: Promise<void> | null = null

function context(): AudioContext | null {
  if (ctx) return ctx
  const Ctor = window.AudioContext ?? (window as any).webkitAudioContext
  if (!Ctor) return null
  ctx = new Ctor() as AudioContext
  master = ctx.createGain()
  master.connect(ctx.destination)
  const settings = usePlayerSettings()
  watch(() => settings.volume, (v) => { master!.gain.value = (v / 100) ** 2 }, { immediate: true }) // perçu plus linéaire
  return ctx
}

/** déblocage au premier geste (l'audio doit être lancé pendant le geste lui-même) */
function unlock() {
  const c = context()
  if (c && c.state !== 'running') void c.resume()
}
let unlockInstalled = false
function installUnlock() {
  if (unlockInstalled) return
  unlockInstalled = true
  for (const ev of ['pointerdown', 'keydown', 'touchend'] as const) window.addEventListener(ev, unlock, { capture: true, passive: true })
}

/** Contexte audio partagé (ambiance des pièces, cf. ambiance.ts), débloqué au premier geste. */
export function sharedAudio(): AudioContext | null {
  installUnlock()
  return context()
}

/** Charge tous les bruitages (une seule fois). À appeler en arrivant dans une partie. */
export function preloadSfx(): Promise<void> {
  installUnlock()
  if (loading) return loading
  const c = context()
  if (!c) return Promise.resolve()
  const names = [...new Set(Object.values(SOUNDS).flatMap((s) => s.files))]
  loading = Promise.all(names.map(async (name) => {
    const src = url(name)
    if (!src) return
    try {
      const data = await (await fetch(src)).arrayBuffer()
      buffers.set(name, await c.decodeAudioData(data))
    } catch { /* fichier absent ou illisible : ce son restera muet */ }
  })).then(() => undefined)
  return loading
}

export interface SfxOptions {
  /** -1 (gauche) … 1 (droite) */
  pan?: number
  /** multiplie le volume propre du son */
  gain?: number
  /** décalage avant de jouer, en secondes */
  delay?: number
}

/** Joue un bruitage (silencieux tant que l'audio n'est pas débloqué ou si le volume est à 0). */
export function sfx(name: SfxName, opts: SfxOptions = {}) {
  const c = ctx
  if (!c || !master || c.state !== 'running' || master.gain.value <= 0) return
  const def = SOUNDS[name]
  const file = def.files[Math.floor(Math.random() * def.files.length)] ?? def.files[0]
  const buffer = file && buffers.get(file)
  if (!buffer) return
  const src = c.createBufferSource()
  src.buffer = buffer
  src.playbackRate.value = 0.96 + Math.random() * 0.08 // léger écart : deux poses ne sonnent jamais pareil
  const gain = c.createGain()
  gain.gain.value = def.gain * (opts.gain ?? 1)
  let node: AudioNode = gain
  if (opts.pan && typeof c.createStereoPanner === 'function') {
    const panner = c.createStereoPanner()
    panner.pan.value = Math.max(-1, Math.min(1, opts.pan))
    gain.connect(panner)
    node = panner
  }
  node.connect(master)
  src.connect(gain)
  src.start(c.currentTime + (opts.delay ?? 0))
}

/**
 * Position stéréo d'un siège autour de la table, vu de mon siège (en bas, au centre) : les sièges
 * suivants partent vers la gauche puis passent en face et reviennent par la droite (ordre de jeu).
 */
export function seatPan(seatIndex: number, myIndex: number, count: number): number {
  if (count < 2 || seatIndex < 0 || myIndex < 0) return 0
  const k = (seatIndex - myIndex + count) % count
  return -Math.sin((2 * Math.PI * k) / count) * 0.7
}

/** tous les bruitages (page d'écoute /dev/sons) */
export const SFX_NAMES = Object.keys(SOUNDS) as SfxName[]

