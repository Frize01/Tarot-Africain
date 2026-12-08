import type { AdminCosmetic, AdminTitle } from './types'

/** Catégories de cosmétiques (ordre du miroir) */
export const COSMETIC_CATEGORIES: Record<string, string> = {
  skin: 'Teints', mood: 'Humeurs', hair: 'Coiffures', hat: 'Chapeaux', beard: 'Barbes', mustache: 'Moustache',
  glasses: 'Lunettes', neck: 'Au cou', build: 'Carrures', color: 'Couleurs',
}

/** Comment s'obtient un cosmétique. */
export function cosmeticSource(c: AdminCosmetic): string {
  if (c.source === 'free') return 'Gratuit'
  if (c.source === 'manual') return 'Attribué à la main uniquement'
  return `Succès « ${c.achievement?.label} »`
}

/** D'où vient un titre (affiché sous son nom). */
export function sourceText(t: AdminTitle): string {
  if (t.source === 'achievement') return `Succès « ${t.achievement?.label} »`
  if (t.source === 'custom') return `Créé ici · attribué à la main${t.description ? ` · ${t.description}` : ''}`
  return `Défini dans le code${t.description ? ` · ${t.description}` : ''}`
}
