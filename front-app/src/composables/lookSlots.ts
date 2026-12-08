/**
 * Éléments réglables de l'apparence, dans l'ordre de l'éditeur mobile (un élément à la fois,
 * flèches gauche / droite pour passer d'une variante à l'autre). `focus` indique où la caméra
 * du miroir doit cadrer : la tête ou le buste.
 */
import {
  ACCENT_COLORS, BEARD_OPTIONS, BUILD_OPTIONS, GLASSES_OPTIONS, HAIR_COLORS, HAIR_OPTIONS, HAT_COLORS, HAT_OPTIONS,
  MOOD_OPTIONS, NECK_OPTIONS, OUTFIT_COLORS, PRESETS, SHIRT_COLORS, SKINS, SKIN_IDS, presetLook, type AvatarLook,
} from '@/core/three/characters'

export type MirrorFocus = 'head' | 'bust' | 'torso'
export type SlotOption = { value: unknown; label: string; color?: string }
export type LookSlot = {
  id: string
  label: string
  focus: MirrorFocus
  options: SlotOption[]
  get: (l: AvatarLook) => unknown
  apply: (l: AvatarLook, v: unknown) => AvatarLook
  /** l'élément n'a de sens que dans certains cas (couleur du chapeau s'il y a un chapeau…) */
  when?: (l: AvatarLook) => boolean
}

const colors = (list: string[], name: string): SlotOption[] => list.map((c, i) => ({ value: c, label: `${name} ${i + 1}`, color: c }))
const field = <K extends keyof AvatarLook>(key: K) => ({
  get: (l: AvatarLook) => l[key],
  apply: (l: AvatarLook, v: unknown) => ({ ...l, [key]: v as AvatarLook[K] }),
})

/** modèle dont le look est une copie exacte (au teint près), sinon undefined */
export function matchingPreset(l: AvatarLook) {
  return PRESETS.find((p) => JSON.stringify({ ...p.look, skin: l.skin }) === JSON.stringify(l))?.id
}

export const LOOK_SLOTS: LookSlot[] = [
  {
    id: 'modele', label: 'Modèle', focus: 'bust',
    options: PRESETS.map((p) => ({ value: p.id, label: p.name })),
    get: (l) => matchingPreset(l), apply: (l, v) => presetLook(v as string, l.skin),
  },
  { id: 'skin', label: 'Teint', focus: 'head', options: SKIN_IDS.map((id) => ({ value: id, label: SKINS[id].label, color: SKINS[id].base })), ...field('skin') },
  { id: 'mood', label: 'Humeur', focus: 'head', options: MOOD_OPTIONS, ...field('mood') },
  { id: 'hair', label: 'Coiffure', focus: 'head', options: HAIR_OPTIONS, ...field('hair') },
  { id: 'hairColor', label: 'Couleur des cheveux', focus: 'head', options: colors(HAIR_COLORS, 'Teinte'), ...field('hairColor') },
  { id: 'hat', label: 'Chapeau', focus: 'head', options: HAT_OPTIONS, ...field('hat') },
  { id: 'hatColor', label: 'Couleur du chapeau', focus: 'head', options: colors(HAT_COLORS, 'Teinte'), ...field('hatColor'), when: (l) => l.hat !== 'aucun' },
  { id: 'hatBand', label: 'Ruban du chapeau', focus: 'head', options: colors(ACCENT_COLORS, 'Teinte'), ...field('hatBand'), when: (l) => l.hat !== 'aucun' && l.hat !== 'beret' },
  { id: 'beard', label: 'Barbe', focus: 'head', options: BEARD_OPTIONS, ...field('beard') },
  { id: 'mustache', label: 'Moustache', focus: 'head', options: [{ value: false, label: 'Sans' }, { value: true, label: 'Avec' }], ...field('mustache') },
  { id: 'glasses', label: 'Lunettes', focus: 'head', options: GLASSES_OPTIONS, ...field('glasses') },
  { id: 'coat', label: 'Veste', focus: 'bust', options: colors(OUTFIT_COLORS, 'Teinte'), ...field('coat') },
  { id: 'shirt', label: 'Chemise', focus: 'bust', options: colors(SHIRT_COLORS, 'Teinte'), ...field('shirt') },
  { id: 'buttons', label: 'Boutons', focus: 'bust', options: [{ value: null, label: 'Sans boutons' }, ...colors(ACCENT_COLORS, 'Teinte')], ...field('buttons') },
  { id: 'neck', label: 'Au cou', focus: 'bust', options: NECK_OPTIONS, ...field('neck') },
  { id: 'neckColor', label: 'Couleur au cou', focus: 'bust', options: colors(ACCENT_COLORS, 'Teinte'), ...field('neckColor'), when: (l) => l.neck !== 'rien' },
  { id: 'build', label: 'Carrure', focus: 'bust', options: BUILD_OPTIONS, ...field('build') },
]
