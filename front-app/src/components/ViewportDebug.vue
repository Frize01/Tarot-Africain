<script setup lang="ts">
/**
 * Diagnostic de l'écran (temporaire) : affiche les dimensions que voit le navigateur, pour comprendre
 * le décalage de l'interface dans l'app installée sur iPhone. Ouvert/fermé en touchant 5 fois le
 * numéro de version (bas du panneau Paramètres) ; l'état est gardé dans localStorage.
 *
 * Lignes de repère : rouge = bas des éléments fixés en bas (bottom: 0), vert = 100lvh,
 * bleu = 100svh.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { viewportDebug } from '@/composables/useViewportDebug'

const lines = ref<string[]>([])
const probe = ref<HTMLElement | null>(null) // marges de sécurité (padding env())
const sizer = ref<HTMLElement | null>(null) // hauteurs vh / svh / lvh / dvh
const marks = ref({ svh: 0, lvh: 0, dvh: 0, vh: 0 })

function measure() {
  const p = probe.value
  const css = p ? getComputedStyle(p) : null
  const px = (v: string | undefined) => Math.round(parseFloat(v ?? '0'))
  const z = sizer.value
  const probeH = (h: string) => {
    if (!z) return 0
    z.style.height = h
    return Math.round(z.getBoundingClientRect().height)
  }
  const m = { vh: probeH('100vh'), svh: probeH('100svh'), lvh: probeH('100lvh'), dvh: probeH('100dvh') }
  marks.value = m
  const vv = window.visualViewport
  const tab = document.querySelector('.tabbar')?.getBoundingClientRect()
  const standalone = window.matchMedia('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone
  const ios = navigator.userAgent.match(/OS (\d+[_\d]*)/)?.[1]?.replace(/_/g, '.') ?? '?'
  lines.value = [
    `app installée : ${standalone ? 'oui' : 'non'} · iOS ${ios} · dpr ${window.devicePixelRatio}`,
    `écran ${screen.width}×${screen.height} · orientation ${screen.orientation?.type ?? '?'}`,
    `inner ${window.innerWidth}×${window.innerHeight} · outer ${window.outerWidth}×${window.outerHeight}`,
    `html client ${document.documentElement.clientWidth}×${document.documentElement.clientHeight}`,
    `visualViewport ${vv ? `${Math.round(vv.width)}×${Math.round(vv.height)} (haut ${Math.round(vv.offsetTop)})` : '—'}`,
    `vh ${m.vh} · svh ${m.svh} · lvh ${m.lvh} · dvh ${m.dvh}`,
    `safe-area haut ${px(css?.paddingTop)} · bas ${px(css?.paddingBottom)} · gauche ${px(css?.paddingLeft)} · droite ${px(css?.paddingRight)}`,
    `barre d'onglets : haut ${tab ? Math.round(tab.top) : '—'} · bas ${tab ? Math.round(tab.bottom) : '—'}`,
    `défilement ${Math.round(window.scrollY)} · page ${document.documentElement.scrollHeight}`,
  ]
}

const close = () => { viewportDebug.value = false }

let timer = 0
onMounted(() => {
  measure()
  timer = window.setInterval(measure, 1000)
  window.addEventListener('resize', measure)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  window.removeEventListener('resize', measure)
})
</script>

<template>
  <div class="vpd" aria-hidden="true">
    <div ref="probe" class="vpd-probe" />
    <div ref="sizer" class="vpd-sizer" />
    <div class="vpd-line red" style="bottom: 0" />
    <div class="vpd-line green" :style="{ top: `${marks.lvh - 2}px` }" />
    <div class="vpd-line blue" :style="{ top: `${marks.svh - 2}px` }" />
    <div class="vpd-box" @click="close">
      <b>Diagnostic écran</b> (toucher pour fermer)
      <div v-for="l in lines" :key="l">{{ l }}</div>
    </div>
  </div>
</template>

<style scoped>
.vpd { position: fixed; inset: 0; z-index: 9999; pointer-events: none; }
.vpd-probe {
  position: absolute; left: 0; top: 0; width: 1px; height: 0; visibility: hidden;
  padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
  box-sizing: content-box;
}
.vpd-sizer { position: absolute; left: 0; top: 0; width: 1px; visibility: hidden; }
.vpd-line { position: absolute; left: 0; right: 0; height: 4px; }
.red { background: #ff3b30; }
.green { background: #34c759; left: 25%; }
.blue { background: #0a84ff; left: 50%; }
.vpd-box {
  pointer-events: auto;
  position: absolute; left: 8px; right: 8px; top: 35%;
  padding: 10px 12px; border-radius: 10px;
  background: rgba(0, 0, 0, .85); color: #fff; border: 1px solid #ffcc00;
  font: 12px/1.5 ui-monospace, Menlo, monospace;
}
</style>
