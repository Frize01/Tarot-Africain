<script setup lang="ts">
/**
 * Préférences du joueur, communes à tous les jeux : affichage 2D / 3D, qualité 3D, son, animations,
 * raccourci Tab du tableau de partie, vibrations.
 * Stockées dans le navigateur (usePlayerSettings, useViewPreference) : aussi pour les invités.
 * Utilisé par le rouage en partie et par la zone « Paramètres » de la navbar (SidePanel).
 */
import { useViewPreference } from '@/composables/useViewPreference'
import { canVibrate, usePlayerSettings, type Quality3D } from './usePlayerSettings'
import './settings.css'

/** en partie : les changements s'appliquent aussitôt à la table */
const props = withDefaults(defineProps<{ inGame?: boolean }>(), { inGame: false })

const settings = usePlayerSettings()
const { mode, setMode } = useViewPreference()

/** clavier physique et souris : le raccourci Tab n'a de sens que là */
const hasKeyboard = typeof window !== 'undefined' && !!window.matchMedia?.('(hover: hover) and (pointer: fine)').matches

const QUALITIES: { value: Quality3D; label: string }[] = [
  { value: 'low', label: 'Basse' },
  { value: 'medium', label: 'Moyenne' },
  { value: 'high', label: 'Haute' },
]
</script>

<template>
  <div class="prefs gs-list">
    <div class="gs-row">
      <div>
        <p class="gs-label">Affichage</p>
        <p class="gs-hint">{{ props.inGame ? 'La table bascule aussitôt.' : 'Vue de la table pendant les parties.' }}</p>
      </div>
      <div class="gs-seg" role="radiogroup" aria-label="Affichage">
        <button type="button" role="radio" :aria-checked="mode === '2d'" :class="{ on: mode === '2d' }" @click="setMode('2d')">2D</button>
        <button type="button" role="radio" :aria-checked="mode === '3d'" :class="{ on: mode === '3d' }" @click="setMode('3d')">3D</button>
      </div>
    </div>

    <div class="gs-row" :class="{ disabled: mode !== '3d' }">
      <div>
        <p class="gs-label">Qualité 3D</p>
        <p class="gs-hint">
          {{ mode !== '3d' ? 'Seulement en vue 3D.' : props.inGame ? 'Recharge la scène (quelques secondes).' : 'Baisse-la si la table rame.' }}
        </p>
      </div>
      <div class="gs-seg" role="radiogroup" aria-label="Qualité 3D">
        <button
          v-for="q in QUALITIES" :key="q.value" type="button" role="radio"
          :aria-checked="settings.quality === q.value" :class="{ on: settings.quality === q.value }"
          :disabled="mode !== '3d'" @click="settings.quality = q.value"
        >{{ q.label }}</button>
      </div>
    </div>

    <div class="gs-row gs-col">
      <div class="gs-line">
        <p class="gs-label">Son</p>
        <span class="gs-value">{{ settings.volume }} %</span>
      </div>
      <input
        v-model.number="settings.volume" type="range" min="0" max="100" step="5"
        class="gs-range" aria-label="Volume" :style="{ '--fill': `${settings.volume}%` }"
      />
      <p class="gs-hint">Bruitages de la partie : cartes, plis, annonces… (0 = tout coupé).</p>
    </div>

    <div class="gs-row gs-col">
      <div class="gs-line">
        <p class="gs-label">Ambiance</p>
        <span class="gs-value">{{ settings.ambiance }} %</span>
      </div>
      <input
        v-model.number="settings.ambiance" type="range" min="0" max="100" step="5"
        class="gs-range" aria-label="Ambiance" :style="{ '--fill': `${settings.ambiance}%` }"
      />
      <p class="gs-hint">Fond sonore de la pièce : vent, horloge…</p>
    </div>

    <label class="gs-row gs-click">
      <div>
        <p class="gs-label">Animations</p>
        <p class="gs-hint">Transitions, fondus et effets de l'interface.</p>
      </div>
      <input v-model="settings.animations" type="checkbox" class="gs-switch" aria-label="Animations" />
    </label>

    <label v-if="hasKeyboard" class="gs-row gs-click">
      <div>
        <p class="gs-label">Tableau de partie (Tab)</p>
        <p class="gs-hint">Maintiens Tab pour l'afficher. Un appui bref garde la navigation au clavier.</p>
      </div>
      <input v-model="settings.tabBoard" type="checkbox" class="gs-switch" aria-label="Tableau de partie avec la touche Tab" />
    </label>

    <label v-if="canVibrate" class="gs-row gs-click">
      <div>
        <p class="gs-label">Vibrations</p>
        <p class="gs-hint">Quand c'est à toi de jouer.</p>
      </div>
      <input v-model="settings.vibrations" type="checkbox" class="gs-switch" />
    </label>
  </div>
</template>
