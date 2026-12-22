<script setup lang="ts">
/**
 * Aperçu 3D d'un cosmétique de l'inventaire, qui tourne lentement sur lui-même : l'objet porté par
 * le personnage du joueur, cadré sur ce qui compte (cf. core/three/cosmeticModel).
 * On peut le faire tourner soi-même (glisser, ou flèches au clavier) ; 3 s sans y toucher, il
 * reprend sa rotation tout seul. Réduit (`still`) : immobile, de face, et on ne peut pas le tourner.
 * Chargé à la demande (three.js) par l'inventaire.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import * as THREE from 'three'
import { cosmeticModel, type CosmeticModel } from '@/core/three/cosmeticModel'
import { addCosmeticLights } from '@/core/three/cosmeticThumbs'
import type { CosmeticItem } from '@/composables/useCosmetics'
import { useAvatarLook } from '@/composables/useAvatarLook'
import { reducedMotion } from '@/core/settings/usePlayerSettings'

/** `palette` : pour une couleur, l'élément sur lequel la montrer (sinon sa 1re palette) ;
 *  `base` : l'objet avec lequel la montrer (ex. la coiffure choisie) */
const props = defineProps<{ item: CosmeticItem; palette?: string | null; base?: CosmeticItem | null; still?: boolean }>()

const mount = ref<HTMLDivElement | null>(null)
let renderer: THREE.WebGLRenderer | null = null
let scene: THREE.Scene
let camera: THREE.PerspectiveCamera
let model: CosmeticModel | null = null
let raf = 0
let resizer: ResizeObserver | null = null
const clock = new THREE.Clock()

/* rotation : automatique, sauf pendant et juste après une prise en main */
const AUTO_SPEED = .55 // rad/s
const IDLE_MS = 3000
let yaw = 0
let spin = 0 // élan (rad/s) laissé par un glissé
let manualUntil = 0
let drag: { id: number; x: number; t: number } | null = null

function touch() { manualUntil = performance.now() + IDLE_MS }

function onDown(e: PointerEvent) {
  if (e.button !== 0 || props.still) return
  drag = { id: e.pointerId, x: e.clientX, t: performance.now() }
  spin = 0
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
  touch()
}
function onMove(e: PointerEvent) {
  if (!drag || e.pointerId !== drag.id) return
  const now = performance.now()
  const d = (e.clientX - drag.x) * .012
  yaw += d
  spin = d / Math.max(.008, (now - drag.t) / 1000)
  drag.x = e.clientX
  drag.t = now
  touch()
}
function onUp(e: PointerEvent) {
  if (!drag || e.pointerId !== drag.id) return
  if (performance.now() - drag.t > 80) spin = 0 // relâché à l'arrêt : pas d'élan
  drag = null
  touch()
}
function onKey(e: KeyboardEvent) {
  if (props.still) return
  if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return
  e.preventDefault()
  yaw += e.key === 'ArrowLeft' ? -.35 : .35
  spin = 0
  touch()
}

function clear() {
  if (!model) return
  scene.remove(model.object)
  model.dispose()
  model = null
}

function build() {
  clear()
  model = cosmeticModel(props.item, useAvatarLook().look.value, props.palette, props.base)
  // trois quarts au départ (et au repos si le mouvement est réduit)
  if (props.still) yaw = 0
  else if (reducedMotion() && performance.now() > manualUntil) yaw = -.6
  model.object.rotation.y = yaw
  scene.add(model.object)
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
  if (!renderer) return
  const dt = Math.min(clock.getDelta(), .05)
  if (model) {
    if (props.still) {
      yaw = 0
      spin = 0
    } else if (!drag) {
      if (spin) {
        yaw += spin * dt
        spin *= Math.exp(-4 * dt)
        if (Math.abs(spin) < .05) spin = 0
      } else if (!reducedMotion() && performance.now() > manualUntil) {
        yaw += dt * AUTO_SPEED
      }
    }
    model.object.rotation.y = yaw
    model.update(dt)
  }
  renderer.render(scene, camera)
}

onMounted(() => {
  const el = mount.value!
  renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true })
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2))
  renderer.toneMapping = THREE.ACESFilmicToneMapping
  el.appendChild(renderer.domElement)
  scene = new THREE.Scene()
  addCosmeticLights(scene)
  camera = new THREE.PerspectiveCamera(30, 1, .05, 20)
  camera.position.set(0, .3, 3.4)
  camera.lookAt(0, 0, 0)
  build()
  resize()
  resizer = new ResizeObserver(resize)
  resizer.observe(el)
  clock.getDelta()
  loop()
})

// réduit : de face ; rétabli : il reprend sa rotation tout de suite
watch(() => props.still, (still) => { drag = null; spin = 0; manualUntil = 0; if (!still) yaw = 0 })

watch(() => [props.item.code, props.palette, props.base?.code], () => { if (renderer) build() })

onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  resizer?.disconnect()
  if (renderer) clear()
  renderer?.dispose()
  renderer?.forceContextLoss()
  renderer = null
})
</script>

<template>
  <div
    ref="mount" class="cosmetic-preview" :class="{ still }" role="img" :tabindex="still ? -1 : 0"
    :aria-label="still ? `Aperçu 3D : ${item.label}` : `Aperçu 3D : ${item.label} (flèches gauche et droite pour le tourner)`"
    @pointerdown="onDown" @pointermove="onMove" @pointerup="onUp" @pointercancel="onUp" @keydown="onKey"
  />
</template>

<style scoped>
.cosmetic-preview { position: relative; width: 100%; height: 100%; cursor: grab; touch-action: pan-y; outline: none; }
.cosmetic-preview:active { cursor: grabbing; }
.cosmetic-preview.still { cursor: default; touch-action: auto; }
.cosmetic-preview:focus-visible { box-shadow: 0 0 0 2px var(--color-gold-300); border-radius: 8px; }
.cosmetic-preview :deep(canvas) { display: block; width: 100%; height: 100%; }
</style>
