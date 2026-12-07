<script setup lang="ts">
/**
 * Tuile de la navbar (parallélogramme) : icône SVG sur fond nuit ; chaque tuile a sa couleur
 * (navColors, ou prop `color`) : teinte au survol, fond plein + légère mise en avant si sélectionnée.
 * Le nom s'affiche en bulle au survol / au focus (et sert d'étiquette accessible).
 * Lien si `to` est donné, bouton sinon (@click).
 */
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import { navColors, navIcons, type NavIcon } from './navIcons'
import VIcon from '@/components/VIcon.vue'

withDefaults(defineProps<{
  icon: NavIcon
  label: string
  to?: RouteLocationRaw
  active?: boolean
  danger?: boolean
  disabled?: boolean
  color?: string
  /** nombre d'emplacements occupés : au-delà de 1, la tuile s'élargit et affiche son nom à côté de l'icône */
  span?: number
}>(), { span: 1 })
defineEmits<{ click: [] }>()
</script>

<template>
  <!-- <component
    :is="to ? RouterLink : 'button'" :to="to" :type="to ? undefined : 'button'" :disabled="disabled"
    class="nav-tile group relative grid h-8 w-8 place-items-center rounded-md border transition sm:h-9 sm:w-9"
    :class="[
      active ? 'is-active border-gold-200 text-ink-900' : 'border-gold-700/70 text-parchment-100 hover:border-gold-200 hover:text-mist-50',
      danger ? 'hover:!text-ruby-300' : '',
    ]"
    :aria-label="label" :aria-current="active ? 'page' : undefined"
    @click="!to && $emit('click')"
  >
    <VIcon :name="navIcons[icon]" class="h-[18px] w-[18px] sm:h-5 sm:w-5" />
    <span class="nav-tip pointer-events-none absolute right-0 top-full z-10 mt-2 whitespace-nowrap rounded-md border border-gold-700 bg-night-900 px-2 py-1 text-[11px] font-bold text-parchment-100 opacity-0 shadow-lg transition group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true">
      {{ label }}
    </span>
  </component> -->

  <component
    :is="to ? RouterLink : 'button'" :to="to" :type="to ? undefined : 'button'" :disabled="disabled"
    class="nav-tile group relative grid place-items-center"
    :class="{ 'is-active': active, 'is-wide': span > 1 }"
    :style="{ '--clr': color ?? navColors[icon], '--span': span }"
    :aria-label="label" :aria-current="active ? 'page' : undefined"
    @click="!to && $emit('click')"
  >
    <VIcon :name="navIcons[icon]" class="nav-icon h-[21px] w-[21px] sm:h-6 sm:w-6" />
    <span v-if="span > 1" class="nav-text">{{ label }}</span>
    <span v-else class="nav-tip pointer-events-none absolute right-0 top-full z-10 mt-2 whitespace-nowrap rounded-md border border-gold-700 bg-night-900 px-2 py-1 text-[11px] font-bold text-parchment-100 opacity-0 shadow-lg transition group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true">
      {{ label }}
    </span>
  </component>
</template>

<style scoped>
.nav-tile {
  /* taille et inclinaison : réglées par la navbar (--nav-tile, --nav-skew), pour que la barre du nom suive ;
     --lean = décalage du haut (et du bas) dû à l'inclinaison = tan(angle) × demi-hauteur */
  --size: var(--nav-tile, 40px);
  --lean: calc(tan(var(--nav-skew, 15deg)) * var(--size) / 2);
  /* tuile large : span emplacements + les espaces entre eux (--nav-gap, réglé par la navbar) */
  width: calc(var(--size) * var(--span, 1) + var(--nav-gap, 4px) * (var(--span, 1) - 1));
  height: var(--size);
  position: relative;
  border: none;
  color: var(--color-parchment-100);
  transition: transform .25s, color .25s;
}
.nav-tile::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  transform: skewX(calc(-1 * var(--nav-skew, 15deg)));
  background: var(--color-night-950);
  /* liseré doré (comme l'emblème) : la tuile se détache aussi sur un décor sombre */
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--color-gold-700) 45%, transparent);
  transition: background .25s, box-shadow .25s;
}

