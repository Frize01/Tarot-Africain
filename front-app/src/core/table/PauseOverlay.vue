<script setup lang="ts">
/**
 * Écran de pause, commun à tous les jeux : voile sur la table tant que l'hôte n'a pas repris.
 * L'hôte reprend d'ici ; les autres attendent ou quittent (la partie est gardée, cf. back-app
 * config('game.pause_max_days')). Sous le rouage et le vote, qui restent utilisables.
 */
import { computed } from 'vue'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{
  /** début de la pause (horloge client, ms) */
  pausedAt: number
  isHost: boolean
  hostName: string
  /** requête en cours (reprise) */
  busy?: boolean
}>()
const emit = defineEmits<{ resume: []; quit: [] }>()

const since = computed(() =>
  new Date(props.pausedAt).toLocaleString('fr-FR', { weekday: 'long', hour: '2-digit', minute: '2-digit' }))
</script>

<template>
  <div class="pause-veil" role="dialog" aria-modal="true" aria-labelledby="pause-title">
    <div class="pause-card">
      <VIcon name="pause" class="pause-icon" />
      <h2 id="pause-title" class="pause-title">Partie en pause</h2>
      <p class="pause-sub">
        {{ isHost ? 'Tu as mis la partie en pause' : `Mise en pause par ${hostName || "l'hôte"}` }}
        <span class="pause-since">depuis {{ since }}</span>
      </p>

      <template v-if="isHost">
        <p class="pause-hint">Les joueurs absents à la reprise seront joués par l'IA jusqu'à leur retour.</p>
        <div class="pause-actions">
          <button class="pause-btn primary" :disabled="busy" @click="emit('resume')">Reprendre la partie</button>
          <button class="pause-btn" @click="emit('quit')">Quitter, reprendre plus tard</button>
        </div>
      </template>
      <template v-else>
        <p class="pause-hint">
          En attente de l'hôte. Tu peux quitter : la partie t'attend
          (bouton « Partie en cours » de l'accueil ou fiche du jeu).
        </p>
        <div class="pause-actions">
          <button class="pause-btn" @click="emit('quit')">Quitter, revenir plus tard</button>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.pause-veil {
  position: fixed; inset: 0; z-index: 50;
  display: grid; place-items: center; padding: 16px;
  background: color-mix(in srgb, var(--color-ink-975) 72%, transparent);
  backdrop-filter: blur(3px);
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif;
  color: var(--color-parchment-50);
}
.pause-card {
  width: min(420px, 100%);
  padding: 22px 22px 18px; text-align: center;
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ruby-900) 96%, transparent), color-mix(in srgb, var(--color-ruby-950) 96%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 14px;
  box-shadow: 0 12px 32px color-mix(in srgb, var(--color-black) 55%, transparent);
}
.pause-icon { width: 44px; height: 44px; color: var(--color-gold-200); margin: 0 auto 6px; display: block; }
.pause-title { font-size: 22px; font-weight: 800; letter-spacing: 0.04em; color: var(--color-gold-200); }
.pause-sub { margin-top: 4px; font-size: 14px; }
.pause-since { display: block; font-size: 12px; opacity: 0.7; }
.pause-hint { margin-top: 12px; font-size: 12.5px; line-height: 1.45; opacity: 0.85; }
.pause-actions { margin-top: 16px; display: flex; flex-direction: column; gap: 8px; }
.pause-btn {
  padding: 10px 14px; border-radius: 10px; cursor: pointer;
  font: inherit; font-size: 14px; font-weight: 600;
  color: var(--color-parchment-50); background: color-mix(in srgb, var(--color-black) 30%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 55%, transparent);
}
.pause-btn:hover { background: color-mix(in srgb, var(--color-black) 45%, transparent); }
.pause-btn.primary { background: var(--color-gold-500); color: var(--color-ink-950); border-color: var(--color-gold-200); font-weight: 800; }
.pause-btn.primary:hover { background: var(--color-gold-300); }
.pause-btn:disabled { opacity: 0.6; cursor: wait; }
</style>
