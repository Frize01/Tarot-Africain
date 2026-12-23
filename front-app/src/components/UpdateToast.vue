<script setup lang="ts">
/**
 * Contenu du toast « nouvelle version disponible » (cf. main.ts) : un vrai bouton pour mettre à jour,
 * et « Plus tard » qui le ferme (il reviendra tant que la mise à jour n'est pas faite).
 */
const emit = defineEmits<{ update: [], 'close-toast': [] }>()
</script>

<template>
  <div class="update-toast">
    <p class="update-toast__text">
      <strong>Nouvelle version disponible</strong>
      <span>Mettez à jour pour profiter des dernières nouveautés.</span>
    </p>
    <div class="update-toast__actions">
      <button type="button" class="update-toast__later" @click.stop="emit('close-toast')">Plus tard</button>
      <button type="button" class="update-toast__go" @click.stop="emit('update')">Mettre à jour</button>
    </div>
  </div>
</template>

<style scoped>
.update-toast { display: flex; flex-direction: column; gap: 10px; }
.update-toast__text { display: flex; flex-direction: column; gap: 2px; margin: 0; line-height: 1.3; }
.update-toast__text strong { color: var(--color-gold-200); font-size: 15px; }
.update-toast__text span { font-size: 13px; opacity: 0.85; }
.update-toast__actions { display: flex; justify-content: flex-end; gap: 8px; }
.update-toast__actions button {
  min-height: 36px; padding: 0 14px;
  border-radius: 0.45rem;
  font-size: 13px; font-weight: 600;
  transition: background-color 0.2s, transform 0.15s;
}
.update-toast__actions button:active { transform: scale(0.96); }
.update-toast__later {
  color: var(--color-parchment-50);
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 35%, transparent);
}
.update-toast__go {
  background: var(--color-gold-300);
  color: var(--color-ink-975);
}
.update-toast__go:hover { background: var(--color-gold-200); }
</style>
