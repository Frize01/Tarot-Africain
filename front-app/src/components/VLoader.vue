<script setup lang="ts">
/** Chargement plein écran : trois cartes qui s'ouvrent en éventail, puis se referment. */
withDefaults(defineProps<{ label?: string }>(), { label: 'Chargement…' })
</script>

<template>
  <div class="v-loader" role="status" aria-live="polite">
    <div class="fan" aria-hidden="true">
      <span class="card c1" />
      <span class="card c2" />
      <span class="card c3" />
    </div>
    <p class="label">{{ label }}</p>
  </div>
</template>

<style scoped>
.v-loader {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 1.75rem;
  color: var(--color-gold-500);
}
.fan {
  position: relative;
  width: 64px;
  height: 84px;
}
.card {
  position: absolute;
  inset: 0;
  border-radius: 7px;
  border: 1.5px solid color-mix(in srgb, var(--color-gold-500) 75%, transparent);
  background:
    repeating-linear-gradient(45deg, color-mix(in srgb, var(--color-gold-500) 10%, transparent) 0 4px, transparent 4px 8px),
    var(--color-ink-950);
  box-shadow: 0 6px 18px color-mix(in srgb, var(--color-black) 50%, transparent);
  transform-origin: 50% 110%;
  animation: v-loader-fan 1.6s ease-in-out infinite;
}
.c1 { --angle: -22deg; }
.c2 { --angle: 0deg; z-index: 1; }
.c3 { --angle: 22deg; z-index: 2; }
@keyframes v-loader-fan {
  0%, 100% { transform: rotate(0deg); }
  45%, 60% { transform: rotate(var(--angle)); }
}
.label {
  font-family: ui-serif, Georgia, serif;
  font-size: 1.05rem;
  letter-spacing: 0.08em;
  opacity: 0.85;
}
@media (prefers-reduced-motion: reduce) {
  .card { animation: none; transform: rotate(var(--angle)); }
}
</style>
