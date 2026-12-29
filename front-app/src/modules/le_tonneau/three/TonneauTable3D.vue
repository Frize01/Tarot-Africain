<script setup lang="ts">
/**
 * Scène 3D du « Tonneau » : même pièce, table ronde, chaises, personnages et vue à la 1re personne
 * que les autres jeux (src/core/three), sans cartes. Un tonneau de poudre (three/keg3d) est posé sur
 * la table devant un joueur ; la vue parente fournit son angle (même repère que la 2D) et le moment
 * de l'explosion. Les personnages suivent le tonneau des yeux et réagissent quand il saute.
 */
import { reactive, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import * as THREE from 'three'
import type { LookSync } from '@/core/three/useLookSync'
import { avatarForSeat, sanitizeLook } from '@/core/three/characters'
import { useAvatarLook } from '@/composables/useAvatarLook'
import { clamp } from '@/core/three/math'
import { getRoom } from '@/core/three/building'
import { buildTable, buildChair, FLOOR_Y } from '@/core/three/table'
import { Avatar, HEAD_LIMITS } from '@/core/three/avatar'
import { FirstPersonRig } from '@/core/three/firstPerson'
import type { Quality3D } from '@/core/settings/usePlayerSettings'
import VIcon from '@/components/VIcon.vue'
import { Keg } from './keg3d'
import type { TonneauSeatPlayer } from '../types'


const props = defineProps<{
  players: TonneauSeatPlayer[]
  me: number
  startLives: number
  /** angle du tonneau, en degrés, repère de la 2D (90 = devant moi, +360/n = joueur suivant à gauche) */
  kegAngle: number
  /** le tonneau vient d'exploser (devant `blastSeat`) */
  exploded: boolean
  blastSeat: number
  /** mèche allumée (pas en fin de partie) */
  lit: boolean
  /** joueurs qui doivent encore choisir (plaque surlignée, comme « à jouer » au Tarot) */
  waiting: boolean[]
  /** choix révélé par siège : '0', '+1' ou '' */
  choices: string[]
  room?: string
  quality?: Quality3D
  lookSync?: LookSync
}>()

const LOOK = { yaw: .85, pitchMin: -.75, pitchMax: .15 }
const CENTER_LOOK = { yaw: 0, pitch: -.36 }
const YAW_SPEED = 1.5
const KEG_R = .8       // distance du tonneau au centre de la table
const SEAT_R = 2.0

const labels = reactive(props.players.map(() => ({ visible: false })))
const seatEls: (HTMLElement | null)[] = []
const seatTransforms = new WeakMap<HTMLElement, string>()
const mount = ref<HTMLDivElement | null>(null)

let renderer: THREE.WebGLRenderer
let scene: THREE.Scene
let camera: THREE.PerspectiveCamera
let clock: THREE.Clock
let raf = 0
let unmounted = false
let fp: FirstPersonRig
let keg: Keg
let seatFov = 64
let shake = 0

type Seat = { angle: number; chair: THREE.Vector3; group: THREE.Group; avatar?: Avatar; label: number }
const seats: Seat[] = []
const look = { ...CENTER_LOOK }
const lookTarget = { ...CENTER_LOOK }
let yawInput = 0
let drag: { x: number; y: number; yaw: number; pitch: number; moved: boolean } | null = null
let blastAt = -1

/** Places réelles (comme le Tarot) : je suis toujours en face, c'est la pièce qui tourne. */
function roomTurn() {
  const n = props.players.length
  return n ? props.me / n * Math.PI * 2 : 0
}
function seatAngle(i: number) {
  const n = props.players.length
  return -((i - props.me + n) % n) / n * Math.PI * 2
}
/** angle 2D (degrés) → angle de la scène (radians) */
const kegSceneAngle = (deg: number) => -(deg - 90) * Math.PI / 180

watch(() => props.exploded, (on) => {
  if (on) {
    keg.explode()
    blastAt = performance.now()
    const s = seats[props.blastSeat]
    if (props.blastSeat === props.me) shake = .9
    else shake = .35
    s?.avatar?.setExpression('surprised')
  } else {
    keg.reset()
    blastAt = -1
  }
})
watch(() => props.lit, (lit) => keg?.setLit(lit))

function init() {
  const el = mount.value!
  const quality = props.quality ?? 'medium'
  renderer = new THREE.WebGLRenderer({ antialias: quality !== 'low' })
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, { low: .75, medium: 1, high: 2 }[quality]))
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

  const L = room.lights
  scene.add(new THREE.HemisphereLight(L.hemisphere.sky, L.hemisphere.ground, L.hemisphere.intensity * .35))
  const key = new THREE.DirectionalLight(L.key.color, L.key.intensity * .35)
  key.position.set(...L.key.position)
  const fill = new THREE.DirectionalLight(L.fill.color, L.fill.intensity * .4)
  fill.position.set(...L.fill.position)
  const roomLights = new THREE.Group()
  roomLights.add(key, fill)
  roomLights.rotation.y = roomTurn()
  scene.add(roomLights)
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

  props.players.forEach((p, i) => {
    const a = seatAngle(i)
    const chair = new THREE.Vector3(Math.sin(a) * SEAT_R, FLOOR_Y, Math.cos(a) * SEAT_R)
    const group = new THREE.Group()
    group.position.set(chair.x, 0, chair.z)
    group.rotation.y = a
    scene.add(group)
    const seat: Seat = { angle: a, chair, group, label: .7 }
    if (i !== props.me) {
      const chairMesh = buildChair()
      chairMesh.position.copy(chair)
      chairMesh.rotation.y = a
      scene.add(chairMesh)
      const avatar = new Avatar(p.look ? sanitizeLook(p.look) : avatarForSeat(i))
      group.add(avatar.root)
      seat.avatar = avatar
      seat.label = avatar.labelHeight
    }
    seats.push(seat)
  })

  const mine = useAvatarLook().look.value
  fp = new FirstPersonRig(mine.skin, mine.coat)
  scene.add(fp.root)

  keg = new Keg()
  keg.root.scale.setScalar(1.05)
  keg.setLit(props.lit)
  scene.add(keg.root)
  if (props.exploded) keg.explode()

  clock = new THREE.Clock()
  if (import.meta.env.DEV) (window as unknown as { __ta3d: unknown }).__ta3d = { look: lookTarget, camera, scene, seats }
  onResize()
  try { renderer.compile(scene, camera) } catch (e) { console.warn('[3d] précompilation des shaders impossible', e) }
  if (unmounted) return
  clock.getDelta()
  loop()
}

