/**
 * Réglages personnels du joueur, communs à tous les jeux (onglet « Préférences » du rouage en partie).
 * Stockés dans le navigateur, comme la préférence 2D / 3D (cf. useViewPreference).
 */
import { reactive, watch, watchEffect } from 'vue'

export type Quality3D = 'low' | 'medium' | 'high'

export interface PlayerSettings {
  /** volume des bruitages de partie, 0 à 100 (0 = muet ; cf. core/audio/sfx) */
  volume: number
  /** volume de l'ambiance de la pièce (vent, horloge…), 0 à 100, multiplié par `volume` (cf. core/audio/ambiance) */
  ambiance: number
  /** qualité de la scène 3D */
  quality: Quality3D
  /** vibration quand c'est à toi de jouer (appareils compatibles) */
  vibrations: boolean
  /** animations de l'interface (transitions de page, fondus, courbes…) ; off = tout s'affiche directement */
  animations: boolean
  /** maintenir Tab (ordinateur) affiche le tableau de la partie ; un appui bref reste la navigation clavier */
  tabBoard: boolean
}

const KEY = 'pref.player'
const DEFAULTS: PlayerSettings = { volume: 80, ambiance: 50, quality: 'medium', vibrations: true, animations: true, tabBoard: true }

function read(): PlayerSettings {
  try {
    const raw = JSON.parse(localStorage.getItem(KEY) ?? '{}')
    return {
      volume: Number.isFinite(raw.volume) ? Math.min(100, Math.max(0, raw.volume)) : DEFAULTS.volume,
      ambiance: Number.isFinite(raw.ambiance) ? Math.min(100, Math.max(0, raw.ambiance)) : DEFAULTS.ambiance,
      quality: ['low', 'medium', 'high'].includes(raw.quality) ? raw.quality : DEFAULTS.quality,
      vibrations: typeof raw.vibrations === 'boolean' ? raw.vibrations : DEFAULTS.vibrations,
      animations: typeof raw.animations === 'boolean' ? raw.animations : DEFAULTS.animations,
      tabBoard: typeof raw.tabBoard === 'boolean' ? raw.tabBoard : DEFAULTS.tabBoard,
    }
  } catch {
    return { ...DEFAULTS } // stockage indisponible (navigation privée stricte…)
  }
}

const settings = reactive<PlayerSettings>(read())

watch(settings, (v) => {
  try { localStorage.setItem(KEY, JSON.stringify(v)) } catch { /* ignore */ }
})

// animations coupées : <html data-reduced-motion>, qui neutralise transitions et animations CSS (main.css)
watchEffect(() => {
  if (typeof document !== 'undefined') document.documentElement.toggleAttribute('data-reduced-motion', !settings.animations)
})

/** Pas d'animation : coupées dans les préférences, ou mouvement réduit demandé par le système. */
export function reducedMotion(): boolean {
  return !settings.animations
    || (typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches)
}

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
