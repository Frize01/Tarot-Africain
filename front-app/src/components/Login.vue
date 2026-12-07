<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import apiMethods from '@/api/appApi'
import { markSessionFresh } from '@/api/session'
import VIcon from '@/components/VIcon.vue'

/* Styles (panneaux dorés, cf. .cst-panel et Mon compte) */
const inkLabel = 'mb-1.5 block text-[10px] font-bold uppercase tracking-[0.2em] text-gold-300/70'
const inkInput = 'h-11 w-full rounded-md border border-gold-300/30 bg-ink-975/50 px-3 text-base text-parchment-50 placeholder-parchment-50/30 outline-none transition-colors focus:border-gold-300'
const btnGold = 'h-11 rounded-md border border-gold-300 bg-gold-300 px-6 text-sm font-bold uppercase tracking-wider text-ink-900 transition hover:bg-gold-200 disabled:pointer-events-none disabled:opacity-40'
const inkError = 'flex items-center gap-2.5 rounded-md border border-ruby-500/40 bg-ruby-900/30 px-3 py-2 text-sm font-semibold text-ruby-300'

const { loginUser } = useAuth()

const router = useRouter()
const email = ref('')
const password = ref('')
const rememberMe = ref(false)
const errorMessage = ref('')

const submitting = ref(false)

async function handleLogin() {
  if (submitting.value) return
  submitting.value = true
  errorMessage.value = ''

  try {
    await apiMethods.getCsrfCookie()

    const result = await apiMethods.login(email.value, password.value, rememberMe.value)

    if (result.success) {
      loginUser(result.data.user)
      markSessionFresh()
      router.push('/')
      return // spinner conservé jusqu'au changement de page
    }
    errorMessage.value = result.message
  } catch {
    errorMessage.value = 'Connexion impossible, réessaie.'
  }
  submitting.value = false
}
</script>

<template>
  <form class="grid gap-5" @submit.prevent="handleLogin">
    <!-- ── Login ── (commentaire DANS le form : un seul élément racine, sinon la <Transition> de AuthView
         ne sait pas l'animer en dev et le formulaire ne s'affiche jamais au changement d'onglet) -->
    <div>
      <label for="login-email" :class="inkLabel">Email</label>
      <input id="login-email" v-model="email" type="email" autocomplete="email" required :class="inkInput" />
    </div>

    <div>
      <label for="login-password" :class="inkLabel">Mot de passe</label>
      <input id="login-password" v-model="password" type="password" autocomplete="current-password" required :class="inkInput" />
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
      <label class="flex cursor-pointer items-center gap-2 font-semibold text-parchment-50/80">
        <input v-model="rememberMe" type="checkbox" class="ink-check" />
        Se souvenir de moi
      </label>
      <a class="cursor-pointer font-semibold text-gold-200 underline-offset-4 hover:text-gold-100 hover:underline">
        Mot de passe oublié ?
      </a>
    </div>

    <p v-if="errorMessage" :class="inkError" role="alert">
      <VIcon name="close" class="h-4 w-4 shrink-0" aria-hidden="true" />
      {{ errorMessage }}
    </p>

    <button type="submit" :class="btnGold" class="flex w-full items-center justify-center gap-2" :disabled="submitting">
      <span v-if="submitting" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
      {{ submitting ? 'Connexion…' : 'Se connecter' }}
    </button>

      <!-- Séparateur façon carte : ── ♦ ou … ♦ ── -->
      <div class="flex items-center gap-2 text-gold-300/20" aria-hidden="true">
        <span class="h-px flex-1 bg-current" />
        <span class="text-[10px] font-bold uppercase tracking-[0.2em] text-gold-300/70"><VIcon name="suit-diamond" /> ou se connecter avec <VIcon name="suit-diamond" /></span>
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


/* Case à cocher dorée */
.ink-check {
  appearance: none;
  width: 1.1rem;
  height: 1.1rem;
  flex-shrink: 0;
  border: 1.5px solid color-mix(in srgb, var(--color-gold-300) 60%, transparent);
  border-radius: 0.3rem;
  display: grid;
  place-items: center;
  cursor: pointer;
  transition: background-color 0.15s;
}
.ink-check:checked { background: var(--color-gold-300); border-color: var(--color-gold-300); }
.ink-check:checked::after {
  content: '';
  width: 0.35rem;
  height: 0.6rem;
  border: solid var(--color-ink-900);
  border-width: 0 2px 2px 0;
  transform: translateY(-1px) rotate(45deg);
}
.ink-check:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
</style>