function onResize() {
  const mountEl = mount.value
  if (!mountEl || !renderer) return
  const w = mountEl.clientWidth, h = mountEl.clientHeight
  const aspect = w / Math.max(1, h)
  seatFov = Math.min(100, Math.max(64, THREE.MathUtils.radToDeg(2 * Math.atan(Math.tan(THREE.MathUtils.degToRad(28)) / aspect))))
  camera.aspect = aspect
  camera.updateProjectionMatrix()
  CENTER_LOOK.pitch = aspect < 1 ? -.5 : -.36
  if (!drag) lookTarget.pitch = CENTER_LOOK.pitch
  renderer.setSize(w, h)
}

/* ------------------------------------------------------------------ */
const kegPos = new THREE.Vector3()
const headTarget = new THREE.Vector3()
const REMOTE_GAIN = { yaw: 1.3, pitch: 1.8 }

function updateAvatars(dt: number) {
  const sinceBlast = blastAt < 0 ? Infinity : performance.now() - blastAt
  seats.forEach((seat, i) => {
    const av = seat.avatar
    if (!av) return
    const p = props.players[i]!
    av.setAlive(!p.out)
    av.holdCards([], false, dt, false, clock.elapsedTime)
    if (p.out) {
      // éliminé : surpris un instant par l'explosion, puis yeux en croix et tête basse, figé
      av.setExpression(i === props.blastSeat && sinceBlast < 1200 ? 'surprised' : 'ko')
      av.target.yaw = 0
      av.target.pitch = -HEAD_LIMITS.pitchDown
      av.update(dt)
      return
    }
    if (sinceBlast < 2500) av.setExpression(i === props.blastSeat ? 'surprised' : 'smile')
    else av.setExpression(av.defaultExpression)

    const remote = p.away ? undefined : props.lookSync?.get(i)
    av.lookSpeed = remote ? 14 : 6
    if (remote) {
      av.target.yaw = clamp(remote.yaw * REMOTE_GAIN.yaw, -HEAD_LIMITS.yaw, HEAD_LIMITS.yaw)
      av.target.pitch = clamp(-.05 + remote.pitch * REMOTE_GAIN.pitch, -HEAD_LIMITS.pitchUp, HEAD_LIMITS.pitchUp)
    } else {
      // tout le monde surveille le tonneau
      headTarget.copy(kegPos).setY(.15)
      seat.group.worldToLocal(headTarget)
      av.target.yaw = clamp(Math.atan2(-headTarget.x, -headTarget.z), -.8, .8)
      av.target.pitch = clamp(Math.atan2(headTarget.y - .45, Math.hypot(headTarget.x, headTarget.z)), -.5, .1)
    }
    av.update(dt)
  })
}

