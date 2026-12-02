/**
 * Réglages personnels du joueur, communs à tous les jeux (onglet « Préférences » du rouage en partie).
 * Stockés dans le navigateur, comme la préférence 2D / 3D (cf. useViewPreference).
 */
import { reactive, watch } from 'vue'

export type Quality3D = 'low' | 'medium' | 'high'

export interface PlayerSettings {
  /** volume des sons, 0 à 100 (les sons du jeu arrivent plus tard) */
  volume: number
  /** qualité de la scène 3D */
  quality: Quality3D
  /** vibration quand c'est à toi de jouer (appareils compatibles) */
  vibrations: boolean
}

const KEY = 'pref.player'
const DEFAULTS: PlayerSettings = { volume: 80, quality: 'medium', vibrations: true }

function read(): PlayerSettings {
  try {
    const raw = JSON.parse(localStorage.getItem(KEY) ?? '{}')
    return {
      volume: Number.isFinite(raw.volume) ? Math.min(100, Math.max(0, raw.volume)) : DEFAULTS.volume,
      quality: ['low', 'medium', 'high'].includes(raw.quality) ? raw.quality : DEFAULTS.quality,
      vibrations: typeof raw.vibrations === 'boolean' ? raw.vibrations : DEFAULTS.vibrations,
    }
  } catch {
    return { ...DEFAULTS } // stockage indisponible (navigation privée stricte…)
  }
}

const settings = reactive<PlayerSettings>(read())

watch(settings, (v) => {
  try { localStorage.setItem(KEY, JSON.stringify(v)) } catch { /* ignore */ }
})

/** L'appareil sait vibrer ? (Android oui, PWA comprise ; iPhone non, même en PWA) */
export const canVibrate = typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function'

/** Vibre si le joueur l'a activé et que l'appareil le permet. */
export function vibrate(pattern: number | number[] = 150) {
  if (canVibrate && settings.vibrations) {
    try { navigator.vibrate(pattern) } catch { /* ignore */ }
  }
}

export function usePlayerSettings() {
  return settings
}
