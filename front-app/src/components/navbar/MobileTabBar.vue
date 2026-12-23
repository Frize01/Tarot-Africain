<script setup lang="ts">
/**
 * Navigation sur téléphone (< 640 px) : barre d'onglets fixe en bas de l'écran, sous le pouce. Elle
 * remplace la plaque du joueur (AppNavbar, masquée sur téléphone).
 *  - membre : Accueil, Jeux, Inventaire, Compte (son emblème et son prénom), Paramètres ;
 *    ses pièces d'or sont dans Mon compte, à côté de son nom (un grand nombre n'a pas sa place ici) ;
 *  - invité : Accueil, Jeux, Compte (créer un compte), Paramètres ;
 *  - visiteur : Accueil, Jeux, Paramètres, Se connecter.
 * Déconnexion : dans Mon compte (membre) ou dans les Paramètres (invité) ; Administration : dans les
 * Paramètres. Inventaire et Paramètres ouvrent la zone latérale (SidePanel), qui remonte au-dessus.
 * Sur les pages longues seulement (plus d'un écran et demi à faire défiler), elle se masque après un
 * vrai défilement vers le bas et revient dès qu'on remonte, en haut de page et tout en bas (elle y
 * occupe la place réservée sous la page). Sur une page courte elle reste affichée : sinon elle
 * disparaissait et revenait aussitôt (bas de page atteint tout de suite). Toujours là zone latérale
 * ouverte. Onglets de 48 px au moins, chacun avec son nom.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { useSidePanel } from '@/composables/useSidePanel'
import VIcon from '@/components/VIcon.vue'
import { navColors, navIcons, type NavIcon } from './navIcons'
import logoEmblem from '@/assets/images/brand/logo-emblem.webp'

const { isLoggedIn, isGuest, user } = useAuth()
const route = useRoute()
const panel = useSidePanel()
const isMember = computed(() => isLoggedIn.value && !isGuest.value)

interface Tab {
  key: string
  icon: NavIcon
  label: string
  to?: string
  panel?: 'inventory' | 'settings'
  active: boolean
  /** onglet du joueur : son emblème à la place de l'icône */
  player?: boolean
}

const onPage = (match: boolean) => !panel.current.value && match

const tabs = computed<Tab[]>(() => {
  const list: Tab[] = [
    { key: 'home', icon: 'home', label: 'Accueil', to: '/', active: onPage(route.name === 'home') },
    { key: 'games', icon: 'games', label: 'Jeux', to: '/jeux', active: onPage(String(route.path).startsWith('/jeux')) },
  ]
  if (isMember.value) {
    list.push({ key: 'inventory', icon: 'inventory', label: 'Inventaire', panel: 'inventory', active: panel.current.value === 'inventory' })
    list.push({ key: 'account', icon: 'account', label: user.value?.firstname || 'Compte', to: '/account', active: onPage(route.path === '/account'), player: true })
  } else if (isGuest.value) {
    list.push({ key: 'account', icon: 'account', label: user.value?.firstname || 'Compte', to: '/auth', active: onPage(route.path === '/auth'), player: true })
  }
  list.push({ key: 'settings', icon: 'prefs', label: 'Paramètres', panel: 'settings', active: panel.current.value === 'settings' })
  if (!isLoggedIn.value) list.push({ key: 'login', icon: 'login', label: 'Se connecter', to: '/auth', active: onPage(route.path === '/auth') })
  return list
})

// ─── Masquée en descendant (pages longues), de retour en remontant ───
const hidden = ref(false)
const frameEl = ref<HTMLElement | null>(null)
/** défilement cumulé dans le même sens avant de masquer / réafficher */
const STEP = 40
let lastY = 0
let travel = 0 // > 0 : on descend depuis `travel` px ; < 0 : on remonte
let frame = 0
const onScroll = () => {
  if (frame) return
  frame = requestAnimationFrame(() => {
    frame = 0
    const y = window.scrollY
    const dy = y - lastY
    lastY = y
    const room = document.documentElement.scrollHeight - window.innerHeight
    // bas de page atteint : la place réservée à la barre (main.css) est à l'écran
    const bar = (frameEl.value?.offsetHeight ?? 60) + 4
    const atBottom = y >= room - bar
    if (room < window.innerHeight * 1.5 || y < 80 || atBottom) {
      hidden.value = false
      travel = 0
      return
    }
    travel = Math.sign(dy) === Math.sign(travel) ? travel + dy : dy
    if (travel > STEP) hidden.value = true
    else if (travel < -STEP) hidden.value = false
  })
}
onMounted(() => {
  lastY = window.scrollY
  window.addEventListener('scroll', onScroll, { passive: true })
  // place réservée sous les pages pour la barre (cf. main.css)
  document.documentElement.classList.add('has-tabbar')
})
onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll)
  cancelAnimationFrame(frame)
  document.documentElement.classList.remove('has-tabbar')
})
// nouvelle page, zone latérale ouverte : la barre revient
watch(() => route.path, () => { hidden.value = false; lastY = 0; travel = 0 })
const shown = computed(() => !hidden.value || !!panel.current.value)
</script>

