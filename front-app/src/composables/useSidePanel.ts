import { ref } from 'vue'

/**
 * Zone latérale « Paramètres » (à droite sur ordinateur, par le bas sur mobile), ouverte depuis la
 * navbar. Deux onglets : Jeu (affichage, son…) et Compte (identité, mot de passe, déconnexion).
 * La tuile de la navbar s'allume tant qu'elle est ouverte.
 */
export type SidePanelKind = 'settings'
export type SettingsTab = 'game' | 'account'

const current = ref<SidePanelKind | null>(null)
const tab = ref<SettingsTab>('game')

export function useSidePanel() {
  return {
    current,
    tab,
    open: (kind: SidePanelKind, onTab?: SettingsTab) => { current.value = kind; if (onTab) tab.value = onTab },
    close: () => { current.value = null },
    toggle: (kind: SidePanelKind) => { current.value = current.value === kind ? null : kind },
  }
}
