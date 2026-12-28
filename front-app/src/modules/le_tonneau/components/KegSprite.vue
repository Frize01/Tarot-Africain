<script setup lang="ts">
/** Tonneau de poudre vu de dessus et légèrement de face : douelles, cerclages, mèche allumée. */
defineProps<{ lit?: boolean }>()
</script>

<template>
  <svg class="keg" viewBox="0 0 64 72" aria-hidden="true">
    <defs>
      <linearGradient id="keg-wood" x1="0" x2="1">
        <stop offset="0" stop-color="#4a2a14" />
        <stop offset=".35" stop-color="#9a6234" />
        <stop offset=".6" stop-color="#b47a44" />
        <stop offset="1" stop-color="#4a2a14" />
      </linearGradient>
      <linearGradient id="keg-band" x1="0" x2="1">
        <stop offset="0" stop-color="#2b2b30" />
        <stop offset=".5" stop-color="#8b8c94" />
        <stop offset="1" stop-color="#2b2b30" />
      </linearGradient>
    </defs>
    <!-- ombre -->
    <ellipse cx="32" cy="66" rx="24" ry="5" fill="rgba(0,0,0,.45)" />
    <!-- corps bombé -->
    <path d="M10 18 Q4 40 10 62 L54 62 Q60 40 54 18 Z" fill="url(#keg-wood)" stroke="#2a160a" stroke-width="1.5" />
    <!-- douelles -->
    <path d="M21 18 Q18 40 21 62 M32 18 V62 M43 18 Q46 40 43 62" stroke="#3a200e" stroke-width="1" fill="none" opacity=".7" />
    <!-- cerclages -->
    <path d="M8 27 Q32 31 56 27" stroke="url(#keg-band)" stroke-width="4" fill="none" />
    <path d="M8 53 Q32 57 56 53" stroke="url(#keg-band)" stroke-width="4" fill="none" />
    <!-- fond du dessus -->
    <ellipse cx="32" cy="18" rx="22" ry="7" fill="#7a4a24" stroke="#2a160a" stroke-width="1.5" />
    <ellipse cx="32" cy="18" rx="17" ry="4.6" fill="#8e5a2e" />
    <!-- marquage poudre -->
    <text x="32" y="45" text-anchor="middle" font-size="11" font-weight="900" fill="#2a160a" opacity=".75" font-family="Georgia, serif">XXX</text>
    <!-- mèche -->
    <path d="M32 17 Q36 9 42 7" stroke="#d9c7a0" stroke-width="2" fill="none" stroke-linecap="round" />
    <g v-if="lit" class="spark">
      <circle cx="43" cy="6.5" r="3.2" fill="#ffd36b" />
      <circle cx="43" cy="6.5" r="1.6" fill="#fff6d0" />
    </g>
  </svg>
</template>

<style scoped>
.keg { width: 100%; height: 100%; display: block; overflow: visible; }
.spark { transform-origin: 43px 6.5px; animation: spark .18s steps(2) infinite; filter: drop-shadow(0 0 4px #ffb238); }
@keyframes spark { 50% { transform: scale(.6) rotate(40deg); opacity: .75; } }
:global([data-reduced-motion]) .spark { animation: none; }
</style>
