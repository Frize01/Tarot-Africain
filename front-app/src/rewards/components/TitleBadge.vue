<script setup lang="ts">
/**
 * Titre d'un joueur, sous ou à côté de son pseudo : même rendu partout (carte du joueur, classement…).
 * La couleur suit le texte autour (currentColor), sauf si le titre a un effet (src/rewards/effects) ;
 * sans titre, affiche `empty` (rien par défaut).
 */
import type { Title } from '../types'
import { titleEffectClass } from '../effects'

withDefaults(defineProps<{ title: Pick<Title, 'label' | 'effect'> | null | undefined; empty?: string }>(), { empty: '' })
</script>

<template>
  <span v-if="title" class="title-badge italic" :class="titleEffectClass(title.effect)">{{ title.label }}</span>
  <span v-else-if="empty" class="title-badge italic opacity-80">{{ empty }}</span>
</template>
