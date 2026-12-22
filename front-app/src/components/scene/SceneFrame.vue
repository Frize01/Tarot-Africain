<script setup lang="ts">
/**
 * Cadre d'une scène illustrée : reproduit le cadrage `object-cover` de l'image de décor (centré,
 * ou collé en bas), pour y poser des éléments placés en % de l'image (cf. scene.ts).
 *
 * - Sans `pan` : calque décoratif à poser par-dessus une image en object-cover (même parent).
 * - Avec `pan` : l'image est dans le cadre ; si l'écran est plus étroit qu'elle (mobile en
 *   portrait), on la parcourt en glissant horizontalement, avec arrêt sur les éléments marqués
 *   `scroll-snap-align`.
 *
 * Les animations des enfants se mettent en pause hors de l'écran : la variable CSS héritée
 * `--scene-play` vaut `paused` (à utiliser dans `animation-play-state`).
 *
 * Échelle de l'image affichée (largeur affichée / largeur de l'image) : fournie aux enfants
 * (SCENE_SCALE, cf. SceneQuad) et en variable CSS héritée `--scene-scale`, pour exprimer des
 * tailles en px de l'image : calc(6px * var(--scene-scale)).
 */
import { computed, onBeforeUnmount, onMounted, provide, ref } from 'vue'
import { useInViewport } from '@/composables/useInViewport'
import { SCENE_SCALE } from './scene'

const props = withDefaults(defineProps<{
  /** taille de l'image de décor (px) */
  width: number
  height: number
  /** cadrage vertical, comme object-position */
  align?: 'center' | 'bottom'
  /** parcours horizontal quand l'image déborde de l'écran */
  pan?: boolean
}>(), {
  align: 'center',
  pan: false,
})

const root = ref<HTMLElement | null>(null)
const frame = ref<HTMLElement | null>(null)
const visible = useInViewport(root)

// échelle de l'image affichée (suit les changements de taille de l'écran)
const scale = ref(1)
provide(SCENE_SCALE, scale)
let resizeObserver: ResizeObserver | null = null
onMounted(() => {
  if (!frame.value || typeof ResizeObserver === 'undefined') return
  resizeObserver = new ResizeObserver(([entry]) => {
    if (entry) scale.value = entry.contentRect.width / props.width
  })
  resizeObserver.observe(frame.value)
})
onBeforeUnmount(() => resizeObserver?.disconnect())

const rootStyle = computed(() => ({
  '--scene-ratio': props.width / props.height,
  '--scene-play': visible.value ? 'running' : 'paused',
  '--scene-scale': scale.value,
}))

defineExpose({ root })
</script>

<template>
  <div ref="root" class="scene" :class="[`scene--${align}`, { 'scene--pan': pan }]" :style="rootStyle">
    <div ref="frame" class="scene__frame">
      <slot />
    </div>
  </div>
</template>

<style scoped>
.scene {
  position: absolute;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
  /* décor : on clique dessus (torches, porte, tableaux) sans pouvoir le sélectionner ni le glisser */
  -webkit-user-select: none;
  user-select: none;
  -webkit-tap-highlight-color: transparent;
  container-type: size;
  container-name: scene;
}

.scene :deep(img) {
  -webkit-user-drag: none;
}

/* Largeur qui couvre la zone (object-cover), hauteur déduite du rapport de l'image */
.scene__frame {
  --frame-w: max(100cqw, 100cqh * var(--scene-ratio));
  width: var(--frame-w);
  aspect-ratio: var(--scene-ratio);
  /* repère des tailles des enfants (cqw = % de la largeur de l'image affichée) */
  container-type: inline-size;
  container-name: scene-frame;
  /* ce qui dépasse de l'image (halos des bords) est rogné : pas de défilement parasite */
  overflow: clip;
}

/* Calque décoratif : centré horizontalement, centré ou collé en bas */
.scene:not(.scene--pan) .scene__frame { position: absolute; left: 50%; }
.scene--center:not(.scene--pan) .scene__frame { top: 50%; transform: translate(-50%, -50%); }
.scene--bottom:not(.scene--pan) .scene__frame { bottom: 0; transform: translateX(-50%); }

/* Parcours : le cadre est dans le flux (il donne sa largeur au défilement) et centré verticalement */
.scene--pan {
  pointer-events: auto;
  overflow-x: auto;
  overflow-y: hidden;
  scroll-snap-type: x mandatory;
  overscroll-behavior-x: contain;
  scrollbar-width: none;
}
.scene--pan::-webkit-scrollbar { display: none; }
.scene--pan .scene__frame {
  position: relative;
  margin-top: calc((100cqh - var(--frame-w) / var(--scene-ratio)) / 2);
}
.scene--pan.scene--bottom .scene__frame { margin-top: calc(100cqh - var(--frame-w) / var(--scene-ratio)); }
</style>
