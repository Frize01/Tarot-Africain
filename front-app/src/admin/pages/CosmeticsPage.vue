<script setup lang="ts">
/** Cosmétiques : ceux à débloquer (succès ou boutique : combien de joueurs les ont), puis les gratuits par catégorie. */
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import adminApi from '../adminApi'
import type { AdminCosmetic } from '../types'
import { COSMETIC_CATEGORIES, giversText } from '../labels'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'
import { TIERS, tierClass } from '@/rewards'

const rarityName = (r: string) => TIERS.find((t) => t.key === r)?.label ?? r

const toast = useToast()
const items = ref<AdminCosmetic[]>([])
const loading = ref(true)

onMounted(async () => {
  const res = await adminApi.getCosmetics()
  loading.value = false
  if (res.success) items.value = res.data
  else toast.error(res.message || 'Impossible de charger les cosmétiques')
})

/** à débloquer (donnés par des succès) : en tête */
const locked = computed(() => items.value.filter((c) => c.source !== 'free'))
/** gratuits, par catégorie (consultation) */
const freeGroups = computed(() => {
  const map = new Map<string, AdminCosmetic[]>()
  for (const c of items.value) if (c.source === 'free') map.set(c.category, [...(map.get(c.category) ?? []), c])
  return [...map.entries()].map(([key, list]) => ({ key, name: COSMETIC_CATEGORIES[key] ?? key, list }))
})
</script>

<template>
  <p v-if="loading" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="flex flex-col gap-8">
    <p :class="ui.muted">
      Les cosmétiques se définissent dans le code (un fichier par catégorie) : voir README.
      Un cosmétique est gratuit tant qu’aucun succès ne le donne (réglé sur la page d’un succès, « Ce succès donne »)
      et qu’il n’a pas de prix en boutique (réglé sur la page du cosmétique).
    </p>

    <section aria-label="À débloquer">
      <h2 :class="ui.label" class="mb-3">À débloquer <span class="tabular-nums text-mist-400">({{ locked.length }})</span></h2>
      <p v-if="!locked.length" :class="ui.muted">Aucun : tous les cosmétiques sont gratuits.</p>
      <ul class="grid gap-2 sm:grid-cols-2">
        <li v-for="c in locked" :key="c.id">
          <RouterLink :to="{ name: 'admin-cosmetic', params: { id: c.id } }" :class="ui.card" class="flex items-center gap-3 !p-3 transition hover:border-gold-500/50">
            <span v-if="c.hex" class="size-6 shrink-0 rounded-full border border-mist-50/20" :style="{ background: c.hex }" />
            <VIcon v-else name="lock" class="shrink-0 text-ember-200" />
            <span class="min-w-0 flex-1">
              <span class="block truncate font-bold text-parchment-100">{{ c.label }} <span class="text-xs font-normal text-mist-400">· {{ COSMETIC_CATEGORIES[c.category] ?? c.category }} ·</span> <span class="emblem-inline text-xs" :class="tierClass(c.rarity)">{{ rarityName(c.rarity) }}</span></span>
              <span class="block truncate" :class="ui.muted">
                <template v-if="c.achievements.length">{{ giversText(c.achievements, '') }} · {{ c.holders }} joueur{{ c.holders > 1 ? 's' : '' }}</template>
                <template v-if="c.achievements.length && c.price != null"> · </template>
                <template v-if="c.price != null">{{ c.price }} pièces · {{ c.purchases }} achat{{ c.purchases > 1 ? 's' : '' }}</template>
              </span>
            </span>
          </RouterLink>
        </li>
      </ul>
    </section>

    <section aria-label="Gratuits">
      <h2 :class="ui.label" class="mb-3">Gratuits</h2>
      <dl class="flex flex-col gap-3">
        <div v-for="g in freeGroups" :key="g.key" class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <dt class="w-24 shrink-0 text-xs font-bold text-mist-300">{{ g.name }}</dt>
          <dd class="flex flex-1 flex-wrap gap-1.5">
            <RouterLink
              v-for="c in g.list" :key="c.id" :to="{ name: 'admin-cosmetic', params: { id: c.id } }"
              class="inline-flex items-center gap-1.5 rounded-full border border-mist-50/10 px-2 py-0.5 text-xs text-mist-300 hover:border-gold-500/50 hover:text-mist-50"
            >
              <span v-if="c.hex" class="size-3 rounded-full" :style="{ background: c.hex }" />{{ c.label }}
            </RouterLink>
          </dd>
        </div>
      </dl>
    </section>
  </div>
</template>
