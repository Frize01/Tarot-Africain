import { ref } from 'vue'

/**
 * Zone latérale (à droite sur ordinateur, par le bas sur mobile) ouverte depuis la navbar :
 * Paramètres ou Inventaire. Une seule à la fois ; la tuile correspondante de la navbar s'allume.
 */
export type SidePanelKind = 'settings' | 'inventory'

const current = ref<SidePanelKind | null>(null)

export function useSidePanel() {
  return {
    current,
    open: (kind: SidePanelKind) => { current.value = kind },
    close: () => { current.value = null },
    toggle: (kind: SidePanelKind) => { current.value = current.value === kind ? null : kind },
  }
}
