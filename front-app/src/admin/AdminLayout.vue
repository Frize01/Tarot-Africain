<script setup lang="ts">
/**
 * Cadre de l'administration (admins uniquement : garde de route + API /api/admin/* qui refuse les autres) :
 * en-tête, navigation entre les sections, page de la section.
 */

const sections = [
  { to: { name: 'admin-titles' }, label: 'Titres', match: 'admin-title' },
  { to: { name: 'admin-achievements' }, label: 'Succès', match: 'admin-achievement' },
  { to: { name: 'admin-cosmetics' }, label: 'Cosmétiques', match: 'admin-cosmetic' },
  { to: { name: 'admin-players' }, label: 'Joueurs', match: 'admin-player' },
]
</script>

<template>

  <main class="min-h-screen bg-night-950 px-3 pb-20 pt-24 text-mist-50 sm:px-6 sm:pt-28">
    <div class="mx-auto max-w-5xl">
      <header class="mb-6">
        <h1 class="font-display text-3xl text-parchment-100 sm:text-4xl">Administration</h1>
        <p class="mt-1 text-sm text-mist-400">Succès, titres et cosmétiques se définissent dans le code ; ici : les titres créés à la main, l’attribution et les joueurs.</p>
      </header>

      <nav class="mb-6 flex gap-5 border-b border-mist-50/10" aria-label="Sections de l'administration">
        <RouterLink
          v-for="s in sections" :key="s.label" v-slot="{ href, navigate }" :to="s.to" custom
        >
          <a
            :href="href"
            class="-mb-px border-b-2 pb-2 text-sm font-bold uppercase tracking-wider transition"
            :class="String($route.name ?? '').startsWith(s.match) ? 'border-gold-500 text-parchment-100' : 'border-transparent text-mist-400 hover:text-mist-50'"
            :aria-current="String($route.name ?? '').startsWith(s.match) ? 'page' : undefined"
            @click="navigate"
          >{{ s.label }}</a>
        </RouterLink>
      </nav>

      <RouterView />
    </div>
  </main>
</template>
