<script setup lang="ts">
/** Page d'écoute des bruitages de partie (/dev/sons) : pour choisir et régler les sons. */
import { computed, onMounted, onUnmounted } from 'vue'
import { startAmbiance, stopAmbiance } from '@/core/audio/ambiance'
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
  kegStep: 'Tonneau : avance d’une place',
  kegBoom: 'Tonneau : explosion',
}
onMounted(() => { void preloadSfx() })
onUnmounted(stopAmbiance)

// ─── Candidats d'ambiance (dev/ambiance, non commité : à choisir) ───
interface Candidate { slot: string, label: string, file: string, title: string, user: string, url: string, loop: boolean }
const candFiles = import.meta.glob('./ambiance/*.mp3', { eager: true, import: 'default', query: '?url' }) as Record<string, string>
const candMeta = import.meta.glob('./ambiance/candidates.json', { eager: true, import: 'default' }) as Record<string, Candidate[]>
const candidates = Object.values(candMeta)[0] ?? []
const srcOf = (file: string) => candFiles[`./ambiance/${file}.mp3`]
const groups = computed(() => {
  const map = new Map<string, Candidate[]>()
  for (const c of candidates) map.set(c.label, [...(map.get(c.label) ?? []), c])
  return [...map.entries()]
})
const letter = (i: number) => String.fromCharCode(65 + i)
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

    <h2 class="mb-2 mt-10 text-xl font-bold text-gold-200">Ambiance des pièces</h2>
    <p class="mb-2 text-sm opacity-80">Ponctuations au hasard (toutes les 25 à 100 s). Ambiance : {{ settings.ambiance }} %</p>
    <input v-model.number="settings.ambiance" type="range" min="0" max="100" class="mb-3 w-full" />
    <div class="mb-6 flex gap-2">
      <button type="button" class="cst-panel px-4 py-3" @click="startAmbiance('salon')">Salon</button>
      <button type="button" class="cst-panel px-4 py-3" @click="startAmbiance('belvedere')">Belvédère</button>
      <button type="button" class="cst-panel px-4 py-3" @click="stopAmbiance()">Arrêter</button>
    </div>

    <template v-if="groups.length">
      <h2 class="mb-1 mt-10 text-xl font-bold text-gold-200">Ambiance : candidats</h2>
      <p class="mb-4 text-sm opacity-80">Les fonds bouclent (45 s d'extrait). Dis-moi la lettre retenue pour chaque ligne, ou « aucun ».</p>
      <section v-for="[label, list] in groups" :key="label" class="mb-5">
        <h3 class="mb-2 font-semibold text-gold-100">{{ label }}</h3>
        <ul class="grid gap-2">
          <li v-for="(c, i) in list" :key="c.file" class="cst-panel px-3 py-2">
            <div class="mb-1 text-sm"><strong>{{ letter(i) }}</strong> — {{ c.title }} <a :href="c.url" target="_blank" class="cst-link text-xs">({{ c.user }})</a></div>
            <audio :src="srcOf(c.file)" controls :loop="c.loop" preload="none" class="w-full" />
          </li>
        </ul>
      </section>
    </template>
  </main>
</template>
