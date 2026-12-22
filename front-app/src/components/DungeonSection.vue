<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import HeroSection from '@/components/HeroSection.vue'
import DungeonTorches from '@/components/DungeonTorches.vue'
import DungeonDoor from '@/components/DungeonDoor.vue'
import { useBreakpoint } from '@/composables/useBreakpoint'
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import { drawCurtain, liftCurtain } from '@/composables/pageCurtain'
import { lockNavigation, releaseNavigation } from '@/composables/pagePassage'
import dungeon from '@/assets/images/dungeon/dungeon.webp'
import dungeon_large from '@/assets/images/dungeon/dungeon-large.webp'
import dungeon_small from '@/assets/images/dungeon/dungeon-small.webp'

/** Bords assombris : un dégradé depuis le noir sur chaque côté demandé. */
withDefaults(
  defineProps<{
    topFade?: boolean
    bottomFade?: boolean
    leftFade?: boolean
    rightFade?: boolean
    /** profondeur des dégradés (toute longueur CSS) */
    fadeSize?: string
    lazy?: boolean
    /** porte cliquable : on la pousse pour entrer dans la galerie des jeux (/jeux) */
    door?: boolean
  }>(),
  {
    topFade: false,
    bottomFade: false,
    leftFade: false,
    rightFade: false,
    fadeSize: '10rem',
    lazy: false,
    door: false,
  }
)

/*
 * Entrée dans la galerie : une copie de la scène (image, torches, porte) se pose exactement
 * par-dessus la section, au-dessus de tout le reste de la page (navbar, rochers…) ; on s'approche
 * de la porte, elle s'ouvre, la lumière monte, puis fondu au noir : un rideau noir (pageCurtain)
 * couvre le changement de page et la galerie le lève.
 */
/** torches allumées (rallumées à chaque chargement) ; partagées avec la copie de l'entrée */
const torchesLit = ref([true, true])

const router = useRouter()
const { isMobile } = useBreakpoint()
const GALLERY = '/jeux'
const DURATION = 2000 // ms
const OPEN_AT = 380 // ms : les battants commencent à pivoter

const section = ref<InstanceType<typeof HeroSection> | null>(null)
const stage = ref<HTMLElement | null>(null)
const veil = ref<HTMLElement | null>(null)
const blackout = ref<HTMLElement | null>(null)
const entrance = ref<{ box: DOMRect; door: DOMRect } | null>(null)
const doorOpen = ref(false)
const doorRef = ref<InstanceType<typeof DungeonDoor> | null>(null)

/** Entrée par la porte lancée d'ailleurs (bouton « Voir les jeux ») : même animation qu'un clic sur elle. */
function enterDoor() { enter() }
defineExpose({ enterDoor, leaveGallery, doorDistance: () => Math.abs(doorDelta()) })

/** Défilement qui amène la porte entièrement à l'écran (0 si elle y est déjà). */
function doorDelta(): number {
  const r = doorRef.value?.rect()
  if (!r) return 0
  const vh = window.innerHeight
  const top = Math.min(110, vh * 0.15)
  const bottom = vh * 0.06
  let delta = 0
  if (r.bottom > vh - bottom) delta = r.bottom - (vh - bottom)
  if (r.top - delta < top) delta = r.top - top
  // porte plus haute que la place disponible : centrée dans cette place
  if (r.height > vh - top - bottom) delta = r.top + r.height / 2 - (top + (vh - top - bottom) / 2)
  return delta
}

/**
 * Avant d'entrer, la porte doit être entièrement à l'écran : on fait défiler la page juste ce qu'il
 * faut, en douceur (marges : la navbar en haut, un peu d'air en bas). Résolu une fois arrivé.
 */
function revealDoor(): Promise<void> {
  const delta = doorDelta()
  if (Math.abs(delta) < 2) return Promise.resolve()

  const start = window.scrollY
  const duration = Math.min(800, Math.max(400, Math.abs(delta) * 1.4)) // ms
  const ease = (t: number) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2) // easeInOutCubic
  return new Promise((resolve) => {
    const t0 = performance.now()
    const step = (now: number) => {
      const t = Math.min(1, (now - t0) / duration)
      window.scrollTo(0, start + delta * ease(t))
      if (t < 1) requestAnimationFrame(step)
      else resolve()
    }
    requestAnimationFrame(step)
  })
}

