<script setup lang="ts">
/**
 * « Personnage » : deux onglets autour de la même scène 3D (CharacterLoge) :
 *  - la Loge, où l'on voit, essaie et enregistre son apparence ;
 *  - la Boutique (?onglet=boutique), où l'on achète de nouveaux éléments avec ses pièces d'or.
 * Plus tard : les icônes de joueur.
 * Réservé aux membres (comme « Joueur ») : un invité est renvoyé à l'accueil.
 */
import { computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import CharacterLoge from '@/components/character/CharacterLoge.vue'
import { formatGold } from '@/core/gold'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import '@/components/account/theme.css'

const { isLoggedIn, isGuest, user } = useAuth()
const route = useRoute()
const router = useRouter()

onMounted(() => {
  if (!isLoggedIn.value) return router.replace('/auth')
  if (isGuest.value) return router.replace('/')
})

const mode = computed(() => (route.query.onglet === 'boutique' ? 'shop' : 'loge'))
const TABS = [
  { id: 'loge', label: 'La Loge', query: {} },
  { id: 'shop', label: 'Boutique', query: { onglet: 'boutique' } },
] as const
const subtitle = computed(() => (mode.value === 'shop'
  ? 'De nouveaux éléments pour ton personnage, contre tes pièces d’or.'
  : 'Ton personnage, tel que les autres le voient autour de la table.'))
</script>

<template>
  <main class="relative min-h-screen text-parchment-50">
    <div class="mx-auto max-w-[1200px] px-3 pb-20 pt-4 sm:px-6 sm:pt-28">
      <header class="mb-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-2 lg:mb-6">
        <div class="min-w-0">
          <nav class="flex items-baseline gap-5" aria-label="Personnage">
            <RouterLink
              v-for="t in TABS" :key="t.id" :to="{ path: '/personnage', query: t.query }" replace
              class="page-tab font-luckiest text-3xl uppercase sm:text-4xl" :class="{ on: mode === t.id }"
              :aria-current="mode === t.id ? 'page' : undefined"
            >{{ t.label }}</RouterLink>
          </nav>
          <p class="mt-1 text-sm italic text-parchment-50/60">{{ subtitle }}</p>
        </div>
        <!-- solde : ce qu'on peut dépenser -->
        <p class="purse flex items-center gap-2" :aria-label="`${formatGold(user?.gold)} pièces d'or`">
          <img :src="goldCoin" alt="" class="h-9 w-9 drop-shadow-[0_0_4px_var(--color-black)]" />
          <span class="font-luckiest pt-[0.12em] text-2xl leading-none tabular-nums text-parchment-50">{{ formatGold(user?.gold) }}</span>
        </p>
      </header>
      <CharacterLoge :mode="mode" />
    </div>
  </main>
</template>

<style scoped>
.page-tab {
  color: color-mix(in srgb, var(--color-parchment-50) 35%, transparent);
  text-shadow: 0 3px 0 var(--color-ink-975);
  transition: color .15s;
}
.page-tab:hover { color: color-mix(in srgb, var(--color-parchment-50) 70%, transparent); }
.page-tab.on { color: var(--color-parchment-50); }
.purse {
  padding: 4px 14px 4px 6px; border-radius: 9999px;
  background: color-mix(in srgb, var(--color-ink-975) 70%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 30%, transparent);
}
</style>