/* survol : fond nettement teinté de la couleur de la tuile + liseré de sa couleur
   (un simple voile sombre se confondait avec le fond nuit des autres tuiles) */
.nav-tile:not(.is-active):hover:not(:disabled)::before {
  background: color-mix(in oklab, var(--clr) 45%, var(--color-night-950));
  box-shadow: inset 0 0 0 1px var(--clr);
}
.nav-tile:hover:not(:disabled) { color: var(--color-white); }

/* sélectionnée : fond plein de sa couleur, légèrement plus grande, au-dessus des voisines */
.nav-tile.is-active {
  z-index: 1;
  transform: scale(1.1);
  color: var(--color-white);
}
.nav-tile.is-active::before { background: var(--clr); box-shadow: none; }
.nav-tile.is-active .nav-icon { filter: drop-shadow(0 1px 1px color-mix(in srgb, var(--color-black) 45%, transparent)); }

.nav-tile:disabled { cursor: default; opacity: .5; }
.nav-tile:focus-visible { outline: 2px solid var(--clr); outline-offset: 3px; }

@media (prefers-reduced-motion: reduce) {
  .nav-tile, .nav-tile::before, .nav-tile::after { transition: none; }
}
:root[data-reduced-motion] .nav-tile,
:root[data-reduced-motion] .nav-tile::before,
:root[data-reduced-motion] .nav-tile::after { transition: none; }

.nav-tile.is-first::before,
.nav-tile.is-first::after {
  content: '';
  position: absolute;
  z-index: -1;
  inset: 0 calc(-1 * var(--lean)) 0 -12px;
  transform: none;
  box-shadow: none;
  transition: background .25s;
}
/* Forme découpée (clip-path) : un liseré en box-shadow serait coupé sur le bord oblique.
   ::before = le liseré (forme pleine), ::after = le fond, même forme rentrée de 1 px.
   À gauche, la tuile file 12 px sous l'emblème (liseré du bas compris, visible sous son coin arrondi). */
.nav-tile.is-first::before {
  background: color-mix(in srgb, var(--color-gold-700) 45%, var(--color-night-950));
  clip-path: polygon(0 0, 100% 0, calc(100% - 2 * var(--lean)) 100%, 0 100%);
}
.nav-tile.is-first::after {
  background: var(--color-night-950);
  /* rentrée seulement en haut, à droite (oblique) et en bas : à gauche, sous l'emblème, pas de liseré */
  clip-path: polygon(0 1px, calc(100% - 1.2px) 1px, calc(100% - 2 * var(--lean) - 1.2px) calc(100% - 1px), 0 calc(100% - 1px));
}
.nav-tile.is-first:not(.is-active):hover:not(:disabled)::before { background: var(--clr); }
.nav-tile.is-first:not(.is-active):hover:not(:disabled)::after { background: color-mix(in oklab, var(--clr) 45%, var(--color-night-950)); }
.nav-tile.is-first.is-active::before,
.nav-tile.is-first.is-active::after { background: var(--clr); }
/* sélectionnée : elle grandit vers le haut et la gauche (sous l'emblème), pas vers le bas,
   sinon le fond dépasse sous le coin arrondi de l'emblème */
.nav-tile.is-first.is-active { transform-origin: right bottom; }
/* tuile large : même aspect que les autres, mais pas d'agrandissement quand elle est sélectionnée
   (10 % d'une tuile large déborderait sur les voisines) */
.nav-tile.is-wide.is-active { transform: none; }

/* tuile large : icône + nom, côte à côte */
.nav-tile.is-wide {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 8px;
}
.nav-text {
  position: relative;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: .04em;
  text-transform: uppercase;
  white-space: nowrap;
}
@media (min-width: 640px) {
  .nav-text { font-size: 13px; }
}
</style>
