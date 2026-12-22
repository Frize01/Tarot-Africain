<script setup lang="ts">
/**
 * Élément plaqué en perspective sur un quadrilatère du décor (toile d'un cadre accroché à un mur
 * vu de biais…), à placer dans un SceneFrame.
 *
 * Le contenu est mis en page « à plat » dans un rectangle de la taille réelle à l'écran (taille
 * moyenne du quadrilatère × échelle de l'image affichée), puis envoyé sur les 4 coins par une
 * homographie (matrix3d). Mettre en page à la taille d'affichage, plutôt que petit puis agrandi,
 * garde le texte et les images nets. Tout ce qui est posé dans ce repère, même hors du rectangle,
 * suit le plan du mur.
 *
 * Tailles du contenu : en px de l'image × échelle, soit calc(Npx * var(--scene-scale)).
 */
import { computed, inject, ref } from 'vue'
import { SCENE_SCALE, quadMatrix3d, quadSize, type SceneQuad } from './scene'

const props = defineProps<{
  /** coins dans l'image (px) : haut-gauche, haut-droit, bas-droit, bas-gauche */
  quad: SceneQuad
}>()

const scale = inject(SCENE_SCALE, ref(1))

const style = computed(() => {
  const s = scale.value
  const { w, h } = quadSize(props.quad)
  const quad = props.quad.map(([x, y]) => [x * s, y * s]) as SceneQuad
  return {
    width: `${w * s}px`,
    height: `${h * s}px`,
    transform: quadMatrix3d(quad, w * s, h * s),
  }
})
</script>

<template>
  <div class="scene-quad" :style="style">
    <slot />
  </div>
</template>

<style scoped>
.scene-quad {
  position: absolute;
  left: 0;
  top: 0;
  transform-origin: 0 0;
}
</style>
