<script setup lang="ts">
import { ref, computed } from 'vue'
import { RouterLink } from 'vue-router'

import logoEmblem from '@/assets/images/brand/logo-emblem.webp'
import Login from '@/components/Login.vue'
import Register from '@/components/Register.vue'
import VIcon from '@/components/VIcon.vue'

type Tab = 'signup' | 'signin'
const tab = ref<Tab>('signup')

/* Onglets en tête du panneau */
const tabs = [
  { key: 'signup' as Tab, label: 'Inscription', icon: 'user-plus' },
  { key: 'signin' as Tab, label: 'Connexion', icon: 'login' },
]

const heading = computed(() =>
  tab.value === 'signup'
    ? { title: 'Rejoins la table', desc: 'Crée ton compte et prends place pour ta première partie.' }
    : { title: 'Reprends ta place', desc: 'Tes cartes t’attendent là où tu les as laissées.' },
)
</script>

<template>

  <!-- pt : place pour la navbar (plaque du joueur en haut à droite) -->
  <!-- fond : le ciel de nuit (SkyBackdrop, App.vue), commun avec Mon compte -->
  <!-- téléphone : hauteur de l'écran moins la barre d'onglets du bas (déjà réservée sous la page),
       sinon la page défile toujours un peu même quand le formulaire tient -->
  <div class="relative flex min-h-[calc(100svh-var(--tabbar-h)-env(safe-area-inset-bottom))] items-center sm:min-h-screen justify-center p-4 pt-10 sm:p-6 sm:pt-28">
    <div class="pointer-events-none absolute inset-x-0 bottom-0 h-48 bg-gradient-to-b from-transparent to-black/70" />

    <section class="relative z-10 w-full max-w-md pt-14 sm:max-w-lg">
      <div class="cst-panel relative backdrop-blur-md">
        <!-- Emblème, à cheval sur le haut du panneau (comme la carte de Mon compte) -->
        <RouterLink
          to="/"
          class="absolute left-1/2 top-0 z-20 -translate-x-1/2 -translate-y-1/2 transition hover:scale-105"
          aria-label="Retour à l'accueil"
        >
          <img :src="logoEmblem" alt="Cartes sur Table"
               class="size-[88px] rounded-[22px] border-2 border-gold-300/75 object-cover shadow-[0_10px_30px_color-mix(in_srgb,_var(--color-black)_60%,_transparent)] sm:size-[104px]" />
        </RouterLink>

        <div class="px-5 pb-6 pt-14 sm:px-8 sm:pb-8 sm:pt-16">
          <div class="mb-4 text-center sm:mb-6">
            <h1 class="flex items-center justify-center gap-3 font-luckiest text-2xl text-parchment-50 [text-shadow:0_3px_0_var(--color-ink-975)] sm:text-4xl">
              <VIcon name="suit-spade" class="text-base text-gold-300/70" />
              {{ heading.title }}
              <VIcon name="suit-club" class="text-base text-gold-300/70" />
            </h1>
            <p class="mt-1 text-sm italic text-parchment-50/65">{{ heading.desc }}</p>
          </div>

          <!-- Onglets -->
          <nav class="mb-4 grid grid-cols-2 sm:mb-6 rounded-lg border border-gold-300/20 bg-ink-975/50 p-1" aria-label="Inscription ou connexion">
            <button
              v-for="t in tabs"
              :key="t.key"
              type="button"
              class="flex items-center justify-center gap-2 rounded-md py-2 text-xs font-bold uppercase tracking-[0.15em] transition-colors"
              :class="tab === t.key ? 'bg-gold-300/15 text-gold-200 shadow-inner' : 'text-parchment-50/50 hover:text-parchment-50/80'"
              :aria-pressed="tab === t.key"
              @click="tab = t.key"
            >
              <VIcon :name="t.icon" class="h-4 w-4 shrink-0" />
              <span>{{ t.label }}</span>
            </button>
          </nav>

          <!-- le formulaire « distribué » glisse à chaque changement d'onglet -->
          <div class="overflow-hidden">
            <Transition name="deal" mode="out-in">
              <Register v-if="tab === 'signup'" key="signup" />
              <Login v-else key="signin" />
            </Transition>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.deal-enter-active,
.deal-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}
.deal-enter-from { opacity: 0; transform: translateX(24px) rotate(1deg); }
.deal-leave-to   { opacity: 0; transform: translateX(-24px) rotate(-1deg); }
</style>
