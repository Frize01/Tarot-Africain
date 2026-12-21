<script setup lang="ts">
/**
 * Transition cachot → crypte : une bande de rochers en premier plan, qui remonte plus vite que
 * le contenu au scroll (comme les buissons entre le château et le cachot). Le bas des rochers
 * déborde sur le haut de la crypte et s'y fond.
 */
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import { useNearViewport } from '@/composables/useNearViewport'
import rocks from '@/assets/images/crypt/rocks.webp'
import rocksLarge from '@/assets/images/crypt/rocks-large.webp'
import rocksRim from '@/assets/images/crypt/rocks-rim.webp'

const zone = ref<HTMLElement | null>(null)
const art = ref<HTMLElement | null>(null)
const offset = ref(0) // décalage vertical des rochers, en px
/** masques (ombre, reflet) téléchargés seulement à l'approche des rochers */
const near = useNearViewport(zone)

/*
 * Tout est proportionnel à la hauteur des rochers (et non à celle de l'écran), pour que la
 * jonction tienne sur tous les formats (mobile, iPad portrait, grand écran) :
 * - les rochers recouvrent le bas du cachot sur OVERLAP × leur hauteur ;
 * - sous la jonction, un espace de SPACER × leur hauteur (couvert par leur base opaque) aère la crypte ;
 * - le parallaxe les déplace d'au plus ±AMPLITUDE × leur hauteur.
 * Le creux le plus profond du contour est à 43 % de la hauteur : avec OVERLAP ≈ 0,43 le creux
 * arrive au ras de la fin du cachot (dont le bas est déjà sombre), et la base des rochers reste
 * opaque (masque jusqu'à 85 %) sur toute la jonction + l'espace, même au pire du parallaxe.
 */
/** proportions de l'image des rochers (hauteur / largeur) */
const RATIO = 768 / 1920
const OVERLAP = 0.43
const SPACER = 0.26
const AMPLITUDE = 0.06
/** hauteur des rochers = largeur affichée (au moins 1050 px) × RATIO ; en %, une marge ou un
 *  padding se rapporte à la largeur du conteneur : la jonction suit donc la taille des rochers */
const rocksHeight = (k: number) => `calc(${k} * max(100%, 1050px) * ${RATIO})`
const overlapMargin = rocksHeight(-OVERLAP)
const spacerPadding = rocksHeight(SPACER)
/** ombre portée sous les rochers, sur le haut de la crypte */
const castHeight = rocksHeight(0.3)
const castOverlap = rocksHeight(-0.12)

let raf: number | null = null
function update() {
  raf = null
  const el = zone.value
  if (!el) return
  if (reducedMotion()) { offset.value = 0; return }
  const r = el.getBoundingClientRect()
  const vh = window.innerHeight
  // 0 quand la jonction entre par le bas de l'écran, 1 quand elle sort par le haut ;
  // à mi-parcours les rochers sont à leur place, avant plus bas, après plus haut
  const p = Math.min(1, Math.max(0, (vh - r.top) / vh))
  offset.value = (1 - 2 * p) * AMPLITUDE * (art.value?.offsetHeight ?? 0)
}
const onScroll = () => { if (raf === null) raf = requestAnimationFrame(update) }

onMounted(() => {
  update()
  window.addEventListener('scroll', onScroll, { passive: true })
  window.addEventListener('resize', onScroll, { passive: true })
})
onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll)
  window.removeEventListener('resize', onScroll)
  if (raf !== null) cancelAnimationFrame(raf)
})
</script>

<template>
  <!-- jonction cachot / crypte (+ un espace noir pour aérer) : les rochers remontent sur le bas du cachot
       (marge négative en %, donc proportionnelle à la largeur, comme la hauteur des rochers) -->
  <div ref="zone" class="rocks-zone relative w-full bg-black" :style="{ paddingTop: spacerPadding }" aria-hidden="true">
    <div
      class="rocks-layer pointer-events-none absolute inset-x-0 top-0"
      :style="{ marginTop: overlapMargin, transform: `translate3d(0, ${offset.toFixed(1)}px, 0)` }"
    >
      <div ref="art" class="rocks-img relative left-1/2 w-full min-w-[1050px] -translate-x-1/2">
        <img
          :src="rocks" :srcset="`${rocks} 1100w, ${rocksLarge} 1920w`" sizes="100vw"
          alt="" loading="lazy" decoding="async" class="block w-full"
        />
        <!-- ombre sur le haut des rochers, découpée à leur forme (masque = l'image elle-même) -->
        <div v-if="near" class="rocks-shade absolute inset-0" :style="{ '--rocks-mask': `url(${rocksLarge})` }" />
        <!-- reflet orangé des torches le long du bord qui touche le cachot (masque = contour précalculé) -->
        <div v-if="near" class="rocks-rim absolute inset-0" :style="{ '--rim-mask': `url(${rocksRim})` }" />
      </div>
      <!-- ombre entre les rochers et la crypte (hauteur via padding en %, proportionnelle aux rochers) -->
      <div class="rocks-cast w-full" :style="{ paddingTop: castHeight, marginTop: castOverlap }" />
    </div>
  </div>
</template>

<style scoped>
/* les rochers gardent au moins 1050 px de large (sinon trop fins) : sur petit écran ils débordent
   sur les côtés ; on les coupe à la largeur de la page (clip et non hidden : seul l'axe horizontal
   est coupé, les rochers peuvent toujours remonter sur le cachot au-dessus) */
.rocks-zone { overflow-x: clip; }
.rocks-layer { will-change: transform; }
/* le bas des rochers (sous la jonction) se fond dans les voûtes de la crypte */
.rocks-img > img {
  /* teinte ramenée vers le bleu-vert éteint de la crypte (rochers : bleu marine plus saturé) ;
     sur l'image seule, pour ne pas décolorer le reflet orangé posé par-dessus */
  filter: hue-rotate(-20deg) saturate(.55) brightness(.8);
}
.rocks-img {
  -webkit-mask-image: linear-gradient(to bottom, var(--color-black) 85%, transparent);
  mask-image: linear-gradient(to bottom, var(--color-black) 85%, transparent);
}
.rocks-shade {
  /* 1er calque : la base des rochers s'assombrit vers la crypte ; 2e : l'ombre du haut */
  background:
    linear-gradient(to bottom, transparent 55%, color-mix(in srgb, var(--color-black) 70%, transparent) 85%),
    linear-gradient(to bottom, color-mix(in srgb, var(--color-black) 95%, transparent) 0, color-mix(in srgb, var(--color-black) 80%, transparent) 30%, color-mix(in srgb, var(--color-black) 45%, transparent) 55%, transparent 80%);
  -webkit-mask: var(--rocks-mask) center / 100% 100% no-repeat;
  mask: var(--rocks-mask) center / 100% 100% no-repeat;
}
.rocks-rim {
  background: var(--color-ember-700);
  opacity: .32;
  -webkit-mask: var(--rim-mask) center / 100% 100% no-repeat;
  mask: var(--rim-mask) center / 100% 100% no-repeat;
}
.rocks-cast {
  background: linear-gradient(to bottom, color-mix(in srgb, var(--color-black) 75%, transparent), transparent);
}
</style>
