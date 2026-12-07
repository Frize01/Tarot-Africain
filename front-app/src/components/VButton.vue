<template>
  <button
    type="button"
    class="v-btn flex items-center justify-center gap-2 transition-all duration-200 active:scale-95 border-none"
    :class="[
      size,
      { 'w-full': fullWidth, 'v-btn-loading': loading }
    ]"
    :aria-label="ariaLabel"
    :aria-busy="loading || undefined"
    :aria-disabled="loading || undefined"
  >
    <!-- En cours : petit spinner à la place de l'icône, bouton désactivé (pas de double clic) -->
    <span v-if="loading" class="v-btn-spinner" aria-hidden="true" />
    <slot v-else name="icon"></slot>

    <slot></slot>
  </button>
</template>

<script setup lang="ts">
interface Props {
  ariaLabel?: string
  size?: string      // classes de taille supplémentaires
  fullWidth?: boolean
  /** Action en cours : spinner + bouton désactivé */
  loading?: boolean
}

withDefaults(defineProps<Props>(), {
  size: '',
  fullWidth: false,
  loading: false,
})

defineSlots<{
  icon?: () => unknown
  default?: () => unknown
}>()
</script>

<style scoped>
.v-btn-spinner {
  width: 1em;
  height: 1em;
  flex-shrink: 0;
  border-radius: 9999px;
  border: 2px solid currentColor;
  border-right-color: transparent;
  animation: v-btn-spin 0.7s linear infinite;
}
@keyframes v-btn-spin {
  to { transform: rotate(360deg); }
}
/* Pas d'attribut disabled (le navigateur grise alors tout le bouton) : on bloque juste les clics
   et on garde l'apparence, légèrement atténuée */
.v-btn-loading {
  pointer-events: none;
  opacity: 0.8;
}
</style>