let busy = false
async function enter() {
  const el = section.value?.$el as HTMLElement | undefined
  if (busy) return
  if (!el || !doorRef.value?.rect() || reducedMotion()) { router.push(GALLERY); return }
  busy = true
  lockNavigation(GALLERY)

  await revealDoor()
  const door = doorRef.value?.rect()
  if (!door) { busy = false; router.push(GALLERY); return }
  entrance.value = { box: el.getBoundingClientRect(), door }
  doorOpen.value = false
  await nextTick()
  if (!stage.value || !veil.value || !blackout.value) { busy = false; router.push(GALLERY); return }

  const { box } = entrance.value
  const vw = window.innerWidth
  const vh = window.innerHeight
  // centre de la porte : origine du zoom (repère de la copie) et point amené au centre de l'écran
  const cx = door.left + door.width / 2
  const cy = door.top + door.height / 2
  const dx = vw / 2 - cx
  const dy = vh / 2 - cy
  // au bout du zoom, l'embrasure déborde largement de l'écran : on passe la porte
  const zoom = Math.max(vw / door.width, vh / door.height) * 1.35
  stage.value.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`

  const fill = 'forwards' as const
  stage.value.animate([
    { opacity: 0, transform: 'translate(0, 0) scale(1)' },
    { opacity: 1, offset: 0.08, transform: 'translate(0, 0) scale(1.02)' },
    { opacity: 1, offset: 0.4, transform: `translate(${dx * 0.45}px, ${dy * 0.45}px) scale(1.35)` },
    { opacity: 1, transform: `translate(${dx}px, ${dy}px) scale(${zoom})` },
  ], { duration: DURATION, easing: 'cubic-bezier(0.5, 0, 0.75, 0.6)', fill })
  // le regard se resserre sur la porte
  veil.value.style.setProperty('--cx', `${cx}px`)
  veil.value.style.setProperty('--cy', `${cy}px`)
  veil.value.animate([{ opacity: 0 }, { opacity: 1, offset: 0.35 }, { opacity: 0.6 }], { duration: DURATION, fill })
  // et le noir, juste avant d'entrer
  const end = blackout.value.animate(
    [{ opacity: 0 }, { opacity: 0, offset: 0.72 }, { opacity: 1 }],
    { duration: DURATION, easing: 'ease-in', fill },
  )
  window.setTimeout(() => { doorOpen.value = true }, OPEN_AT)

  await end.finished
  // rideau noir hors de la page : il masque le changement de page (fondu, retour en haut) ; la
  // galerie le lève une fois affichée
  drawCurtain()
  // navigation refusée (garde de route…) : on rend la page
  const failure = await router.push({ path: GALLERY, state: { fromDoor: true } }).catch((e: unknown) => e)
  if (failure) {
    entrance.value = null
    busy = false
    releaseNavigation()
    liftCurtain(0)
  }
}

/**
 * Retour de la galerie par la porte (l'inverse de l'entrée) : sous le rideau noir, la page se place
 * sur le cachot ; la copie de la scène part collée à la porte grande ouverte, puis on recule, le
 * noir se dissipe et la porte se referme derrière nous.
 */
async function leaveGallery() {
  const el = section.value?.$el as HTMLElement | undefined
  if (!el || !doorRef.value) { liftCurtain(500, 0); return }
  // la page vient d'être affichée : on attend sa mise en page, puis on se place devant la porte
  await nextTick()
  await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)))
  window.scrollBy(0, doorDelta())
  const door = doorRef.value.rect()
  if (!door) { liftCurtain(500, 0); return }
  entrance.value = { box: el.getBoundingClientRect(), door }
  doorOpen.value = true
  await nextTick()
  if (!stage.value || !veil.value || !blackout.value) { entrance.value = null; doorOpen.value = false; liftCurtain(500, 0); return }
  const img = stage.value.querySelector('img')
  await img?.decode().catch(() => {})

  const { box } = entrance.value
  const vw = window.innerWidth
  const vh = window.innerHeight
  const cx = door.left + door.width / 2
  const cy = door.top + door.height / 2
  const dx = vw / 2 - cx
  const dy = vh / 2 - cy
  const zoom = Math.max(vw / door.width, vh / door.height) * 1.35
  stage.value.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const back = 1900 // ms
  const fill = 'forwards' as const
  const anim = stage.value.animate([
    { opacity: 1, transform: `translate(${dx}px, ${dy}px) scale(${zoom})` },
    { opacity: 1, offset: 0.6, transform: `translate(${dx * 0.45}px, ${dy * 0.45}px) scale(1.35)` },
    { opacity: 1, offset: 0.86, transform: 'translate(0, 0) scale(1)' },
    // revenue en place, la copie s'efface sur la vraie page (rochers, navbar… y réapparaissent en douceur)
    { opacity: 0, transform: 'translate(0, 0) scale(1)' },
  ], { duration: back, easing: 'cubic-bezier(0.25, 0.7, 0.3, 1)', fill })
  veil.value.style.setProperty('--cx', `${cx}px`)
  veil.value.style.setProperty('--cy', `${cy}px`)
  veil.value.animate([{ opacity: 0.6 }, { opacity: 1, offset: 0.4 }, { opacity: 0 }], { duration: back, fill })
  blackout.value.animate([{ opacity: 1 }, { opacity: 0, offset: 0.3 }, { opacity: 0 }], { duration: back, easing: 'ease-out', fill })
  liftCurtain(150, 0)
  // la porte se referme une fois qu'on a reculé d'un pas
  window.setTimeout(() => { doorOpen.value = false }, back * 0.45)
  await anim.finished.catch(() => {})
  entrance.value = null
}
</script>

<template>
  <HeroSection
    ref="section"
    :image="dungeon"
    :image-mobile="dungeon_small"
    :image-desktop="dungeon_large"
    :lazy="lazy">

    <!-- Torches qui brûlent (flamme animée + lumière sur les murs) ; un clic les éteint / rallume -->
    <DungeonTorches v-model:lit="torchesLit" interactive />

    <!-- Porte : on la pousse pour entrer dans la galerie -->
    <DungeonDoor v-if="door" ref="doorRef" interactive class="z-20" @enter="enter()" />

    <!-- Bords assombris (au-dessus de l'image, sous le contenu) -->
    <div v-if="topFade" class="pointer-events-none absolute top-0 inset-x-0 bg-gradient-to-b from-black to-transparent" :style="{ height: fadeSize }" />
    <div v-if="bottomFade" class="pointer-events-none absolute bottom-0 inset-x-0 bg-gradient-to-t from-black to-transparent" :style="{ height: fadeSize }" />
    <div v-if="leftFade" class="pointer-events-none absolute left-0 inset-y-0 bg-gradient-to-r from-black to-transparent" :style="{ width: fadeSize }" />
    <div v-if="rightFade" class="pointer-events-none absolute right-0 inset-y-0 bg-gradient-to-l from-black to-transparent" :style="{ width: fadeSize }" />
    <slot />

    <!-- Entrée dans la galerie : copie de la scène, au-dessus de toute la page -->
    <Teleport to="body">
      <div v-if="entrance" class="door-entrance">
        <div
          ref="stage"
          class="door-entrance__stage"
          :style="{ left: `${entrance.box.left}px`, top: `${entrance.box.top}px`, width: `${entrance.box.width}px`, height: `${entrance.box.height}px` }"
        >
          <img :src="isMobile ? dungeon_small : dungeon_large" alt="" class="door-entrance__img" />
          <DungeonTorches :lit="torchesLit" />
          <DungeonDoor :open="doorOpen" />
          <!-- mêmes bords assombris que la section : rien n'apparaît d'un coup quand la copie s'efface -->
          <div v-if="topFade" class="pointer-events-none absolute top-0 inset-x-0 bg-gradient-to-b from-black to-transparent" :style="{ height: fadeSize }" />
          <div v-if="bottomFade" class="pointer-events-none absolute bottom-0 inset-x-0 bg-gradient-to-t from-black to-transparent" :style="{ height: fadeSize }" />
          <div v-if="leftFade" class="pointer-events-none absolute left-0 inset-y-0 bg-gradient-to-r from-black to-transparent" :style="{ width: fadeSize }" />
          <div v-if="rightFade" class="pointer-events-none absolute right-0 inset-y-0 bg-gradient-to-l from-black to-transparent" :style="{ width: fadeSize }" />
        </div>
        <div ref="veil" class="door-entrance__veil" />
        <div ref="blackout" class="door-entrance__blackout" />
      </div>
    </Teleport>
  </HeroSection>
</template>

<style scoped>
.door-entrance {
  position: fixed;
  inset: 0;
  z-index: 200;
  overflow: hidden;
  cursor: wait;
}
.door-entrance__stage {
  position: absolute;
  overflow: hidden;
  opacity: 0;
  will-change: transform;
}
.door-entrance__img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
}
.door-entrance__veil,
.door-entrance__blackout {
  position: absolute;
  inset: 0;
  pointer-events: none;
  opacity: 0;
}
.door-entrance__veil {
  background: radial-gradient(circle at var(--cx, 50%) var(--cy, 50%),
    transparent 0 12%,
    color-mix(in srgb, var(--color-black) 55%, transparent) 38%,
    var(--color-black) 75%);
}
.door-entrance__blackout { background: var(--color-black); }
</style>
