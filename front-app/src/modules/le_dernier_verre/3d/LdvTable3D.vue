<script setup lang="ts">
/**
 * Scène 3D du Tarot Africain : salle, table, chaises, personnages, mains et vue à la 1re personne
 * (modules maison de src/core/three).
 *
 * La scène lit l'état de jeu (props.game) à chaque frame et place chaque carte
 * (main, pli en cours, plis gagnés). Elle n'émet qu'un événement : `play`.
 */
import { ref, reactive, watch, onMounted, onBeforeUnmount } from 'vue'
import * as THREE from 'three'
import type { GameState } from '@/modules/tarot_africain/3d/game/types'
import type { LookSync } from '@/core/three/useLookSync'
import { avatarForSeat, sanitizeLook } from '@/core/three/characters'
import { useAvatarLook } from '@/composables/useAvatarLook'
import { clamp } from '@/core/three/math'
import { getRoom } from '@/core/three/building'
import { buildTable, buildChair, FLOOR_Y } from '@/core/three/table'
import { Avatar, HEAD_LIMITS } from '@/core/three/avatar'
import { FirstPersonRig } from '@/core/three/firstPerson'
import { cardFactory, setGlow, type CardObject } from '@/core/three/cards'
// Illustrations propres au Dernier Verre (As/Dame/Roi/Joker) — seule différence avec la scène Tarot
import { cardTexture } from '@/modules/le_dernier_verre/three/cardTexture'
import type { Quality3D } from '@/core/settings/usePlayerSettings'
import VIcon from '@/components/VIcon.vue'

// cartes 3D aux illustrations du Tarot (dessin commun avec la 2D : three/cardArt.ts)
const { createCard, disposeCard } = cardFactory(cardTexture)

const props = defineProps<{
  game: GameState
  canPlay: boolean
  /** Cartes de ma main que je m'apprête à poser : maintenues levées + surlignées (pas envoyées au centre) */
  /** pièce 3D où se joue la partie (cf. core/three/building) ; absente → pièce par défaut */
  room?: string
  selected?: string[]
  /** Révélation en cours : on force la caméra à plonger vers le centre pour voir les cartes retournées */
  revealing?: boolean
  /** Siège de l'accusateur quand une dénonce vient d'être lancée (sinon null) → coup de poing sur la table */
  challenger?: number | null
  /** qualité 3D (rouage → Perso) ; un changement recrée la scène (cf. :key dans TarotGame) */
  quality?: Quality3D
  /** Regard synchronisé entre joueurs (absent en mode local/démo) */
  lookSync?: LookSync
}>()
const emit = defineEmits<{ play: [id: string] }>()

/* Bornes du regard du joueur local.
 * yaw volontairement réduit en vue assise : au-delà on verrait notre corps vide derrière. */
const LOOK = { yaw: 0.8, pitchMin: -32 * Math.PI / 180, pitchMax: 12 * Math.PI / 180 }
const CENTER_LOOK = { yaw: 0, pitch: -.26 }
const YAW_SPEED = 1.5
/* Amplitude de regard vers le bas (depuis le centre) qui abaisse complètement l'éventail */
const FAN_DROP_SPAN = .16
/* Zoom « pli » : en baissant le regard, la caméra passe au-dessus de nos cartes et plonge vers le centre.
 * Les cartes posées forment un anneau autour du centre → on cadre tout l'anneau, visé un peu
 * vers le côté adverse pour bien voir les cartes des autres. */
const TRICK_POS = new THREE.Vector3(0, 1.26, 1.12)
/* Cible au niveau du tapis (les cartes posées sont à y ≈ 0) : on vise le vrai centre, pas le texte au loin */
const TRICK_TARGET = new THREE.Vector3(0, .03, .04)
const TRICK_FOV = 55
/* Sur mobile (écran tactile), l'écran étroit coupait les cartes posées sur les côtés : la caméra du
 * zoom « pli » garde le même angle de plongée mais s'arrête plus loin du centre, juste assez pour que
 * tout le pli tienne dans la largeur. Au-delà d'un recul maximal, on élargit plutôt le champ de vision. */
const IS_TOUCH = typeof window !== 'undefined' && !!window.matchMedia?.('(pointer: coarse)').matches
/* Demi-largeur / demi-profondeur du pli à garder visibles (anneau de 5 cartes + marge), en mètres */
const TRICK_HALF_WIDTH = .62
const TRICK_HALF_DEPTH = .5
const TRICK_MAX_DIST = 2.2
const TRICK_MAX_FOV = 72
const TRICK_DIR = new THREE.Vector3().subVectors(TRICK_POS, TRICK_TARGET).normalize()
const TRICK_DESKTOP_DIST = TRICK_POS.distanceTo(TRICK_TARGET)
/* Cadrage « pli » effectif (recalculé au redimensionnement sur mobile) */
const trickPos = TRICK_POS.clone()
let trickFov = TRICK_FOV

/* Points de vue : 'seat' = 1re personne, 'overview' = vue haute de la table.
 * La bascule est automatique : vue d'ensemble quand ce n'est pas notre tour, vue assise sinon. */
type CamMode = 'seat' | 'overview'
const camMode = ref<CamMode>('seat')
/* Vrai quand on regarde le pli (zoom vers le bas) : les flèches de rotation, inutiles dans cette vue
 * (le lacet y est bloqué), sont masquées pour ne pas recouvrir les cartes posées sur les côtés. */
