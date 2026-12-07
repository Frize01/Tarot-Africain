<script setup lang="ts">
/**
 * Panneau de personnalisation du personnage (à droite du miroir de la crypte, sur grand écran).
 * Chaque changement est appliqué tout de suite au reflet (brouillon) ; « Enregistrer » le garde.
 * Pensé pour le tactile : boutons d'au moins 44 px, onglets qui défilent horizontalement.
 */
import { computed, ref, watch } from 'vue'
import VIcon from '@/components/VIcon.vue'
import { useLookEditor } from '@/composables/useLookEditor'
import { matchingPreset } from '@/composables/lookSlots'
import {
  ACCENT_COLORS, BEARD_OPTIONS, BUILD_OPTIONS, GLASSES_OPTIONS, HAIR_COLORS, HAIR_OPTIONS, HAT_COLORS, HAT_OPTIONS,
  MOOD_OPTIONS, NECK_OPTIONS, OUTFIT_COLORS, PRESETS, SHIRT_COLORS, SKINS, SKIN_IDS, presetLook, randomLook,
} from '@/core/three/characters'

const emit = defineEmits<{ close: []; focus: [part: 'head' | 'bust'] }>()

const { draft: look, dirty, savedFlash, set, setAll: setLook, save } = useLookEditor()
const confirmQuit = ref(false)
function close() {
  if (dirty.value) confirmQuit.value = true
  else emit('close')
}

const TABS = [
  { id: 'modeles', label: 'Modèles' },
  { id: 'visage', label: 'Visage' },
  { id: 'cheveux', label: 'Cheveux' },
  { id: 'chapeau', label: 'Chapeau' },
  { id: 'tenue', label: 'Tenue' },
] as const
type TabId = typeof TABS[number]['id']
const tab = ref<TabId>('modeles')
/* la caméra du miroir se rapproche de la tête pour les onglets du visage */
watch(tab, (t) => emit('focus', t === 'visage' || t === 'cheveux' || t === 'chapeau' ? 'head' : 'bust'))

/** modèle dont le look actuel est une copie exacte (aucun si le joueur a retouché) */
const currentPreset = computed(() => matchingPreset(look.value))
const skinSwatches = SKIN_IDS.map((id) => ({ value: id, color: SKINS[id].base, label: SKINS[id].label }))
const swatches = (list: string[]) => list.map((c) => ({ value: c, color: c, label: c }))
</script>