const seatPos = new THREE.Vector3()
const lookAt = new THREE.Vector3()
function loop() {
  raf = requestAnimationFrame(loop)
  const dt = Math.min(clock.getDelta(), .05)
  const t = clock.elapsedTime

  lookTarget.yaw = clamp(lookTarget.yaw + yawInput * YAW_SPEED * dt, -LOOK.yaw, LOOK.yaw)
  const k = 1 - Math.exp(-dt * 10)
  look.yaw += (lookTarget.yaw - look.yaw) * k
  look.pitch += (lookTarget.pitch - look.pitch) * k

  // tonneau : sur un cercle autour du centre, tourné vers le joueur devant qui il se trouve
  const a = kegSceneAngle(props.kegAngle)
  kegPos.set(Math.sin(a) * KEG_R, 0, Math.cos(a) * KEG_R)
  keg.root.position.copy(kegPos)
  keg.root.rotation.y = a + Math.PI / 2
  keg.update(dt)

  shake = Math.max(0, shake - dt * 1.4)
  const sx = shake ? (Math.random() - .5) * .03 * shake : 0
  const sy = shake ? (Math.random() - .5) * .03 * shake : 0
  seatPos.set(sx, .51 + Math.sin(t * .7) * .003 + sy, 2.035)
  lookAt.set(-Math.sin(look.yaw) * Math.cos(look.pitch), Math.sin(look.pitch), -Math.cos(look.yaw) * Math.cos(look.pitch)).add(seatPos)
  camera.position.copy(seatPos)
  camera.lookAt(lookAt)
  if (Math.abs(camera.fov - seatFov) > 1e-3) { camera.fov = seatFov; camera.updateProjectionMatrix() }

  props.lookSync?.publish(look.yaw, look.pitch - CENTER_LOOK.pitch)

  fp.update([], null, false, dt, 0)
  updateAvatars(dt)
  updateLabels()
  renderer.render(scene, camera)
}

/* ------------------------------------------------------------------ */
const tmpV = new THREE.Vector3()
function updateLabels() {
  const w = renderer.domElement.clientWidth
  const h = renderer.domElement.clientHeight
  seats.forEach((seat, i) => {
    if (i === props.me) return
    tmpV.set(seat.chair.x, seat.label + .06, seat.chair.z).project(camera)
    const nx = THREE.MathUtils.clamp((tmpV.x + 1) / 2, 0, 1)
    const visible = tmpV.z < 1 && Math.abs(tmpV.x) < 1.05 && Math.abs(tmpV.y) < 1.1
    if (labels[i]!.visible !== visible) labels[i]!.visible = visible
    const el = seatEls[i]
    if (!el || !visible) return
    const x = Math.round(nx * w)
    const y = Math.round(THREE.MathUtils.clamp((1 - tmpV.y) / 2, .06, .94) * h)
    const transform = `translate(${x}px, ${y}px) translate(${Math.round(-nx * 100)}%, -100%)`
    if (seatTransforms.get(el) !== transform) {
      seatTransforms.set(el, transform)
      el.style.transform = transform
    }
  })
}

