/**
 * Un élément du catalogue (CosmeticItem) porté par le personnage : pour l'essayer dans la Loge et la
 * boutique, et le ranger dans l'une des 4 familles (Visage, Cheveux, Tête, Tenue).
 */
import type { CosmeticItem } from '@/composables/useCosmetics'
import type { AvatarLook } from '@/core/three/characters'
import type { MirrorFocus } from '@/composables/lookSlots'

export type FamilyId = 'visage' | 'cheveux' | 'tete' | 'tenue'

export const FAMILIES: { id: FamilyId; label: string; icon: string }[] = [
  { id: 'visage', label: 'Visage', icon: 'cat-skin' },
  { id: 'cheveux', label: 'Cheveux', icon: 'cat-hair' },
  { id: 'tete', label: 'Tête', icon: 'cat-hat' },
  { id: 'tenue', label: 'Tenue', icon: 'cat-outfit' },
]

/** palette d'une couleur → champ du look où la montrer */
const PALETTE_FIELD: Record<string, keyof AvatarLook> = { hair: 'hairColor', hat: 'hatColor', outfit: 'coat', shirt: 'shirt', accent: 'neckColor' }
const CATEGORY_FAMILY: Record<string, FamilyId> = {
  skin: 'visage', mood: 'visage', glasses: 'visage',
  hair: 'cheveux', beard: 'cheveux', mustache: 'cheveux',
  hat: 'tete',
  build: 'tenue', neck: 'tenue',
}
const PALETTE_FAMILY: Record<string, FamilyId> = { hair: 'cheveux', hat: 'tete', outfit: 'tenue', shirt: 'tenue', accent: 'tenue' }
/** nom de l'élément affiché sous un article (« Chapeau », « Couleur · Tenue »…) */
const CATEGORY_NAME: Record<string, string> = {
  skin: 'Teint', mood: 'Humeur', glasses: 'Lunettes', hair: 'Coiffure', beard: 'Barbe', mustache: 'Moustache',
  hat: 'Chapeau', build: 'Carrure', neck: 'Au cou',
}
const PALETTE_NAME: Record<string, string> = { hair: 'des cheveux', hat: 'du chapeau', outfit: 'de la veste', shirt: 'de la chemise', accent: 'des détails' }

export function familyOf(item: CosmeticItem): FamilyId {
  if (item.category === 'color') return PALETTE_FAMILY[item.palettes?.[0] ?? ''] ?? 'tenue'
  return CATEGORY_FAMILY[item.category] ?? 'tenue'
}

export function kindOf(item: CosmeticItem): string {
  if (item.category === 'color') return `Couleur ${PALETTE_NAME[item.palettes?.[0] ?? ''] ?? ''}`.trim()
  return CATEGORY_NAME[item.category] ?? item.category
}

/** cadrage de la caméra pour le montrer */
export function focusOf(item: CosmeticItem): MirrorFocus {
  return familyOf(item) === 'tenue' ? 'bust' : 'head'
}

/** le look avec cet élément porté (une couleur : sur sa première palette, en ajoutant ce qui la porte) */
export function wearCosmetic(look: AvatarLook, item: CosmeticItem): AvatarLook {
  const v = item.value as never
  switch (item.category) {
    case 'mustache': return { ...look, mustache: item.value !== false }
    case 'build': return { ...look, build: Number(item.value) }
    case 'color': {
      const palette = item.palettes?.[0] ?? 'accent'
      const field = PALETTE_FIELD[palette] ?? 'neckColor'
      const next: AvatarLook = { ...look, [field]: v }
      if (palette === 'hat' && next.hat === 'aucun') next.hat = 'feutre'
      if (palette === 'hair' && next.hair === 'chauve') next.hair = 'court'
      if (palette === 'accent' && next.neck === 'rien') next.neck = 'noeud'
      return next
    }
    default: return item.category in look ? { ...look, [item.category]: v } : look
  }
}

/* ─── rareté : les rangs des blasons (couleurs : rewards/tiers.css) ─── */
const RARITY_LABEL: Record<string, string> = { bronze: 'Bronze', silver: 'Argent', gold: 'Or', mythic: 'Diamant' }
export const rarityOf = (item: CosmeticItem | null | undefined) => item?.rarity ?? 'bronze'
export const rarityLabel = (item: CosmeticItem | null | undefined) => RARITY_LABEL[rarityOf(item)] ?? 'Bronze'
