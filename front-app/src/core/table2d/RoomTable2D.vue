<script setup lang="ts">
/**
 * Table 2D vue de dessus, dans la pièce choisie (cf. core/three/building/look2d.ts) : sol peint sur
 * tout l'écran, table rectangulaire arrondie au bord de bois, tapis uni aux couleurs de la pièce 3D.
 * Le contenu (places, pli…) se pose dans le tapis via le slot, qui reçoit sa taille en pixels.
 *
 * Aucun import de three.js : un joueur en 2D ne le télécharge pas.
 * Position de la table réglable par la vue parente : --table-top, --table-bottom, --table-side.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { getLook2D, tile } from '@/core/three/building/look2d'
import { drawFelt, drawWood } from '@/core/three/paint'

const props = defineProps<{ room?: string }>()
const look = computed(() => getLook2D(props.room))

const floor = ref<HTMLCanvasElement | null>(null)
const feltEl = ref<HTMLElement | null>(null)
const size = ref({ w: 0, h: 0 })

function paint() {
  const c = floor.value
  if (!c) return
  const w = c.clientWidth, h = c.clientHeight
  if (!w || !h) return
  const dpr = Math.min(2, window.devicePixelRatio || 1)
  c.width = Math.round(w * dpr)
  c.height = Math.round(h * dpr)
  const ctx = c.getContext('2d')
  if (!ctx) return
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
  look.value.paintFloor(ctx, w, h)
}

// textures du tapis (couleurs de la pièce) et du bois, en images répétées
const feltUrl = computed(() => {
  const { dark, light } = look.value.felt
  return tile(`felt-${dark}-${light}`, 256, (c, w, h) => drawFelt(c, w, h, dark, light)).toDataURL()
})
const woodUrl = tile('wood-rim', 256, (c, w, h) => drawWood(c, w, h, [96, 54, 30], [172, 112, 66], 2)).toDataURL()

let observer: ResizeObserver | null = null
let raf = 0
onMounted(() => {
  observer = new ResizeObserver(() => {
    cancelAnimationFrame(raf)
    raf = requestAnimationFrame(() => {
      paint()
      const f = feltEl.value
      if (f) size.value = { w: f.clientWidth, h: f.clientHeight }
    })
  })
  if (floor.value) observer.observe(floor.value)
  if (feltEl.value) observer.observe(feltEl.value)
})
onBeforeUnmount(() => {
  observer?.disconnect()
  cancelAnimationFrame(raf)
})
watch(look, paint)
</script>

<template>
  <div class="room2d">
    <canvas ref="floor" class="floor" aria-hidden="true" />
    <div class="board" :style="{ backgroundImage: `url(${woodUrl})` }">
      <div ref="feltEl" class="felt" :style="{ backgroundImage: `radial-gradient(ellipse at 50% 45%, rgba(255,255,255,.08), transparent 65%), url(${feltUrl})` }">
        <slot :w="size.w" :h="size.h" />
      </div>
    </div>
  </div>
</template>

<style scoped>
.room2d { position: absolute; inset: 0; }
.floor { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }

.board {
  --rim: clamp(10px, 1.6vw, 16px);
  position: absolute;
  top: var(--table-top, 80px);
  bottom: var(--table-bottom, 120px);
  left: var(--table-side, 12px);
  right: var(--table-side, 12px);
  padding: var(--rim);
  border-radius: calc(var(--rim) + 22px);
  background-size: 180px;
  /* relief du bord : arête claire en haut, ombre portée sur le sol */
  box-shadow:
    inset 0 2px 0 rgba(255, 214, 160, .28),
    inset 0 -3px 0 rgba(0, 0, 0, .45),
    0 0 0 2px rgba(20, 10, 4, .7),
    0 14px 34px rgba(0, 0, 0, .6);
}
.felt {
  position: relative; width: 100%; height: 100%;
  border-radius: 22px;
  background-size: auto, 200px;
  box-shadow: inset 0 0 0 2px rgba(0, 0, 0, .45), inset 0 8px 26px rgba(0, 0, 0, .5);
}
</style>
