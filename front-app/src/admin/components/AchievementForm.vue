<script setup lang="ts">
/**
 * Formulaire d'un succès spécial : nom, description, emblème et rang du blason, secret.
 * Le parent garde les données (v-model) et gère l'enregistrement (@submit).
 * Un ancien succès à emoji le garde tant qu'on ne choisit pas un emblème.
 */
import { computed, useId } from 'vue'
import { AchievementEmblem, EMBLEMS, TIERS, isEmblem, tierClass } from '@/rewards'
import type { AchievementText } from '../types'
import { ui } from '../ui'

withDefaults(defineProps<{ submitLabel?: string; busy?: boolean; cancellable?: boolean }>(), {
  submitLabel: 'Enregistrer', busy: false, cancellable: true,
})
const emit = defineEmits<{ submit: []; cancel: [] }>()
const text = defineModel<AchievementText>({ required: true })
const id = useId()

/** emoji d'un ancien succès spécial : proposé tel quel en plus des emblèmes */
const legacyEmoji = computed(() => (text.value.icon && !isEmblem(text.value.icon) ? text.value.icon : null))
const choices = computed(() => [
  ...EMBLEMS.map((e) => ({ key: e.key as string, label: e.label })),
  ...(legacyEmoji.value ? [{ key: legacyEmoji.value, label: 'Emoji actuel' }] : []),
])
</script>

<template>
  <form class="flex flex-col gap-2" @submit.prevent="text.label.trim() && emit('submit')">
    <input v-model="text.label" :class="ui.input" maxlength="60" placeholder="Nom du succès" aria-label="Nom du succès" required />
    <input
      v-model="text.description" :class="ui.input" maxlength="255"
      placeholder="Pourquoi on le reçoit (ex. Bêta-testeur de la première heure)" aria-label="Description"
    />

    <fieldset class="mt-1">
      <legend :class="ui.label">Emblème</legend>
      <div class="flex flex-wrap gap-1.5" :class="tierClass(text.tier)">
        <label
          v-for="c in choices" :key="c.key" :title="c.label"
          class="grid h-10 w-10 cursor-pointer place-items-center rounded-lg border text-lg transition"
          :class="text.icon === c.key ? 'border-gold-500 bg-gold-500/10' : 'border-mist-50/15 hover:bg-mist-50/10'"
        >
          <input v-model="text.icon" type="radio" :name="`${id}-icon`" :value="c.key" class="sr-only" :aria-label="c.label" />
          <AchievementEmblem :icon="c.key" class="emblem-inline h-6 w-6" />
        </label>
      </div>
    </fieldset>

    <label :for="`${id}-tier`" class="mt-1 flex items-center gap-2 text-sm text-mist-300">
      Rang
      <select :id="`${id}-tier`" v-model="text.tier" :class="ui.input" class="!w-auto">
        <option v-for="t in TIERS" :key="t.key" :value="t.key">{{ t.label }}</option>
      </select>
    </label>

    <label :for="`${id}-hidden`" class="flex items-center gap-2 text-sm text-mist-300">
      <input :id="`${id}-hidden`" v-model="text.hidden" type="checkbox" class="accent-gold-500" />
      Secret (caché tant qu’il n’est pas obtenu)
    </label>
    <div class="flex gap-2">
      <button type="submit" :class="ui.btnGold" :disabled="busy || !text.label.trim()">{{ submitLabel }}</button>
      <button v-if="cancellable" type="button" :class="ui.btnGhost" @click="emit('cancel')">Annuler</button>
    </div>
  </form>
</template>
