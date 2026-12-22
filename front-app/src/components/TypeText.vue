<script setup lang="ts">
/**
 * Texte qui s'écrit lettre par lettre (chaque lettre apparaît en fondu), là où il remplace un
 * squelette de chargement : il prend le relais du squelette sans apparaître d'un bloc.
 *  - toutes les lettres ont leur place dès le départ : la mise en page ne bouge pas ;
 *  - durée totale plafonnée (`max`) : un long texte s'écrit plus vite qu'un nom ;
 *  - les mots ne se coupent pas en fin de ligne ; lu d'un bloc par les lecteurs d'écran ;
 *  - animations réduites : texte affiché d'un coup.
 */
import { computed } from 'vue'

const props = withDefaults(defineProps<{
  text?: string | number | null
  /** délai entre deux lettres (ms), au plus */
  speed?: number
  /** durée totale de l'écriture (ms), au plus */
  max?: number
  /** attente avant la première lettre (ms) */
  delay?: number
}>(), { text: '', speed: 35, max: 700, delay: 0 })

const content = computed(() => String(props.text ?? ''))

/** mots (espaces compris) découpés en lettres, chacune avec son délai d'apparition */
const words = computed(() => {
  const chars = [...content.value]
  const step = Math.min(props.speed, props.max / Math.max(1, chars.length))
  let i = 0
  return content.value.split(/(\s+)/).filter(Boolean).map((word) => ({
    space: /^\s+$/.test(word),
    text: word,
    letters: [...word].map((char) => ({ char, delay: `${Math.round(props.delay + step * i++)}ms` })),
  }))
})
</script>

<template>
  <span class="type-text">
    <span class="sr-only">{{ content }}</span>
    <span aria-hidden="true">
      <template v-for="(word, w) in words" :key="w">
        <template v-if="word.space">{{ word.text }}</template>
        <span v-else class="type-text__word">
          <span v-for="(l, c) in word.letters" :key="c" class="type-text__letter" :style="{ animationDelay: l.delay }">{{ l.char }}</span>
        </span>
      </template>
    </span>
  </span>
</template>

<style scoped>
.type-text__word { white-space: nowrap; }
.type-text__letter {
  animation: type-text-in 0.32s ease-out both;
}
@keyframes type-text-in {
  from { opacity: 0; filter: blur(2px); }
  to { opacity: 1; filter: blur(0); }
}
:global([data-reduced-motion]) .type-text__letter { animation: none; }
@media (prefers-reduced-motion: reduce) {
  .type-text__letter { animation: none; }
}
</style>
