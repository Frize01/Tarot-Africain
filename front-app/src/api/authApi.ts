import axios, { type AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'
import router from '@/router';
import { clearUser, currentUser } from '@/composables/useAuth'
import { useToast } from 'vue-toastification'

const toast = useToast()

const authApi = axios.create({
  baseURL: import.meta.env.VITE_API_ROOT,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    'Accept': 'application/json',
  },
  withCredentials: true,

  // Front (localhost:9999) et API (localhost:8000) sont sur des origines différentes.
  // Depuis axios 1.x, le header X-XSRF-TOKEN n'est envoyé en cross-origin que si withXSRFToken est actif.
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
});

type RetryConfig = InternalAxiosRequestConfig & { _csrfRetried?: boolean; silentAuth?: boolean }

authApi.interceptors.response.use(
  (res: AxiosResponse) => res,
  async (error: AxiosError) => {
    const status = error.response?.status
    const config = error.config as RetryConfig | undefined

    // 419 = jeton CSRF expiré (session renouvelée, onglet resté ouvert longtemps…) :
    // on récupère un nouveau cookie XSRF et on rejoue la requête une seule fois.
    if (status === 419 && config && !config._csrfRetried) {
      config._csrfRetried = true
      try {
        await authApi.get('/sanctum/csrf-cookie')
        return authApi.request(config)
      } catch { /* on retombe sur l'erreur d'origine */ }
    }

    // 401 = session expirée : on oublie l'utilisateur (mémoire + localStorage), sinon l'interface
    // continue d'afficher « connecté » alors que chaque action échoue.
    // silentAuth : simple vérification (api/session.ts), pas de toast ni de redirection.
    if (status === 401 && !config?.silentAuth && currentUser()) {
      const wasGuest = !!currentUser()?.is_guest
      clearUser()
      if (wasGuest) {
        // Un invité n'a pas de compte : on le renvoie à l'accueil, son prénom lui sera redemandé
        toast.warning('Ta session a expiré. Relance une partie pour continuer.')
        router.push('/')
      } else {
        toast.warning('Ta session a expiré, reconnecte-toi pour continuer.')
        router.push('/auth')
      }
    }

    return Promise.reject(error)
  }
)

export default authApi;
