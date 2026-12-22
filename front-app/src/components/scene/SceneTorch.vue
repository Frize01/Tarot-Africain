<script setup lang="ts">
/**
 * Torche qui brûle, à placer dans un SceneFrame : la flamme ondule (planche de 16 images en boucle,
 * tirée de la flamme peinte dans le décor, mur reconstitué derrière) et sa lumière palpite.
 *
 * Planches fabriquées par script à partir de l'image du décor : chaque image de la planche
 * recouvre exactement `strip` (px de l'image) et se fond dans le décor sur ses bords.
 *
 * Éteinte (`lit` = false, avec `off` : la même zone sans flamme, coupe noircie) : la flamme
 * retombe dans un filet de fumée, une braise rougeoie, et l'ombre revient sur le mur (la lumière
 * de la torche est peinte dans le décor : on l'assombrit autour d'elle). Avec `interactive`, un
 * clic sur la torche l'éteint ou la rallume (événement `toggle`, l'état est tenu par le parent).
 */
import { computed, ref } from 'vue'
import { placeDisc, placeRect, type SceneRect, type SceneSize } from './scene'
import SceneGlow from './SceneGlow.vue'

const props = withDefaults(defineProps<{
  scene: SceneSize
  /** planche d'images de la flamme */
  sprite: string
  /** zone couverte par une image de la planche, en px de l'image du décor */
  strip: SceneRect
  /** centre de la lumière jetée sur le mur */
  cx: number
  cy: number
  /** diamètre de cette lumière (px de l'image) */
  glowSize?: number
  /** durée d'une boucle de flamme et décalage (s) */
  flameDuration?: number
  flameDelay?: number
  /** durée d'un cycle de lumière et décalage (s) */
  glowDuration?: number
  glowDelay?: number
  /** torche allumée */
  lit?: boolean
  /** la zone `strip` torche éteinte (sans elle, la torche ne s'éteint pas) */
  off?: string
  /** cliquable : on l'éteint, on la rallume */
  interactive?: boolean
}>(), {
  glowSize: 330,
  flameDuration: 1.3,
  flameDelay: 0,
  glowDuration: 2.9,
  glowDelay: 0,
  lit: true,
  interactive: false,
})

const emit = defineEmits<{ toggle: [] }>()

const flameStyle = computed(() => {
  const { left, top, width } = placeRect(props.strip, props.scene)
  return { left, top, width, aspectRatio: `${props.strip.w} / ${props.strip.h}` }
})
const stripStyle = computed(() => ({
  animationDuration: `${props.flameDuration}s`,
  animationDelay: `${props.flameDelay}s`,
}))
/** ombre revenue sur le mur quand la torche est éteinte : bien plus large que son halo */
const shadeStyle = computed(() => placeDisc(props.cx, props.cy, props.glowSize * 2.6, props.scene))
/** zone cliquable : la flamme et la tête de la torche */
const hitStyle = computed(() => placeRect({
  x: props.strip.x + props.strip.w * 0.18,
  y: props.strip.y + props.strip.h * 0.1,
  w: props.strip.w * 0.64,
  h: props.strip.h * 1.3,
}, props.scene))

const isOff = computed(() => !props.lit && !!props.off)
/** fumée et étincelle seulement après un clic (pas au chargement) */
const toggled = ref(false)
const onClick = () => {
  toggled.value = true
  emit('toggle')
}
</script>

<template>
  <!-- Calques (z-index dans le SceneFrame) : 1 = morceaux du décor (flamme, torche éteinte) ;
       2 = ombres (celle-ci, et le voile de la pièce posé par le parent) ; 3 = lumières et effets ;
       4 = zone cliquable. Le voile assombrit donc aussi les morceaux du décor, comme le mur autour. -->
  <div class="scene-torch-wrap" :class="{ 'is-off': isOff, 'was-toggled': toggled }">
    <div class="scene-torch" :style="flameStyle" aria-hidden="true">
      <img v-if="off" :src="off" alt="" loading="lazy" draggable="false" class="scene-torch__off" />
      <span class="scene-torch__fire">
        <img :src="sprite" alt="" loading="lazy" draggable="false" class="scene-torch__strip" :style="stripStyle" />
      </span>
    </div>
    <!-- Ombre sur le mur, torche éteinte -->
    <div v-if="off" class="scene-torch__shade" :style="shadeStyle" aria-hidden="true" />
    <!-- Lumière sur les murs -->
    <div class="scene-torch__light" aria-hidden="true">
      <SceneGlow :scene="scene" :cx="cx" :cy="cy" :size="glowSize" :duration="glowDuration" :delay="glowDelay" />
    </div>
    <div v-if="off" class="scene-torch__fx" :style="flameStyle" aria-hidden="true">
      <span class="scene-torch__ember" />
      <span class="scene-torch__smoke" />
      <span class="scene-torch__spark" />
    </div>
    <button
      v-if="interactive && off"
      type="button"
      class="scene-torch__hit"
      :style="hitStyle"
      :aria-label="lit ? 'Éteindre la torche' : 'Allumer la torche'"
      :aria-pressed="lit"
      @click="onClick"
    />
  </div>
</template>

