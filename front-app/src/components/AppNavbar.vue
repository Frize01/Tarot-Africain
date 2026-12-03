<script setup lang="ts">
/**
 * Navbar : la « plaque du joueur », seule en haut à droite de la page.
 *
 *   [emblème]  Prénom · titre        ← bandeau bois
 *   [emblème]  [⌂][◉][⛨][⚙][⇥]      ← tuiles (icônes SVG, bulle au survol)
 *
 * Invité : son pseudo, « Créer un compte » et « Quitter le mode invité ». Non connecté : « Se connecter ».
 * Tuile « Préférences » pour tous : panneau sous la plaque (2D / 3D, qualité, son, vibrations).
 * Posée sur le décor (pas de fond), elle défile avec la page.
 */
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { useLogout } from '@/composables/useLogout'
import { TitleBadge, useMyRewards } from '@/rewards'
import NavTile from '@/components/navbar/NavTile.vue'
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import '@/components/account/theme.css'
import logoEmblem from '@/asset/logo_emblem.webp'

const { isLoggedIn, isGuest, isAdmin, user } = useAuth()
const { logout, loggingOut } = useLogout()
const route = useRoute()
const rewards = useMyRewards()

const isMember = computed(() => isLoggedIn.value && !isGuest.value)

// titre affiché sous le prénom (données du joueur chargées une fois, partagées avec « Mon compte »)
watch(() => (isMember.value ? user.value?.id : null), (id) => { if (id != null) rewards.ensureLoaded(id) }, { immediate: true })

// icône du joueur : le logo de l'app en attendant les icônes de joueurs
const avatar = computed(() => logoEmblem)

/* ───────── Préférences : panneau sous la plaque ───────── */
const prefsOpen = ref(false)
const root = ref<HTMLElement>()
const onPointerDown = (e: PointerEvent) => { if (prefsOpen.value && !root.value?.contains(e.target as Node)) prefsOpen.value = false }
const onKeydown = (e: KeyboardEvent) => { if (e.key === 'Escape') prefsOpen.value = false }
onMounted(() => {
  document.addEventListener('pointerdown', onPointerDown)
  window.addEventListener('keydown', onKeydown)
})
onUnmounted(() => {
  document.removeEventListener('pointerdown', onPointerDown)
  window.removeEventListener('keydown', onKeydown)
})
watch(() => route.fullPath, () => { prefsOpen.value = false })

// tuile de la page courante (Mon compte : selon la section de l'URL)
const onAccount = computed(() => route.path === '/account')
const is = {
  home: computed(() => route.name === 'home'),
  // toutes les sections de « Mon compte » (?onglet=parties, profil, securite…), sauf « Blasons » qui a sa tuile
  account: computed(() => onAccount.value && route.query.blasons === undefined),
  badges: computed(() => onAccount.value && route.query.blasons !== undefined),
  admin: computed(() => route.path.startsWith('/admin')),
}
</script>

