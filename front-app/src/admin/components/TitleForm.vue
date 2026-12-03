<script setup lang="ts">
/**
 * Formulaire d'un titre créé dans l'administration : nom, description, secret, effet visuel (aperçu en direct).
 * Le parent garde les données (v-model) et gère l'enregistrement (@submit).
 */
import { useId } from 'vue'
import { TitleBadge } from '@/rewards'
import type { TitleText } from '../types'
import { ui } from '../ui'
import { useTitleEffects } from '../useTitleEffects'

withDefaults(defineProps<{ submitLabel?: string; busy?: boolean; cancellable?: boolean }>(), {
  submitLabel: 'Enregistrer', busy: false, cancellable: true,
})
const emit = defineEmits<{ submit: []; cancel: [] }>()
const text = defineModel<TitleText>({ required: true })
const id = useId()
const { effects } = useTitleEffects()
</script>

<template>
  <form class="flex flex-col gap-2" @submit.prevent="text.label.trim() && emit('submit')">
    <input v-model="text.label" :class="ui.input" maxlength="60" placeholder="Nom du titre" aria-label="Nom du titre" required />
    <input
      v-model="text.description" :class="ui.input" maxlength="255"
      placeholder="Comment l’obtenir (optionnel)" aria-label="Comment l’obtenir"
    />
    <div class="flex flex-wrap items-center gap-3">
      <label :for="`${id}-effect`" class="text-sm text-[#c9d6e3]">Effet</label>
      <select :id="`${id}-effect`" v-model="text.effect" :class="ui.input" class="!w-auto">
        <option :value="null">Aucun</option>
        <option v-for="e in effects" :key="e.key" :value="e.key">{{ e.label }}</option>
      </select>
      <span v-if="text.label.trim()" class="text-sm text-[#c9d6e3]">
        Aperçu : <TitleBadge :title="{ label: text.label, effect: text.effect }" class="text-[#f6c27f]" />
      </span>
    </div>
    <label :for="`${id}-hidden`" class="flex items-center gap-2 text-sm text-[#c9d6e3]">
      <input :id="`${id}-hidden`" v-model="text.hidden" type="checkbox" class="accent-[#d9a441]" />
      Secret (« ??? » tant qu’il n’est pas obtenu)
    </label>
    <div class="flex gap-2">
      <button type="submit" :class="ui.btnGold" :disabled="busy || !text.label.trim()">{{ submitLabel }}</button>
      <button v-if="cancellable" type="button" :class="ui.btnGhost" @click="emit('cancel')">Annuler</button>
    </div>
  </form>
</template>
