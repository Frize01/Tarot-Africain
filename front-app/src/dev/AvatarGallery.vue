<script setup lang="ts">
/**
 * Banc d'essai (dev, /dev/3d?mode=persos) : les personnages côte à côte, de face.
 *   &perso=baron  un seul personnage, en gros plan
 *   &humeur=smile expression affichée
 *   &varier=hair  toutes les variantes d'un élément (id de lookSlots), côte à côte
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import * as THREE from 'three'
import { Avatar } from '@/core/three/avatar'
import { PRESETS, presetLook, type AvatarLook, type Expression } from '@/core/three/characters'
import { LOOK_SLOTS } from '@/composables/lookSlots'
import { buildChair, FLOOR_Y } from '@/core/three/table'
import { cardFactory, type CardObject } from '@/core/three/cards'
import { cardTexture } from '@/modules/tarot_africain/3d/three/textures'

const route = useRoute()
const mount = ref<HTMLDivElement | null>(null)
let renderer: THREE.WebGLRenderer
let raf = 0

onMounted(() => {
  const el = mount.value!
  renderer = new THREE.WebGLRenderer({ antialias: true })
  renderer.setPixelRatio(Math.min(devicePixelRatio, 2))
  renderer.setSize(el.clientWidth, el.clientHeight)
  renderer.toneMapping = THREE.ACESFilmicToneMapping
  renderer.toneMappingExposure = .9
  renderer.shadowMap.enabled = true
  el.appendChild(renderer.domElement)
  const scene = new THREE.Scene()
  scene.background = new THREE.Color('#1a1410')
  scene.add(new THREE.HemisphereLight('#e8d8c0', '#30241a', 1.2))
  const key = new THREE.DirectionalLight('#fff0dc', 2.2)
  key.position.set(-2, 4, -4)
  key.castShadow = true
  key.shadow.bias = -.0005
  key.shadow.normalBias = .02
  scene.add(key)
  const fill = new THREE.DirectionalLight('#a8c4e0', .6)
  fill.position.set(3, 1, -2)
  scene.add(fill)

  const only = route.query.perso as string | undefined
  const mood = route.query.humeur as Expression | undefined
  const slot = LOOK_SLOTS.find((s) => s.id === route.query.varier)
  let looks: AvatarLook[]
  if (slot) {
    // les autres paramètres d'URL qui portent le nom d'un champ du look le fixent (ex. &hat=aucun)
    const base: AvatarLook = { ...presetLook(only ?? 'baron') }
    for (const [k, v] of Object.entries(route.query)) {
      if (k in base && typeof v === 'string') (base as Record<string, unknown>)[k] = v === 'true' ? true : v === 'false' ? false : v
    }
    looks = slot.options.map((o) => slot.apply(base, o.value))
  } else {
    looks = (only ? PRESETS.filter((c) => c.id === only) : PRESETS).map((c) => presetLook(c.id))
  }
  const list = looks
  const avatars = looks.map((look, i) => {
    const a = new Avatar(look)
    const x = (i - (list.length - 1) / 2) * .62
    a.root.position.x = x
    const chair = buildChair()
    chair.position.set(x, FLOOR_Y, 0)
    scene.add(a.root, chair)
    if (mood) a.setExpression(mood)
    return a
  })
  // ?cartes=3 : chaque personnage tient des cartes (dos), ?cartes=1 : manche à une carte (face visible)
  const { createCard } = cardFactory(cardTexture)
  const count = Number(route.query.cartes ?? 0)
  const hands: CardObject[][] = avatars.map((_, i) => Array.from({ length: count }, (_, k) => {
    const c = createCard(count === 1 ? String(5 + i) : `X${i}${k}`)
    scene.add(c)
    return c
  }))
  const single = list.length === 1
  const camera = new THREE.PerspectiveCamera(single ? 22 : 30, el.clientWidth / el.clientHeight, .05, 50)
  // caméra face aux personnages (ils regardent vers −Z) ; ?dos=1 pour les voir de dos
  const back = route.query.dos === '1' ? -1 : 1
  if (slot) {
    // gros plan sur les têtes et les bustes : la distance suit la largeur de la rangée
    const width = list.length * .62 / camera.aspect
    camera.position.set(0, .45, -Math.max(1.6, width * 1.9) * back)
    camera.lookAt(0, .3, 0)
  } else {
    camera.position.set(0, .45, -(single ? 1.6 : 6.2) * back)
    camera.lookAt(0, single ? .38 : .1, 0)
  }
  const clock = new THREE.Clock()
  const loop = () => {
    raf = requestAnimationFrame(loop)
    const dt = clock.getDelta()
    avatars.forEach((a, i) => { a.holdCards(hands[i]!, count === 1, dt, false, clock.elapsedTime); a.update(dt) })
    renderer.render(scene, camera)
  }
  loop()
})
onBeforeUnmount(() => { cancelAnimationFrame(raf); renderer?.dispose() })
</script>

<template>
  <div ref="mount" class="fixed inset-0" />
</template>
