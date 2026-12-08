<script setup lang="ts">
/**
 * Buste 3D du joueur dans le miroir de la crypte (chargé à la demande : three.js n'est
 * téléchargé qu'au premier clic sur le miroir). Le personnage suit le pointeur du regard ;
 * un glissement horizontal (souris ou doigt) le fait pivoter. Il est reconstruit à chaque
 * changement d'apparence.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import * as THREE from 'three'
import { Avatar } from '@/core/three/avatar'
import type { AvatarLook } from '@/core/three/characters'
import type { MirrorFocus } from '@/composables/lookSlots'
import { reducedMotion } from '@/core/settings/usePlayerSettings'

const props = defineProps<{
  look: AvatarLook
  focus?: MirrorFocus
  /** recul de la caméra (1 = cadrage normal, plus grand = plus loin) */
  distance?: number
}>()
const emit = defineEmits<{ ready: [] }>()

const mount = ref<HTMLDivElement | null>(null)
const shown = ref(false)
let renderer: THREE.WebGLRenderer | null = null
let scene: THREE.Scene
let camera: THREE.PerspectiveCamera
let avatar: Avatar | null = null
let raf = 0
let visible = true
let observer: IntersectionObserver | null = null
let resizer: ResizeObserver | null = null
const clock = new THREE.Clock()
/* cadrages de la caméra : tout le buste, gros plan sur la tête (chapeau, coiffure, visage),
   ou plan reculé sur la tenue (veste, boutons, carrure) */
const FRAMES = {
  bust: { pos: new THREE.Vector3(0, .5, 2.15), at: new THREE.Vector3(0, .36, 0) },
  head: { pos: new THREE.Vector3(0, .56, 1.85), at: new THREE.Vector3(0, .46, 0) },
  torso: { pos: new THREE.Vector3(0, .42, 3.05), at: new THREE.Vector3(0, .23, 0) },
}
const camAt = FRAMES.bust.at.clone()
const camPos = new THREE.Vector3()

/* orientation du personnage : glissement (yaw), retour doux vers la face quand on lâche */
let spin = 0
let spinTarget = 0
let drag: { x: number; spin: number; id: number } | null = null
const pointer = { x: 0, y: 0, active: false }

function build(look: AvatarLook) {
  if (avatar) { scene.remove(avatar.root); avatar.dispose() }
  avatar = new Avatar(look)
  avatar.root.rotation.y = Math.PI + spin // de face : le personnage regarde vers −Z, la caméra est en +Z
  scene.add(avatar.root)
}

function resize() {
  const el = mount.value
  if (!el || !renderer) return
  const w = el.clientWidth, h = el.clientHeight
  renderer.setSize(w, h, false)
  camera.aspect = w / Math.max(1, h)
  camera.updateProjectionMatrix()
}

function loop() {
  raf = requestAnimationFrame(loop)
  if (!visible || !renderer || !avatar) return
  const dt = Math.min(clock.getDelta(), .05)
  const t = clock.elapsedTime
  if (!drag) spinTarget *= 1 - Math.min(1, dt * 1.5)
  spin += (spinTarget - spin) * Math.min(1, dt * 10)
  const sway = reducedMotion() ? 0 : Math.sin(t * .6) * .05
  avatar.root.rotation.y = Math.PI + spin + sway
  // regard : vers le pointeur s'il survole la page, sinon droit devant
  avatar.target.yaw = pointer.active ? pointer.x * .7 : 0
  avatar.target.pitch = pointer.active ? -pointer.y * .35 : -.03
  avatar.update(dt)
  const f = FRAMES[props.focus ?? 'bust']
  const k = Math.min(1, dt * 4)
  // recul le long de l'axe caméra → cible
  camPos.subVectors(f.pos, f.at).multiplyScalar(props.distance ?? 1).add(f.at)
  camera.position.lerp(camPos, k)
  camAt.lerp(f.at, k)
  camera.lookAt(camAt)
  renderer.render(scene, camera)
  if (!shown.value) { shown.value = true; emit('ready') }
}

function onWindowPointer(e: PointerEvent) {
  const el = mount.value
  if (!el) return
  const r = el.getBoundingClientRect()
  // position du pointeur relative au visage (≈ au tiers haut du miroir), bornée à ±1
  pointer.x = Math.max(-1, Math.min(1, (e.clientX - (r.left + r.width / 2)) / (window.innerWidth / 2)))
  pointer.y = Math.max(-1, Math.min(1, (e.clientY - (r.top + r.height * .38)) / (window.innerHeight / 2)))
  pointer.active = e.pointerType === 'mouse'
  if (drag && e.pointerId === drag.id) spinTarget = drag.spin + (e.clientX - drag.x) / r.width * Math.PI * 1.6
}
function onDown(e: PointerEvent) { drag = { x: e.clientX, spin: spinTarget, id: e.pointerId } }
function onUp(e: PointerEvent) { if (drag?.id === e.pointerId) drag = null }

onMounted(() => {
  const el = mount.value!
  renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true })
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2))
  renderer.toneMapping = THREE.ACESFilmicToneMapping
  renderer.toneMappingExposure = 1
  el.appendChild(renderer.domElement)

  scene = new THREE.Scene()
  // lumière de crypte : bleu-vert froid en ambiance, une bougie chaude de face, un liseré de brume derrière
  scene.add(new THREE.HemisphereLight('#bcd6d2', '#1b1410', 1.1))
  const key = new THREE.DirectionalLight('#ffd9a8', 2.4)
  key.position.set(-1.2, 1.4, 2)
  scene.add(key)
  const rim = new THREE.DirectionalLight('#8fd0c8', 2.2)
  rim.position.set(1.5, 1.2, -2)
  scene.add(rim)

  camera = new THREE.PerspectiveCamera(24, 1, .05, 20)
  camera.position.set(0, .5, 2.15)
  camera.lookAt(0, .36, 0)

  build(props.look)
  resize()
  resizer = new ResizeObserver(resize)
  resizer.observe(el)
  // pas de rendu quand le miroir est hors de l'écran
  observer = new IntersectionObserver(([entry]) => { visible = !!entry?.isIntersecting })
  observer.observe(el)
  window.addEventListener('pointermove', onWindowPointer, { passive: true })
  window.addEventListener('pointerup', onUp)
  window.addEventListener('pointercancel', onUp)
  clock.getDelta()
  loop()
})

watch(() => props.look, (look) => { if (renderer) build(look) }, { deep: true })

onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  observer?.disconnect()
  resizer?.disconnect()
  window.removeEventListener('pointermove', onWindowPointer)
  window.removeEventListener('pointerup', onUp)
  window.removeEventListener('pointercancel', onUp)
  avatar?.dispose()
  renderer?.dispose()
  renderer?.forceContextLoss()
  renderer = null
})
</script>

<template>
  <!-- touch-action pan-y : un glissement vertical fait toujours défiler la page, l'horizontal fait pivoter -->
  <div
    ref="mount" class="bust absolute inset-0" :class="{ shown }"
    @pointerdown="onDown"
  />
</template>

<style scoped>
.bust { touch-action: pan-y; cursor: grab; opacity: 0; transition: opacity .8s ease; }
.bust:active { cursor: grabbing; }
.bust.shown { opacity: 1; }
.bust :deep(canvas) { display: block; width: 100%; height: 100%; }
</style>
