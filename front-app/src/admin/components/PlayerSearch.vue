<script setup lang="ts">
/**
 * Recherche de joueurs inscrits (prénom, nom ou email) avec suggestions.
 * Chaque résultat passe par le slot `action` (ex. bouton « Attribuer »), ou est cliquable (@pick).
 */
import { ref, useId, watch } from 'vue'
import adminApi from '../adminApi'
import { type AdminUser, fullName } from '../types'
import { ui } from '../ui'

withDefaults(defineProps<{ label?: string; placeholder?: string }>(), {
  label: 'Rechercher un joueur', placeholder: 'Prénom, nom ou email…',
})
const emit = defineEmits<{ pick: [user: AdminUser] }>()
defineSlots<{ action?: (props: { user: AdminUser }) => unknown }>()

const id = useId()
const q = ref('')
const results = ref<AdminUser[]>([])
const searching = ref(false)

let timer: ReturnType<typeof setTimeout> | undefined
watch(q, (value) => {
  clearTimeout(timer)
  const query = value.trim()
  if (query.length < 2) { results.value = []; return }
  timer = setTimeout(async () => {
    searching.value = true
    const res = await adminApi.searchPlayers(query)
    searching.value = false
    if (res.success && q.value.trim() === query) results.value = res.data
  }, 250)
})
</script>

<template>
  <div>
    <label :for="id" :class="ui.label">{{ label }}</label>
    <input :id="id" v-model="q" type="search" :class="ui.input" :placeholder="placeholder" autocomplete="off" />

    <ul v-if="results.length" class="mt-2 max-h-64 overflow-y-auto rounded-lg border border-mist-50/10">
      <li v-for="u in results" :key="u.id" class="flex items-center gap-2 border-b border-mist-50/5 px-2.5 py-2 last:border-0">
        <button type="button" class="min-w-0 flex-1 text-left" @click="emit('pick', u)">
          <span class="block truncate text-sm hover:text-ember-200">{{ fullName(u) }}</span>
          <span class="block truncate text-[11px] text-mist-400">{{ u.email }}</span>
        </button>
        <slot name="action" :user="u" />
      </li>
    </ul>
    <p v-else-if="q.trim().length >= 2 && !searching" class="mt-2" :class="ui.muted">Aucun joueur inscrit trouvé.</p>
  </div>
</template>
