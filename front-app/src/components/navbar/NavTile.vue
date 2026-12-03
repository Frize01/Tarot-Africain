<script setup lang="ts">
/**
 * Tuile carrée de la navbar : icône SVG sur fond nuit, liseré doré, s'enfonce au clic ;
 * le nom s'affiche en bulle au survol / au focus (et sert d'étiquette accessible).
 * Lien si `to` est donné, bouton sinon (@click).
 */
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import { navIcons, type NavIcon } from './navIcons'

defineProps<{ icon: NavIcon; label: string; to?: RouteLocationRaw; active?: boolean; danger?: boolean; disabled?: boolean }>()
defineEmits<{ click: [] }>()
</script>

<template>
  <component
    :is="to ? RouterLink : 'button'" :to="to" :type="to ? undefined : 'button'" :disabled="disabled"
    class="nav-tile group relative grid h-8 w-8 place-items-center rounded-md border transition sm:h-9 sm:w-9"
    :class="[
      active ? 'is-active border-[#f2c879] text-[#2a1606]' : 'border-[#b5823f]/70 text-[#f6e3bd] hover:border-[#f2c879] hover:text-white',
      danger ? 'hover:!text-rose-200' : '',
    ]"
    :aria-label="label" :aria-current="active ? 'page' : undefined"
    @click="!to && $emit('click')"
  >
    <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] sm:h-5 sm:w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path v-for="(d, i) in navIcons[icon]" :key="i" :d="d" />
    </svg>
    <span class="nav-tip pointer-events-none absolute right-0 top-full z-10 mt-2 whitespace-nowrap rounded-md border border-[#b5823f] bg-[#1a2433] px-2 py-1 text-[11px] font-bold text-[#f6e3bd] opacity-0 shadow-lg transition group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true">
      {{ label }}
    </span>
  </component>
</template>

<style scoped>
/* Bouton « jeu vidéo » : fond nuit bombé, ombre portée épaisse qui disparaît quand on appuie */
.nav-tile {
  background: linear-gradient(180deg, #26344a, #141d2b);
  box-shadow: inset 0 1px 0 rgba(255, 230, 180, 0.18), 0 3px 0 #05080d, 0 6px 10px -4px rgba(0, 0, 0, 0.7);
}
.nav-tile.is-active {
  background: linear-gradient(180deg, #f8d594, #d9a441);
}
.nav-tile:active:not(:disabled) {
  transform: translateY(3px);
  box-shadow: inset 0 1px 0 rgba(255, 230, 180, 0.18), 0 0 0 #05080d;
}
.nav-tile:focus-visible {
  outline: 2px solid #f2c879;
  outline-offset: 2px;
}
@media (prefers-reduced-motion: reduce) {
  .nav-tile, .nav-tip { transition: none; }
}
</style>
