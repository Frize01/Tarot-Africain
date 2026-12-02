/**
 * Vérification de la session auprès du serveur.
 *
 * Le front garde l'utilisateur en localStorage, mais la session Laravel peut avoir expiré
 * (inactivité, cookies effacés, serveur redémarré…). Avant une action importante
 * (créer / rejoindre une room) et au démarrage de l'app, on demande au serveur qui on est.
 */
import type { AxiosRequestConfig } from 'axios'
import authApi from './authApi'
import { clearUser, currentUser, useAuth, type AuthUser } from '@/composables/useAuth'

/** Une vérification réussie reste valable un court moment (évite un aller-retour par clic). */
const FRESH_MS = 30_000
let verifiedAt = 0
let pending: Promise<boolean> | null = null

/** Note qu'une session vient d'être ouverte (login / inscription / invité). */
export function markSessionFresh() {
  verifiedAt = Date.now()
}

/**
 * true si la session serveur est valide (et met l'utilisateur local à jour),
 * false si elle a expiré (l'utilisateur local est alors oublié).
 * En cas d'erreur réseau, on ne déconnecte personne : on répond true et la requête suivante tranchera.
 */
export function verifySession(force = false): Promise<boolean> {
  if (!currentUser()) return Promise.resolve(false)
  if (!force && Date.now() - verifiedAt < FRESH_MS) return Promise.resolve(true)
  if (pending) return pending

  pending = authApi
    .get<{ user: AuthUser }>('/api/user', { silentAuth: true } as AxiosRequestConfig & { silentAuth: boolean })
    .then((res) => {
      useAuth().loginUser(res.data.user)
      verifiedAt = Date.now()
      return true
    })
    .catch((err) => {
      if (err?.response?.status === 401) {
        clearUser()
        verifiedAt = 0
        return false
      }
      return true
    })
    .finally(() => { pending = null })

  return pending
}
