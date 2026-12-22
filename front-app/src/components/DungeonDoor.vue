<script setup lang="ts">
/**
 * Porte du cachot, posée sur l'image de HeroSection (object-cover centré), comme les torches :
 * positions relevées dans dungeon-small (mobile) et dungeon-large (sinon).
 *
 * Les deux battants sont découpés dans l'image (vides entre les barreaux transparents) ; derrière,
 * la galerie se devine dans la pénombre et une lumière vacille. Au survol, la porte s'entrouvre ;
 * `open` l'ouvre en grand (cf. DungeonSection, entrée dans la galerie).
 */
import { computed, ref } from 'vue'
import { useBreakpoint } from '@/composables/useBreakpoint'
import SceneFrame from '@/components/scene/SceneFrame.vue'
import { placeRect, type SceneRect, type SceneSize } from '@/components/scene/scene'

import galleryImage from '@/assets/images/gallery/gallery.webp'
import leafLargeLeft from '@/assets/images/dungeon/door/door-large-left.webp'
import leafLargeRight from '@/assets/images/dungeon/door/door-large-right.webp'
import leafSmallLeft from '@/assets/images/dungeon/door/door-small-left.webp'
import leafSmallRight from '@/assets/images/dungeon/door/door-small-right.webp'

withDefaults(defineProps<{
  /** porte grande ouverte */
  open?: boolean
  /** cliquable (sinon simple décor, pour la scène de l'entrée) */
  interactive?: boolean
}>(), { open: false, interactive: false })

/** Clic sur la porte : sa position à l'écran, d'où partira le zoom. */
const emit = defineEmits<{ enter: [rect: DOMRect] }>()

/** Battants dans l'image : la porte (deux battants) et la colonne du milieu où ils se rejoignent. */
const SCENES: Record<'large' | 'small', { size: SceneSize; door: SceneRect; seam: number; leaves: [string, string] }> = {
  large: { size: { w: 1536, h: 1024 }, door: { x: 651, y: 491, w: 271, h: 264 }, seam: 787, leaves: [leafLargeLeft, leafLargeRight] },
  small: { size: { w: 828, h: 1104 }, door: { x: 308, y: 538, w: 204, h: 258 }, seam: 411, leaves: [leafSmallLeft, leafSmallRight] },
}

const { isMobile } = useBreakpoint()
const scene = computed(() => SCENES[isMobile.value ? 'small' : 'large'])
const doorStyle = computed(() => placeRect(scene.value.door, scene.value.size))
/** largeur des battants, en % de la porte (le battant droit commence sur la colonne du milieu) */
const leftWidth = computed(() => `${((scene.value.seam - scene.value.door.x + 1) / scene.value.door.w) * 100}%`)
const rightWidth = computed(() => `${((scene.value.door.x + scene.value.door.w - scene.value.seam) / scene.value.door.w) * 100}%`)

const door = ref<HTMLElement | null>(null)
const onClick = () => { if (door.value) emit('enter', door.value.getBoundingClientRect()) }

/** Position de la porte à l'écran (entrée lancée d'ailleurs, ex. bouton « Voir les jeux »). */
defineExpose({ rect: () => door.value?.getBoundingClientRect() ?? null })
</script>

<template>
  <SceneFrame :width="scene.size.w" :height="scene.size.h">
    <component
      :is="interactive ? 'button' : 'div'"
      ref="door"
      class="door"
      :class="{ 'door--interactive': interactive, 'door--open': open }"
      :style="doorStyle"
      v-bind="interactive
        ? { type: 'button', 'aria-label': 'Pousser la porte : entrer dans la galerie des jeux' }
        : { 'aria-hidden': 'true' }"
      @click="interactive && onClick()"
    >
      <span class="door__beyond" aria-hidden="true"><img :src="galleryImage" alt="" decoding="async" draggable="false" /></span>
      <span class="door__flicker" aria-hidden="true" />
      <span class="door__glow" aria-hidden="true" />
      <span class="door__leaves" aria-hidden="true">
        <img class="door__leaf door__leaf--left" :src="scene.leaves[0]" :style="{ width: leftWidth }" alt="" draggable="false" />
        <img class="door__leaf door__leaf--right" :src="scene.leaves[1]" :style="{ width: rightWidth }" alt="" draggable="false" />
      </span>
    </component>
  </SceneFrame>