const peeking = ref(false)
/* Vue d'ensemble : caméra en orbite au-dessus de la table, regardant son centre */
const OVERVIEW = { radius: 3.4, height: 3.05, fov: 42 }
const OVERVIEW_TARGET = new THREE.Vector3(0, .35, 0)
/* Fondu de caméra entre les deux vues (0 = assis, 1 = vue d'ensemble) */
let viewBlend = 0
let viewTarget = 0
let seatFov = 64
/* Facteur de levée courant (0 = éventail baissé / regard vers le bas, 1 = levé / regard avant) */
let lookRaise = 1

const mount = ref<HTMLDivElement | null>(null)
/* Seule la visibilité des plaques est réactive (elle change rarement). Leur position, recalculée
 * à chaque image, est écrite directement dans le DOM : sinon Vue re-rendait le template 60×/s. */
const labels = reactive(props.game.players.map(() => ({ visible: false })))
const seatEls: (HTMLElement | null)[] = []
const seatTransforms = new WeakMap<HTMLElement, string>()

let renderer: THREE.WebGLRenderer
let scene: THREE.Scene
let camera: THREE.PerspectiveCamera
let clock: THREE.Clock
let raf = 0
/* Vrai une fois le composant démonté : la précompilation asynchrone ne doit alors pas lancer la boucle */
let unmounted = false
let fp: FirstPersonRig

type Seat = { angle: number; chair: THREE.Vector3; group: THREE.Group; avatar?: Avatar; label: number }
const seats: Seat[] = []
const cards = new Map<string, CardObject>()

const look = { yaw: CENTER_LOOK.yaw, pitch: CENTER_LOOK.pitch }
const lookTarget = { ...CENTER_LOOK }
let yawInput = 0
const pointer = new THREE.Vector2(9, 9)
const raycaster = new THREE.Raycaster()
let hovered: CardObject | null = null
let drag: { x: number; y: number; yaw: number; pitch: number; moved: boolean } | null = null

/* Révélation : on force la caméra à plonger vers le centre (vue « pli ») pour montrer les cartes
 * retournées de la dernière pose, puis on la recentre quand la révélation est finie. */
watch(() => props.revealing, (on) => {
  drag = null
  yawInput = 0
  lookTarget.yaw = CENTER_LOOK.yaw
  lookTarget.pitch = on ? LOOK.pitchMin : CENTER_LOOK.pitch
})

/* Dénonce : l'accusateur tape du poing sur la table (soi-même en vue 1re personne, sinon son avatar). */
watch(() => props.challenger, (seat) => {
  if (seat == null) return
  const now = performance.now()
  if (seat === props.game.me) fp?.slam(now)
  else seats[seat]?.avatar?.slam(now)
})

/* ------------------------------------------------------------------ */
/**
 * Places réelles : chaque joueur se voit toujours de face (caméra fixe, autres joueurs placés
 * par rapport à lui, cf. seatAngle), et c'est la PIÈCE qui tourne autour de la table selon son
 * siège. Le décor (fenêtre, tableaux…) est donc au même endroit par rapport aux joueurs pour
 * tout le monde : le siège 0 a la fenêtre en face, les autres l'ont de côté ou dans le dos.
 */
function roomTurn() {
  const n = props.game.players.length
  return n ? props.game.me / n * Math.PI * 2 : 0
}

function seatAngle(i: number) {
  const n = props.game.players.length
  // signe − : le joueur suivant est à MA GAUCHE → on joue dans le sens des aiguilles d'une montre
  return -((i - props.game.me + n) % n) / n * Math.PI * 2
}

