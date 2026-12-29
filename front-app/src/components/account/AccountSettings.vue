<script setup lang="ts">
/**
 * Paramètres › Compte : identité (prénom, nom, email), mot de passe et déconnexion.
 * Réservé aux membres (les invités voient un lien pour créer un compte, cf. SidePanel).
 * Même présentation que les préférences de jeu (lignes .gs-row, cf. core/settings/settings.css).
 */
import { computed, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { useAuth } from '@/composables/useAuth'
import { useLogout } from '@/composables/useLogout'
import apiMethods from '@/api/appApi'
import VIcon from '@/components/VIcon.vue'
import '@/core/settings/settings.css'

const { user, loginUser } = useAuth()
const { logout, loggingOut } = useLogout()
const toast = useToast()

/* ───────── Identité ───────── */
const firstname = ref(user.value?.firstname ?? '')
const lastname = ref(user.value?.lastname ?? '')
const email = ref(user.value?.email ?? '')
watch(user, (u) => {
  firstname.value = u?.firstname ?? ''
  lastname.value = u?.lastname ?? ''
  email.value = u?.email ?? ''
})
const isProfileDirty = computed(() =>
  firstname.value !== (user.value?.firstname ?? '')
  || lastname.value !== (user.value?.lastname ?? '')
  || email.value !== (user.value?.email ?? ''))

const savingProfile = ref(false)
async function saveProfile() {
  if (!isProfileDirty.value || savingProfile.value) return
  savingProfile.value = true
  try {
    const res = await apiMethods.updateProfile({
      firstname: firstname.value.trim(),
      lastname: lastname.value.trim(),
      email: email.value.trim(),
    })
    if (res.success) {
      loginUser(res.data.user)
      toast.success('Profil mis à jour ✅')
    } else {
      toast.error(res.message || 'Impossible de mettre à jour le profil')
    }
  } finally {
    savingProfile.value = false
  }
}

/* ───────── Mot de passe ───────── */
const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const savingPassword = ref(false)
async function savePassword() {
  if (savingPassword.value) return
  if (newPassword.value.length < 8) {
    toast.error('Le nouveau mot de passe doit faire au moins 8 caractères.')
    return
  }
  if (newPassword.value !== confirmPassword.value) {
    toast.error('La confirmation ne correspond pas.')
    return
  }
  savingPassword.value = true
  try {
    const res = await apiMethods.updatePassword({
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: confirmPassword.value,
    })
    if (res.success) {
      currentPassword.value = newPassword.value = confirmPassword.value = ''
      toast.success('Mot de passe mis à jour ✅')
    } else {
      toast.error(res.message || 'Mot de passe actuel incorrect')
    }
  } finally {
    savingPassword.value = false
  }
}
</script>

<template>
  <div class="gs-list">
    <form class="gs-row gs-col" @submit.prevent="saveProfile">
      <div>
        <p class="gs-label">Identité</p>
        <p class="gs-hint">Ton prénom est visible des autres joueurs.</p>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <label class="acc-field">
          <span>Prénom</span>
          <input v-model="firstname" type="text" autocomplete="given-name" />
        </label>
        <label class="acc-field">
          <span>Nom</span>
          <input v-model="lastname" type="text" autocomplete="family-name" />
        </label>
      </div>
      <label class="acc-field">
        <span>Email</span>
        <input v-model="email" type="email" autocomplete="email" />
      </label>
      <button type="submit" class="acc-btn" :disabled="!isProfileDirty || savingProfile">
        <span v-if="savingProfile" class="acc-spin" aria-hidden="true" />
        {{ savingProfile ? 'Enregistrement…' : 'Enregistrer' }}
      </button>
    </form>

    <form class="gs-row gs-col" @submit.prevent="savePassword">
      <div>
        <p class="gs-label">Mot de passe</p>
        <p class="gs-hint">Au moins 8 caractères. Tu resteras connecté après le changement.</p>
      </div>
      <!-- pour les gestionnaires de mots de passe : l'identifiant du compte -->
      <input type="email" :value="email" autocomplete="username" class="sr-only" tabindex="-1" aria-hidden="true" readonly />
      <label class="acc-field">
        <span>Mot de passe actuel</span>
        <input v-model="currentPassword" type="password" autocomplete="current-password" />
      </label>
      <div class="grid grid-cols-2 gap-2">
        <label class="acc-field">
          <span>Nouveau</span>
          <input v-model="newPassword" type="password" autocomplete="new-password" />
        </label>
        <label class="acc-field">
          <span>Confirmation</span>
          <input v-model="confirmPassword" type="password" autocomplete="new-password" />
        </label>
      </div>
      <button type="submit" class="acc-btn" :disabled="savingPassword || !currentPassword || !newPassword">
        <span v-if="savingPassword" class="acc-spin" aria-hidden="true" />
        {{ savingPassword ? 'Mise à jour…' : 'Changer le mot de passe' }}
      </button>
    </form>

    <button type="button" class="acc-logout" :disabled="loggingOut" @click="logout()">
      <span v-if="loggingOut" class="acc-spin" aria-hidden="true" />
      <VIcon v-else name="logout" class="h-5 w-5" />
      {{ loggingOut ? 'Déconnexion…' : 'Se déconnecter' }}
    </button>
  </div>
</template>

<style scoped>
.acc-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.acc-field span { font-size: 10px; font-weight: 700; letter-spacing: .18em; text-transform: uppercase; color: color-mix(in srgb, var(--color-gold-300) 75%, transparent); }
.acc-field input {
  height: 40px; width: 100%; min-width: 0; padding: 0 10px; border-radius: 6px;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 30%, transparent);
  background: color-mix(in srgb, var(--color-ink-975) 50%, transparent);
  color: var(--color-parchment-50); font-size: 15px; outline: none; transition: border-color .15s;
}
.acc-field input:focus { border-color: var(--color-gold-300); }
.acc-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 40px; padding: 0 16px; margin-top: 2px;
  border-radius: 6px; border: 1px solid var(--color-gold-300); background: var(--color-gold-300);
  color: var(--color-ink-900); font-size: 13px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase;
  transition: background-color .15s, opacity .15s;
}
.acc-btn:hover { background: var(--color-gold-200); }
.acc-btn:disabled { opacity: .4; pointer-events: none; }
.acc-logout {
  display: flex; align-items: center; justify-content: center; gap: 10px; min-height: 46px; padding: 0 16px; margin-top: 4px;
  border-radius: 10px; border: 1px solid color-mix(in srgb, var(--color-ruby-500) 35%, transparent);
  background: color-mix(in srgb, var(--color-ruby-500) 6%, transparent);
  font-size: 14px; font-weight: 700; color: var(--color-ruby-300);
}
.acc-logout:disabled { opacity: .5; }
.acc-spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid currentColor; border-right-color: transparent; animation: acc-rot .7s linear infinite; }
@keyframes acc-rot { to { transform: rotate(360deg); } }
</style>
