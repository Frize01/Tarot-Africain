/**
 * Apparence choisie par le joueur dans le miroir de la crypte.
 * Gardée sur cet appareil (localStorage) ; validée à la lecture, donc toujours affichable.
 * (Étape suivante : l'enregistrer sur le profil des comptes et la montrer aux autres joueurs.)
 */
import { ref, watch } from 'vue'
import { presetLook, sanitizeLook, type AvatarLook } from '@/core/three/characters'

const KEY = 'avatarLook'

function read(): AvatarLook {
  try {
    const raw = localStorage.getItem(KEY)
    return raw ? sanitizeLook(JSON.parse(raw)) : presetLook('baron')
  } catch {
    return presetLook('baron')
  }
}

const look = ref<AvatarLook>(read())
watch(look, (v) => {
  try { localStorage.setItem(KEY, JSON.stringify(v)) } catch { /* stockage plein ou interdit */ }
}, { deep: true })

export function useAvatarLook() {
  return {
    look,
    /** remplace tout le look (modèle, tirage au hasard) */
    setLook(next: AvatarLook) { look.value = { ...next } },
    /** change un seul réglage */
    set<K extends keyof AvatarLook>(key: K, value: AvatarLook[K]) { look.value = { ...look.value, [key]: value } },
  }
}
