<script setup lang="ts">
/**
 * Détenteurs (succès, titre, cosmétique) : nom (lien vers la fiche), email, date d'obtention, titre affiché ;
 * bouton « Retirer » (succès seulement : titres et cosmétiques viennent des succès, readonly).
 */
import { type AdminUser, fullName } from '../types'
import { dateFmt, ui } from '../ui'
import VIcon from '@/components/VIcon.vue'

withDefaults(defineProps<{ holders: AdminUser[]; busyId?: number | null; emptyText?: string; readonly?: boolean }>(), {
  busyId: null, emptyText: 'Personne ne l’a encore.', readonly: false,
})
const emit = defineEmits<{ revoke: [user: AdminUser] }>()
</script>

<template>
  <p v-if="!holders.length" :class="ui.muted">{{ emptyText }}</p>
  <ul v-else>
    <li v-for="h in holders" :key="h.id" class="flex items-center gap-2 border-b border-mist-50/5 py-2 last:border-0">
      <span class="min-w-0 flex-1">
        <RouterLink :to="{ name: 'admin-player', params: { id: h.id } }" class="block truncate text-sm hover:text-ember-200">
          {{ fullName(h) }}<span v-if="h.active" class="ml-1 text-[10px] text-ember-200" title="L’affiche sous son pseudo"><VIcon name="star" /> affiché</span>
        </RouterLink>
        <span class="block truncate text-[11px] text-mist-400">
          {{ h.email }}<template v-if="h.earnedAt"> · {{ dateFmt.format(new Date(h.earnedAt)) }}</template>
        </span>
      </span>
      <button v-if="!readonly" type="button" :class="ui.btnDanger" :disabled="busyId === h.id" @click="emit('revoke', h)">Retirer</button>
    </li>
  </ul>
</template>
