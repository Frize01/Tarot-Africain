<script setup lang="ts">
/** Page d'écoute des bruitages de partie (/dev/sons) : pour choisir et régler les sons. */
import { onMounted } from 'vue'
import { preloadSfx, sfx, SFX_NAMES, type SfxName } from '@/core/audio/sfx'
import { usePlayerSettings } from '@/core/settings/usePlayerSettings'

const settings = usePlayerSettings()
const LABELS: Record<SfxName, string> = {
  shuffle: 'Distribution (mélange)',
  cardPlace: 'Carte posée',
  cardFan: 'Manche à 1 carte : cartes retournées',
  trickCollect: 'Pli ramassé',
  bet: 'Annonce',
  roundEnd: 'Fin de manche (aucune vie perdue)',
  lifeLost: 'Fin de manche : vie perdue',
  tick: 'Minuteur (5 dernières secondes)',
  win: 'Victoire',
  gameOver: 'Défaite',
}
onMounted(() => { void preloadSfx() })
</script>

<template>
  <main class="mx-auto max-w-xl p-6 pt-24 text-parchment-50">
    <h1 class="mb-2 text-2xl font-bold text-gold-200">Bruitages de partie</h1>
    <p class="mb-4 text-sm opacity-80">Touche un son pour l'écouter (plusieurs fois : certains ont des variantes). Volume : {{ settings.volume }} %</p>
    <input v-model.number="settings.volume" type="range" min="0" max="100" class="mb-6 w-full" />
    <ul class="grid gap-2">
      <li v-for="name in SFX_NAMES" :key="name" class="flex items-center gap-2">
        <button type="button" class="cst-panel flex-1 px-4 py-3 text-left" @click="sfx(name)">{{ LABELS[name] }}</button>
        <button type="button" class="cst-panel px-3 py-3" title="à gauche" @click="sfx(name, { pan: -0.7 })">◀</button>
        <button type="button" class="cst-panel px-3 py-3" title="à droite" @click="sfx(name, { pan: 0.7 })">▶</button>
      </li>
    </ul>
  </main>
</template>
