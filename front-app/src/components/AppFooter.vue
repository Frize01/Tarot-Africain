<script setup lang="ts">

const year = new Date().getFullYear()
</script>

<template>
  <footer class="grid w-full place-items-center gap-y-10 bg-night-950/90 p-6 text-center text-sm">
    <nav class="grid grid-flow-col gap-4">
      <!-- <RouterLink to="/" class="cursor-pointer hover:underline">Accueil</RouterLink> -->
      <!-- <RouterLink to="/rules" class="cursor-pointer hover:underline">Information</RouterLink> -->
      <!-- <RouterLink to="/contact" class="cursor-pointer hover:underline" aria-disabled="true">Contact</RouterLink> -->
      <span class="cursor-pointer hover:underline" aria-disabled="true">Accueil</span>
      <span class="cursor-pointer hover:underline" aria-disabled="true">Information</span>
      <span class="cursor-pointer hover:underline" aria-disabled="true">Contact</span>
    </nav>

    <aside class="opacity-70">
      <p>© {{ year }} Tom</p>
    </aside>
  </footer>
</template>
