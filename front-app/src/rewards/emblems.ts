/**
 * Blasons dessinés : emblèmes au trait (src/assets/icons/emblem-<clé>.svg) et rangs (liseré du blason).
 * L'API renvoie la clé de l'emblème dans `icon` (un emoji reste possible pour les anciens succès spéciaux)
 * et le rang dans `tier`. Couleurs des rangs : tiers.css.
 */
import { iconNames } from '@/components/VIcon.vue'
import './tiers.css'

/** Emblèmes proposés dans l'administration (« secret » est réservé aux succès secrets non obtenus). */
export const EMBLEMS = [
  { key: 'flame', label: 'Flamme' },
  { key: 'tankard', label: 'Chope' },
  { key: 'laurel', label: 'Laurier' },
  { key: 'crown', label: 'Couronne' },
  { key: 'phoenix', label: 'Phénix' },
  { key: 'medal', label: 'Médaille' },
] as const

export const TIERS = [
  { key: 'bronze', label: 'Bronze' },
  { key: 'silver', label: 'Argent' },
  { key: 'gold', label: 'Or' },
  { key: 'mythic', label: 'Diamant' },
] as const

export type Tier = (typeof TIERS)[number]['key']

/** L'icône est-elle un emblème dessiné (sinon : emoji affiché tel quel) ? */
export function isEmblem(icon: string | null | undefined): icon is string {
  return !!icon && iconNames.includes(`emblem-${icon}`)
}

/** Classe CSS du rang (tiers.css) ; sans rang : or, l'aspect historique des blasons. */
export function tierClass(tier: string | null | undefined): string {
  return `tier-${TIERS.some((t) => t.key === tier) ? tier : 'gold'}`
}
