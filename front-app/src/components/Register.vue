<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import apiMethods from '@/api/appApi'
import { useAuth } from '@/composables/useAuth'
import { markSessionFresh } from '@/api/session'
import VIcon from '@/components/VIcon.vue'

/* Styles (univers « Cartes sur Table ») */
const inkLabel = 'mb-1 block text-[11px] font-bold uppercase tracking-[0.18em] text-ink-500'
const inkInput = 'w-full border-0 border-b-2 border-dashed border-gold-700 bg-transparent px-1 py-2 text-base font-semibold text-ink-900 placeholder-gold-700 outline-none transition focus:border-solid focus:border-ink-600'
const btnGold = 'rounded-xl border-b-4 border-ink-500 bg-ember-300 px-6 py-3 text-sm font-black uppercase tracking-wider text-ink-900 shadow-[0_6px_14px_-4px_color-mix(in_srgb,_var(--color-black)_60%,_transparent)] transition hover:brightness-110 active:translate-y-[3px] active:border-b disabled:pointer-events-none disabled:opacity-40'
const inkError = 'flex items-center gap-2.5 rounded-md border border-ruby-800/25 bg-ruby-800/10 px-3 py-2 text-sm font-semibold text-ruby-800'

const { loginUser } = useAuth()

const firstName = ref('')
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
      <span class="seal seal-red h-4 w-4 shrink-0" aria-hidden="true" />
      {{ errorMessage }}
    </p>

    <button type="submit" :class="btnGold" class="flex w-full items-center justify-center gap-2" :disabled="submitting">
      <span v-if="submitting" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
      {{ submitting ? 'Création…' : 'Créer mon compte' }}
    </button>

      <!-- Séparateur façon carte : ── ♦ ou … ♦ ── -->
      <div class="flex items-center gap-2 text-gold-700" aria-hidden="true">
        <span class="h-px flex-1 bg-current" />
        <span class="text-[11px] font-bold uppercase tracking-[0.18em] text-ink-500"><VIcon name="suit-diamond" /> ou s'inscrire avec <VIcon name="suit-diamond" /></span>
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

    <p class="text-center text-xs leading-relaxed text-ink-500">
      En créant un compte, tu acceptes nos
      <a class="cursor-pointer font-semibold text-ink-500 underline underline-offset-2 hover:text-ruby-800">Conditions</a>
      et notre
      <a class="cursor-pointer font-semibold text-ink-500 underline underline-offset-2 hover:text-ruby-800">Politique de confidentialité</a>.
    </p>
  </form>
</template>

<style scoped>
/* Boutons réseaux sociaux : bleu nuit, épais, s'enfoncent au clic */
.btn-social {
  display: grid;
  place-items: center;
  height: 2.75rem;
  border-radius: 0.75rem;
  border-bottom: 4px solid color-mix(in srgb, var(--color-black) 70%, transparent);
  background: var(--color-night-700);
  color: var(--color-white);
  box-shadow: 0 6px 14px -4px color-mix(in srgb, var(--color-black) 50%, transparent);
  transition: background-color 0.15s, transform 0.1s;
}
.btn-social:hover { background: var(--color-night-500); }
.btn-social:active { transform: translateY(3px); border-bottom-width: 1px; }

/* Petit sceau de cire rouge devant les erreurs */
.seal-red {
  border-radius: 46% 54% 50% 50% / 52% 48% 52% 48%;
  background: radial-gradient(circle at 35% 30%, var(--color-ruby-600), var(--color-ruby-800) 70%);
  box-shadow: inset 0 -2px 0 color-mix(in srgb, var(--color-black) 25%, transparent), inset 0 1px 0 color-mix(in srgb, var(--color-white) 25%, transparent);
}
</style>