function init() {
  const el = mount.value!
  const quality = props.quality ?? 'medium'
  renderer = new THREE.WebGLRenderer({ antialias: quality !== 'low' })
  // résolution : basse = 3/4 de pixel CSS, moyenne = 1, haute = résolution réelle de l'écran (max 2)
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, { low: .75, medium: 1, high: 2 }[quality]))
  // Les vérifications d'erreurs de shaders forcent des appels GL synchrones (getProgramInfoLog…) :
  // utiles en dev, coûteuses en prod.
  renderer.debug.checkShaderErrors = import.meta.env.DEV
  renderer.shadowMap.enabled = quality !== 'low'
  renderer.shadowMap.type = THREE.PCFShadowMap
  renderer.toneMapping = THREE.ACESFilmicToneMapping
  renderer.toneMappingExposure = .78
  el.appendChild(renderer.domElement)

  scene = new THREE.Scene()
  const room = getRoom(props.room)
  scene.fog = room.fog()
  scene.background = new THREE.Color(scene.fog.color)
  camera = new THREE.PerspectiveCamera(64, 1, .025, 100)

  // Lumières d'ambiance de la salle (tamisées : ambiance de salon de jeu le soir)
  const L = room.lights
  scene.add(new THREE.HemisphereLight(L.hemisphere.sky, L.hemisphere.ground, L.hemisphere.intensity * .35))
  const key = new THREE.DirectionalLight(L.key.color, L.key.intensity * .35)
  key.position.set(...L.key.position)
  const fill = new THREE.DirectionalLight(L.fill.color, L.fill.intensity * .4)
  fill.position.set(...L.fill.position)
  // tournent avec la pièce (cf. roomTurn) : la lumière bleutée vient toujours de la fenêtre
  const roomLights = new THREE.Group()
  roomLights.add(key, fill)
  roomLights.rotation.y = roomTurn()
  scene.add(roomLights)
  // Lampe au-dessus de la table : flaque de lumière chaude sur le tapis
  const pool = new THREE.SpotLight('#ffcf8f', 9, 6, .62, .55, 1.4)
  pool.position.set(0, 2.05, .2)
  pool.target.position.set(0, 0, .2)
  pool.castShadow = true
  pool.shadow.mapSize.setScalar(quality === 'high' ? 2048 : 1024)
  pool.shadow.bias = -.0003
  scene.add(pool, pool.target)

  const { group: roomGroup } = room.build(quality === 'low' ? 'low' : 'standard')
  roomGroup.rotation.y = roomTurn()
  scene.add(roomGroup, buildTable(room.felt))

  props.game.players.forEach((p, i) => {
    const a = seatAngle(i)
    const sx = Math.sin(a), sz = Math.cos(a)
    // table ronde : toutes les chaises à la même distance du centre
    const chair = new THREE.Vector3(sx * 2.0, FLOOR_Y, sz * 2.0)
    // look choisi par le joueur dans le miroir, sinon un personnage attribué selon le siège
    const look = p.look ? sanitizeLook(p.look) : avatarForSeat(i)
    const group = new THREE.Group()
    group.position.set(chair.x, 0, chair.z)
    group.rotation.y = a
    scene.add(group)
    const seat: Seat = { angle: a, chair, group, label: .7 }
    if (i !== props.game.me) {
      const chairMesh = buildChair()
      chairMesh.position.copy(chair)
      chairMesh.rotation.y = a
      scene.add(chairMesh)
      const avatar = new Avatar(look)
      group.add(avatar.root)
      seat.avatar = avatar
      seat.label = avatar.labelHeight
    }
    seats.push(seat)
  })

  // nos mains et nos manches : teint et veste choisis dans le miroir de la crypte
  const mine = useAvatarLook().look.value
  fp = new FirstPersonRig(mine.skin, mine.coat)
  scene.add(fp.root)

  clock = new THREE.Clock()
  // dev : pilotage de la caméra depuis la console / les captures automatiques (banc /dev/3d)
  if (import.meta.env.DEV) (window as unknown as { __ta3d: unknown }).__ta3d = { look: lookTarget, camera, scene, seats }
  onResize()
  precompileThenLoop()
}

/**
 * Compile tous les shaders en parallèle (KHR_parallel_shader_compile) avant la 1re image :
 * sinon le 1er rendu les compile un par un sur le thread principal (~2 s mesurées sur iGPU).
 * Une carte factice est ajoutée le temps de la compilation pour couvrir les matériaux des cartes.
 */
async function precompileThenLoop() {
  const probe = createCard('1')
  probe.position.set(0, -50, 0)
  scene.add(probe)
  try {
    // compile() synchrone (et non compileAsync) : la version async précompile via une boucle
    // d'attente étalée sur plusieurs images qui lit `currentProgram.isReady` pour chaque matériau.
    // Si un avatar est reconstruit (lookSync) pendant ce laps de temps, son matériau est `dispose()`,
    // `currentProgram` passe à undefined et Three.js lève une exception dans un callback détaché —
    // non rattrapable par ce try/catch — qui tuait la scène 3D (crash « isReady » vu en prod).
    // compile() fait tout en un bloc : plus de course possible avec la destruction d'un matériau.
    renderer.compile(scene, camera)
  } catch (e) {
    console.warn('[3d] précompilation des shaders impossible, compilation au 1er rendu', e)
  }
  scene.remove(probe)
  disposeCard(probe)
  if (unmounted) return
  clock.getDelta()
  loop()
}

function onResize() {
  const el = mount.value
  if (!el || !renderer) return
  const w = el.clientWidth, h = el.clientHeight
  const aspect = w / Math.max(1, h)
  // fov vertical tel qu'environ 52° restent visibles à l'horizontale, quel que soit le format
  seatFov = Math.min(100, Math.max(64, THREE.MathUtils.radToDeg(2 * Math.atan(Math.tan(THREE.MathUtils.degToRad(26)) / aspect))))
  camera.aspect = aspect
  camera.updateProjectionMatrix()
  // En portrait, on baisse un peu le regard pour garder la table dans le cadre
  CENTER_LOOK.pitch = aspect < 1 ? -.42 : -.26
  if (!drag) lookTarget.pitch = CENTER_LOOK.pitch
  if (IS_TOUCH) fitTrickView(aspect)
  renderer.setSize(w, h)
}

/** Mobile : recule (puis élargit) la caméra du zoom « pli » pour que toutes les cartes posées soient visibles. */
function fitTrickView(aspect: number) {
  const tanHalf = Math.tan(THREE.MathUtils.degToRad(TRICK_FOV / 2))
  // Distance nécessaire pour faire tenir le pli en largeur et en profondeur, jamais plus près qu'en desktop
  const needed = Math.max(TRICK_DESKTOP_DIST, TRICK_HALF_WIDTH / (tanHalf * aspect), TRICK_HALF_DEPTH / tanHalf)
  const dist = Math.min(needed, TRICK_MAX_DIST)
  trickPos.copy(TRICK_TARGET).addScaledVector(TRICK_DIR, dist)
  // Si le recul maximal ne suffit pas (écran très étroit), on élargit le champ de vision
  const fitFov = THREE.MathUtils.radToDeg(2 * Math.atan(TRICK_HALF_WIDTH / (dist * aspect)))
  trickFov = THREE.MathUtils.clamp(fitFov, TRICK_FOV, TRICK_MAX_FOV)
}

