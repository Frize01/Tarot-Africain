/**
 * Apparence des personnages : un « look » décrit tout ce que le joueur peut personnaliser
 * (teint, coiffure, couvre-chef, pilosité, lunettes, tenue, carrure, humeur). Les 8 modèles
 * sont des looks prêts à l'emploi, points de départ de la personnalisation.
 * Aucune dépendance à three.js : utilisable par l'interface (miroir de la crypte).
 */

export type SkinId = 'clair' | 'mat' | 'fonce'
export const SKINS: Record<SkinId, { label: string; base: string; lip: string }> = {
  clair: { label: 'Clair', base: '#f0c6a4', lip: '#b96b5c' },
  mat: { label: 'Mat', base: '#c98d5f', lip: '#8e4c3a' },
  fonce: { label: 'Foncé', base: '#7d4f33', lip: '#4e2a1c' },
}
export const SKIN_IDS = Object.keys(SKINS) as SkinId[]

export type Hair = 'court' | 'plaque' | 'chignon' | 'macarons' | 'afro' | 'long' | 'chauve' | 'tresses'
export type Hat = 'aucun' | 'feutre' | 'casquette' | 'beret' | 'kufi' | 'toque' | 'hautdeforme' | 'melon' | 'tricorne' | 'couronne'
export type Beard = 'aucune' | 'courte' | 'pleine' | 'bouc' | 'favoris'
export type Glasses = 'aucunes' | 'rondes' | 'monocle' | 'soleil'
export type Neck = 'rien' | 'cravate' | 'noeud' | 'foulard' | 'collier' | 'jabot' | 'medaille'
export type Mood = 'neutral' | 'smile' | 'grumpy' | 'wink'
export type Expression = Mood | 'surprised' | 'ko'

export type AvatarLook = {
  skin: SkinId
  hair: Hair
  hairColor: string
  hat: Hat
  hatColor: string
  hatBand: string
  beard: Beard
  mustache: boolean
  glasses: Glasses
  /** veste (et manches), chemise, boutons (null = sans boutons) */
  coat: string
  shirt: string
  buttons: string | null
  neck: Neck
  neckColor: string
  /** carrure : 0,92 fine, 1 normale, 1,12 large */
  build: number
  mood: Mood
}

/* ------------------------------------------------------------------ */
/*  Choix proposés (libellés affichés dans le miroir)                  */
/* ------------------------------------------------------------------ */
type Option<T> = { value: T; label: string }
export const HAIR_OPTIONS: Option<Hair>[] = [
  { value: 'court', label: 'Courts' }, { value: 'plaque', label: 'Plaqués' }, { value: 'chignon', label: 'Chignon' },
  { value: 'macarons', label: 'Macarons' }, { value: 'afro', label: 'Afro' }, { value: 'long', label: 'Longs' }, { value: 'chauve', label: 'Dégarni' }, { value: 'tresses', label: 'Tresses' },
]
export const HAT_OPTIONS: Option<Hat>[] = [
  { value: 'aucun', label: 'Aucun' }, { value: 'feutre', label: 'Feutre' }, { value: 'casquette', label: 'Casquette' },
  { value: 'beret', label: 'Béret' }, { value: 'kufi', label: 'Kufi' }, { value: 'toque', label: 'Toque' },
  { value: 'hautdeforme', label: 'Haut-de-forme' }, { value: 'melon', label: 'Melon' }, { value: 'tricorne', label: 'Tricorne' },
  { value: 'couronne', label: 'Couronne' },
]
export const BEARD_OPTIONS: Option<Beard>[] = [
  { value: 'aucune', label: 'Aucune' }, { value: 'courte', label: 'Courte' }, { value: 'pleine', label: 'Pleine' }, { value: 'bouc', label: 'Bouc' }, { value: 'favoris', label: 'Favoris' },
]
export const GLASSES_OPTIONS: Option<Glasses>[] = [
  { value: 'aucunes', label: 'Aucunes' }, { value: 'rondes', label: 'Rondes' }, { value: 'monocle', label: 'Monocle' },
  { value: 'soleil', label: 'Lunettes de soleil' },
]
export const NECK_OPTIONS: Option<Neck>[] = [
  { value: 'rien', label: 'Rien' }, { value: 'cravate', label: 'Cravate' }, { value: 'noeud', label: 'Nœud pap' },
  { value: 'foulard', label: 'Foulard' }, { value: 'collier', label: 'Collier' }, { value: 'jabot', label: 'Jabot' },
  { value: 'medaille', label: 'Médaille d’or' },
]
export const MOOD_OPTIONS: Option<Mood>[] = [
  { value: 'neutral', label: 'Calme' }, { value: 'smile', label: 'Souriant' }, { value: 'grumpy', label: 'Grognon' },
  { value: 'wink', label: 'Clin d’œil' },
]
export const BUILD_OPTIONS: Option<number>[] = [
  { value: .92, label: 'Fine' }, { value: 1, label: 'Normale' }, { value: 1.12, label: 'Large' },
]

