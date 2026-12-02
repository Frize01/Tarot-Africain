<script setup lang="ts">
import { ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { onMounted, onUnmounted } from 'vue'

import VButton from '@/components/VButton.vue'
import VInput from '@/components/VInput.vue'

import { useAuth } from '@/composables/useAuth'
import apiMethods from '@/api/appApi'

import logoEmblem from '@/asset/logo_emblem.webp'

const { isLoggedIn, isGuest, isAdmin, user, logoutUser } = useAuth()
const router = useRouter()
const search = ref('')

// Quitter le mode invité (le pseudo temporaire n'est pas un compte)
async function leaveGuest() {
  try { await apiMethods.logout() } catch { /* ignore */ }
  logoutUser()
  router.push('/')
}

const closeMenu = () => {
  const elem = document.activeElement as HTMLElement
  if (elem) {
    elem.blur()
  }
}

const isScrolled = ref(false)

const handleScroll = () => {
  isScrolled.value = window.scrollY > 20
}

onMounted(() => {
  window.addEventListener('scroll', handleScroll)
})

onUnmounted(() => {
  window.removeEventListener('scroll', handleScroll)
})

</script>

<template>
  <!--
    <header
      class="fixed top-0 z-50 w-full transition-all duration-300"
      :class="[
        isScrolled
          ? 'display:none;'
          : 'bg-transparent py-4'
      ]"
    >-->


        <header
          class="fixed top-0 z-50 w-full transition-all duration-300"
          :class="[
          isScrolled
            ? 'bg-black/60 backdrop-blur-md'
            : 'bg-transparent py-4'
        ]"
        >

    <div class="navbar px-4 lg:px-8 min-h-0">

      <div class="navbar-start">
        <div class="dropdown lg:hidden">
          <label tabindex="0" class="btn btn-ghost text-white relative z-40">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h8m-8 6h16" />
            </svg>
          </label>

          <ul
            tabindex="0"
            class="dropdown-content menu menu-sm fixed top-0 left-0 m-0 w-screen h-screen z-[100] px-6 pt-24 shadow-2xl mobile-menu"
          >
            <button
              @click="closeMenu"
              class="absolute top-4 left-4 btn btn-ghost text-white"
            >
              <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>

            <li class="sm:hidden mb-4">
              <VInput
                v-model="search"
                placeholder="Rechercher..."
                class="w-full input-transparent text-white border border-white/20"
              />
            </li>

            <li>
              <!-- <RouterLink to="/categories" class="text-white text-2xl py-4" @click="closeMenu">
                Catégories
              </RouterLink> -->
              <span class="text-white text-2xl py-4" aria-disabled="true">
                Catégories
              </span>
            </li>
            <li>
              <!-- <RouterLink to="/about" class="text-white text-2xl py-4" @click="closeMenu">
                À propos
              </RouterLink> -->
              <span class="text-white text-2xl py-4" aria-disabled="true">
                À propos
              </span>
            </li>
          </ul>
        </div>

        <RouterLink to="/" class="btn btn-ghost gap-2 px-2 text-white normal-case" aria-label="Cartes sur Table — accueil">
          <img :src="logoEmblem" alt="" class="h-9 w-9 rounded-full" />
          <span class="hidden whitespace-nowrap text-lg font-bold tracking-wide sm:inline">Cartes sur Table</span>
        </RouterLink>

      </div>

      <div class="navbar-center hidden lg:flex">
        <ul class="menu menu-horizontal px-1 text-white">
          <!-- <li><RouterLink to="/categories">Catégories</RouterLink></li>
          <li><RouterLink to="/about">À propos</RouterLink></li> -->
          <li><span aria-disabled="true">Catégories</span></li>
          <li><span aria-disabled="true">À propos</span></li>
        </ul>
      </div>

      <div class="navbar-end flex gap-2">
        <VInput
          v-model="search"
          placeholder="Rechercher..."
          type="text"
          class="hidden sm:flex max-w-xs input-transparent text-white border border-white/20"
          style="max-width: 12em;"
        />

        <VButton v-if="!isLoggedIn"
          ariaLabel="Se connecter"
          class="text-white bg-transparent hover:bg-white/10"
          @click="router.push('/auth')"
        >
          <template #icon>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.9">
              <circle cx="12" cy="7.25" r="5.73" />
              <path d="M1.5,23.48l.37-2.05A10.3,10.3,0,0,1,12,13h0a10.3,10.3,0,0,1,10.13,8.45l.37,2.05" />
            </svg>
          </template>
          Se connecter
        </VButton>

        <!-- Invité : pseudo temporaire, ce n'est PAS un compte -->
        <div v-else-if="isGuest" class="dropdown dropdown-end">
          <VButton
            tabindex="0"
            ariaLabel="Invité"
            class="text-white bg-transparent hover:bg-white/10"
          >
            <template #icon>
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.9">
                <circle cx="12" cy="7.25" r="5.73" />
                <path d="M1.5,23.48l.37-2.05A10.3,10.3,0,0,1,12,13h0a10.3,10.3,0,0,1,10.13,8.45l.37,2.05" />
              </svg>
            </template>
            {{ user?.firstname }}
            <span class="ml-1 rounded bg-white/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide">Invité</span>
          </VButton>
          <ul tabindex="0" class="cst-panel dropdown-content menu z-[60] mt-2 w-60 p-2">
            <li><a @click="router.push('/auth'); closeMenu()">Créer un compte / Se connecter</a></li>
            <li><a class="!text-rose-300" @click="leaveGuest(); closeMenu()">Quitter le mode invité</a></li>
          </ul>
        </div>

        <!-- Administration : visible des admins seulement -->
        <VButton v-if="isAdmin"
          ariaLabel="Administration"
          class="text-white bg-transparent hover:bg-white/10"
          @click="router.push('/admin')"
        >
          <template #icon>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z" />
              <path d="m9 12 2 2 4-4" />
            </svg>
          </template>
          <span class="hidden sm:inline">Admin</span>
        </VButton>

        <!-- Vrai compte authentifié -->
        <!-- (v-if indépendant : le bouton Admin ci-dessus ne doit pas le masquer) -->
        <VButton v-if="isLoggedIn && !isGuest"
          ariaLabel="Mon Compte"
          class="text-white bg-transparent hover:bg-white/10"
          @click="router.push('/account')"
        >
          <template #icon>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.9">
              <circle cx="12" cy="7.25" r="5.73" />
              <path d="M1.5,23.48l.37-2.05A10.3,10.3,0,0,1,12,13h0a10.3,10.3,0,0,1,10.13,8.45l.37,2.05" />
            </svg>
          </template>
          Mon Compte
        </VButton>
      </div>

    </div>
  </header>
</template>

<style scoped>
/* Plein écran : ni marge ni coins arrondis (le menu invité, lui, garde son panneau arrondi) */
.dropdown .dropdown-content.mobile-menu {
  margin: 0 !important;
  border-radius: 0 !important;
}

.dropdown-content li a {
  color: #f6ead6 !important;
}
.dropdown-content li a:hover {
  background: rgba(227, 178, 94, 0.1);
}

/* Menu mobile plein écran : fond brun sombre aux couleurs de l'app, titres dorés */
.mobile-menu {
  background: linear-gradient(180deg, rgba(38, 14, 8, 0.96), rgba(18, 4, 2, 0.98));
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
  border-bottom: 1.5px solid rgba(227, 178, 94, 0.5);
}
.mobile-menu span[aria-disabled] {
  color: #e8b863 !important;
}
</style>