/* ------------------------------------------------------------------ */
/*  Synchronisation état → cartes 3D                                  */
/* ------------------------------------------------------------------ */
const DEAL_ORIGIN = new THREE.Vector3(0, .35, 0)
const tmpV = new THREE.Vector3()
const tmpQ = new THREE.Quaternion()
const tmpE = new THREE.Euler()

function jitter(id: string, amp: number) {
  let h = 0
  for (const c of id) h = (h * 31 + c.charCodeAt(0)) | 0
  return (((h % 1000) / 1000) - .5) * amp
}

function syncCards(dt: number, t: number) {
  const g = props.game
  type Loc = { t: 'hand'; p: number; k: number } | { t: 'trick'; p: number; k: number } | { t: 'won'; p: number; j: number }
  const want = new Map<string, Loc>()
  g.players.forEach((p, i) => p.hand.forEach((id, k) => want.set(id, { t: 'hand', p: i, k })))
  g.trick.forEach((tp, k) => want.set(tp.card, { t: 'trick', p: tp.player, k }))
  g.wonPiles.forEach((pile, i) => pile.forEach((id, j) => want.set(id, { t: 'won', p: i, j })))

  for (const [id, c] of cards) {
    if (!want.has(id)) {
      c.parent?.remove(c)
      disposeCard(c)
      cards.delete(id)
      if (hovered === c) hovered = null
    }
  }

  const handCards: CardObject[][] = g.players.map(() => [])
  const k = 1 - Math.exp(-dt * 7)
  const alive = g.players.filter((p) => !p.eliminated).length
  // Cartes retournées au défi (ids sans préfixe 'X') : rangée horizontale, index 0..n-1
  const revealedList = g.trick.filter((tp) => !tp.card.startsWith('X')).map((tp) => tp.card)
  const revealN = revealedList.length
  const revealPos = new Map(revealedList.map((cardId, i) => [cardId, i]))

  for (const [id, loc] of want) {
    let c = cards.get(id)
    if (!c) {
      c = createCard(id)
      cards.set(id, c)
      scene.add(c)
      c.position.copy(DEAL_ORIGIN)
      c.rotation.set(0, 0, Math.PI)
      c.scale.setScalar(.6)
    }
    // push (et non `[loc.k] =`) pour garder un tableau dense : si un id de ma main se retrouve
    // aussi dans le tas retourné au défi, son index serait écrasé et laisserait un trou (carte
    // `undefined`) qui fait planter setGlow et gèle toute la boucle de rendu.
    if (loc.t === 'hand') { handCards[loc.p]!.push(c); continue }

    if (c.parent !== scene) scene.attach(c)
    c.userData.hovered = false
    const a = seats[loc.p]!.angle
    if (loc.t === 'trick') {
      const ri = revealPos.get(id)
      if (ri !== undefined) {
        // Carte retournée au défi : alignée horizontalement devant son joueur, face à l'écran,
        // soulevée au-dessus du tas (mise en avant) pour qu'on lise bien ce qui a été posé.
        const x0 = (ri - (revealN - 1) / 2) * .17
        tmpV.set(Math.sin(a) * .22 + x0, .1, Math.cos(a) * .22 + .04)
        tmpE.set(0, 0, 0)
        setGlow(c, true, '#8fe0a0')
      } else {
        // « Dernier Verre » : cartes jetées AU CENTRE de la table, en petit tas compact et désordonné
        // (pas parfaitement empilé), dos visibles tant qu'il n'y a pas défi.
        tmpV.set(jitter(`${id}x`, .09), .012 + loc.k * .004, .04 + jitter(`${id}z`, .08))
        tmpE.set(0, jitter(`${id}r`, .7), 0)
        setGlow(c, false)
      }
    } else {
      const trickIdx = Math.floor(loc.j / Math.max(1, alive))
      const side = a + .38
      tmpV.set(Math.sin(side) * 1.05, .012 + loc.j * .0085, Math.cos(side) * 1.05)
      tmpE.set(0, a + (trickIdx % 2) * .5 + jitter(id, .12), Math.PI)
      setGlow(c, false)
    }
    c.position.lerp(tmpV, k)
    c.scale.lerp(ONE, k)
    tmpQ.setFromEuler(tmpE)
    c.quaternion.slerp(tmpQ, k)
  }

  const active = ['betting', 'playing', 'excuse'].includes(g.phase)
  seats.forEach((seat, i) => {
    if (i === g.me) return
    seat.avatar!.holdCards(handCards[i] ?? [], g.blind, dt, active && g.current === i, t)
  })
  const myHand = handCards[g.me] ?? []
  if (hovered && !myHand.includes(hovered)) hovered = null
  const myTurn = g.current === g.me && ['betting', 'playing', 'excuse'].includes(g.phase)
  const shown = myTurn || g.phase === 'dealing'
  // Cartes sélectionnées (qu'on s'apprête à poser) : maintenues levées + surlignées en vert.
  const selected = props.selected?.length ? new Set(props.selected) : undefined
  for (const c of myHand) {
    if (c === hovered) continue // le survol gère son propre halo
    setGlow(c, !!selected?.has(c.userData.id as string), '#8fe0a0')
  }
  // En regardant vers le bas (glisser vers le haut), on abaisse l'éventail pour voir les cartes posées
  fp.update(myHand, props.canPlay ? hovered : null, g.blind, dt, shown ? lookRaise : 0, selected)
}
const ONE = new THREE.Vector3(1, 1, 1)

