<script setup lang="ts">
import { ref, computed } from 'vue'
import { RouterLink } from 'vue-router'

import logoEmblem from '@/asset/logo_emblem.webp'
import castle from '@/asset/castle.webp'
import HeroSection from '@/components/HeroSection.vue'
import Login from '@/components/Login.vue'
import Register from '@/components/Register.vue'
import VIcon from '@/components/VIcon.vue'

const display = 'font-display' // ⚠️ remplace par la classe de la police du titre du hero

type Tab = 'signup' | 'signin'
const tab = ref<Tab>('signup')

/* Les deux onglets sont des marque-pages glissés derrière la table : celui choisi dépasse davantage */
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
  <HeroSection :image="castle" fixed class="relative flex min-h-screen items-center justify-center p-4 pt-28 sm:p-6 sm:pt-28">
    <div class="pointer-events-none absolute inset-x-0 bottom-0 h-48 bg-gradient-to-b from-transparent to-black/70" />

    <section class="relative z-10 w-full max-w-md pt-6 sm:max-w-lg">
      <!-- ═════════ Onglets : marque-pages glissés derrière la table (côté droit, l'emblème est à gauche) ═════════ -->
      <nav class="relative z-0 -mb-5 flex items-end justify-end gap-2 pr-6 sm:pr-10" aria-label="Inscription ou connexion">
        <button
          v-for="t in tabs"
          :key="t.key"
          type="button"
          class="bookmark"
          :class="tab === t.key ? 'is-active' : ''"
          :aria-pressed="tab === t.key"
          @click="tab = t.key"
        >
          <VIcon :name="t.icon" class="h-4 w-4 shrink-0" />
          <span>{{ t.label }}</span>
        </button>
      </nav>

      <!-- ═════════ La table ═════════ -->
      <div class="wood relative z-10 rounded-[28px] p-2.5 shadow-[0_30px_60px_-20px_color-mix(in_srgb,_var(--color-black)_85%,_transparent)] sm:p-3">
        <!-- Emblème posé sur le coin de la table, comme un jeton -->
        <RouterLink
          to="/"
          class="absolute -left-4 -top-9 z-20 rounded-full bg-gradient-to-br from-gold-100 via-gold-700 to-ink-600 p-[3px] shadow-xl shadow-black/60 transition hover:-rotate-6 hover:scale-105 sm:-left-8 sm:-top-12"
          aria-label="Retour à l'accueil"
        >
          <img :src="logoEmblem" alt="Cartes sur Table" class="h-[72px] w-[72px] rounded-full object-cover sm:h-24 sm:w-24" />
        </RouterLink>

        <div class="felt rounded-[20px] px-3 pb-5 pt-10 sm:px-7 sm:pb-7 sm:pt-12">
          <div class="mb-5 text-center">
            <h1 :class="display" class="flex items-center justify-center gap-3 text-3xl text-parchment-100 [text-shadow:0_3px_0_color-mix(in srgb, var(--color-black) 40%, transparent)] sm:text-4xl">
              <VIcon name="suit-spade" class="text-base" color="var(--color-gold-500)" />
              {{ heading.title }}
              <VIcon name="suit-club" class="text-base" color="var(--color-gold-500)" />
            </h1>
            <p class="mt-1 text-sm text-mist-400">{{ heading.desc }}</p>
          </div>

          <!-- Feuille de parchemin : la carte « distribuée » glisse à chaque changement d'onglet -->
          <div class="parchment overflow-hidden rounded-lg p-5 text-ink-900 sm:p-7">
            <Transition name="deal" mode="out-in">
              <Register v-if="tab === 'signup'" key="signup" />
              <Login v-else key="signin" />
            </Transition>
          </div>
        </div>
      </div>
    </section>
  </HeroSection>
</template>

<style scoped>
/* Papier vieilli : dégradé chaud + vignette intérieure */
.parchment {
  background:
    radial-gradient(circle at 18% 12%, color-mix(in srgb, var(--color-parchment-50) 70%, transparent), transparent 45%),
    radial-gradient(circle at 85% 90%, color-mix(in srgb, var(--color-ink-400) 18%, transparent), transparent 50%),
    linear-gradient(160deg, var(--color-parchment-100), var(--color-parchment-200) 60%, var(--color-parchment-300));
  box-shadow: inset 0 0 36px color-mix(in srgb, var(--color-ink-600) 28%, transparent);
}

/* Cadre de table en bois (veinage en dégradés répétés) */
.wood {
  background:
    repeating-linear-gradient(92deg, color-mix(in srgb, var(--color-black) 12%, transparent) 0 2px, transparent 2px 9px),
    repeating-linear-gradient(88deg, color-mix(in srgb, var(--color-gold-100) 6%, transparent) 0 1px, transparent 1px 13px),
    linear-gradient(180deg, var(--color-ink-600), var(--color-ink-700));
  box-shadow: inset 0 2px 0 color-mix(in srgb, var(--color-gold-100) 25%, transparent), inset 0 -3px 0 color-mix(in srgb, var(--color-black) 40%, transparent);
}

/* Tapis de jeu bleu nuit, avec le reflet orangé du ciel */
.felt {
  background:
    radial-gradient(ellipse 80% 50% at 50% 0%, color-mix(in srgb, var(--color-ember-300) 14%, transparent), transparent 70%),
    radial-gradient(ellipse at 50% 120%, color-mix(in srgb, var(--color-black) 45%, transparent), transparent 60%),
    url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='2'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.07'/%3E%3C/svg%3E"),
    var(--color-night-900);
  box-shadow: inset 0 0 50px color-mix(in srgb, var(--color-black) 60%, transparent);
}

/* ---------- Marque-pages : rectangles dont le bas est caché derrière la table ---------- */
.bookmark {
  position: relative;
  display: flex; align-items: center; justify-content: center; gap: 6px;
  width: 8.5rem; height: 4.25rem; padding: 6px 10px 22px; /* bas = partie cachée sous la table */
  background: linear-gradient(180deg, var(--color-night-500), var(--color-night-900));
  color: var(--color-mist-400);
  font-size: 11px; font-weight: 900; letter-spacing: 0.08em; text-transform: uppercase;
  transform: translateY(10px);
  transition: transform 0.3s ease, color 0.2s, filter 0.2s;
  filter: drop-shadow(0 4px 6px color-mix(in srgb, var(--color-black) 50%, transparent));
  cursor: pointer;
}
/* couture du ruban */
.bookmark::after {
  content: ''; position: absolute; inset: 5px 5px 0;
  border: 1px dashed color-mix(in srgb, var(--color-mist-400) 35%, transparent); border-bottom: none;
  pointer-events: none;
}
.bookmark:hover { transform: translateY(4px); color: var(--color-white); }
.bookmark:focus-visible { outline: 2px solid var(--color-ember-300); outline-offset: 2px; }
.bookmark.is-active {
  transform: translateY(-4px);
  background:
    radial-gradient(circle at 30% 20%, color-mix(in srgb, var(--color-parchment-50) 70%, transparent), transparent 55%),
    linear-gradient(180deg, var(--color-parchment-100), var(--color-parchment-300));
  color: var(--color-ink-900);
}
.bookmark.is-active::after { border-color: color-mix(in srgb, var(--color-ink-500) 45%, transparent); }
.bookmark.is-active svg { color: var(--color-ruby-800); }

.deal-enter-active,
.deal-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}
.deal-enter-from { opacity: 0; transform: translateX(24px) rotate(1deg); }
.deal-leave-to   { opacity: 0; transform: translateX(-24px) rotate(-1deg); }
</style>