/**
 * Palettes de couleurs (teintes de la scène 3D, pas de l'interface). Noms, et couleurs à débloquer
 * (or, pourpre, argent, émeraude) : catalogue du serveur, back-app/app/Cosmetics/Catalog/Colors.php (cf. useCosmetics).
 */
export const HAIR_COLORS = ['#17110d', '#2a1c14', '#3b2418', '#7a4a24', '#b5782f', '#d9b56a', '#8c2f1c', '#cfcac4', '#e6e2dc']
export const HAT_COLORS = ['#24211f', '#1c2436', '#a3262a', '#e9d6a6', '#fbfaf6', '#1f5a46', '#5a1d24', '#6b4a2a', '#d4a72c', '#5b2a6e', '#b9bec6', '#2f8a5f']
export const OUTFIT_COLORS = ['#5a1d24', '#1f2c45', '#1f5a46', '#1d1d22', '#8b78a8', '#d07a2a', '#e3b23c', '#f2eee6', '#6b4a2a', '#3a6f8f', '#7d8a3c', '#a3262a', '#d4a72c', '#5b2a6e', '#b9bec6', '#2f8a5f']
export const SHIRT_COLORS = ['#efe6d6', '#f2eee6', '#f3ece0', '#e8e2d4', '#1d1d22', '#1f6f6a', '#c9d8e6', '#e8c8c8', '#f4efe4']
export const ACCENT_COLORS = ['#c9a24a', '#d8b24c', '#8c1d1d', '#a3262a', '#b3282d', '#1f6f6a', '#efe6d6', '#2a2a2a', '#3a6f8f', '#f4efe6', '#d4a72c', '#b9bec6']

/* ------------------------------------------------------------------ */
/*  Modèles                                                            */
/* ------------------------------------------------------------------ */
const base: Omit<AvatarLook, 'skin'> = {
  hair: 'court', hairColor: '#2a1c14', hat: 'aucun', hatColor: '#24211f', hatBand: '#8c1d1d',
  beard: 'aucune', mustache: false, glasses: 'aucunes', coat: '#1f2c45', shirt: '#efe6d6', buttons: '#c9a24a',
  neck: 'rien', neckColor: '#8c1d1d', build: 1, mood: 'neutral',
}
export type Preset = { id: string; name: string; skin: SkinId; look: Omit<AvatarLook, 'skin'> }
export const PRESETS: Preset[] = [
  { id: 'baron', name: 'Le Baron', skin: 'clair', look: { ...base, coat: '#5a1d24', hat: 'feutre', hatBand: '#a3262a', neck: 'cravate', neckColor: '#8c1d1d', mustache: true, build: 1.12 } },
  { id: 'mamie', name: 'Mamie Rose', skin: 'mat', look: { ...base, coat: '#8b78a8', shirt: '#f3ece0', buttons: '#efe6d6', hair: 'chignon', hairColor: '#cfcac4', neck: 'collier', neckColor: '#f4efe6', glasses: 'rondes', build: .92, mood: 'smile' } },
  { id: 'capitaine', name: 'Le Capitaine', skin: 'fonce', look: { ...base, shirt: '#e8e2d4', buttons: '#d8b24c', hairColor: '#e6e2dc', hat: 'casquette', hatColor: '#1c2436', hatBand: '#d8b24c', beard: 'pleine', build: 1.12 } },
  { id: 'artiste', name: "L'Artiste", skin: 'clair', look: { ...base, coat: '#1d1d22', shirt: '#1d1d22', buttons: null, hairColor: '#3b2418', hat: 'beret', hatColor: '#a3262a', beard: 'bouc', build: .92, mood: 'grumpy' } },
  { id: 'griot', name: 'Le Griot', skin: 'fonce', look: { ...base, coat: '#d07a2a', shirt: '#1f6f6a', buttons: '#c9a24a', hairColor: '#17110d', hat: 'kufi', hatColor: '#e9d6a6', hatBand: '#1f6f6a', beard: 'courte', mood: 'smile' } },
  { id: 'etudiante', name: "L'Étudiante", skin: 'mat', look: { ...base, coat: '#e3b23c', shirt: '#f4efe4', buttons: null, hair: 'macarons', hairColor: '#17110d', build: .92, mood: 'smile' } },
  { id: 'dandy', name: 'Le Dandy', skin: 'clair', look: { ...base, coat: '#1f5a46', shirt: '#efe6d6', hair: 'plaque', hairColor: '#7a4a24', neck: 'noeud', neckColor: '#c9a24a', glasses: 'monocle' } },
  { id: 'chef', name: 'Le Chef', skin: 'mat', look: { ...base, coat: '#f2eee6', shirt: '#f2eee6', buttons: '#2a2a2a', hair: 'chauve', hat: 'toque', hatColor: '#fbfaf6', neck: 'foulard', neckColor: '#b3282d', mustache: true, build: 1.12, mood: 'smile' } },
]