/* ------------------------------------------------------------------ */
/*  Personnages : regard + expressions                                */
/* ------------------------------------------------------------------ */
const headTarget = new THREE.Vector3()
/* Tête au repos (regard droit devant) */
const HEAD_NEUTRAL_PITCH = -.05
/* Regard d'un vrai joueur, vu par les autres : amplifié pour qu'un hochement ou un signe de tête
   se voie de l'autre côté de la table (à l'échelle 1, un petit mouvement de souris passait inaperçu),
   avec des limites un peu plus larges et un suivi plus vif (le lissage gommait les allers-retours). */
const REMOTE_GAIN = { yaw: 1.3, pitch: 1.8 }
const REMOTE_LIMITS = { yawMax: HEAD_LIMITS.yaw, pitchMax: HEAD_LIMITS.pitchUp }
const REMOTE_LOOK_SPEED = 14
const AUTO_LOOK_SPEED = 6
function updateAvatars(dt: number) {
  const g = props.game
  const focus = g.phase === 'trickEnd' && g.lastTrickWinner !== null ? g.lastTrickWinner : g.current
  seats.forEach((seat, i) => {
    const av = seat.avatar
    if (!av) return
    av.setAlive(!g.players[i]!.eliminated)
    // Mort (coma éthylique) : la tête s'affaisse et se FIGE (plus de suivi du regard). On vise
    // une pose basse constante vers laquelle la tête converge puis s'immobilise.
    if (g.players[i]!.eliminated) {
      av.target.yaw = 0
      av.target.pitch = -HEAD_LIMITS.pitchDown
      av.update(dt)
      return
    }
    if (g.phase === 'roundEnd') {
      const r = g.results.find((x) => x.player === i)
      av.setExpression(r ? (r.lost ? (r.lost > 1 ? 'surprised' : 'grumpy') : 'smile') : 'neutral')
    } else if (g.phase === 'trickEnd' && g.lastTrickWinner === i) av.setExpression('smile')
    else av.setExpression(av.defaultExpression)

    // Regard réel du joueur (souris / doigt), reçu en temps réel. Prioritaire sur le comportement
    // automatique, sauf pour un joueur absent (son siège est tenu par l'IA).
    const remote = g.players[i]!.away ? undefined : props.lookSync?.get(i)
    av.lookSpeed = remote ? REMOTE_LOOK_SPEED : AUTO_LOOK_SPEED
    if (remote) {
      av.target.yaw = clamp(remote.yaw * REMOTE_GAIN.yaw, -REMOTE_LIMITS.yawMax, REMOTE_LIMITS.yawMax)
      av.target.pitch = clamp(HEAD_NEUTRAL_PITCH + remote.pitch * REMOTE_GAIN.pitch, -REMOTE_LIMITS.pitchMax, REMOTE_LIMITS.pitchMax)
    } else if (focus === i) {
      // regarde ses propres cartes / le pli
      av.target.yaw = 0
      av.target.pitch = -.25
    } else {
      const f = seats[focus]!
      headTarget.set(f.chair.x, .45, f.chair.z)
      if (focus === g.me) headTarget.set(0, .45, 1.9)
      seat.group.worldToLocal(headTarget)
      av.target.yaw = clamp(Math.atan2(-headTarget.x, -headTarget.z), -.65, .65)
      av.target.pitch = -.05
    }
    av.update(dt)
  })
}

/* ------------------------------------------------------------------ */
const lookAt = new THREE.Vector3()
const seatPos = new THREE.Vector3()
const seatLookAt = new THREE.Vector3()
const ovPos = new THREE.Vector3()
const smoothstep = (x: number) => x * x * (3 - 2 * x)
function loop() {
  raf = requestAnimationFrame(loop)
  const dt = Math.min(clock.getDelta(), .05)
  const t = clock.elapsedTime

  const k = 1 - Math.exp(-dt * 10)
  look.yaw += (lookTarget.yaw - look.yaw) * k
  look.pitch += (lookTarget.pitch - look.pitch) * k

  // Facteur de levée (regard) : 1 = éventail levé/regard avant, 0 = baissé/regard vers la table
  lookRaise = THREE.MathUtils.clamp(1 - (CENTER_LOOK.pitch - look.pitch) / FAN_DROP_SPAN, 0, 1)
  // Facteur « pli » : proportion du regard vers le bas (du centre jusqu'à la limite basse)
  const peek = smoothstep(THREE.MathUtils.clamp((CENTER_LOOK.pitch - look.pitch) / (CENTER_LOOK.pitch - LOOK.pitchMin), 0, 1))
  // Mis à jour seulement au franchissement du seuil : pas de re-rendu Vue à chaque image
  if ((peek > .5) !== peeking.value) {
    peeking.value = peek > .5
    // une flèche maintenue au moment où elle disparaît ne recevrait plus son pointerup
    if (peeking.value) yawInput = 0
  }

  // Lacet : borné normalement en vue assise, resserré vers 0 quand on baisse → on reste centré sur le pli
  const yawLimit = camMode.value === 'overview' ? Math.PI : LOOK.yaw * (1 - peek)
  lookTarget.yaw = clamp(lookTarget.yaw + yawInput * YAW_SPEED * dt, -yawLimit, yawLimit)

  // Fondu doux entre vue assise et vue d'ensemble
  viewBlend += (viewTarget - viewBlend) * (1 - Math.exp(-dt * 5))
  const b = smoothstep(THREE.MathUtils.clamp(viewBlend, 0, 1))

  // Vue assise : œil au-dessus de la chaise locale
  seatPos.set(0, .51 + Math.sin(t * .7) * .003, 2.035)
  seatLookAt.set(-Math.sin(look.yaw) * Math.cos(look.pitch), Math.sin(look.pitch), -Math.cos(look.yaw) * Math.cos(look.pitch)).add(seatPos)
  // Zoom « pli » : on fond vers une caméra au-dessus de nos cartes, cadrée sur l'anneau de cartes posées
  seatPos.lerp(trickPos, peek)
  seatLookAt.lerp(TRICK_TARGET, peek)
  const seatFovNow = seatFov + (trickFov - seatFov) * peek
  // Vue d'ensemble : caméra en orbite au-dessus de la table
  ovPos.set(Math.sin(look.yaw) * OVERVIEW.radius, OVERVIEW.height, Math.cos(look.yaw) * OVERVIEW.radius)

  camera.position.lerpVectors(seatPos, ovPos, b)
  lookAt.lerpVectors(seatLookAt, OVERVIEW_TARGET, b)
  camera.lookAt(lookAt)
  // dev : caméra libre posée depuis la console (window.__ta3d.cam = { pos: [x, y, z], at: [x, y, z] })
  const devCam = import.meta.env.DEV ? (window as unknown as { __ta3d?: { cam?: { pos: number[]; at: number[] } } }).__ta3d?.cam : undefined
  if (devCam) { camera.position.fromArray(devCam.pos); camera.lookAt(new THREE.Vector3().fromArray(devCam.at)) }
  const fov = seatFovNow + (OVERVIEW.fov - seatFovNow) * b
  if (Math.abs(camera.fov - fov) > 1e-3) { camera.fov = fov; camera.updateProjectionMatrix() }

  // Partage notre regard (relatif au regard neutre, qui dépend de l'orientation de l'écran)
  if (camMode.value === 'seat') props.lookSync?.publish(look.yaw, look.pitch - CENTER_LOOK.pitch)

  syncCards(dt, t)
  updateAvatars(dt)
  updateHover()
  updateLabels()
  renderer.render(scene, camera)
}

