<script setup lang="ts">
/**
 * Navbar : la « plaque du joueur », seule en haut à droite de la page.
 *
 *   [emblème]  Prénom · titre        ← bandeau bois
 *   [emblème]  [⌂][◉][⛨][⚙][⇥]      ← tuiles (icônes SVG, bulle au survol)
 *
 * Invité : son pseudo, « Créer un compte » et « Quitter le mode invité ». Non connecté : « Se connecter ».
 * Membres : « Joueur » (la vitrine : stats, parties, succès, titres) et « Personnage » (apparence, garde-robe).
 * Tuile « Paramètres » (tous) : ouvre la zone latérale (SidePanel, onglets Jeu et Compte) ; elle s'allume tant
 * qu'elle est ouverte (et celle de la page s'éteint).
 * Posée sur le décor (pas de fond), elle défile avec la page.
 * Ordinateur et tablette seulement : sur téléphone, la barre d'onglets du bas la remplace (MobileTabBar).
 */
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { useLogout } from '@/composables/useLogout'
import { TitleBadge, useMyRewards } from '@/rewards'
import NavTile from '@/components/navbar/NavTile.vue'
import { useSidePanel } from '@/composables/useSidePanel'
import '@/components/account/theme.css'
import logoEmblem from '@/assets/images/brand/logo-emblem.webp'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { formatGold } from '@/core/gold'

const { isLoggedIn, isGuest, isAdmin, user } = useAuth()
const { logout, loggingOut } = useLogout()
const route = useRoute()
const rewards = useMyRewards()
const panel = useSidePanel()

const isMember = computed(() => isLoggedIn.value && !isGuest.value)

// titre affiché sous le prénom (données du joueur chargées une fois, partagées avec la page Joueur)
watch(() => (isMember.value ? user.value?.id : null), (id) => { if (id != null) rewards.ensureLoaded(id) }, { immediate: true })

// icône du joueur : le logo de l'app en attendant les icônes de joueurs (visiteur non connecté : « ? », cf. template)
const avatar = computed(() => logoEmblem)

// tuile allumée : la zone latérale ouverte, sinon la page courante
const page = (match: () => boolean) => computed(() => !panel.current.value && match())
const is = {
  home: page(() => route.name === 'home'),
  // la galerie et la fiche d'un jeu
  games: page(() => route.name === 'games' || route.name === 'GameDetails'),
  account: page(() => route.path === '/account'),
  admin: page(() => route.path.startsWith('/admin')),
  character: page(() => route.path === '/personnage'),
  settings: computed(() => panel.current.value === 'settings'),
}
</script>

