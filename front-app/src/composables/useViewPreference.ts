/**
 * Préférence d'affichage des parties : table 2D ou scène 3D.
 * Stockée dans le navigateur (fonctionne aussi pour les invités, sans toucher au backend).
 * Réglée dans « Mon Compte » ; lue à l'entrée dans une partie (pas de bascule en cours de partie).
 */
import { ref, watch } from 'vue'

export type GameViewMode = '2d' | '3d'

const KEY = 'pref.gameView'

function read(): GameViewMode {
  try {
    const v = localStorage.getItem(KEY)
    if (v === '2d' || v === '3d') return v
  } catch { /* stockage indisponible (navigation privée stricte…) */ }
  return '3d'
}

const mode = ref<GameViewMode>(read())

watch(mode, (v) => {
  try { localStorage.setItem(KEY, v) } catch { /* ignore */ }
})

export function useViewPreference() {
  return {
    mode,
    setMode(v: GameViewMode) { mode.value = v },
  }
}