<template>
  <header ref="root" class="absolute right-0 top-0 z-50 p-2.5 sm:p-4">
    <nav class="flex items-stretch" aria-label="Navigation principale">
      <!-- icône du joueur (cadre doré) : mène à « Mon compte » -->
      <RouterLink
        :to="isMember ? '/account' : '/auth'"
        class="emblem group relative z-10 block aspect-square h-[66px] shrink-0 rounded-lg p-[3px] sm:h-[74px]"
        :aria-label="isMember ? 'Mon compte' : 'Se connecter'"
      >
        <span class="block h-full w-full overflow-hidden rounded-[6px] border border-[#b5823f] bg-[radial-gradient(circle_at_50%_35%,#2b3a4f,#111924_75%)]">
          <img :src="avatar" alt="" class="h-full w-full object-cover" />
        </span>
      </RouterLink>

      <div class="flex min-w-0 flex-col justify-between">
        <!-- prénom + titre -->
        <p class="acc-bg name-bar flex h-[26px] min-w-0 items-center gap-1.5 px-2.5 text-sm sm:h-[28px]">
          <template v-if="isLoggedIn">
            <span class="font-display truncate text-[#f6e3bd]">{{ user?.firstname }}</span>
            <span v-if="isGuest" class="shrink-0 rounded bg-black/30 px-1.5 text-[10px] font-bold uppercase tracking-wide text-[#f6c27f]">Invité</span>
            <TitleBadge v-else :title="rewards.activeTitle" subtle class="hidden truncate text-[11px] text-[#f6c27f]/80 sm:inline" />
          </template>
          <span v-else class="font-display text-[#f6e3bd]">Bienvenue</span>
        </p>

        <!-- tuiles -->
        <ul class="flex gap-0.5 sm:gap-1">
          <li><NavTile class="is-first" icon="home" label="Accueil" to="/" :active="is.home.value" /></li>

          <template v-if="isMember">
            <li><NavTile icon="account" label="Mon compte" to="/account" :active="is.account.value" /></li>
            <li><NavTile icon="badges" label="Blasons" :to="{ path: '/account', query: { blasons: null } }" :active="is.badges.value" /></li>
            <li v-if="isAdmin"><NavTile icon="admin" label="Administration" to="/admin" :active="is.admin.value" /></li>
          </template>
          <li v-else-if="isGuest"><NavTile icon="account" label="Créer un compte / Se connecter" to="/auth" /></li>
          <li v-else><NavTile icon="login" label="Se connecter" to="/auth" /></li>

          <li>
            <NavTile
              icon="prefs" label="Préférences" :active="prefsOpen"
              aria-haspopup="dialog" :aria-expanded="prefsOpen" aria-controls="nav-prefs"
              @click="prefsOpen = !prefsOpen"
            />
          </li>

          <li v-if="isMember"><NavTile icon="logout" label="Se déconnecter" danger :disabled="loggingOut" @click="logout()" /></li>
          <li v-else-if="isGuest"><NavTile icon="logout" label="Quitter le mode invité" danger :disabled="loggingOut" @click="logout('')" /></li>
        </ul>
      </div>
    </nav>

    <Transition name="prefs">
      <section
        v-if="prefsOpen" id="nav-prefs"
        class="prefs-panel absolute right-2.5 top-full w-[min(360px,calc(100vw-20px))] sm:right-4"
        role="dialog" aria-label="Préférences"
      >
        <h2 class="mb-3 text-[15px] font-extrabold tracking-wide text-[#f0cf7a]">Préférences</h2>
        <PlayerPreferences />
      </section>
    </Transition>
  </header>
</template>

<style scoped>

.acc-bg {
  background: var(--color-base-200);
}
/* Barre du nom : s'étend jusqu'au coin haut droit de la dernière tuile
   (tuiles en skewX(-10deg) : le haut dépasse de tan(10°) × demi-hauteur, ≈ 2,8 px en h-8, 3,2 px en h-9) */
/* … et file à gauche sous l'emblème, comme la première tuile (12 px, compensés dans le padding) */
.name-bar {
  margin-left: -12px;
  padding-left: calc(0.625rem + 12px);
  margin-right: calc(-1 * tan(10deg) * 16px);
}
@media (min-width: 640px) {
  .name-bar { margin-right: calc(-1 * tan(10deg) * 18px); }
}
/* Liseré doré de l'emblème + ombre de carte posée */
.emblem {
  background: linear-gradient(145deg, #f8d594, #b5823f 45%, #6e4219);
  box-shadow: 0 10px 18px -8px rgba(0, 0, 0, 0.85), 0 0 0 1px rgba(0, 0, 0, 0.4);
}
.emblem:focus-visible {
  outline: 2px solid #f2c879;
  outline-offset: 2px;
}

/* Panneau des préférences (mêmes matières que le rouage en partie) */
.prefs-panel {
  margin-top: -2px;
  padding: 14px;
  background: linear-gradient(180deg, #3a2112, #22130a);
  border: 1.5px solid #d4a94e; border-radius: 16px;
  box-shadow: 0 14px 40px rgba(0, 0, 0, .55);
  transform-origin: top right;
}
.prefs-enter-active, .prefs-leave-active { transition: opacity .18s ease, transform .2s cubic-bezier(.2, .9, .3, 1.1); }
.prefs-enter-from, .prefs-leave-to { opacity: 0; transform: scale(.94) translateY(-4px); }

@media (prefers-reduced-motion: reduce) {
  .emblem, .prefs-enter-active, .prefs-leave-active { transition: none; }
}
</style>