</template>

<style scoped>
.door {
  position: absolute;
  display: block;
  padding: 0;
  border: 0;
  background: none;
}
.door--interactive {
  pointer-events: auto;
  cursor: pointer;
}
.door--interactive:focus-visible {
  outline: 2px solid var(--color-gold-200);
  outline-offset: 4px;
}

/* Derrière la porte : la galerie, dans la pénombre */
.door__beyond {
  position: absolute;
  inset: 0;
  overflow: hidden;
  background: var(--color-black);
}
.door__beyond img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 42% 50%;
  filter: brightness(0.32) saturate(1.1);
  transition: filter 0.6s ease;
}

/* Lumière chaude derrière les barreaux : vacille doucement en permanence… */
.door__flicker,
.door__glow {
  position: absolute;
  inset: 0;
  pointer-events: none;
  background: radial-gradient(ellipse 60% 55% at 50% 55%,
    color-mix(in srgb, var(--color-ember-400) 80%, transparent),
    color-mix(in srgb, var(--color-ember-500) 35%, transparent) 55%,
    transparent 85%);
  mix-blend-mode: screen;
}
.door__flicker {
  opacity: 0.22;
  animation: door-flicker 3.4s ease-in-out infinite;
  animation-play-state: var(--scene-play, running);
}
@keyframes door-flicker {
  0%, 100% { opacity: 0.2; }
  22% { opacity: 0.32; }
  38% { opacity: 0.18; }
  61% { opacity: 0.3; }
  80% { opacity: 0.24; }
}
/* … et monte quand on s'approche ou qu'elle s'ouvre */
.door__glow {
  opacity: 0;
  transition: opacity 0.6s ease;
}

/* Battants : pivotent sur leurs gonds (bords extérieurs), vers l'intérieur de la cellule */
.door__leaves {
  position: absolute;
  inset: 0;
  perspective: calc(700px * var(--scene-scale, 1));
}
.door__leaf {
  position: absolute;
  top: 0;
  height: 100%;
  max-width: none;
  transition: transform 0.7s cubic-bezier(0.3, 0.7, 0.3, 1), filter 0.7s ease;
}
.door__leaf--left { left: 0; transform-origin: left center; }
.door__leaf--right { right: 0; transform-origin: right center; }

/* Survol / focus : la porte s'entrouvre, la lumière passe */
.door--interactive:is(:hover, :focus-visible) .door__beyond img { filter: brightness(0.6) saturate(1.15); }
.door--interactive:is(:hover, :focus-visible) .door__glow { opacity: 0.55; }
.door--interactive:is(:hover, :focus-visible) .door__leaf--left { transform: rotateY(16deg); }
.door--interactive:is(:hover, :focus-visible) .door__leaf--right { transform: rotateY(-16deg); }

/* Grande ouverte */
.door--open .door__beyond img { filter: brightness(1.05) saturate(1.15); transition-duration: 1.1s; }
.door--open .door__glow { opacity: 0.55; transition-duration: 1.1s; }
.door--open .door__leaf {
  transition: transform 1.1s cubic-bezier(0.45, 0, 0.25, 1), filter 1.1s ease;
  filter: brightness(0.55);
}
.door--open .door__leaf--left { transform: rotateY(84deg); }
.door--open .door__leaf--right { transform: rotateY(-84deg); }

@media (prefers-reduced-motion: reduce) {
  .door__flicker { animation: none; }
  .door__leaf, .door__beyond img, .door__glow { transition: none; }
}
</style>