/* ------------------------------------------------------------------ */
function onPointerDown(e: PointerEvent) {
  drag = { x: e.clientX, y: e.clientY, yaw: lookTarget.yaw, pitch: lookTarget.pitch, moved: false }
  renderer.domElement.setPointerCapture(e.pointerId)
}
function onPointerMove(e: PointerEvent) {
  if (!drag) return
  const dx = e.clientX - drag.x, dy = e.clientY - drag.y
  if (dx * dx + dy * dy >= 36) drag.moved = true
  if (drag.moved) {
    lookTarget.yaw = clamp(drag.yaw - dx * .0034, -LOOK.yaw, LOOK.yaw)
    lookTarget.pitch = clamp(drag.pitch + dy * .0028, LOOK.pitchMin, LOOK.pitchMax)
  }
}
function onPointerUp() { drag = null }
function onKey(e: KeyboardEvent, down: boolean) {
  if (e.key === 'ArrowLeft' || e.key === 'q') yawInput = down ? 1 : yawInput === 1 ? 0 : yawInput
  if (e.key === 'ArrowRight' || e.key === 'd') yawInput = down ? -1 : yawInput === -1 ? 0 : yawInput
}
const onKeyDown = (e: KeyboardEvent) => onKey(e, true)
const onKeyUp = (e: KeyboardEvent) => onKey(e, false)
const startTurnCam = (dir: number) => { yawInput = -dir }
const stopTurnCam = () => { yawInput = 0 }
const recenter = () => { lookTarget.yaw = CENTER_LOOK.yaw; lookTarget.pitch = CENTER_LOOK.pitch }
const initials = (name: string) => name.slice(0, 2).toUpperCase()

onMounted(() => {
  init()
  const el = renderer.domElement
  el.addEventListener('pointerdown', onPointerDown)
  el.addEventListener('pointermove', onPointerMove)
  el.addEventListener('pointerup', onPointerUp)
  el.addEventListener('pointercancel', onPointerUp)
  window.addEventListener('resize', onResize)
  window.addEventListener('keydown', onKeyDown)
  window.addEventListener('keyup', onKeyUp)
})

onBeforeUnmount(() => {
  unmounted = true
  cancelAnimationFrame(raf)
  window.removeEventListener('resize', onResize)
  window.removeEventListener('keydown', onKeyDown)
  window.removeEventListener('keyup', onKeyUp)
  seats.forEach((s) => s.avatar?.dispose())
  keg?.dispose()
  const geometries = new Set<THREE.BufferGeometry>()
  const materials = new Set<THREE.Material>()
  scene.traverse((o) => {
    const mesh = o as THREE.Mesh
    if (mesh.geometry) geometries.add(mesh.geometry)
    if (mesh.material) (Array.isArray(mesh.material) ? mesh.material : [mesh.material]).forEach((m) => materials.add(m))
    if ((o as THREE.Light).isLight) (o as THREE.Light).dispose()
  })
  materials.forEach((m) => {
    for (const value of Object.values(m)) if (value instanceof THREE.Texture) value.dispose()
    m.dispose()
  })
  geometries.forEach((g) => g.dispose())
  scene.clear()
  seats.length = 0
  renderer.dispose()
  renderer.forceContextLoss()
  renderer.domElement.remove()
})
</script>