<template>
  <section class="cst-panel relative flex w-full flex-col" aria-label="Personnalisation du personnage">
    <header class="flex items-center justify-between gap-3 px-4 pt-4 sm:px-5">
      <h3 class="font-luckiest text-2xl tracking-wide text-gold-300">Votre personnage</h3>
      <button type="button" class="grid size-11 shrink-0 place-items-center rounded-full text-parchment-50 hover:bg-gold-300/10" aria-label="Fermer la personnalisation" @click="close">
        <VIcon name="close" />
      </button>
    </header>

    <!-- onglets : défilent horizontalement sur petit écran -->
    <nav class="tabs mt-3 flex gap-2 overflow-x-auto px-4 pb-1 sm:px-5" role="tablist">
      <button
        v-for="t in TABS" :key="t.id" type="button" role="tab" :aria-selected="tab === t.id"
        class="chip shrink-0" :class="{ on: tab === t.id }" @click="tab = t.id"
      >{{ t.label }}</button>
    </nav>

    <div class="flex flex-col gap-5 px-4 py-5 sm:px-5">
      <!-- Modèles : 8 points de départ -->
      <template v-if="tab === 'modeles'">
        <p class="cst-muted text-sm">Partez d'un modèle, puis retouchez chaque détail dans les autres onglets.</p>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
          <button
            v-for="p in PRESETS" :key="p.id" type="button" class="chip justify-center" :class="{ on: currentPreset === p.id }"
            @click="setLook(presetLook(p.id, look.skin))"
          >{{ p.name }}</button>
        </div>
      </template>

      <template v-else-if="tab === 'visage'">
        <fieldset class="group-f">
          <legend>Teint</legend>
          <div class="row">
            <button v-for="s in skinSwatches" :key="s.value" type="button" class="swatch" :class="{ on: look.skin === s.value }" :style="{ background: s.color }" :aria-label="s.label" :aria-pressed="look.skin === s.value" @click="set('skin', s.value)" />
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Humeur</legend>
          <div class="row">
            <button v-for="o in MOOD_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.mood === o.value }" :aria-pressed="look.mood === o.value" @click="set('mood', o.value)">{{ o.label }}</button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Barbe</legend>
          <div class="row">
            <button v-for="o in BEARD_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.beard === o.value }" :aria-pressed="look.beard === o.value" @click="set('beard', o.value)">{{ o.label }}</button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Moustache</legend>
          <div class="row">
            <button type="button" class="chip" :class="{ on: !look.mustache }" :aria-pressed="!look.mustache" @click="set('mustache', false)">Sans</button>
            <button type="button" class="chip" :class="{ on: look.mustache }" :aria-pressed="look.mustache" @click="set('mustache', true)">Avec</button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Lunettes</legend>
          <div class="row">
            <button v-for="o in GLASSES_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.glasses === o.value }" :aria-pressed="look.glasses === o.value" @click="set('glasses', o.value)">{{ o.label }}</button>
          </div>
        </fieldset>
      </template>

      <template v-else-if="tab === 'cheveux'">
        <fieldset class="group-f">
          <legend>Coiffure</legend>
          <div class="row">
            <button v-for="o in HAIR_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.hair === o.value }" :aria-pressed="look.hair === o.value" @click="set('hair', o.value)">{{ o.label }}</button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Couleur (cheveux et barbe)</legend>
          <div class="row">
            <button v-for="s in swatches(HAIR_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.hairColor === s.value }" :style="{ background: s.color }" :aria-label="`Couleur ${s.label}`" :aria-pressed="look.hairColor === s.value" @click="set('hairColor', s.value)" />
          </div>
        </fieldset>
      </template>

      <template v-else-if="tab === 'chapeau'">
        <fieldset class="group-f">
          <legend>Couvre-chef</legend>
          <div class="row">
            <button v-for="o in HAT_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.hat === o.value }" :aria-pressed="look.hat === o.value" @click="set('hat', o.value)">{{ o.label }}</button>
          </div>
        </fieldset>
        <template v-if="look.hat !== 'aucun'">
          <fieldset class="group-f">
            <legend>Couleur</legend>
            <div class="row">
              <button v-for="s in swatches(HAT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.hatColor === s.value }" :style="{ background: s.color }" :aria-label="`Couleur ${s.label}`" :aria-pressed="look.hatColor === s.value" @click="set('hatColor', s.value)" />
            </div>
          </fieldset>
          <fieldset v-if="look.hat !== 'beret'" class="group-f">
            <legend>Ruban</legend>
            <div class="row">
              <button v-for="s in swatches(ACCENT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.hatBand === s.value }" :style="{ background: s.color }" :aria-label="`Ruban ${s.label}`" :aria-pressed="look.hatBand === s.value" @click="set('hatBand', s.value)" />
            </div>
          </fieldset>
        </template>
      </template>

      <template v-else-if="tab === 'tenue'">
        <fieldset class="group-f">
          <legend>Veste</legend>
          <div class="row">
            <button v-for="s in swatches(OUTFIT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.coat === s.value }" :style="{ background: s.color }" :aria-label="`Veste ${s.label}`" :aria-pressed="look.coat === s.value" @click="set('coat', s.value)" />
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Chemise</legend>
          <div class="row">
            <button v-for="s in swatches(SHIRT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.shirt === s.value }" :style="{ background: s.color }" :aria-label="`Chemise ${s.label}`" :aria-pressed="look.shirt === s.value" @click="set('shirt', s.value)" />
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Boutons</legend>
          <div class="row">
            <button type="button" class="chip" :class="{ on: look.buttons === null }" :aria-pressed="look.buttons === null" @click="set('buttons', null)">Sans</button>
            <button v-for="s in swatches(ACCENT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.buttons === s.value }" :style="{ background: s.color }" :aria-label="`Boutons ${s.label}`" :aria-pressed="look.buttons === s.value" @click="set('buttons', s.value)" />
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Au cou</legend>
          <div class="row">
            <button v-for="o in NECK_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.neck === o.value }" :aria-pressed="look.neck === o.value" @click="set('neck', o.value)">{{ o.label }}</button>
          </div>
          <div v-if="look.neck !== 'rien'" class="row mt-3">
            <button v-for="s in swatches(ACCENT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.neckColor === s.value }" :style="{ background: s.color }" :aria-label="`Couleur ${s.label}`" :aria-pressed="look.neckColor === s.value" @click="set('neckColor', s.value)" />
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Carrure</legend>
          <div class="row">
            <button v-for="o in BUILD_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.build === o.value }" :aria-pressed="look.build === o.value" @click="set('build', o.value)">{{ o.label }}</button>
          </div>
        </fieldset>
      </template>
    </div>

    <footer class="mt-auto flex flex-wrap items-center gap-3 border-t border-gold-300/25 px-4 py-4 sm:px-5">
      <button type="button" class="cst-btn-ghost min-h-11" @click="setLook(randomLook())">Au hasard</button>
      <span class="cst-muted flex-1 text-xs">{{ savedFlash ? 'Enregistré !' : dirty ? 'Modifications non enregistrées' : '' }}</span>
      <button type="button" class="cst-btn min-h-11" :disabled="!dirty" @click="save">
        <VIcon v-if="savedFlash" name="check" /> {{ savedFlash ? 'Enregistré' : 'Enregistrer' }}
      </button>
    </footer>

    <!-- fermeture avec des changements non enregistrés -->
    <div v-if="confirmQuit" class="cst-backdrop absolute inset-0 z-10 grid place-items-center rounded-xl p-6">
      <div class="cst-panel w-full max-w-sm p-5 text-center">
        <p class="mb-4 font-semibold">Quitter sans enregistrer vos changements ?</p>
        <div class="flex flex-col gap-2">
          <button type="button" class="cst-btn min-h-11" @click="save(); emit('close')">Enregistrer et quitter</button>
          <button type="button" class="cst-btn-ghost min-h-11" @click="emit('close')">Quitter sans enregistrer</button>
          <button type="button" class="cst-link min-h-11" @click="confirmQuit = false">Continuer</button>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.tabs { scrollbar-width: none; -webkit-overflow-scrolling: touch; }
