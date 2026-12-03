<script setup lang="ts">
/**
 * Titre d'un joueur, sous ou à côté de son pseudo : même rendu partout (carte du joueur, classement…).
 * La couleur suit le texte autour (currentColor), sauf si le titre a un effet (src/rewards/effects) ;
 * sans titre, affiche `empty` (rien par défaut).
 */
import type { Title } from '../types'
import { titleEffectClass } from '../effects'

withDefaults(defineProps<{
  title: Pick<Title, 'label' | 'effect'> | null | undefined
  empty?: string
  /** petit emplacement (navbar, classement, salon) : effet en version discrète */
  subtle?: boolean
}>(), { empty: '', subtle: false })
</script>

<template>
  <span v-if="title" class="title-badge italic" :class="titleEffectClass(title.effect, subtle)">{{ title.label }}</span>
  <span v-else-if="empty" class="title-badge italic opacity-80">{{ empty }}</span>
</template>
