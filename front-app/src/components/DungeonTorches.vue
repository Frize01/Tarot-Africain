<script setup lang="ts">
/**
 * Torches du cachot qui brûlent (flamme animée + lumière sur les murs), posées sur l'image de
 * HeroSection (object-cover centré) avec les positions de l'image affichée : dungeon-small sur
 * mobile, dungeon-large sinon.
 */
import { computed } from 'vue'
import { useBreakpoint } from '@/composables/useBreakpoint'
import SceneFrame from '@/components/scene/SceneFrame.vue'
import SceneTorch from '@/components/scene/SceneTorch.vue'
import type { SceneRect, SceneSize } from '@/components/scene/scene'

import torchLarge1 from '@/assets/images/dungeon/torches/torch-large-1.webp'
import torchLarge2 from '@/assets/images/dungeon/torches/torch-large-2.webp'
import torchSmall1 from '@/assets/images/dungeon/torches/torch-small-1.webp'
import torchSmall2 from '@/assets/images/dungeon/torches/torch-small-2.webp'

type Torch = { sprite: string; strip: SceneRect; cx: number; cy: number }

/** Positions relevées dans chaque version de l'image (cf. DungeonSection). */
const SCENES: Record<'large' | 'small', { size: SceneSize; torches: Torch[] }> = {
  large: {
    size: { w: 1536, h: 1024 },
    torches: [
      { sprite: torchLarge1, strip: { x: 463, y: 441, w: 92, h: 106 }, cx: 509, cy: 513 },
      { sprite: torchLarge2, strip: { x: 1007, y: 441, w: 92, h: 107 }, cx: 1053, cy: 513 },
    ],
  },
  small: {
    size: { w: 828, h: 1104 },
    torches: [
      { sprite: torchSmall1, strip: { x: 160, y: 488, w: 92, h: 105 }, cx: 206, cy: 559 },
      { sprite: torchSmall2, strip: { x: 571, y: 487, w: 92, h: 107 }, cx: 617, cy: 559 },
    ],
  },
}

/** Rythmes un peu différents par torche : elles ne brûlent jamais à l'unisson. */
const RHYTHMS = [
  { flameDuration: 1.3, flameDelay: 0, glowDuration: 2.9, glowDelay: -0.7 },
  { flameDuration: 1.45, flameDelay: -0.6, glowDuration: 3.7, glowDelay: -2.1 },
]

const { isMobile } = useBreakpoint()
const scene = computed(() => SCENES[isMobile.value ? 'small' : 'large'])
</script>

<template>
  <SceneFrame :width="scene.size.w" :height="scene.size.h">
    <SceneTorch
      v-for="(torch, i) in scene.torches"
      :key="`${isMobile}-${i}`"
      :scene="scene.size"
      :sprite="torch.sprite"
      :strip="torch.strip"
      :cx="torch.cx"
      :cy="torch.cy"
      v-bind="RHYTHMS[i % RHYTHMS.length]"
    />
  </SceneFrame>
</template>