<style scoped>
.scene-torch-wrap {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

/* La planche défile image par image derrière une fenêtre de la taille d'une image */
.scene-torch {
  position: absolute;
  z-index: 1;
  overflow: hidden;
  pointer-events: none;
}
.scene-torch__fx {
  position: absolute;
  z-index: 3;
  overflow: hidden;
  pointer-events: none;
}
.scene-torch__off {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}
.scene-torch__fire {
  position: absolute;
  inset: 0;
  transform-origin: 50% 90%;
  transition: opacity 0.45s ease-in, transform 0.45s ease-in;
}
.scene-torch__strip {
  display: block;
  width: 1600%; /* planche de 16 images côte à côte */
  max-width: none;
  height: 100%;
  animation: scene-torch-frames 1.3s steps(16) infinite; /* une étape par image */
  animation-play-state: var(--scene-play, running);
}
@keyframes scene-torch-frames {
  to { transform: translateX(-100%); }
}

/* Lumière et ombre : se croisent quand on éteint / rallume */
.scene-torch__light {
  position: absolute;
  z-index: 3;
  inset: 0;
  transition: opacity 0.7s ease, filter 0.3s ease;
}
.scene-torch__shade {
  position: absolute;
  z-index: 2;
  border-radius: 50%;
  pointer-events: none;
  background: radial-gradient(closest-side,
    color-mix(in srgb, var(--color-black) 62%, transparent),
    color-mix(in srgb, var(--color-black) 40%, transparent) 45%,
    transparent);
  opacity: 0;
  transition: opacity 0.9s ease;
}

/* Braise au fond de la coupe, torche éteinte */
.scene-torch__ember {
  position: absolute;
  left: 28%;
  width: 44%;
  top: 82%;
  height: 14%;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(255 90 30 / 0.85), rgb(200 40 10 / 0.35) 55%, transparent);
  mix-blend-mode: screen;
  opacity: 0;
  transition: opacity 0.6s ease 0.3s;
}

/* Filet de fumée (après extinction) et étincelle (au rallumage) */
.scene-torch__smoke,
.scene-torch__spark {
  position: absolute;
  border-radius: 50%;
  opacity: 0;
  pointer-events: none;
}
.scene-torch__smoke {
  left: 32%;
  width: 36%;
  bottom: 14%;
  height: 46%;
  background: radial-gradient(closest-side, rgb(170 160 150 / 0.55), rgb(120 110 100 / 0.2) 60%, transparent);
  transform-origin: 50% 100%;
}
.scene-torch__spark {
  left: 30%;
  width: 40%;
  top: 55%;
  height: 40%;
  background: radial-gradient(closest-side, rgb(255 245 200 / 0.95), rgb(255 180 60 / 0.5) 45%, transparent);
  mix-blend-mode: screen;
}

/* — éteinte — */
.is-off .scene-torch__fire { opacity: 0; transform: scale(0.55, 0.3); }
.is-off .scene-torch__light { opacity: 0; }
.is-off .scene-torch__shade { opacity: 1; }
.is-off .scene-torch__ember { opacity: 1; animation: scene-torch-ember 2.6s ease-in-out infinite; animation-play-state: var(--scene-play, running); }
.was-toggled.is-off .scene-torch__smoke { animation: scene-torch-smoke 2.2s ease-out 0.15s both; }
/* — rallumée — */
.scene-torch-wrap:not(.is-off) .scene-torch__fire { transition: opacity 0.35s ease-out 0.12s, transform 0.5s cubic-bezier(0.2, 1.6, 0.4, 1) 0.12s; }
.scene-torch-wrap:not(.is-off) .scene-torch__ember { transition-delay: 0s; }
.was-toggled:not(.is-off) .scene-torch__spark { animation: scene-torch-spark 0.5s ease-out both; }

@keyframes scene-torch-ember {
  0%, 100% { opacity: 0.75; }
  50% { opacity: 1; }
}
@keyframes scene-torch-smoke {
  0% { opacity: 0; transform: translateY(0) scale(0.5, 0.6); }
  18% { opacity: 0.8; }
  100% { opacity: 0; transform: translateY(-75%) scale(1.5, 1.4); }
}
@keyframes scene-torch-spark {
  0% { opacity: 0; transform: scale(0.3); }
  30% { opacity: 1; transform: scale(1.1); }
  100% { opacity: 0; transform: scale(1.4); }
}

/* Zone cliquable : invisible ; au survol, la flamme s'avive (ou la braise, si éteinte) */
.scene-torch__hit {
  position: absolute;
  z-index: 4;
  pointer-events: auto;
  cursor: pointer;
  padding: 0;
  border: 0;
  border-radius: 40%;
  background: none;
}
.scene-torch__hit:focus-visible {
  outline: 2px solid var(--color-gold-200);
  outline-offset: 2px;
}
.scene-torch-wrap:has(.scene-torch__hit:is(:hover, :focus-visible)) .scene-torch__light { filter: brightness(1.35); }
.scene-torch-wrap.is-off:has(.scene-torch__hit:is(:hover, :focus-visible)) .scene-torch__ember { filter: brightness(1.4); }

@media (prefers-reduced-motion: reduce) {
  .scene-torch__strip, .scene-torch__ember { animation: none; }
  .was-toggled .scene-torch__smoke, .was-toggled .scene-torch__spark { animation: none; }
  .scene-torch__fire, .scene-torch__light, .scene-torch__shade, .scene-torch__ember { transition: none; }
}
</style>
