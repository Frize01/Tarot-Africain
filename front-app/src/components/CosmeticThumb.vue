<script setup lang="ts">
/**
 * Vignette d'un cosmétique (carte de l'inventaire) : l'objet porté par le personnage du joueur,
 * photographié une fois (core/three/cosmeticThumbs, chargé à la demande avec three.js).
 */
import { ref, watch } from 'vue'
import type { CosmeticItem } from '@/composables/useCosmetics'
import { useAvatarLook } from '@/composables/useAvatarLook'

const props = defineProps<{ item: CosmeticItem; palette?: string | null }>()
const { look } = useAvatarLook()
const src = ref<string | null>(null)

watch(
  () => [props.item.code, props.palette, look.value] as const,
  async () => {
    const { cosmeticThumb } = await import('@/core/three/cosmeticThumbs')
    const want = props.item.code
    const url = await cosmeticThumb(props.item, { ...look.value }, props.palette)
    if (want === props.item.code) src.value = url
  },
  { immediate: true, deep: true },
)
</script>

<template>
  <span class="thumb" aria-hidden="true">
    <img v-if="src" :src="src" alt="" draggable="false">
  </span>
</template>

<style scoped>
.thumb {
  display: block; overflow: hidden; border-radius: 8px;
  background: radial-gradient(circle at 50% 40%, color-mix(in srgb, var(--color-gold-300) 14%, transparent), color-mix(in srgb, var(--color-black) 35%, transparent) 75%);
}
.thumb img { display: block; width: 100%; height: 100%; object-fit: contain; }
</style>