<template>
  <div class="table3d">
    <div ref="mount" class="canvas" />
    <div class="vignette" />

    <template v-for="(p, i) in players" :key="p.id">
      <div
        v-if="i !== me"
        v-show="labels[i]!.visible"
        :ref="(el) => (seatEls[i] = el as HTMLElement | null)"
        class="seat" :class="{ active: waiting[i], out: p.out, hit: i === blastSeat && exploded }"
      >
        <!-- choix révélé : au-dessus du joueur -->
        <span v-if="choices[i]" class="choice" :class="{ plus: choices[i] === '+1' }">{{ choices[i] }}</span>
        <div class="plate" :class="{ away: p.away }">
          <span class="dot" :style="{ background: p.away ? 'var(--color-mist-700)' : p.color }"><VIcon v-if="p.away" name="robot" /><template v-else>{{ initials(p.name) }}</template></span>
          <span class="name">{{ p.name }}<span v-if="p.away && !p.isBot" class="ai-tag">IA</span></span>
        </div>
        <span class="lives" :aria-label="`${p.lives} vie(s)`">
          <i v-for="k in startLives" :key="k" :class="{ on: k <= p.lives }" />
        </span>
      </div>
    </template>

    <button
      class="arrow left" aria-label="Tourner à gauche"
      @pointerdown.prevent="startTurnCam(-1)" @pointerup="stopTurnCam"
      @pointerleave="stopTurnCam" @pointercancel="stopTurnCam" @contextmenu.prevent
    ><VIcon name="chevron-left" /></button>
    <button
      class="arrow right" aria-label="Tourner à droite"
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
.seat { position: absolute; left: 0; top: 0; display: flex; flex-direction: column; align-items: center; gap: 3px; pointer-events: none; }
.plate {
  display: flex; align-items: center; gap: 6px;
  padding: 3px 9px 3px 3px; border-radius: 6px;
  background: color-mix(in srgb, var(--color-jade-950) 86%, transparent);
  border: 1px solid var(--color-mist-600);
  color: var(--color-parchment-100); font-size: 12px; white-space: nowrap;
}
.plate { transition: border-color .3s, box-shadow .3s; }
.seat.active .plate { border-color: var(--color-gold-300); box-shadow: 0 0 14px color-mix(in srgb, var(--color-gold-300) 55%, transparent); }
.plate.away { border-color: var(--color-mist-500); border-style: dashed; }
.plate.away .dot { font-size: 13px; }
.ai-tag {
  margin-left: 5px; padding: 0 5px; border-radius: 4px;
  background: var(--color-mist-700); color: var(--color-mist-300); font-size: 9px; font-weight: 800; letter-spacing: .5px; vertical-align: middle;
}
.choice {
  min-width: 38px; padding: 1px 10px; border-radius: 999px; text-align: center;
  font-size: 17px; font-weight: 800; line-height: 1.3;
  background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500)); color: var(--color-ink-900);
  border: 1.5px solid #3a2414; box-shadow: 0 3px 8px rgba(0, 0, 0, .5);
  animation: choice-in .25s cubic-bezier(.3, 1.6, .5, 1);
}
.choice.plus { background: linear-gradient(180deg, var(--color-ember-200, #ffd2a1), var(--color-ember-400, #f39a3d)); }
@keyframes choice-in { from { opacity: 0; transform: translateY(6px) scale(.5); } }
.seat.out { opacity: .45; filter: grayscale(1); }
.seat.hit .plate { border-color: var(--color-ember-300, #ffb35c); box-shadow: 0 0 14px color-mix(in srgb, var(--color-ember-300, #ffb35c) 60%, transparent); }
.dot { width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; font-size: 10px; font-weight: 700; color: var(--color-white); }
.name { font-weight: 600; }
.lives { display: flex; gap: 2px; }
.lives i {
  width: 9px; height: 9px; -webkit-mask: url('@/assets/icons/heart.svg') center / contain no-repeat; mask: url('@/assets/icons/heart.svg') center / contain no-repeat;
  background: rgba(255, 255, 255, .2);
}
.lives i.on { background: var(--color-ruby-400, #e0485a); }

.arrow, .recenter { display: none; }
@media (max-width: 820px), (pointer: coarse) {
  .arrow {
    display: grid; place-items: center; position: absolute; top: 50%; transform: translateY(-50%);
    width: 50px; height: 80px; font-size: 46px; line-height: 1; color: var(--color-gold-300);
    background: color-mix(in srgb, var(--color-ink-950) 45%, transparent);
    border: none; outline: none; border-radius: 14px; touch-action: none; z-index: 5;
    -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; -webkit-tap-highlight-color: transparent;
  }
  .arrow.left { left: max(8px, env(safe-area-inset-left)); }
  .arrow.right { right: max(8px, env(safe-area-inset-right)); }
  .recenter {
    display: grid; place-items: center; position: absolute;
    right: max(10px, env(safe-area-inset-right)); top: calc(max(14px, env(safe-area-inset-top)) + 56px);
    width: 36px; height: 36px; border-radius: 50%; font-size: 18px; color: var(--color-gold-300);
    background: color-mix(in srgb, var(--color-ink-950) 50%, transparent); border: none; z-index: 5;
  }
  .plate { font-size: 10px; }
  .dot { width: 18px; height: 18px; font-size: 9px; }
}
</style>