.tabs::-webkit-scrollbar { display: none; }

.chip {
  display: inline-flex; align-items: center;
  min-height: 2.75rem; padding: 0 1rem; border-radius: 9999px;
  border: 1.5px solid color-mix(in srgb, var(--color-gold-300) 45%, transparent);
  background: color-mix(in srgb, var(--color-black) 25%, transparent);
  color: var(--color-parchment-50); font-size: .875rem; font-weight: 600; white-space: nowrap;
  transition: background-color .15s, border-color .15s, color .15s;
}
.chip:hover { border-color: var(--color-gold-300); }
.chip.on {
  background: linear-gradient(180deg, var(--color-gold-300), var(--color-gold-500));
  border-color: var(--color-gold-300); color: var(--color-ink-900);
}

.swatch {
  width: 2.75rem; height: 2.75rem; border-radius: 9999px; flex: none;
  border: 2px solid color-mix(in srgb, var(--color-black) 50%, transparent);
  box-shadow: inset 0 -4px 8px color-mix(in srgb, var(--color-black) 30%, transparent);
  transition: transform .15s, box-shadow .15s;
}
.swatch:hover { transform: scale(1.06); }
.swatch.on {
  box-shadow: 0 0 0 2px var(--color-ink-975), 0 0 0 4px var(--color-gold-300), inset 0 -4px 8px color-mix(in srgb, var(--color-black) 30%, transparent);
}

.group-f legend { margin-bottom: .6rem; color: var(--color-gold-300); font-size: .8rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.row { display: flex; flex-wrap: wrap; gap: .6rem; }
</style>
