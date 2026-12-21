<script lang="ts">
/**
 * Icônes SVG de l'application : un fichier par icône dans src/assets/icons/<nom>.svg,
 * chargés une fois pour toutes. Ajouter une icône = déposer le fichier, puis <VIcon name="<nom>" />.
 *
 * Convention des fichiers : viewBox, couleur en `currentColor` (l'icône prend la couleur du texte,
 * ou celle de la prop `color`),
 * pas de width/height (taille donnée par la classe, 1em par défaut).
 *
 * Charte graphique (à respecter pour toute nouvelle icône) :
 *  - icônes d'interface : grille 24×24, trait seul (fill="none" stroke="currentColor"
 *    stroke-width="2" stroke-linecap="round" stroke-linejoin="round"), style Lucide ;
 *  - symboles de jeu (cœur, étoile, couleurs de cartes, couronne) : grille 24×24, pleins
 *    (fill="currentColor"), angles adoucis par un trait de 1.5 arrondi quand ils ont des pointes ;
 *  - exceptions : logos de marque (google, apple, github) et l'illustration resume-game.
 * Les attributs passés au composant (class, style, stroke-width…) s'appliquent au <svg> et
 * remplacent ceux du fichier.
 */
const files = import.meta.glob('@/assets/icons/*.svg', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

type ParsedIcon = { attrs: Record<string, string>; body: string }

const ROOT = /<svg\b([^>]*)>([\s\S]*)<\/svg>/
const ATTR = /([:\w-]+)="([^"]*)"/g
// gérés par le composant (taille, accessibilité) ou inutiles une fois inline
const DROPPED = new Set(['xmlns', 'width', 'height', 'class', 'aria-hidden'])

const ICONS: Record<string, ParsedIcon> = {}
for (const [path, raw] of Object.entries(files)) {
  const name = path.split('/').pop()!.replace(/\.svg$/, '')
  const m = raw.match(ROOT)
  if (!m) continue
  const attrs: Record<string, string> = {}
  for (const [, key, value] of m[1]!.matchAll(ATTR)) if (!DROPPED.has(key!)) attrs[key!] = value!
  ICONS[name] = { attrs, body: m[2]!.trim() }
}

/** Noms des icônes disponibles (fichiers de src/assets/icons). */
export const iconNames = Object.keys(ICONS).sort()
</script>

<script setup lang="ts">
import { computed } from 'vue'

defineOptions({ inheritAttrs: false })
const props = defineProps<{
  name: string
  /** couleur de l'icône (toute valeur CSS : '#ff4d5e', 'var(--gold)'…) ; par défaut, celle du texte */
  color?: string
  /** texte lu par les lecteurs d'écran ; sans titre, l'icône est décorative (aria-hidden) */
  title?: string
}>()

const icon = computed(() => {
  const found = ICONS[props.name]
  if (!found && import.meta.env.DEV) console.warn(`[VIcon] icône inconnue : « ${props.name} » (src/assets/icons)`)
  return found
})
const body = computed(() => (props.title ? `<title>${props.title}</title>` : '') + (icon.value?.body ?? ''))
</script>

<template>
  <svg
    v-if="icon"
    xmlns="http://www.w3.org/2000/svg"
    class="v-icon"
    v-bind="{ ...icon.attrs, ...$attrs }"
    :style="color ? { color } : undefined"
    :role="title ? 'img' : undefined"
    :aria-hidden="title ? undefined : 'true'"
    v-html="body"
  />
</template>

<!-- Taille / affichage par défaut (.v-icon) : src/assets/styles/main.css, couche base. -->