export function presetLook(id: string, skin?: SkinId): AvatarLook {
  const p = PRESETS.find((x) => x.id === id) ?? PRESETS[0]!
  return { ...p.look, skin: skin ?? p.skin }
}

/** Look attribué par défaut à un siège (joueurs qui n'ont rien choisi). */
export function avatarForSeat(seat: number): AvatarLook {
  const n = PRESETS.length
  return presetLook(PRESETS[((seat % n) + n) % n]!.id, SKIN_IDS[((seat % 3) + 3) % 3])
}

/**
 * Look tiré au hasard parmi les choix proposés. `allowed` écarte ce que le joueur n'a pas
 * débloqué (champ du look, valeur) ; sans lui, tout est permis.
 */
export function randomLook(allowed: (field: keyof AvatarLook, value: unknown) => boolean = () => true): AvatarLook {
  const look = rollLook()
  // un élément verrouillé est retiré au profit du premier choix permis de son champ
  const fallback: Partial<Record<keyof AvatarLook, readonly unknown[]>> = {
    hat: HAT_OPTIONS.map((o) => o.value), hatColor: HAT_COLORS, hatBand: ACCENT_COLORS, coat: OUTFIT_COLORS,
    buttons: ACCENT_COLORS, neckColor: ACCENT_COLORS, hairColor: HAIR_COLORS, shirt: SHIRT_COLORS,
  }
  for (const key of Object.keys(look) as (keyof AvatarLook)[]) {
    if (allowed(key, look[key])) continue
    const ok = fallback[key]?.find((v) => allowed(key, v))
    if (ok !== undefined) (look as Record<string, unknown>)[key] = ok
  }
  return look
}

function rollLook(): AvatarLook {
  const pick = <T,>(a: readonly T[]) => a[Math.floor(Math.random() * a.length)]!
  const beard = pick(BEARD_OPTIONS).value
  return {
    skin: pick(SKIN_IDS), hair: pick(HAIR_OPTIONS).value, hairColor: pick(HAIR_COLORS),
    hat: Math.random() < .4 ? 'aucun' : pick(HAT_OPTIONS).value, hatColor: pick(HAT_COLORS), hatBand: pick(ACCENT_COLORS),
    beard: Math.random() < .5 ? 'aucune' : beard, mustache: Math.random() < .3, glasses: Math.random() < .6 ? 'aucunes' : pick(GLASSES_OPTIONS).value,
    coat: pick(OUTFIT_COLORS), shirt: pick(SHIRT_COLORS), buttons: Math.random() < .25 ? null : pick(ACCENT_COLORS),
    neck: pick(NECK_OPTIONS).value, neckColor: pick(ACCENT_COLORS), build: pick(BUILD_OPTIONS).value, mood: pick(MOOD_OPTIONS).value,
  }
}

/**
 * Valide un look venu de l'extérieur (stockage local, serveur) : toute valeur inconnue est
 * remplacée par celle du modèle par défaut. Un look stocké ne peut donc jamais casser l'affichage.
 */
export function sanitizeLook(raw: unknown): AvatarLook {
  const d = presetLook('baron')
  if (!raw || typeof raw !== 'object') return d
  const r = raw as Record<string, unknown>
  const oneOf = <T,>(v: unknown, allowed: readonly T[], fallback: T): T => (allowed.includes(v as T) ? (v as T) : fallback)
  const color = (v: unknown, palette: string[], fallback: string) => (typeof v === 'string' && palette.includes(v) ? v : fallback)
  return {
    skin: oneOf(r.skin, SKIN_IDS, d.skin),
    hair: oneOf(r.hair, HAIR_OPTIONS.map((o) => o.value), d.hair),
    hairColor: color(r.hairColor, HAIR_COLORS, d.hairColor),
    hat: oneOf(r.hat, HAT_OPTIONS.map((o) => o.value), d.hat),
    hatColor: color(r.hatColor, HAT_COLORS, d.hatColor),
    hatBand: color(r.hatBand, ACCENT_COLORS, d.hatBand),
    beard: oneOf(r.beard, BEARD_OPTIONS.map((o) => o.value), d.beard),
    mustache: typeof r.mustache === 'boolean' ? r.mustache : d.mustache,
    glasses: oneOf(r.glasses, GLASSES_OPTIONS.map((o) => o.value), d.glasses),
    coat: color(r.coat, OUTFIT_COLORS, d.coat),
    shirt: color(r.shirt, SHIRT_COLORS, d.shirt),
    buttons: r.buttons === null ? null : color(r.buttons, ACCENT_COLORS, d.buttons ?? ACCENT_COLORS[0]!),
    neck: oneOf(r.neck, NECK_OPTIONS.map((o) => o.value), d.neck),
    neckColor: color(r.neckColor, ACCENT_COLORS, d.neckColor),
    build: oneOf(r.build, BUILD_OPTIONS.map((o) => o.value), d.build),
    mood: oneOf(r.mood, MOOD_OPTIONS.map((o) => o.value), d.mood),
  }
}
