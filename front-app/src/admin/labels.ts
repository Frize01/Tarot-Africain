import type { AchievementRef } from './types'

/** Catégories de cosmétiques (ordre du miroir) */
export const COSMETIC_CATEGORIES: Record<string, string> = {
  skin: 'Teints', mood: 'Humeurs', hair: 'Coiffures', hat: 'Chapeaux', beard: 'Barbes', mustache: 'Moustache',
  glasses: 'Lunettes', neck: 'Au cou', build: 'Carrures', color: 'Couleurs',
}

/** Succès qui donnent un titre ou un cosmétique, en une ligne. */
export function giversText(list: AchievementRef[], none: string): string {
  return list.length ? `Donné par ${list.map((a) => `« ${a.label} »`).join(', ')}` : none
}
