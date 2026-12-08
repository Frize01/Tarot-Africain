<script setup lang="ts">
/**
 * Panneau de personnalisation du personnage (à droite du miroir de la crypte, sur grand écran).
 * Chaque changement est appliqué tout de suite au reflet (brouillon) ; « Enregistrer » le garde.
 * Pensé pour le tactile : boutons d'au moins 44 px, onglets qui défilent horizontalement.
 */
import { computed, ref, watch } from 'vue'
import VIcon from '@/components/VIcon.vue'
import { useLookEditor } from '@/composables/useLookEditor'
import { useCosmetics } from '@/composables/useCosmetics'
import { matchingPreset, type MirrorFocus } from '@/composables/lookSlots'
import {
  ACCENT_COLORS, BEARD_OPTIONS, BUILD_OPTIONS, GLASSES_OPTIONS, HAIR_COLORS, HAIR_OPTIONS, HAT_COLORS, HAT_OPTIONS,
  MOOD_OPTIONS, NECK_OPTIONS, OUTFIT_COLORS, PRESETS, SHIRT_COLORS, SKINS, SKIN_IDS, presetLook, randomLook,
} from '@/core/three/characters'

const emit = defineEmits<{ close: []; focus: [part: MirrorFocus] }>()

const { draft: look, dirty, savedFlash, set, setAll: setLook, save, blocked, blockedMessage } = useLookEditor()
const { lockHint: lk, colorLabel, allowed } = useCosmetics()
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
/* la caméra du miroir se rapproche de la tête pour les onglets du visage, recule pour la tenue */
watch(tab, (t) => emit('focus', t === 'visage' || t === 'cheveux' || t === 'chapeau' ? 'head' : t === 'tenue' ? 'torso' : 'bust'))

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
            <button v-for="s in skinSwatches" :key="s.value" type="button" class="swatch" :class="{ on: look.skin === s.value, locked: !!lk('skin', s.value) }" :title="lk('skin', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="colorLabel('skin', s.value, s.label)" :aria-pressed="look.skin === s.value" @click="set('skin', s.value)"><VIcon v-if="lk('skin', s.value)" name="lock" class="lock-badge" /></button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Humeur</legend>
          <div class="row">
            <button v-for="o in MOOD_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.mood === o.value, locked: !!lk('mood', o.value) }" :title="lk('mood', o.value) ?? undefined" :aria-pressed="look.mood === o.value" @click="set('mood', o.value)"><VIcon v-if="lk('mood', o.value)" name="lock" class="lock" />{{ o.label }}</button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Barbe</legend>
          <div class="row">
            <button v-for="o in BEARD_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.beard === o.value, locked: !!lk('beard', o.value) }" :title="lk('beard', o.value) ?? undefined" :aria-pressed="look.beard === o.value" @click="set('beard', o.value)"><VIcon v-if="lk('beard', o.value)" name="lock" class="lock" />{{ o.label }}</button>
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
            <button v-for="o in GLASSES_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.glasses === o.value, locked: !!lk('glasses', o.value) }" :title="lk('glasses', o.value) ?? undefined" :aria-pressed="look.glasses === o.value" @click="set('glasses', o.value)"><VIcon v-if="lk('glasses', o.value)" name="lock" class="lock" />{{ o.label }}</button>
          </div>
        </fieldset>
      </template>

      <template v-else-if="tab === 'cheveux'">
        <fieldset class="group-f">
          <legend>Coiffure</legend>
          <div class="row">
            <button v-for="o in HAIR_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.hair === o.value, locked: !!lk('hair', o.value) }" :title="lk('hair', o.value) ?? undefined" :aria-pressed="look.hair === o.value" @click="set('hair', o.value)"><VIcon v-if="lk('hair', o.value)" name="lock" class="lock" />{{ o.label }}</button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Couleur (cheveux et barbe)</legend>
          <div class="row">
            <button v-for="s in swatches(HAIR_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.hairColor === s.value, locked: !!lk('hairColor', s.value) }" :title="lk('hairColor', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Couleur ${colorLabel('hairColor', s.value, s.value)}`" :aria-pressed="look.hairColor === s.value" @click="set('hairColor', s.value)"><VIcon v-if="lk('hairColor', s.value)" name="lock" class="lock-badge" /></button>
          </div>
        </fieldset>
      </template>

      <template v-else-if="tab === 'chapeau'">
        <fieldset class="group-f">
          <legend>Couvre-chef</legend>
          <div class="row">
            <button v-for="o in HAT_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.hat === o.value, locked: !!lk('hat', o.value) }" :title="lk('hat', o.value) ?? undefined" :aria-pressed="look.hat === o.value" @click="set('hat', o.value)"><VIcon v-if="lk('hat', o.value)" name="lock" class="lock" />{{ o.label }}</button>
          </div>
        </fieldset>
        <template v-if="look.hat !== 'aucun'">
          <fieldset class="group-f">
            <legend>Couleur</legend>
            <div class="row">
              <button v-for="s in swatches(HAT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.hatColor === s.value, locked: !!lk('hatColor', s.value) }" :title="lk('hatColor', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Couleur ${colorLabel('hatColor', s.value, s.value)}`" :aria-pressed="look.hatColor === s.value" @click="set('hatColor', s.value)"><VIcon v-if="lk('hatColor', s.value)" name="lock" class="lock-badge" /></button>
            </div>
          </fieldset>
          <fieldset v-if="look.hat !== 'beret'" class="group-f">
            <legend>Ruban</legend>
            <div class="row">
              <button v-for="s in swatches(ACCENT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.hatBand === s.value, locked: !!lk('hatBand', s.value) }" :title="lk('hatBand', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Ruban ${colorLabel('hatBand', s.value, s.value)}`" :aria-pressed="look.hatBand === s.value" @click="set('hatBand', s.value)"><VIcon v-if="lk('hatBand', s.value)" name="lock" class="lock-badge" /></button>
            </div>
          </fieldset>
        </template>
      </template>

      <template v-else-if="tab === 'tenue'">
        <fieldset class="group-f">
          <legend>Veste</legend>
          <div class="row">
            <button v-for="s in swatches(OUTFIT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.coat === s.value, locked: !!lk('coat', s.value) }" :title="lk('coat', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Veste ${colorLabel('coat', s.value, s.value)}`" :aria-pressed="look.coat === s.value" @click="set('coat', s.value)"><VIcon v-if="lk('coat', s.value)" name="lock" class="lock-badge" /></button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Chemise</legend>
          <div class="row">
            <button v-for="s in swatches(SHIRT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.shirt === s.value, locked: !!lk('shirt', s.value) }" :title="lk('shirt', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Chemise ${colorLabel('shirt', s.value, s.value)}`" :aria-pressed="look.shirt === s.value" @click="set('shirt', s.value)"><VIcon v-if="lk('shirt', s.value)" name="lock" class="lock-badge" /></button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Boutons</legend>
          <div class="row">
            <button type="button" class="chip" :class="{ on: look.buttons === null }" :aria-pressed="look.buttons === null" @click="set('buttons', null)">Sans</button>
            <button v-for="s in swatches(ACCENT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.buttons === s.value, locked: !!lk('buttons', s.value) }" :title="lk('buttons', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Boutons ${colorLabel('buttons', s.value, s.value)}`" :aria-pressed="look.buttons === s.value" @click="set('buttons', s.value)"><VIcon v-if="lk('buttons', s.value)" name="lock" class="lock-badge" /></button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Au cou</legend>
          <div class="row">
            <button v-for="o in NECK_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.neck === o.value, locked: !!lk('neck', o.value) }" :title="lk('neck', o.value) ?? undefined" :aria-pressed="look.neck === o.value" @click="set('neck', o.value)"><VIcon v-if="lk('neck', o.value)" name="lock" class="lock" />{{ o.label }}</button>
          </div>
          <div v-if="look.neck !== 'rien'" class="row mt-3">
            <button v-for="s in swatches(ACCENT_COLORS)" :key="s.value" type="button" class="swatch" :class="{ on: look.neckColor === s.value, locked: !!lk('neckColor', s.value) }" :title="lk('neckColor', s.value) ?? undefined" :style="{ background: s.color }" :aria-label="`Couleur ${colorLabel('neckColor', s.value, s.value)}`" :aria-pressed="look.neckColor === s.value" @click="set('neckColor', s.value)"><VIcon v-if="lk('neckColor', s.value)" name="lock" class="lock-badge" /></button>
          </div>
        </fieldset>
        <fieldset class="group-f">
          <legend>Carrure</legend>
          <div class="row">
            <button v-for="o in BUILD_OPTIONS" :key="o.value" type="button" class="chip" :class="{ on: look.build === o.value, locked: !!lk('build', o.value) }" :title="lk('build', o.value) ?? undefined" :aria-pressed="look.build === o.value" @click="set('build', o.value)"><VIcon v-if="lk('build', o.value)" name="lock" class="lock" />{{ o.label }}</button>
          </div>
        </fieldset>
      </template>
    </div>

    <footer class="mt-auto flex flex-wrap items-center gap-3 border-t border-gold-300/25 px-4 py-4 sm:px-5">
      <button type="button" class="cst-btn-ghost min-h-11" @click="setLook(randomLook(allowed))">Au hasard</button>
      <span class="cst-muted flex-1 text-xs">{{ savedFlash ? 'Enregistré !' : blocked.length ? blockedMessage : dirty ? 'Modifications non enregistrées' : '' }}</span>
      <button type="button" class="cst-btn min-h-11" :disabled="!dirty || blocked.length > 0" @click="save">
        <VIcon v-if="savedFlash" name="check" /> {{ savedFlash ? 'Enregistré' : 'Enregistrer' }}
      </button>
    </footer>

    <!-- fermeture avec des changements non enregistrés -->
    <div v-if="confirmQuit" class="cst-backdrop absolute inset-0 z-10 grid place-items-center rounded-xl p-6">
      <div class="cst-panel w-full max-w-sm p-5 text-center">
        <p class="mb-4 font-semibold">Quitter sans enregistrer vos changements ?</p>
        <div class="flex flex-col gap-2">
          <button v-if="!blocked.length" type="button" class="cst-btn min-h-11" @click="save(); emit('close')">Enregistrer et quitter</button>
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

/* verrouillé : on peut l'essayer (cadenas, indice au survol), pas l'enregistrer */
.chip.locked:not(.on) { border-style: dashed; color: color-mix(in srgb, var(--color-parchment-50) 70%, transparent); }
.chip .lock { margin-right: .35rem; font-size: .85em; color: var(--color-gold-300); }
.chip.on .lock { color: var(--color-ink-900); }
.swatch { position: relative; }
.swatch.locked { border-style: dashed; border-color: var(--color-gold-300); }
.lock-badge {
  position: absolute; right: -.3rem; bottom: -.3rem; padding: .15rem; font-size: .7rem; border-radius: 9999px;
  color: var(--color-gold-300); background: var(--color-ink-975);
}

.group-f legend { margin-bottom: .6rem; color: var(--color-gold-300); font-size: .8rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.row { display: flex; flex-wrap: wrap; gap: .6rem; }
</style>
