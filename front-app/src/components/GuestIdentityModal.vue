<script setup lang="ts">
import { useGuestIdentity } from '@/composables/useGuestIdentity'

const { showModal, firstname, submitting, submit, cancel } = useGuestIdentity()
</script>

<template>
  <Teleport to="body">
    <Transition name="guest-fade">
      <div
        v-if="showModal"
        class="cst-backdrop fixed inset-0 z-[100] flex items-center justify-center p-4"
        @click.self="cancel"
      >
        <div class="cst-panel w-full max-w-sm p-6" role="dialog" aria-modal="true" aria-labelledby="guest-title">
          <h2 id="guest-title" class="cst-title text-xl">Entre ton prénom</h2>
          <p class="cst-muted mt-1 text-sm">Pour jouer tout de suite, sans créer de compte.</p>

          <form class="mt-5" @submit.prevent="submit">
            <input
              v-model="firstname"
              type="text"
              placeholder="Ton prénom"
              maxlength="255"
              autofocus
              class="cst-input"
            />
            <div class="mt-5 flex gap-2">
              <button
                type="button"
                class="cst-btn-ghost flex-1"
                @click="cancel"
              >
                Annuler
              </button>
              <button
                type="submit"
                :disabled="submitting"
                :aria-busy="submitting || undefined"
                class="cst-btn flex-1"
              >
                <span v-if="submitting" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
                Jouer
              </button>
            </div>
          </form>

          <p class="cst-muted mt-4 text-center text-xs">
            Tu as déjà un compte ?
            <RouterLink to="/auth" class="cst-link" @click="cancel">Se connecter</RouterLink>
          </p>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.guest-fade-enter-active, .guest-fade-leave-active { transition: opacity 0.2s ease; }
.guest-fade-enter-active .cst-panel, .guest-fade-leave-active .cst-panel { transition: transform 0.2s ease; }
.guest-fade-enter-from, .guest-fade-leave-to { opacity: 0; }
.guest-fade-enter-from .cst-panel, .guest-fade-leave-to .cst-panel { transform: scale(0.96); }
</style>
