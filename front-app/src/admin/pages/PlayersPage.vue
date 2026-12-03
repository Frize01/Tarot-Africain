<script setup lang="ts">
/** Joueurs inscrits : recherche et derniers inscrits ; un clic ouvre la fiche du joueur. */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import adminApi from '../adminApi'
import PlayerSearch from '../components/PlayerSearch.vue'
import { type AdminUser, fullName } from '../types'
import { dateFmt, ui } from '../ui'

const router = useRouter()
const latest = ref<AdminUser[]>([])
const loading = ref(true)

onMounted(async () => {
  const res = await adminApi.searchPlayers()
  loading.value = false
  if (res.success) latest.value = res.data
})
const open = (u: AdminUser) => router.push({ name: 'admin-player', params: { id: u.id } })
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[340px_1fr]">
    <aside :class="ui.card" class="self-start">
      <PlayerSearch @pick="open" />
    </aside>

    <section :class="ui.card" aria-label="Derniers inscrits">
      <h2 :class="ui.label">Derniers inscrits</h2>
      <p v-if="loading" :class="ui.muted">Chargement…</p>
      <ul v-else>
        <li v-for="u in latest" :key="u.id" class="border-b border-white/5 last:border-0">
          <RouterLink :to="{ name: 'admin-player', params: { id: u.id } }" class="flex items-center gap-2 py-2 hover:text-[#f6c27f]">
            <span class="min-w-0 flex-1">
              <span class="block truncate text-sm">
                {{ fullName(u) }}<span v-if="u.isAdmin" :class="ui.tag" class="ml-2 bg-[#d9a441]/20 text-[#f6c27f]">Admin</span>
              </span>
              <span class="block truncate text-[11px] text-[#9fb1c2]">{{ u.email }}</span>
            </span>
            <span v-if="u.createdAt" class="shrink-0" :class="ui.muted">{{ dateFmt.format(new Date(u.createdAt)) }}</span>
          </RouterLink>
        </li>
      </ul>
    </section>
  </div>
</template>
