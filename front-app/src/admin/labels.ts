import type { AdminTitle } from './types'

/** D'où vient un titre (affiché sous son nom). */
export function sourceText(t: AdminTitle): string {
  if (t.source === 'achievement') return `Succès « ${t.achievement?.label} »`
  if (t.source === 'custom') return `Créé ici · attribué à la main${t.description ? ` · ${t.description}` : ''}`
  return `Défini dans le code${t.description ? ` · ${t.description}` : ''}`
}
