<script setup lang="ts">
/**
 * Miroir de la crypte : aperçu cliquable du personnage du joueur. Un clic ouvre l'éditeur
 * d'apparence en plein écran (MobileLookEditor) — sur mobile ET sur ordinateur, pour un aperçu
 * identique quelle que soit la taille d'écran. Le buste 3D (three.js) n'est chargé qu'à l'ouverture.
 * Bloc partagé par l'accueil (LandingView) et « Mon compte » (AccountView).
 */
import { ref } from 'vue'
import CryptMirror from '@/components/CryptMirror.vue'
import MobileLookEditor from '@/components/MobileLookEditor.vue'
import { useLookEditor } from '@/composables/useLookEditor'
import { useAvatarLook } from '@/composables/useAvatarLook'

/** largeur max de l'aperçu sur la page (px) ; plus petit dans « Mon compte » que sur l'accueil */
const props = withDefaults(defineProps<{ previewWidth?: number }>(), { previewWidth: 340 })

const { begin } = useLookEditor()
const { look: savedLook } = useAvatarLook()

const editorOpen = ref(false)
function openMirror() {
  begin()
  editorOpen.value = true
}
</script>

<template>
  <div class="character-mirror">
    <!-- l'élément déclencheur : par défaut l'aperçu miroir cliquable, sinon ce que fournit le parent
         (ex. un simple bouton) via le slot, auquel on passe `open` -->
    <slot :open="openMirror">
      <!-- défaut : silhouette du look enregistré ; aucune 3D tant qu'on n'a pas cliqué -->
      <div class="mirror-col" :style="{ width: `min(70vw, ${props.previewWidth}px)` }">
        <CryptMirror :look="savedLook" @open="openMirror" />
      </div>
    </slot>
    <!-- éditeur plein écran, le même sur ordinateur que sur mobile -->
    <Teleport to="body">
      <Transition name="grow">
        <MobileLookEditor v-if="editorOpen" @close="editorOpen = false" />
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped>
/* transparent à la mise en page : le parent place le déclencheur (miroir ou bouton) comme il veut */
.character-mirror { display: contents; }
.mirror-col { margin-inline: auto; }
/* ouverture de l'éditeur : il « grandit » jusqu'au plein écran */
.grow-enter-active, .grow-leave-active { transition: opacity .35s ease, transform .45s cubic-bezier(.2, .8, .2, 1); }
.grow-enter-from, .grow-leave-to { opacity: 0; transform: scale(.85); }
</style>
