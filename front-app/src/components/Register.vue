<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import apiMethods from '@/api/appApi'
import { useAuth } from '@/composables/useAuth'
import { markSessionFresh } from '@/api/session'

/* Styles (univers « Cartes sur Table ») */
const inkLabel = 'mb-1 block text-[11px] font-bold uppercase tracking-[0.18em] text-[#8a5a2b]'
const inkInput = 'w-full border-0 border-b-2 border-dashed border-[#b8925f] bg-transparent px-1 py-2 text-base font-semibold text-[#2b1d0e] placeholder-[#a88a63] outline-none transition focus:border-solid focus:border-[#7a4a1f]'
const btnGold = 'rounded-xl border-b-4 border-[#9a5a1c] bg-[#f2a65a] px-6 py-3 text-sm font-black uppercase tracking-wider text-[#2a1606] shadow-[0_6px_14px_-4px_rgba(0,0,0,0.6)] transition hover:brightness-110 active:translate-y-[3px] active:border-b disabled:pointer-events-none disabled:opacity-40'
const inkError = 'flex items-center gap-2.5 rounded-md border border-[#8a2f22]/25 bg-[#8a2f22]/10 px-3 py-2 text-sm font-semibold text-[#8a2f22]'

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
      <div class="flex items-center gap-2 text-[#b5823f]" aria-hidden="true">
        <span class="h-px flex-1 bg-current" />
        <span class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#8a5a2b]">♦ ou s'inscrire avec ♦</span>
        <span class="h-px flex-1 bg-current" />
      </div>

      <div class="grid grid-cols-3 gap-2.5">
        <button type="button" class="btn-social" aria-label="Continuer avec Google">
          <svg width="18" height="18" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
            <path fill="#34a853" d="M153 292c30 82 118 95 171 60h62v48A192 192 0 0190 341"/>
            <path fill="#4285f4" d="m386 400a140 175 0 0053-179H260v74h102q-7 37-38 57"/>
            <path fill="#fbbc02" d="m90 341a208 200 0 010-171l63 49q-12 37 0 73"/>
            <path fill="#ea4335" d="m153 219c22-69 116-109 179-50l55-54c-78-75-230-72-297 55"/>
          </svg>
        </button>

        <button type="button" class="btn-social" aria-label="Continuer avec Apple">
          <svg width="18" height="18" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="currentColor">
            <path d="M18.71 19.5C17.88 20.74 17 21.95 15.66 21.97C14.32 22 13.89 21.18 12.37 21.18C10.84 21.18 10.37 21.95 9.09997 22C7.78997 22.05 6.79997 20.68 5.95997 19.47C4.24997 17 2.93997 12.45 4.69997 9.39C5.56997 7.87 7.12997 6.91 8.81997 6.88C10.1 6.86 11.32 7.75 12.11 7.75C12.89 7.75 14.37 6.68 15.92 6.84C16.57 6.87 18.39 7.1 19.56 8.82C19.47 8.88 17.39 10.1 17.41 12.63C17.44 15.65 20.06 16.66 20.09 16.67C20.06 16.74 19.67 18.11 18.71 19.5ZM13 3.5C13.73 2.67 14.94 2.04 15.94 2C16.07 3.17 15.6 4.35 14.9 5.19C14.21 6.04 13.07 6.7 11.95 6.61C11.8 5.46 12.36 4.26 13 3.5Z"/>
          </svg>
        </button>

        <button type="button" class="btn-social" aria-label="Continuer avec GitHub">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 640 640" fill="currentColor">
            <path d="M319.988 7.973C143.293 7.973 0 151.242 0 327.96c0 141.392 91.678 261.298 218.826 303.63 16.004 2.964 21.886-6.957 21.886-15.414 0-7.63-.319-32.835-.449-59.552-89.032 19.359-107.8-37.772-107.8-37.772-14.552-36.993-35.529-46.831-35.529-46.831-29.032-19.879 2.209-19.442 2.209-19.442 32.126 2.245 49.04 32.954 49.04 32.954 28.56 48.922 74.883 34.76 93.131 26.598 2.882-20.681 11.15-34.807 20.315-42.803-71.08-8.067-145.797-35.516-145.797-158.14 0-34.926 12.52-63.485 32.965-85.88-3.33-8.078-14.291-40.606 3.083-84.674 0 0 26.87-8.61 88.029 32.8 25.512-7.075 52.878-10.642 80.056-10.76 27.2.118 54.614 3.673 80.162 10.76 61.076-41.386 87.922-32.8 87.922-32.8 17.398 44.08 6.485 76.631 3.154 84.675 20.516 22.394 32.93 50.953 32.93 85.879 0 122.907-74.883 149.93-146.117 157.856 11.481 9.921 21.733 29.398 21.733 59.233 0 42.792-.366 77.28-.366 87.804 0 8.516 5.764 18.473 21.992 15.354 127.076-42.354 218.637-162.274 218.637-303.582 0-176.695-143.269-319.988-320-319.988l-.023.107z"/>
          </svg>
        </button>
      </div>

    <p class="text-center text-xs leading-relaxed text-[#7a5530]">
      En créant un compte, tu acceptes nos
      <a class="cursor-pointer font-semibold text-[#8a5a2b] underline underline-offset-2 hover:text-[#8a2f22]">Conditions</a>
      et notre
      <a class="cursor-pointer font-semibold text-[#8a5a2b] underline underline-offset-2 hover:text-[#8a2f22]">Politique de confidentialité</a>.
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
  border-bottom: 4px solid rgba(0, 0, 0, 0.7);
  background: #1f2a3a;
  color: #fff;
  box-shadow: 0 6px 14px -4px rgba(0, 0, 0, 0.5);
  transition: background-color 0.15s, transform 0.1s;
}
.btn-social:hover { background: #26344a; }
.btn-social:active { transform: translateY(3px); border-bottom-width: 1px; }

/* Petit sceau de cire rouge devant les erreurs */
.seal-red {
  border-radius: 46% 54% 50% 50% / 52% 48% 52% 48%;
  background: radial-gradient(circle at 35% 30%, #c4483c, #7d1f1a 70%);
  box-shadow: inset 0 -2px 0 rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.25);
}
</style>