/* ------------------------------------------------------------------ */
/*  Interaction                                                       */
/* ------------------------------------------------------------------ */
function setPointer(e: PointerEvent) {
  const rect = renderer.domElement.getBoundingClientRect()
  pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1
  pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1
}

function pickMyCard(): CardObject | null {
  const mine = props.game.players[props.game.me]!.hand.map((id) => cards.get(id)).filter(Boolean) as CardObject[]
  if (!mine.length) return null
  raycaster.setFromCamera(pointer, camera)
  // Survol testé sur les proxies figés au repos (stables sous le curseur), pas sur les cartes animées
  const hits = raycaster.intersectObjects(fp.hitProxies.slice(0, mine.length), false)
  if (!hits.length) return null
  const id = hits[0]!.object.userData.cardId as string | undefined
  return id ? (cards.get(id) ?? null) : null
}

function updateHover() {
  const card = props.canPlay && !drag?.moved ? pickMyCard() : null
  if (card !== hovered) {
    if (hovered) setGlow(hovered, false)
    hovered = card
    if (hovered) setGlow(hovered, true)
    renderer.domElement.style.cursor = hovered ? 'pointer' : drag ? 'grabbing' : 'grab'
  }
}

function onPointerDown(e: PointerEvent) {
  if (props.revealing) return // révélation : caméra verrouillée sur le centre
  setPointer(e)
  drag = { x: e.clientX, y: e.clientY, yaw: lookTarget.yaw, pitch: lookTarget.pitch, moved: false }
  renderer.domElement.setPointerCapture(e.pointerId)
}
function onPointerMove(e: PointerEvent) {
  setPointer(e)
  if (!drag) return
  const dx = e.clientX - drag.x, dy = e.clientY - drag.y
  if (dx * dx + dy * dy >= 36) drag.moved = true
  if (drag.moved) {
    // (orbite complète en vue d'ensemble)
    const yawLimit = camMode.value === 'overview' ? Math.PI : LOOK.yaw
    lookTarget.yaw = clamp(drag.yaw - dx * .0034, -yawLimit, yawLimit)
    lookTarget.pitch = clamp(drag.pitch + dy * .0028, LOOK.pitchMin, LOOK.pitchMax)
  }
}
function onPointerUp(e: PointerEvent) {
  setPointer(e)
  const wasDrag = drag?.moved
  drag = null
  if (wasDrag || !props.canPlay) return
  const card = pickMyCard()
  if (card) emit('play', card.userData.id)
}
function onPointerLeave() { pointer.set(9, 9) }

function onKey(e: KeyboardEvent, down: boolean) {
  if (e.key === 'ArrowLeft' || e.key === 'q') yawInput = down ? 1 : yawInput === 1 ? 0 : yawInput
  if (e.key === 'ArrowRight' || e.key === 'd') yawInput = down ? -1 : yawInput === -1 ? 0 : yawInput
}
const onKeyDown = (e: KeyboardEvent) => onKey(e, true)
const onKeyUp = (e: KeyboardEvent) => onKey(e, false)
const startTurnCam = (dir: number) => { yawInput = -dir }
const stopTurnCam = () => { yawInput = 0 }
const recenter = () => { lookTarget.yaw = CENTER_LOOK.yaw; lookTarget.pitch = CENTER_LOOK.pitch }

// Vue assise (1re personne) en permanence, même quand ce n'est pas notre tour.

