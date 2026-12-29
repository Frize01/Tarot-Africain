<script setup lang="ts">
/**
 * « Personnage » : la Loge, où l'on voit, essaie et enregistre son apparence (CharacterLoge).
 * Plus tard : la boutique et les icônes de joueur.
 * Réservé aux membres (comme « Joueur ») : un invité est renvoyé à l'accueil.
 */
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import CharacterLoge from '@/components/character/CharacterLoge.vue'
import '@/components/account/theme.css'

const { isLoggedIn, isGuest } = useAuth()
const router = useRouter()

onMounted(() => {
  if (!isLoggedIn.value) return router.replace('/auth')
  if (isGuest.value) return router.replace('/')
})
</script>

<template>
  <main class="relative min-h-screen text-parchment-50">
    <div class="mx-auto max-w-[1200px] px-3 pb-20 pt-4 sm:px-6 sm:pt-28">
      <header class="mb-4 lg:mb-6">
        <h1 class="font-luckiest text-3xl uppercase text-parchment-50 [text-shadow:0_3px_0_var(--color-ink-975)] sm:text-4xl">La Loge</h1>
        <p class="mt-1 text-sm italic text-parchment-50/60">Ton personnage, tel que les autres le voient autour de la table.</p>
      </header>
      <CharacterLoge />
    </div>
  </main>
</template>