<template>
  <nav ref="frameEl" class="tabbar" :class="{ 'is-hidden': !shown }" aria-label="Navigation principale">
    <ul class="tabbar__list">
      <li v-for="tab in tabs" :key="tab.key" class="tabbar__item">
        <component
          :is="tab.to ? RouterLink : 'button'"
          :to="tab.to" :type="tab.to ? undefined : 'button'"
          class="tabbar__tab" :class="{ 'is-active': tab.active }"
          :style="{ '--clr': navColors[tab.icon] }"
          :aria-current="tab.active && tab.to ? 'page' : undefined"
          :aria-expanded="tab.panel ? tab.active : undefined"
          :aria-label="tab.player && isLoggedIn ? `${tab.label} : mon compte` : undefined"
          @click="tab.panel && panel.toggle(tab.panel)"
        >
          <span class="tabbar__icon">
            <img v-if="tab.player && isLoggedIn" :src="logoEmblem" alt="" class="tabbar__emblem" />
            <VIcon v-else :name="navIcons[tab.icon]" class="h-[22px] w-[22px]" />
          </span>
          <span class="tabbar__label">{{ tab.label }}</span>
        </component>
      </li>
    </ul>
  </nav>
</template>

<style scoped>
.tabbar {
  position: fixed;
  left: 0; right: 0; bottom: 0;
  z-index: 50;
  padding-bottom: env(safe-area-inset-bottom);
  background: color-mix(in srgb, var(--color-night-950) 94%, transparent);
  border-top: 1px solid color-mix(in srgb, var(--color-gold-300) 35%, transparent);
  box-shadow: 0 -8px 24px color-mix(in srgb, var(--color-black) 55%, transparent);
  backdrop-filter: blur(10px);
  transition: transform 0.28s cubic-bezier(0.2, 0.9, 0.3, 1);
}
.tabbar.is-hidden { transform: translateY(100%); }
@media (min-width: 640px) { .tabbar { display: none; } }

.tabbar__list { display: flex; height: var(--tabbar-h); }
.tabbar__item { flex: 1 1 0; min-width: 0; }

.tabbar__tab {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  width: 100%;
  height: 100%;
  min-height: 48px;
  color: color-mix(in srgb, var(--color-parchment-50) 62%, transparent);
  transition: color 0.2s;
  -webkit-tap-highlight-color: transparent;
}
/* onglet courant : sa couleur (celle de sa tuile sur ordinateur), et un trait au-dessus */
.tabbar__tab.is-active { color: var(--color-white); }
.tabbar__tab.is-active .tabbar__icon { color: var(--clr); }
.tabbar__tab::before {
  content: '';
  position: absolute;
  top: 0; left: 22%; right: 22%;
  height: 3px;
  border-radius: 0 0 3px 3px;
  background: var(--clr);
  transform: scaleX(0);
  transition: transform 0.25s;
}
.tabbar__tab.is-active::before { transform: scaleX(1); }
.tabbar__tab:focus-visible { outline: 2px solid var(--clr); outline-offset: -4px; border-radius: 8px; }

.tabbar__icon { position: relative; display: grid; place-items: center; height: 26px; }
.tabbar__emblem {
  width: 26px; height: 26px;
  border-radius: 7px;
  border: 1.5px solid var(--color-gold-500);
  object-fit: cover;
}
.tabbar__tab.is-active .tabbar__emblem { border-color: var(--clr); }

.tabbar__label {
  max-width: 100%;
  padding: 0 4px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.02em;
}

@media (prefers-reduced-motion: reduce) {
  .tabbar, .tabbar__tab, .tabbar__tab::before { transition: none; }
}
</style>
