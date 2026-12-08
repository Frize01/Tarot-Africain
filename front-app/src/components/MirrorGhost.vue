<script setup lang="ts">
/**
 * Reflet deviné dans le miroir de la crypte, avant le chargement de la 3D : une silhouette en buste
 * dessinée en SVG (quelques formes simples, floues) aux couleurs du look du joueur — teint, cheveux,
 * couvre-chef, veste, chemise, accessoire au cou, carrure. Aucune dépendance à three.js.
 * Repère : viewBox aux proportions de la vitre (800 × 1167), tête vers 40 % de la hauteur.
 */
import { computed } from 'vue'
import { SKINS, type AvatarLook } from '@/core/three/characters'

const props = defineProps<{ look: AvatarLook }>()

const skin = computed(() => SKINS[props.look.skin]?.base ?? SKINS.mat.base)
/** buste : épaules arrondies, largeur selon la carrure, prolongé jusqu'en bas de la vitre */
const bust = computed(() => {
  const s = 24 * (props.look.build || 1)
  return `M${50 - s} 146 V98 Q${50 - s} 81 ${50 - s * 0.4} 79.5 L${50 + s * 0.4} 79.5 Q${50 + s} 81 ${50 + s} 98 V146 Z`
})
const hasHat = computed(() => props.look.hat !== 'aucun')
/** calotte de cheveux sur le haut du crâne (cachée par les chapeaux qui couvrent la tête) */
const cap = computed(() => props.look.hair !== 'chauve' && !['casquette', 'kufi', 'toque', 'hautdeforme', 'feutre'].includes(props.look.hat))
</script>

<template>
  <svg viewBox="0 0 100 146" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    <!-- cheveux derrière la tête -->
    <g :fill="look.hairColor">
      <circle v-if="look.hair === 'afro'" cx="50" cy="53" r="15" />
      <path v-else-if="look.hair === 'long'" d="M39.5 55 Q39 47 50 45.5 Q61 47 60.5 55 L62 79 Q50 83 38 79 Z" />
    </g>

    <!-- buste : veste, chemise, cou -->
    <path :d="bust" :fill="look.coat" />
    <rect x="46" y="64" width="8" height="14" rx="3" :fill="skin" />
    <path d="M44 79.5 L56 79.5 L50 97 Z" :fill="look.shirt" />
    <g :fill="look.neckColor">
      <path v-if="look.neck === 'cravate'" d="M48.6 81 L51.4 81 L52.6 97 L50 100 L47.4 97 Z" />
      <path v-else-if="look.neck === 'noeud'" d="M44.5 79 L50 81.5 L55.5 79 L55.5 84.5 L50 82 L44.5 84.5 Z" />
      <ellipse v-else-if="look.neck === 'foulard'" cx="50" cy="80.5" rx="8" ry="3.5" />
      <path v-else-if="look.neck === 'collier'" d="M43.5 78 Q50 88 56.5 78" fill="none" :stroke="look.neckColor" stroke-width="1.6" />
    </g>
    <g v-if="look.buttons" :fill="look.buttons">
      <circle cx="50" cy="102" r="1" /><circle cx="50" cy="108" r="1" />
    </g>

    <!-- tête -->
    <ellipse cx="50" cy="57" rx="9" ry="11" :fill="skin" />

    <!-- cheveux sur la tête -->
    <g :fill="look.hairColor">
      <path v-if="cap" d="M40.7 56 A9.3 10 0 0 1 59.3 56 Q50 51 40.7 56 Z" />
      <circle v-if="look.hair === 'chignon' && !hasHat" cx="50" cy="44.5" r="4" />
      <template v-if="look.hair === 'macarons'">
        <circle cx="40.5" cy="59" r="3.6" /><circle cx="59.5" cy="59" r="3.6" />
      </template>
    </g>

    <!-- pilosité -->
    <g :fill="look.hairColor">
      <path v-if="look.beard === 'pleine'" d="M41 58 Q41 72 50 74 Q59 72 59 58 Q55 66 50 66 Q45 66 41 58 Z" />
      <path v-else-if="look.beard === 'courte'" d="M42.5 62 Q43 70 50 71 Q57 70 57.5 62 Q54 66.5 50 66.5 Q46 66.5 42.5 62 Z" />
      <ellipse v-else-if="look.beard === 'bouc'" cx="50" cy="68" rx="2.8" ry="3.2" />
      <ellipse v-if="look.mustache" cx="50" cy="62.6" rx="4" ry="1.2" />
    </g>

    <!-- couvre-chef -->
    <g v-if="hasHat" :fill="look.hatColor">
      <template v-if="look.hat === 'feutre'">
        <ellipse cx="50" cy="50" rx="15" ry="2.6" />
        <path d="M42 50 L43 40 Q50 37 57 40 L58 50 Z" />
        <rect x="42.4" y="46" width="15.2" height="2.6" :fill="look.hatBand" />
      </template>
      <template v-else-if="look.hat === 'hautdeforme'">
        <ellipse cx="50" cy="50" rx="14" ry="2.6" />
        <rect x="42" y="29" width="16" height="21" rx="1" />
        <rect x="42" y="45" width="16" height="3" :fill="look.hatBand" />
      </template>
      <template v-else-if="look.hat === 'toque'">
        <rect x="41" y="33" width="18" height="19" rx="3" />
        <rect x="41" y="48" width="18" height="2.6" :fill="look.hatBand" />
      </template>
      <template v-else-if="look.hat === 'casquette'">
        <path d="M40.5 52 A9.5 8.5 0 0 1 59.5 52 Z" />
        <ellipse cx="56" cy="52" rx="9" ry="2" />
      </template>
      <template v-else-if="look.hat === 'kufi'">
        <path d="M40.8 52 A9.2 6.5 0 0 1 59.2 52 Z" />
        <rect x="40.8" y="50" width="18.4" height="2" :fill="look.hatBand" />
      </template>
      <ellipse v-else-if="look.hat === 'beret'" cx="48" cy="48.5" rx="12" ry="5" />
    </g>
  </svg>
</template>