function updateLabels() {
  const w = renderer.domElement.clientWidth
  const h = renderer.domElement.clientHeight
  seats.forEach((seat, i) => {
    if (i === props.game.me) return
    tmpV.set(seat.chair.x, seat.label + .06, seat.chair.z).project(camera)
    // Plaque ancrée sur la tête, mais qui pivote autour d'elle selon la position horizontale :
    // tête à gauche → s'étend vers la droite, tête à droite → vers la gauche. Elle reste donc
    // entièrement à l'écran et collée à la tête, sans glisser. Visible tant que la tête est en vue.
    const nx = THREE.MathUtils.clamp((tmpV.x + 1) / 2, 0, 1)
    const visible = tmpV.z < 1 && Math.abs(tmpV.x) < 1.05 && Math.abs(tmpV.y) < 1.1
    if (labels[i]!.visible !== visible) labels[i]!.visible = visible
    const el = seatEls[i]
    if (!el || !visible) return
    // Arrondi au pixel : la « respiration » de la caméra ne provoque plus d'écriture à chaque image
    const x = Math.round(nx * w)
    const y = Math.round(THREE.MathUtils.clamp((1 - tmpV.y) / 2, .06, .94) * h)
    const transform = `translate(${x}px, ${y}px) translate(${Math.round(-nx * 100)}%, -100%)`
    if (seatTransforms.get(el) !== transform) {
      seatTransforms.set(el, transform)
      el.style.transform = transform
    }
  })
}

const initials = (name: string) => name.slice(0, 2).toUpperCase()

onMounted(() => {
  init()
  const el = renderer.domElement
  el.addEventListener('pointerdown', onPointerDown)
  el.addEventListener('pointermove', onPointerMove)
  el.addEventListener('pointerup', onPointerUp)
  el.addEventListener('pointercancel', () => { drag = null })
  el.addEventListener('pointerleave', onPointerLeave)
  window.addEventListener('resize', onResize)
  window.addEventListener('keydown', onKeyDown)
  window.addEventListener('keyup', onKeyUp)
})
function disposeScene() {
  const geometries = new Set<THREE.BufferGeometry>()
  const materials = new Set<THREE.Material>()
  const textures = new Set<THREE.Texture>()
  scene.traverse((o) => {
    const mesh = o as THREE.Mesh
    if (mesh.geometry) geometries.add(mesh.geometry)
    if (mesh.material) (Array.isArray(mesh.material) ? mesh.material : [mesh.material]).forEach((m) => materials.add(m))
    if ((o as THREE.SkinnedMesh).isSkinnedMesh) (o as THREE.SkinnedMesh).skeleton.dispose()
    if ((o as THREE.InstancedMesh).isInstancedMesh) (o as THREE.InstancedMesh).dispose()
    if ((o as THREE.Light).isLight) (o as THREE.Light).dispose()
  })
  materials.forEach((m) => {
    for (const value of Object.values(m)) if (value instanceof THREE.Texture) textures.add(value)
  })
  geometries.forEach((g) => g.dispose())
  materials.forEach((m) => m.dispose())
  textures.forEach((t) => t.dispose())
  scene.clear()
  cards.clear()
  seats.length = 0
  hovered = null
}

onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  window.removeEventListener('resize', onResize)
  window.removeEventListener('keydown', onKeyDown)
  window.removeEventListener('keyup', onKeyUp)
  unmounted = true
  // Les géométries qui arriveraient encore du worker seront ignorées
  seats.forEach((s) => s.avatar?.dispose())
  disposeScene()
  renderer.dispose()
  // Rend le contexte WebGL au navigateur (sinon un nouveau contexte s'accumule à chaque entrée en partie)
  renderer.forceContextLoss()
  renderer.domElement.remove()
})
</script>

<template>
  <div class="table3d">
    <div ref="mount" class="canvas" />
    <div class="vignette" />

    <template v-for="(p, i) in game.players" :key="p.id">
      <div
        v-if="i !== game.me"
        v-show="labels[i]!.visible"
        :ref="(el) => (seatEls[i] = el as HTMLElement | null)"
        class="seat"
        :class="{
          active: game.current === i && ['betting', 'playing', 'excuse'].includes(game.phase),
          out: p.eliminated,
          won: game.phase === 'trickEnd' && game.lastTrickWinner === i,
        }"
      >
        <div class="plate" :class="{ away: p.away }">
          <span class="dot" :style="{ background: p.away ? 'var(--color-mist-700)' : p.color }"><VIcon v-if="p.away" name="robot" /><template v-else>{{ initials(p.name) }}</template></span>
          <span class="name">{{ p.name }}<span v-if="p.away && !p.isBot" class="ai-tag">IA</span></span>
          <span v-if="game.dealer === i" class="dealer">D</span>
        </div>
        <!-- Jauge d'ivresse (6 verres avant le coma), sous la plaque nom/avatar -->
        <span class="drunk" :aria-label="`Ivresse ${game.maxLives - p.lives} sur ${game.maxLives}`">
          <i v-for="n in game.maxLives" :key="n" class="cell" :class="{ on: n <= game.maxLives - p.lives }" />
        </span>
      </div>
    </template>

    <button
      class="arrow left" :class="{ faded: peeking }" aria-label="Tourner à gauche"
      @pointerdown.prevent="startTurnCam(-1)" @pointerup="stopTurnCam"
      @pointerleave="stopTurnCam" @pointercancel="stopTurnCam" @contextmenu.prevent
    ><VIcon name="chevron-left" /></button>
    <button
      class="arrow right" :class="{ faded: peeking }" aria-label="Tourner à droite"
      @pointerdown.prevent="startTurnCam(1)" @pointerup="stopTurnCam"
      @pointerleave="stopTurnCam" @pointercancel="stopTurnCam" @contextmenu.prevent
    ><VIcon name="chevron-right" /></button>
    <button class="recenter" aria-label="Recentrer la caméra" @click="recenter"><VIcon name="recenter" /></button>
  </div>