<template>
  <header class="nav-header absolute right-0 top-0 z-50 hidden p-2.5 sm:block sm:p-4" :class="{ 'is-pushed': panel.current.value }">
    <nav class="nav-plate flex items-stretch" aria-label="Navigation principale">
      <!-- icône du joueur (cadre doré) : mène à la page Joueur -->
      <RouterLink
        :to="isMember ? '/account' : '/auth'"
        class="emblem group relative z-10 block aspect-square h-[76px] shrink-0 rounded-lg p-[3px] sm:h-[86px]"
        :aria-label="isMember ? 'Joueur' : 'Se connecter'"
      >
        <span v-if="isLoggedIn" class="block h-full w-full overflow-hidden rounded-[6px] border border-gold-700 bg-[radial-gradient(circle_at_50%_35%,var(--color-night-500),var(--color-night-950)_75%)]">
          <img :src="avatar" alt="" class="h-full w-full object-cover" />
        </span>
        <!-- visiteur non connecté : « ? » blanc, typo du titre « Cartes sur Table », sur fond bleu nuit -->
        <span v-else class="font-luckiest grid h-full w-full place-items-center rounded-[6px] bg-night-950/90 pt-[0.12em] text-[44px] leading-none text-mist-50 sm:text-[50px]" aria-hidden="true">?</span>
      </RouterLink>

      <div class="flex min-w-0 flex-col justify-between">
        <!-- prénom + titre à gauche (tronqués s'il le faut), pièces d'or à droite.
             contain:inline-size : le bandeau prend la largeur des tuiles, son contenu ne l'élargit pas -->
        <p class="acc-bg name-bar flex h-[30px] min-w-0 items-center gap-1.5 px-2.5 text-[15px] [contain:inline-size] sm:h-[32px] sm:text-base">
          <template v-if="isLoggedIn">
            <span class="flex min-w-0 items-center gap-1.5">
              <span class="font-display truncate text-parchment-100">{{ user?.firstname }}</span>
              <span v-if="isGuest" class="shrink-0 rounded bg-night-950/30 px-1.5 text-[10px] font-bold uppercase tracking-wide text-ember-200">Invité</span>
              <TitleBadge v-else :title="rewards.activeTitle" subtle class="hidden truncate text-[11px] text-ember-200/80 sm:inline" />
            </span>
            <!-- pièces d'or ; la pièce, centrée sur la hauteur du bandeau, déborde un peu en haut et en bas -->
            <span class="ml-auto flex shrink-0 items-center gap-1.5">
              <img :src="goldCoin" alt="" aria-hidden="true" class="h-[36px] w-[36px] shrink-0 drop-shadow-[0_0_3px_var(--color-black)]" />
              <!-- pt : la Luckiest Guy est dessinée haut dans sa boîte, on la recentre -->
              <span class="gold font-luckiest text-parchment-100 shrink-0 pt-[0.12em] text-[13px] leading-none tabular-nums sm:text-sm" :aria-label="`${formatGold(user?.gold)} pièces d'or`">{{ formatGold(user?.gold) }}</span>
            </span>
          </template>
          <span v-else class="font-display text-parchment-100">Bienvenue</span>
        </p>

        <!-- tuiles -->
        <ul class="flex gap-[var(--nav-gap)]">
          <li><NavTile class="is-first" icon="home" label="Accueil" to="/" :active="is.home.value" /></li>
          <li><NavTile icon="games" label="Jeux" to="/jeux" :active="is.games.value" /></li>

          <template v-if="isMember">
            <li><NavTile icon="account" label="Joueur" to="/account" :active="is.account.value" /></li>
            <li><NavTile icon="inventory" label="Personnage" to="/personnage" :active="is.character.value" /></li>
            <li v-if="isAdmin"><NavTile icon="admin" label="Administration" to="/admin" :active="is.admin.value" /></li>
          </template>
          <li v-else-if="isGuest"><NavTile icon="account" label="Créer un compte / Se connecter" to="/auth" /></li>

          <li><NavTile icon="prefs" label="Paramètres" :active="is.settings.value" @click="panel.toggle('settings')" /></li>

          <!-- visiteur : l'action principale termine la rangée, en grande tuile (3 emplacements) -->
          <li v-if="!isLoggedIn"><NavTile icon="login" label="Se connecter" to="/auth" :span="3" /></li>

          <li v-if="isMember"><NavTile icon="logout" label="Se déconnecter" danger :disabled="loggingOut" @click="logout()" /></li>
          <li v-else-if="isGuest"><NavTile icon="logout" label="Quitter le mode invité" danger :disabled="loggingOut" @click="logout('')" /></li>
        </ul>
      </div>
    </nav>

  </header>
</template>

<style scoped>

/* zone latérale ouverte (SidePanel) : sur ordinateur, elle pousse la navbar vers la gauche */
.nav-header { transition: right 0.3s cubic-bezier(0.2, 0.9, 0.3, 1); }
@media (min-width: 640px) {
  .nav-header.is-pushed { right: var(--side-panel-w); }
}

.acc-bg {
  background: var(--color-night-950);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--color-gold-700) 45%, transparent);
}
/* Tuiles : taille et inclinaison communes (NavTile les lit), pour que la barre du nom s'aligne dessus */
.nav-plate {
  /* ombre portée de toute la plaque : elle se détache du décor, clair ou sombre */
  filter: drop-shadow(0 6px 12px color-mix(in srgb, var(--color-black) 70%, transparent));
  --nav-tile: 40px;
  --nav-skew: 15deg;
  --nav-gap: 2px;
}
@media (min-width: 640px) {
  .nav-plate { --nav-tile: 46px; --nav-gap: 4px; }
}
/* Barre du nom : s'étend jusqu'au coin haut droit de la dernière tuile (le haut d'une tuile inclinée
   dépasse de tan(angle) × demi-hauteur), et file à gauche sous l'emblème (12 px, compensés dans le padding) */
.name-bar {
  margin-left: -12px;
  padding-left: calc(0.625rem + 12px);
  margin-right: calc(-1 * tan(var(--nav-skew)) * var(--nav-tile) / 2);
}
/* Liseré doré de l'emblème + ombre de carte posée */
.emblem {
  background: linear-gradient(145deg, var(--color-gold-100), var(--color-gold-700) 45%, var(--color-ink-600));
  box-shadow: 0 10px 18px -8px color-mix(in srgb, var(--color-black) 85%, transparent), 0 0 0 1px color-mix(in srgb, var(--color-black) 40%, transparent);
}
.emblem:focus-visible {
  outline: 2px solid var(--color-gold-200);
  outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
  .emblem, .nav-header { transition: none; }
}
</style>
