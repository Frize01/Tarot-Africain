/**
 * Apparence choisie par le joueur dans le miroir de la crypte.
 *
 * - Toujours gardée sur cet appareil (localStorage) : affichage immédiat, et seul stockage
 *   pour un visiteur qui n'a ni compte ni pseudo invité.
 * - Enregistrée sur le compte dès qu'il y a une session (compte ou invité) : PUT /api/me/look.
 *   Le look du compte fait foi (il suit le joueur d'un appareil à l'autre et les autres joueurs
 *   le voient en partie). Un compte qui n'a encore jamais enregistré de look reçoit celui de
 *   l'appareil, s'il a été personnalisé.
 * Validée à la lecture (sanitizeLook) : toujours affichable, même venue d'une ancienne version.
 */
import { ref, watch } from 'vue'
import { presetLook, sanitizeLook, type AvatarLook } from '@/core/three/characters'
import { currentUser, useAuth } from '@/composables/useAuth'

const KEY = 'avatarLook'

/** true si le joueur a déjà personnalisé son look sur cet appareil */
function hasLocal() {
  try { return localStorage.getItem(KEY) !== null } catch { return false }
}

function read(): AvatarLook {
  try {
    const raw = localStorage.getItem(KEY)
    return raw ? sanitizeLook(JSON.parse(raw)) : presetLook('baron')
  } catch {
    return presetLook('baron')
  }
}

function writeLocal(v: AvatarLook) {
  try { localStorage.setItem(KEY, JSON.stringify(v)) } catch { /* stockage plein ou interdit */ }
}

const look = ref<AvatarLook>(read())

/** Envoie le look au compte connecté ; met à jour la copie locale de l'utilisateur. */
async function pushToAccount(v: AvatarLook) {
  if (!currentUser()) return
  try {
    // import différé : authApi importe le routeur, qui importe les vues (dont le miroir)
    const { default: authApi } = await import('@/api/authApi')
    const { data } = await authApi.put<{ look: AvatarLook }>('/api/me/look', { look: v })
    const user = currentUser()
    if (user) useAuth().loginUser({ ...user, look: data.look })
  } catch {
    // hors ligne / session expirée : le look reste sur l'appareil, il repartira au prochain enregistrement
  }
}

/* Connexion / changement de compte / resynchronisation de la session :
 * le look du compte remplace celui de l'appareil ; un compte sans look reçoit celui de l'appareil. */
const { user } = useAuth()
watch(() => [user.value?.id, user.value?.look] as const, ([id, server]) => {
  if (id == null) return
  if (server) {
    const next = sanitizeLook(server)
    if (JSON.stringify(next) !== JSON.stringify(look.value)) {
      look.value = next
      writeLocal(next)
    }
  } else if (hasLocal()) {
    // différé : à l'import de ce module, le client HTTP n'est pas forcément encore prêt
    setTimeout(() => pushToAccount(look.value))
  }
}, { immediate: true })

export function useAvatarLook() {
  return {
    look,
    /** remplace tout le look et l'enregistre (appareil + compte s'il y a une session) */
    setLook(next: AvatarLook) {
      look.value = { ...next }
      writeLocal(look.value)
      return pushToAccount(look.value)
    },
  }
}
