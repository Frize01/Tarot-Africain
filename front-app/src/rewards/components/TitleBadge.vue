<script setup lang="ts">
/**
 * Titre d'un joueur, sous ou à côté de son pseudo : même rendu partout (carte du joueur, classement…).
 * La couleur suit le texte autour (currentColor) ; sans titre, affiche `empty` (rien par défaut).
 */
import type { Title } from '../types'

withDefaults(defineProps<{ title: Pick<Title, 'label'> | null | undefined; empty?: string }>(), { empty: '' })
</script>

<template>
  <span v-if="title" class="title-badge italic">{{ title.label }}</span>
  <span v-else-if="empty" class="title-badge italic opacity-80">{{ empty }}</span>
</template>