</template>

<style scoped>
.table3d { position: absolute; inset: 0; touch-action: none; }
.canvas { position: absolute; inset: 0; }
.canvas :deep(canvas) { display: block; width: 100%; height: 100%; }
.vignette {
  position: absolute; inset: 0; pointer-events: none;
  background: radial-gradient(ellipse at 50% 55%, transparent 45%, color-mix(in srgb, var(--color-black) 70%, transparent) 100%);
}

/* Plaque nominative au-dessus de chaque joueur */
.seat {
  position: absolute; left: 0; top: 0;
  display: flex; flex-direction: column; align-items: center; gap: 3px;
  pointer-events: none;
}
.plate {
  display: flex; align-items: center; gap: 6px;
  padding: 3px 9px 3px 3px; border-radius: 6px;
  background: color-mix(in srgb, var(--color-jade-950) 86%, transparent);
  border: 1px solid var(--color-mist-600);
  color: var(--color-parchment-100); font-size: 12px; white-space: nowrap;
  transition: border-color .3s, box-shadow .3s;
}
.seat.active .plate { border-color: var(--color-gold-300); box-shadow: 0 0 14px color-mix(in srgb, var(--color-gold-300) 55%, transparent); }
.seat.won .plate { border-color: var(--color-jade-300); box-shadow: 0 0 14px color-mix(in srgb, var(--color-jade-300) 55%, transparent); }
.seat.out { opacity: .45; filter: grayscale(1); }
.dot {
  width: 22px; height: 22px; border-radius: 50%;
  display: grid; place-items: center; font-size: 10px; font-weight: 700; color: var(--color-white);
}
.name { font-weight: 600; }
.plate.away { border-color: var(--color-mist-500); border-style: dashed; }
.plate.away .dot { font-size: 13px; }
.ai-tag {
  margin-left: 5px; padding: 0 5px; border-radius: 4px;
  background: var(--color-mist-700); color: var(--color-mist-300); font-size: 9px; font-weight: 800; letter-spacing: .5px;
  vertical-align: middle;
}
/* Jauge d'ivresse : 6 cases qui se remplissent (couleur de plus en plus grave vers le coma) */
.drunk { display: flex; gap: 2px; }
.drunk .cell {
  width: 7px; height: 11px; border-radius: 2px;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 40%, transparent);
  background: color-mix(in srgb, var(--color-white) 8%, transparent);
}
.drunk .cell.on:nth-child(-n+2) { background: var(--color-gold-300); border-color: var(--color-gold-300); }
.drunk .cell.on:nth-child(n+3):nth-child(-n+4) { background: var(--color-ember-300); border-color: var(--color-ember-300); }
.drunk .cell.on:nth-child(5) { background: var(--color-ruby-400); border-color: var(--color-ruby-300); }
.drunk .cell.on:nth-child(6) { background: var(--color-ruby-600); border-color: var(--color-ruby-300); }
.dealer {
  width: 16px; height: 16px; border-radius: 50%;
  background: var(--color-gold-300); color: var(--color-jade-950); font-size: 10px; font-weight: 800;
  display: grid; place-items: center;
}
.bet {
  font-size: 11px; padding: 1px 8px; border-radius: 10px;
  background: color-mix(in srgb, var(--color-jade-950) 80%, transparent); color: var(--color-gold-300);
}

.arrow, .recenter { display: none; }
@media (max-width: 820px), (pointer: coarse) {
  .arrow {
    display: grid; place-items: center;
    position: absolute; top: 50%; transform: translateY(-50%);
    width: 50px; height: 80px;
    font-size: 46px; line-height: 1;
    color: var(--color-gold-300);
    background: color-mix(in srgb, var(--color-ink-950) 45%, transparent);
    border: none; outline: none;
    border-radius: 14px;
    touch-action: none;
    z-index: 5;
    /* maintien du doigt : ne pas sélectionner « ‹ › » ni ouvrir la bulle copier/coller */
    -webkit-user-select: none;
    user-select: none;
    -webkit-touch-callout: none;
    -webkit-tap-highlight-color: transparent;
  }
  .arrow:active { background: color-mix(in srgb, var(--color-ink-600) 60%, transparent); }
  .arrow { transition: opacity .25s; }
  .arrow.faded { opacity: 0; pointer-events: none; }
  .arrow.left { left: max(8px, env(safe-area-inset-left)); }
  .arrow.right { right: max(8px, env(safe-area-inset-right)); }
  .recenter {
    display: grid; place-items: center;
    position: absolute;
    right: max(10px, env(safe-area-inset-right));
    top: calc(max(14px, env(safe-area-inset-top)) + 56px);
    width: 36px; height: 36px; border-radius: 50%;
    font-size: 18px; color: var(--color-gold-300);
    background: color-mix(in srgb, var(--color-ink-950) 50%, transparent);
    border: none;
    z-index: 5;
  }
  .plate { font-size: 10px; }
  .dot { width: 18px; height: 18px; font-size: 9px; }
  .bet { font-size: 10px; }
  .drunk .cell { width: 6px; height: 9px; }
}
</style>
