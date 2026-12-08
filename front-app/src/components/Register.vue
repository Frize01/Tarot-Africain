<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import apiMethods from '@/api/appApi'
import { useAuth } from '@/composables/useAuth'
import { markSessionFresh } from '@/api/session'
import VIcon from '@/components/VIcon.vue'

/* Styles (panneaux dorés, cf. .cst-panel et Mon compte) */
const inkLabel = 'mb-1.5 block text-[10px] font-bold uppercase tracking-[0.2em] text-gold-300/70'
const inkInput = 'h-11 w-full rounded-md border border-gold-300/30 bg-ink-975/50 px-3 text-base text-parchment-50 placeholder-parchment-50/30 outline-none transition-colors focus:border-gold-300'
const btnGold = 'h-11 rounded-md border border-gold-300 bg-gold-300 px-6 text-sm font-bold uppercase tracking-wider text-ink-900 transition hover:bg-gold-200 disabled:pointer-events-none disabled:opacity-40'
const inkError = 'flex items-center gap-2.5 rounded-md border border-ruby-500/40 bg-ruby-900/30 px-3 py-2 text-sm font-semibold text-ruby-300'

const inkNote = 'flex items-start gap-2.5 rounded-md border border-gold-300/30 bg-gold-300/10 px-3 py-2 text-sm text-parchment-50/85'

const { loginUser, isGuest, user } = useAuth()

// Invité : son compte invité devient ce compte (côté serveur) → pièces et parties conservées
const firstName = ref(isGuest.value ? (user.value?.firstname ?? '') : '')
const lastName = ref('')
const email = ref('')
const password = ref('')

const router = useRouter()
const errorMessage = ref('')

const submitting = ref(false)

async function handleRegister() {
  if (submitting.value) return
  submitting.value = true
  errorMessage.value = ''

  try {
    await apiMethods.getCsrfCookie()

    const result = await apiMethods.register(firstName.value, lastName.value, email.value, password.value)

    if (result.success) {
      // L'inscription ouvre déjà la session côté serveur : pas besoin d'un second login
      loginUser(result.data.user)
      markSessionFresh()
      router.push('/')
      return // spinner conservé jusqu'au changement de page
    }
    errorMessage.value = result.message
  } catch {
    errorMessage.value = 'Inscription impossible, réessaie.'
  }
  submitting.value = false
}
</script>

<template>
  <form class="grid gap-5" @submit.prevent="handleRegister">
    <!-- ── Register ── (commentaire DANS le form : un seul élément racine, sinon la <Transition> de AuthView
         ne sait pas l'animer en dev et le formulaire ne s'affiche jamais au changement d'onglet) -->
    <p v-if="isGuest" :class="inkNote">
      <VIcon name="user-plus" class="mt-0.5 h-4 w-4 shrink-0 text-gold-300" aria-hidden="true" />
      <span>Tu joues en invité : en créant ton compte, tu gardes ta progression.</span>
    </p>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
      <div>
        <label for="reg-firstname" :class="inkLabel">Prénom</label>
        <input id="reg-firstname" v-model="firstName" type="text" autocomplete="given-name" required :class="inkInput" />
      </div>
      <div>
        <label for="reg-lastname" :class="inkLabel">Nom</label>
        <input id="reg-lastname" v-model="lastName" type="text" autocomplete="family-name" required :class="inkInput" />
      </div>
    </div>

    <div>
      <label for="reg-email" :class="inkLabel">Email</label>
      <input id="reg-email" v-model="email" type="email" autocomplete="email" required :class="inkInput" />
    </div>

    <div>
      <label for="reg-password" :class="inkLabel">Mot de passe</label>
      <input id="reg-password" v-model="password" type="password" autocomplete="new-password" required :class="inkInput" />
    </div>

    <p v-if="errorMessage" :class="inkError" role="alert">
      <VIcon name="close" class="h-4 w-4 shrink-0" aria-hidden="true" />
      {{ errorMessage }}
    </p>

    <button type="submit" :class="btnGold" class="flex w-full items-center justify-center gap-2" :disabled="submitting">
      <span v-if="submitting" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
      {{ submitting ? 'Création…' : 'Créer mon compte' }}
    </button>

      <!-- Séparateur façon carte : ── ♦ ou … ♦ ── -->
      <div class="flex items-center gap-2 text-gold-300/20" aria-hidden="true">
        <span class="h-px flex-1 bg-current" />
        <span class="text-[10px] font-bold uppercase tracking-[0.2em] text-gold-300/70"><VIcon name="suit-diamond" /> ou s'inscrire avec <VIcon name="suit-diamond" /></span>
        <span class="h-px flex-1 bg-current" />
      </div>

      <div class="grid grid-cols-3 gap-2.5">
        <button type="button" class="btn-social" aria-label="Continuer avec Google">
          <VIcon name="google" class="h-[18px] w-[18px]" />
        </button>

        <button type="button" class="btn-social" aria-label="Continuer avec Apple">
          <VIcon name="apple" class="h-[18px] w-[18px]" />
        </button>

        <button type="button" class="btn-social" aria-label="Continuer avec GitHub">
          <VIcon name="github" class="h-[18px] w-[18px]" />
        </button>
      </div>

    <p class="text-center text-xs leading-relaxed text-parchment-50/50">
      En créant un compte, tu acceptes nos
      <a class="cursor-pointer font-semibold text-gold-200 underline underline-offset-2 hover:text-gold-100">Conditions</a>
      et notre
      <a class="cursor-pointer font-semibold text-gold-200 underline underline-offset-2 hover:text-gold-100">Politique de confidentialité</a>.
    </p>
  </form>
</template>

<style scoped>
/* Boutons réseaux sociaux : contour doré discret */
.btn-social {
  display: grid;
  place-items: center;
  height: 2.75rem;
  border-radius: 0.375rem;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 30%, transparent);
  background: color-mix(in srgb, var(--color-ink-975) 50%, transparent);
  color: var(--color-parchment-50);
  transition: background-color 0.15s, border-color 0.15s;
}
.btn-social:hover {
  background: color-mix(in srgb, var(--color-gold-300) 10%, transparent);
  border-color: color-mix(in srgb, var(--color-gold-300) 60%, transparent);
}

</style>
