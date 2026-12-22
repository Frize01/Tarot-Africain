<script setup lang="ts">
/**
 * Un tableau de la galerie, plaqué en perspective sur la toile d'un cadre (SceneQuad). Le titre est
 * dans la toile, en haut, sur un léger assombrissement de la peinture. Avec un jeu : bouton qui
 * s'éclaire au survol, comme rapproché d'une bougie. Sans jeu : toile sombre et « Bientôt ».
 * La peinture, un peu assombrie, est voilée de la fumée des pages de jeu (smokeField), qui passe
 * devant elle et s'éclaircit au survol.
 *
 * Tailles : en px de l'image du décor × échelle d'affichage (--px), ou relatives à la largeur
 * de la toile (cqw) pour le titre.
 */
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'
import SceneQuad from '@/components/scene/SceneQuad.vue'
import type { SceneQuad as Quad } from '@/components/scene/scene'
import type { GameInfo } from '@/types/game'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { watchSmoke } from '@/core/smoke/smokeField'

const props = defineProps<{
  /** toile du cadre (coins dans l'image) */
  quad: Quad
  /** jeu exposé ; absent = cadre vide (« Bientôt ») */
  game?: GameInfo | null
  /** peinture du jeu ; à défaut, toile sombre */
  art?: string
  /** jeu en cours de chargement : squelette à la place du titre */
  loading?: boolean
  /** bande de fumée du tableau (volutes différentes d'un tableau à l'autre) */
  smokeBand?: number
}>()

// ─── Fumée devant la peinture : recopiée de la fumée commune à chaque image ───
const smokeCanvas = ref<HTMLCanvasElement | null>(null)
let stopSmoke: (() => void) | null = null
onMounted(() => {
  stopSmoke = watchSmoke(props.smokeBand ?? 0, (source, sx, sw, sh) => {
    // canevas relu à chaque image : la toile change d'élément quand son jeu arrive (div → bouton)
    const el = smokeCanvas.value
    const ctx = el?.getContext('2d')
    if (!el || !ctx) return
    if (el.width !== sw || el.height !== sh) { el.width = sw; el.height = sh }
    ctx.clearRect(0, 0, sw, sh)
    ctx.drawImage(source, sx, 0, sw, sh, 0, 0, sw, sh)
  })
})
onBeforeUnmount(() => stopSmoke?.())

const emit = defineEmits<{ open: [game: GameInfo] }>()
</script>

<template>
  <SceneQuad :quad="quad" class="painting" :class="game ? 'painting--game' : loading ? 'painting--loading' : 'painting--empty'">
    <component
      :is="game ? 'button' : 'div'"
      :type="game ? 'button' : undefined"
      class="painting__canvas"
      :aria-label="game ? `${game.name} : voir le jeu` : undefined"
      @click="game && emit('open', game)"
    >
      <img v-if="art" :src="art" alt="" class="painting__art" />
      <span v-else class="painting__art painting__blank" />
      <canvas ref="smokeCanvas" class="painting__smoke" aria-hidden="true" />

      <!-- Titre en haut de la toile, dans le style des titres de l'app -->
      <span class="painting__title" aria-hidden="true">
        <span v-if="loading" class="painting__skeleton">
          <VSkeleton class="painting__skeleton-line" />
          <VSkeleton class="painting__skeleton-line painting__skeleton-line--short" />
        </span>
        <span v-else-if="game" class="painting__name"><TypeText :text="game.name" /></span>
        <span v-else class="painting__soon">Bientôt</span>
        <span class="painting__rune"><i />ᛟ<i /></span>
      </span>
    </component>
  </SceneQuad>
</template>

<style scoped>
/* 1 px de l'image du décor, à l'échelle de l'affichage */
.painting { --px: calc(1px * var(--scene-scale, 1)); }

/* ─── Toile ─── */
.painting__canvas {
  position: absolute;
  inset: 0;
  display: block;
  padding: 0;
  border: 0;
  background: transparent;
  overflow: hidden;
  container-type: inline-size; /* le titre suit la largeur de la toile */
}
/* Lisibilité du titre : la peinture s'assombrit légèrement, un peu plus en haut */
.painting__canvas::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  pointer-events: none;
  background: linear-gradient(180deg, rgb(0 0 0 / 0.62) 0%, rgb(0 0 0 / 0.28) 32%, rgb(0 0 0 / 0.12) 60%, rgb(0 0 0 / 0.18) 100%);
  transition: opacity 0.4s ease;
}
/* Relief : ombre portée du cadre sur la toile (en haut et à gauche), léger reflet de vernis */
.painting__canvas::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 3;
  pointer-events: none;
  box-shadow: inset calc(6 * var(--px)) calc(7 * var(--px)) calc(10 * var(--px)) rgb(0 0 0 / 0.65),
    inset calc(-2 * var(--px)) calc(-2 * var(--px)) calc(4 * var(--px)) rgb(0 0 0 / 0.35);
  background: linear-gradient(125deg, rgb(255 220 170 / 0.07) 0%, transparent 35%, transparent 70%, rgb(255 200 140 / 0.04) 100%);
}

