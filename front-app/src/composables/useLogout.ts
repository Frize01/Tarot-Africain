import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import apiMethods from '@/api/appApi'
import { useAuth } from '@/composables/useAuth'
import { useMyRewards } from '@/rewards'

/**
 * Déconnexion (compte ou mode invité) : API, session locale, données du joueur, retour à l'accueil.
 * Partagée par la navbar et « Mon compte ».
 */
export function useLogout() {
  const { logoutUser } = useAuth()
  const router = useRouter()
  const toast = useToast()
  const loggingOut = ref(false)

  async function logout(message = 'À bientôt !') {
    if (loggingOut.value) return
    loggingOut.value = true
    try {
      try { await apiMethods.logout() } catch { /* session déjà expirée : on nettoie quand même */ }
      logoutUser()
      useMyRewards().$reset()
      if (message) toast.success(message)
      router.push('/')
    } finally {
      loggingOut.value = false
    }
  }

  return { logout, loggingOut }
}
