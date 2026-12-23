<script setup lang="ts">
/**
 * Navigation sur téléphone (< 640 px) : un médaillon (l'emblème) en bas à droite, sous le pouce. Le
 * toucher déploie les onglets en éventail le long d'un arc doré, chacun avec son nom dessous ; l'onglet
 * courant est rempli d'or. Un toucher ailleurs, Échap, ou un onglet choisi le replie. Elle remplace la
 * plaque du joueur (AppNavbar, masquée sur téléphone).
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
 * ouverte.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { useSidePanel } from '@/composables/useSidePanel'
import VIcon from '@/components/VIcon.vue'
import { navIcons, type NavIcon } from './navIcons'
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

// ─── Éventail : les onglets sur un quart de cercle autour du médaillon ───
const open = ref(false)
const radius = computed(() => (tabs.value.length <= 3 ? 116 : tabs.value.length === 4 ? 138 : 158))
const place = (i: number) => {
  const n = tabs.value.length
  // de 172° (presque à gauche, le nom reste au-dessus du bas de l'écran) à 88° (juste au-dessus)
  const a = ((172 - (n > 1 ? (84 * i) / (n - 1) : 42)) * Math.PI) / 180
  return { '--x': `${(Math.cos(a) * radius.value).toFixed(1)}px`, '--y': `${(-Math.sin(a) * radius.value).toFixed(1)}px`, '--i': i }
}
/** l'arc doré, centré sur le médaillon */
const arc = computed(() => {
  const r = radius.value
  const pt = (deg: number) => {
    const a = (deg * Math.PI) / 180
    return `${(r + 20 + Math.cos(a) * r).toFixed(1)} ${(r + 20 - Math.sin(a) * r).toFixed(1)}`
  }
  return { size: r + 40, d: `M ${pt(176)} A ${r} ${r} 0 0 1 ${pt(84)}` }
})
const choose = (tab: Tab) => {
  open.value = false
  if (tab.panel) panel.toggle(tab.panel)
}
const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') open.value = false }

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
    // bas de page atteint : la place réservée au médaillon (main.css) est à l'écran
    const bar = (frameEl.value?.offsetHeight ?? 64) + 4
    const atBottom = y >= room - bar
    if (open.value || room < window.innerHeight * 1.5 || y < 80 || atBottom) {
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
  window.addEventListener('keydown', onKey)
  // place réservée sous les pages pour le médaillon (cf. main.css)
  document.documentElement.classList.add('has-tabbar')
})
onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll)
  window.removeEventListener('keydown', onKey)
  cancelAnimationFrame(frame)
  document.documentElement.classList.remove('has-tabbar')
})
// nouvelle page, zone latérale ouverte : le médaillon revient, l'éventail se replie
watch(() => route.path, () => { hidden.value = false; open.value = false; lastY = 0; travel = 0 })
const shown = computed(() => !hidden.value || !!panel.current.value)
</script>

<template>
  <div class="fan-scrim" :class="{ 'is-open': open }" aria-hidden="true" @click="open = false" />
  <nav ref="frameEl" class="fan" :class="{ 'is-hidden': !shown, 'is-open': open }" aria-label="Navigation principale">
    <svg class="fan__arc" :width="arc.size" :height="arc.size" :viewBox="`0 0 ${arc.size} ${arc.size}`" aria-hidden="true">
      <path :d="arc.d" pathLength="1" />
    </svg>
    <ul id="fan-menu" class="fan__list">
      <li v-for="(tab, i) in tabs" :key="tab.key" class="fan__item" :style="place(i)">
        <component
          :is="tab.to ? RouterLink : 'button'"
          :to="tab.to" :type="tab.to ? undefined : 'button'"
          class="fan__tab" :class="{ 'is-active': tab.active }"
          :tabindex="open ? undefined : -1"
          :aria-current="tab.active && tab.to ? 'page' : undefined"
          :aria-expanded="tab.panel ? tab.active : undefined"
          @click="choose(tab)"
        >
          <span class="fan__icon"><VIcon :name="navIcons[tab.icon]" class="h-[21px] w-[21px]" /></span>
          <span class="fan__label">{{ tab.label }}</span>
        </component>
      </li>
    </ul>
    <button
      type="button" class="fan__main"
      :aria-expanded="open" aria-controls="fan-menu"
      :aria-label="open ? 'Fermer le menu' : 'Ouvrir le menu'"
      @click="open = !open"
    >
      <img :src="logoEmblem" alt="" class="fan__emblem" />
    </button>
  </nav>
</template>

<style scoped>
/* voile derrière l'éventail ouvert : un toucher le replie */
.fan-scrim {
  position: fixed; inset: 0; z-index: 49;
  background: radial-gradient(circle at 100% 100%, color-mix(in srgb, var(--color-black) 70%, transparent), color-mix(in srgb, var(--color-black) 35%, transparent) 70%);
  opacity: 0; pointer-events: none;
  transition: opacity 0.25s;
}
.fan-scrim.is-open { opacity: 1; pointer-events: auto; }