.painting--game { pointer-events: auto; }
.painting--game .painting__canvas { cursor: pointer; }

.painting__art {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  /* teinte chaude : la peinture baigne dans la lumière des torches ; un peu assombrie (fumée) */
  filter: brightness(0.66) sepia(0.3) saturate(1.1);
  transition: filter 0.4s ease;
}
/* Fumée devant la peinture : elle la voile dans ses volutes, la laisse voir entre elles */
.painting__smoke {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  pointer-events: none;
  opacity: 0.95;
  transition: opacity 0.4s ease;
}
/* Pas encore de peinture : toile sombre et chaude */
.painting__blank {
  background: radial-gradient(circle at 50% 55%, rgb(110 40 14 / 0.5), rgb(30 8 3 / 0.95) 78%);
}

/* ─── Titre, en haut de la toile ─── */
.painting__title {
  position: absolute;
  z-index: 2;
  left: 6%;
  right: 6%;
  top: 7%;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: calc(2 * var(--px));
  text-align: center;
  pointer-events: none;
}
/* Nom du jeu : comme les titres de l'app (« Nos Jeux », titre de la fiche d'un jeu) */
.painting__name {
  font-family: var(--font-luckiest, inherit);
  font-size: clamp(calc(9 * var(--px)), 10.5cqw, calc(16 * var(--px)));
  line-height: 1.05;
  letter-spacing: 0.05em;
  color: var(--color-parchment-50);
  text-shadow: 0 calc(2 * var(--px)) 0 var(--color-ink-975), 0 calc(3 * var(--px)) calc(10 * var(--px)) var(--color-black);
  transition: color 0.4s ease, text-shadow 0.4s ease;
}
/* Cadre vide : comme les en-têtes de panneau (« Classement », « Salons »), en discret */
/* Chargement : deux lignes de titre en squelette */
.painting__skeleton {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: calc(4 * var(--px));
  width: 100%;
}
.painting__skeleton-line {
  width: 72%;
  height: calc(13 * var(--px));
  border-radius: calc(3 * var(--px));
  background: color-mix(in srgb, var(--color-parchment-50) 14%, transparent);
}
.painting__skeleton-line--short { width: 48%; }

.painting__soon {
  font-family: var(--font-luckiest, inherit);
  font-size: clamp(calc(6 * var(--px)), 8cqw, calc(9 * var(--px)));
  line-height: 1;
  letter-spacing: 0.3em;
  text-transform: uppercase;
  color: var(--color-gold-300);
  opacity: 0.6;
  text-shadow: 0 var(--px) 0 var(--color-ink-975);
}
/* Séparateur runique, comme sur les cartes de jeu */
.painting__rune {
  display: flex;
  align-items: center;
  gap: calc(3 * var(--px));
  font-family: var(--font-serif, serif);
  font-size: calc(7 * var(--px));
  line-height: 1;
  color: var(--color-ember-400);
  opacity: 0.75;
}
.painting__rune i {
  width: 16cqw;
  height: 1px;
  background: color-mix(in srgb, var(--color-ruby-600) 70%, transparent);
}
.painting--empty .painting__rune { opacity: 0.35; }

/* ─── Survol / focus : la toile s'éclaire, une lueur chaude déborde du cadre ─── */
.painting__canvas { transition: box-shadow 0.4s ease; }
.painting--game .painting__canvas:hover,
.painting--game .painting__canvas:focus-visible { box-shadow: 0 0 calc(28 * var(--px)) calc(5 * var(--px)) rgb(255 170 80 / 0.22); overflow: visible; }
.painting--game .painting__canvas:hover .painting__art,
.painting--game .painting__canvas:focus-visible .painting__art { filter: brightness(0.8) sepia(0.25) saturate(1.12); }
.painting--game .painting__canvas:hover .painting__smoke,
.painting--game .painting__canvas:focus-visible .painting__smoke { opacity: 0.7; }
.painting--game .painting__canvas:hover::before,
.painting--game .painting__canvas:focus-visible::before { opacity: 0.8; }
.painting--game .painting__canvas:hover .painting__name,
.painting--game .painting__canvas:focus-visible .painting__name {
  color: var(--color-gold-200);
  text-shadow: 0 calc(2 * var(--px)) 0 var(--color-ink-975), 0 0 calc(12 * var(--px)) color-mix(in srgb, var(--color-ember-500) 70%, transparent);
}
.painting--game .painting__canvas:focus-visible { outline: calc(3 * var(--px)) solid var(--color-gold-300); outline-offset: calc(20 * var(--px)); }

@media (prefers-reduced-motion: reduce) {
  .painting__canvas, .painting__canvas::before, .painting__art, .painting__smoke, .painting__name { transition: none; }
}
</style>
