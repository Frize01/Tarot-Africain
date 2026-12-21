<script setup lang="ts">
/**
 * Torches du cachot qui brûlent : la flamme ondule (planche de 16 images en boucle, tirée de la
 * flamme peinte dans le décor) et la lumière qu'elle jette sur les murs palpite.
 *
 * Posé dans un cadre qui reproduit le cadrage `object-cover` centré de HeroSection, avec les
 * positions de l'image affichée (dungeon-small sur mobile, dungeon-large sinon).
 *
 * Coût : 4 petits éléments, animés seulement en déplacement / opacité (composition GPU), en pause
 * quand le cachot n'est pas à l'écran ; image fixe si les animations sont coupées.
 */
import { computed, ref } from 'vue'
import { useBreakpoint } from '@/composables/useBreakpoint'
import { useInViewport } from '@/composables/useInViewport'

import torchLarge1 from '@/assets/images/dungeon/torches/torch-large-1.webp'
import torchLarge2 from '@/assets/images/dungeon/torches/torch-large-2.webp'
import torchSmall1 from '@/assets/images/dungeon/torches/torch-small-1.webp'
import torchSmall2 from '@/assets/images/dungeon/torches/torch-small-2.webp'

type Torch = {
  sprite: string
  /** zone de la planche, en px de l'image du décor */
  x: number; y: number; w: number; h: number
  /** centre de la lumière jetée sur le mur */
  cx: number; cy: number
}
type Scene = { w: number; h: number; torches: Torch[] }

/** Positions relevées dans chaque version de l'image (cf. DungeonSection). */
const SCENES: Record<'large' | 'small', Scene> = {
  large: {
    w: 1536, h: 1024,
    torches: [
      { sprite: torchLarge1, x: 463, y: 441, w: 92, h: 106, cx: 509, cy: 513 },
      { sprite: torchLarge2, x: 1007, y: 441, w: 92, h: 107, cx: 1053, cy: 513 },
    ],
  },
  small: {
    w: 828, h: 1104,
    torches: [
      { sprite: torchSmall1, x: 160, y: 488, w: 92, h: 105, cx: 206, cy: 559 },
      { sprite: torchSmall2, x: 571, y: 487, w: 92, h: 107, cx: 617, cy: 559 },
    ],
  },
}

/** Diamètre de la lumière sur le mur, en px de l'image du décor. */
const GLOW = 330

/** Rythmes un peu différents par torche : elles ne brûlent jamais à l'unisson. */
const RHYTHMS = [
  { flame: 1.3, flameDelay: 0, glow: 2.9, glowDelay: -0.7 },
  { flame: 1.45, flameDelay: -0.6, glow: 3.7, glowDelay: -2.1 },
]

const { isMobile } = useBreakpoint()
const scene = computed(() => SCENES[isMobile.value ? 'small' : 'large'])

const pct = (v: number, total: number) => `${(v / total) * 100}%`

const torches = computed(() => {
  const { w: W, h: H, torches } = scene.value
  return torches.map((t, i) => {
    const r = RHYTHMS[i % RHYTHMS.length]!
    return {
      sprite: t.sprite,
      flameStyle: {
        left: pct(t.x, W), top: pct(t.y, H), width: pct(t.w, W),
        aspectRatio: `${t.w} / ${t.h}`,
      },
      stripStyle: { animationDuration: `${r.flame}s`, animationDelay: `${r.flameDelay}s` },
      glowStyle: {
        left: pct(t.cx - GLOW / 2, W), top: pct(t.cy - GLOW / 2, H), width: pct(GLOW, W),
        animationDuration: `${r.glow}s`, animationDelay: `${r.glowDelay}s`,
      },
    }
  })
})

const root = ref<HTMLElement | null>(null)
const visible = useInViewport(root)
</script>

<template>
  <div ref="root" class="dungeon-torches" :class="{ 'is-paused': !visible }" aria-hidden="true">
    <div class="dungeon-torches__frame" :style="{ '--img-ratio': scene.w / scene.h }">
      <template v-for="(torch, i) in torches" :key="`${isMobile}-${i}`">
        <!-- Lumière sur les murs : sous la flamme -->
        <div class="dungeon-torches__glow" :style="torch.glowStyle" />
        <div class="dungeon-torches__flame" :style="torch.flameStyle">
          <img :src="torch.sprite" alt="" loading="lazy" class="dungeon-torches__strip" :style="torch.stripStyle" />
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.dungeon-torches {
  position: absolute;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
  container-type: size;
}

/* Même cadrage que object-cover + object-position: center (HeroSection) */
.dungeon-torches__frame {
  position: absolute;
  top: 50%;
  left: 50%;
  width: max(100cqw, 100cqh * var(--img-ratio));
  aspect-ratio: var(--img-ratio);
  transform: translate(-50%, -50%);
}

/* ─── Flamme : la planche défile image par image derrière une fenêtre de la taille d'une image ─── */
.dungeon-torches__flame {
  position: absolute;
  overflow: hidden;
}
.dungeon-torches__strip {
  display: block;
  width: 1600%; /* 16 images côte à côte */
  max-width: none;
  height: 100%;
  animation: flame-frames 1.3s steps(16) infinite; /* une étape par image */
}
@keyframes flame-frames {
  to { transform: translateX(-100%); }
}

/* ─── Lumière jetée sur les murs : palpite de façon irrégulière ─── */
.dungeon-torches__glow {
  position: absolute;
  aspect-ratio: 1;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(255 185 90 / 0.32), rgb(255 140 50 / 0.14) 45%, transparent);
  opacity: 0.8;
  animation: fire-glow 2.9s ease-in-out infinite;
}
@keyframes fire-glow {
  0%   { opacity: 0.8; }
  11%  { opacity: 0.62; }
  19%  { opacity: 0.9; }
  30%  { opacity: 0.72; }
  38%  { opacity: 1; }
  47%  { opacity: 0.66; }
  58%  { opacity: 0.86; }
  69%  { opacity: 0.58; }
  77%  { opacity: 0.92; }
  88%  { opacity: 0.7; }
  100% { opacity: 0.8; }
}

.is-paused .dungeon-torches__strip,
.is-paused .dungeon-torches__glow { animation-play-state: paused; }

/* Animations coupées : flamme et lumière fixes (le réglage du site, data-reduced-motion, est géré par main.css) */
@media (prefers-reduced-motion: reduce) {
  .dungeon-torches__strip,
  .dungeon-torches__glow { animation: none; }
}
</style>
