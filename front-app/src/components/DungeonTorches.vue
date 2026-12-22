<script setup lang="ts">
/**
 * Torches du cachot qui brûlent (flamme animée + lumière sur les murs), posées sur l'image de
 * HeroSection (object-cover centré) avec les positions de l'image affichée : dungeon-small sur
 * mobile, dungeon-large sinon.
 *
 * On peut les éteindre / rallumer d'un clic (`interactive`) : l'état (`lit`, une valeur par torche)
 * est tenu par le parent (v-model:lit). Moins il en reste d'allumées, plus la pièce s'assombrit.
 */
import { computed } from 'vue'
import { useBreakpoint } from '@/composables/useBreakpoint'
import SceneFrame from '@/components/scene/SceneFrame.vue'
import SceneTorch from '@/components/scene/SceneTorch.vue'
import { roomDarkness, type SceneRect, type SceneSize } from '@/components/scene/scene'

import torchLarge1 from '@/assets/images/dungeon/torches/torch-large-1.webp'
import torchLarge2 from '@/assets/images/dungeon/torches/torch-large-2.webp'
import torchSmall1 from '@/assets/images/dungeon/torches/torch-small-1.webp'
import torchSmall2 from '@/assets/images/dungeon/torches/torch-small-2.webp'
import torchLarge1Off from '@/assets/images/dungeon/torches/torch-large-1-off.webp'
import torchLarge2Off from '@/assets/images/dungeon/torches/torch-large-2-off.webp'
import torchSmall1Off from '@/assets/images/dungeon/torches/torch-small-1-off.webp'
import torchSmall2Off from '@/assets/images/dungeon/torches/torch-small-2-off.webp'

type Torch = { sprite: string; off: string; strip: SceneRect; cx: number; cy: number }

/** Positions relevées dans chaque version de l'image (cf. DungeonSection). */
const SCENES: Record<'large' | 'small', { size: SceneSize; torches: Torch[] }> = {
  large: {
    size: { w: 1536, h: 1024 },
    torches: [
      { sprite: torchLarge1, off: torchLarge1Off, strip: { x: 463, y: 441, w: 92, h: 106 }, cx: 509, cy: 513 },
      { sprite: torchLarge2, off: torchLarge2Off, strip: { x: 1007, y: 441, w: 92, h: 107 }, cx: 1053, cy: 513 },
    ],
  },
  small: {
    size: { w: 828, h: 1104 },
    torches: [
      { sprite: torchSmall1, off: torchSmall1Off, strip: { x: 160, y: 488, w: 92, h: 105 }, cx: 206, cy: 559 },
      { sprite: torchSmall2, off: torchSmall2Off, strip: { x: 571, y: 487, w: 92, h: 107 }, cx: 617, cy: 559 },
    ],
  },
}

/** Rythmes un peu différents par torche : elles ne brûlent jamais à l'unisson. */
const RHYTHMS = [
  { flameDuration: 1.3, flameDelay: 0, glowDuration: 2.9, glowDelay: -0.7 },
  { flameDuration: 1.45, flameDelay: -0.6, glowDuration: 3.7, glowDelay: -2.1 },
]

const props = withDefaults(defineProps<{
  /** torches allumées (une valeur par torche, de gauche à droite) */
  lit?: boolean[]
  /** cliquables */
  interactive?: boolean
}>(), { lit: () => [true, true], interactive: false })
const emit = defineEmits<{ 'update:lit': [lit: boolean[]] }>()

const toggle = (i: number) => {
  const next = [...props.lit]
  next[i] = !(next[i] ?? true)
  emit('update:lit', next)
}
/** assombrissement de toute la pièce : chaque torche éteinte en retire une part */
const darkness = computed(() => roomDarkness(props.lit))

const { isMobile } = useBreakpoint()
const scene = computed(() => SCENES[isMobile.value ? 'small' : 'large'])
</script>

<template>
  <SceneFrame :width="scene.size.w" :height="scene.size.h">
    <!-- la pièce s'assombrit quand les torches s'éteignent (la lumière est peinte dans le décor) -->
    <div class="dungeon-dark" :style="{ opacity: darkness }" aria-hidden="true" />
    <SceneTorch
      v-for="(torch, i) in scene.torches"
      :key="`${isMobile}-${i}`"
      :scene="scene.size"
      :sprite="torch.sprite"
      :strip="torch.strip"
      :cx="torch.cx"
      :cy="torch.cy"
      :off="torch.off"
      :lit="lit[i] ?? true"
      :interactive="interactive"
      v-bind="RHYTHMS[i % RHYTHMS.length]"
      @toggle="toggle(i)"
    />
  </SceneFrame>
</template>

<style scoped>
.dungeon-dark {
  position: absolute;
  z-index: 2; /* au-dessus des morceaux de décor des torches, sous leurs lumières (cf. SceneTorch) */
  inset: 0;
  pointer-events: none;
  background: var(--color-black);
  transition: opacity 0.9s ease;
}
@media (prefers-reduced-motion: reduce) {
  .dungeon-dark { transition: none; }
}
</style>
