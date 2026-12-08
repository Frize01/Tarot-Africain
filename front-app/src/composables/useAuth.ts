import { ref, computed } from 'vue'

/** Utilisateur renvoyé par le back (modèle User, sans mot de passe ni remember_token). */
export type AuthUser = {
  id: number
  firstname: string
  lastname: string | null
  email: string | null
  is_guest: boolean
  /** accès à l'administration (/admin) */
  is_admin?: boolean
  /** apparence du personnage 3D (miroir de la crypte), null si jamais enregistrée ; cf. useAvatarLook */
  look?: unknown
  /** pièces d'or (solde ; le détail des mouvements est côté serveur, gold_transactions) */
  gold?: number
  created_at?: string
  updated_at?: string
}

/**
 * Utilisateur connecté (compte ou invité).
 * Copie locale (localStorage) pour l'affichage immédiat au chargement ; ce n'est qu'un cache :
 * c'est la session Laravel qui fait foi (cf. api/session.ts → verifySession).
 */
function readStored(): AuthUser | null {
  try {
    const raw = localStorage.getItem('user')
    return raw ? JSON.parse(raw) : null
  } catch {
    return null
  }
}

const userState = ref<AuthUser | null>(readStored())

function setUser(userData: AuthUser) {
  userState.value = userData
  try { localStorage.setItem('user', JSON.stringify(userData)) } catch { /* ignore */ }
}

/** Oublie l'utilisateur côté front (état en mémoire ET localStorage). */
export function clearUser() {
  userState.value = null
  try { localStorage.removeItem('user') } catch { /* ignore */ }
}

/** Nouveau solde de pièces d'or (fin de partie) : la navbar se met à jour sans attendre la session. */
export function setGold(balance: number) {
  if (!userState.value || userState.value.gold === balance) return
  setUser({ ...userState.value, gold: balance })
}

/** Lecture hors composant (intercepteur axios…). */
export function currentUser(): AuthUser | null {
  return userState.value
}

export function useAuth() {
  // isLoggedIn = a une session (invité OU vrai compte) → sert au flux de jeu
  const isLoggedIn = computed(() => !!userState.value)
  // invité = pseudo temporaire, PAS un compte
  const isGuest = computed(() => !!userState.value?.is_guest)
  // vrai compte authentifié (ni déconnecté, ni invité)
  const isAuthenticated = computed(() => !!userState.value && !userState.value.is_guest)

  const user = computed(() => userState.value)
  const isAdmin = computed(() => !!userState.value?.is_admin)

  return {
    user,
    isAdmin,
    isLoggedIn,
    isGuest,
    isAuthenticated,
    loginUser: setUser,
    logoutUser: clearUser,
  }
}