/* le médaillon, coin bas droit, au-dessus de la barre du système (iPhone) */
.fan {
  --main: 64px;
  position: fixed;
  right: calc(14px + env(safe-area-inset-right));
  bottom: calc(12px + env(safe-area-inset-bottom));
  z-index: 50;
  width: var(--main); height: var(--main);
  transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.3, 1);
}
.fan.is-hidden { transform: translateY(calc(100% + 20px + env(safe-area-inset-bottom))); }
@media (min-width: 640px) { .fan, .fan-scrim { display: none; } }

.fan__main {
  position: relative; z-index: 2;
  display: grid; place-items: center;
  width: 100%; height: 100%;
  border-radius: 50%;
  background: radial-gradient(circle at 50% 35%, var(--color-ink-900), var(--color-ink-975));
  border: 2px solid var(--color-gold-500);
  box-shadow:
    0 0 0 3px color-mix(in srgb, var(--color-ink-975) 85%, transparent),
    0 0 0 4px color-mix(in srgb, var(--color-gold-300) 45%, transparent),
    0 6px 20px color-mix(in srgb, var(--color-black) 70%, transparent),
    0 0 18px color-mix(in srgb, var(--color-gold-300) 30%, transparent);
  transition: transform 0.2s, box-shadow 0.3s;
  -webkit-tap-highlight-color: transparent;
}
.fan__main:active { transform: scale(0.94); }
.fan.is-open .fan__main {
  box-shadow:
    0 0 0 3px color-mix(in srgb, var(--color-ink-975) 85%, transparent),
    0 0 0 4px var(--color-gold-300),
    0 6px 20px color-mix(in srgb, var(--color-black) 70%, transparent),
    0 0 30px color-mix(in srgb, var(--color-gold-300) 60%, transparent);
}
.fan__emblem { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; }

/* arc doré qui relie les onglets, tracé à l'ouverture */
.fan__arc {
  position: absolute; z-index: 0;
  right: calc(var(--main) / 2 - 20px); bottom: calc(var(--main) / 2 - 20px);
  overflow: visible; pointer-events: none;
}
.fan__arc path {
  fill: none;
  stroke: color-mix(in srgb, var(--color-gold-300) 55%, transparent);
  stroke-width: 1.5;
  stroke-dasharray: 1; stroke-dashoffset: 1;
  transition: stroke-dashoffset 0.35s ease-in;
}
.fan.is-open .fan__arc path { stroke-dashoffset: 0; transition: stroke-dashoffset 0.45s ease-out 0.05s; }

/* chaque onglet part du médaillon et glisse à sa place sur l'arc */
.fan__list { position: absolute; inset: 0; z-index: 1; }
.fan__item {
  position: absolute; left: 50%; top: 50%;
  width: 0; height: 0;
  transform: translate(0, 0) scale(0.3);
  opacity: 0; pointer-events: none;
  transition: transform 0.22s ease-in, opacity 0.18s;
}
.fan.is-open .fan__item {
  transform: translate(var(--x), var(--y)) scale(1);
  opacity: 1; pointer-events: auto;
  transition: transform 0.38s cubic-bezier(0.3, 1.4, 0.5, 1) calc(var(--i) * 35ms), opacity 0.2s calc(var(--i) * 35ms);
}
.fan__tab {
  position: absolute; left: -23px; top: -23px;
  display: flex; flex-direction: column; align-items: center;
  width: 46px;
  -webkit-tap-highlight-color: transparent;
}
.fan__icon {
  display: grid; place-items: center;
  width: 46px; height: 46px; border-radius: 50%;
  background: radial-gradient(circle at 50% 30%, color-mix(in srgb, var(--color-gold-500) 22%, var(--color-ink-900)), var(--color-ink-975));
  border: 1.5px solid color-mix(in srgb, var(--color-gold-300) 60%, transparent);
  color: var(--color-gold-200);
  box-shadow: 0 4px 14px color-mix(in srgb, var(--color-black) 60%, transparent);
  transition: transform 0.15s, background-color 0.2s;
}
.fan__tab:active .fan__icon { transform: scale(0.92); }
.fan__tab.is-active .fan__icon {
  background: var(--color-gold-300);
  color: var(--color-ink-975);
  border-color: var(--color-gold-200);
  box-shadow: 0 0 16px color-mix(in srgb, var(--color-gold-300) 55%, transparent);
}
.fan__label {
  margin-top: 3px;
  font-size: 11px; line-height: 1.1; white-space: nowrap;
  color: var(--color-gold-100);
  text-shadow: 0 1px 3px var(--color-black), 0 0 8px var(--color-black);
}
.fan__tab:focus-visible .fan__icon,
.fan__main:focus-visible { outline: 2px solid var(--color-gold-200); outline-offset: 3px; }

@media (prefers-reduced-motion: reduce) {
  .fan, .fan__item, .fan.is-open .fan__item, .fan__arc path, .fan-scrim { transition: none; }
}
</style>
