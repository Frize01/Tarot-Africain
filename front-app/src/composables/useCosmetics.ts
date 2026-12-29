/**
 * Catalogue des éléments de personnalisation, vu par le joueur (GET /api/cosmetics) :
 * noms des couleurs, et éléments encore verrouillés avec la façon de les débloquer.
 * Le serveur fait foi (back-app/app/Cosmetics) ; tant que le catalogue n'est pas chargé, rien
 * n'est affiché comme verrouillé (le serveur refusera de toute façon un élément non débloqué).
 */
import { computed, ref, watch } from 'vue'
import type { AvatarLook } from '@/core/three/characters'
import { useAuth } from '@/composables/useAuth'

export type CosmeticItem = {
  code: string
  category: string
  value: unknown
  label: string
  /** couleurs : palettes où elle est proposée */
  palettes?: string[]
  locked: boolean
  /** comment le débloquer (seulement s'il est verrouillé) */
  hint?: string
  /** prix en boutique, en pièces d'or (seulement s'il est en vente) */
  price?: number
  /** rareté : les rangs des blasons (bronze, silver, gold, mythic) */
  rarity?: string
}

/** vitrine « À la une » de la boutique (App\Shop\Showcase) */
export type ShopShowcase = { featured: string[]; renews_at: string }

/** champ de couleur du look → palette du catalogue (cf. App\Cosmetics\AvatarLook::COLORS) */
const COLOR_FIELDS: Partial<Record<keyof AvatarLook, string>> = {
  hairColor: 'hair', hatColor: 'hat', hatBand: 'accent', coat: 'outfit', shirt: 'shirt', buttons: 'accent', neckColor: 'accent',
}

const items = ref<CosmeticItem[]>([])
const shop = ref<ShopShowcase | null>(null)
let loadedFor: number | null | undefined

async function load(userId: number | null, force = false) {
  if (loadedFor === userId && !force) return
  loadedFor = userId
  try {
    // import différé : authApi importe le routeur, qui importe les vues (dont le miroir)
    const { default: authApi } = await import('@/api/authApi')
    const { data } = await authApi.get<{ items: CosmeticItem[]; shop?: ShopShowcase }>('/api/cosmetics')
    if (loadedFor === userId) {
      items.value = data.items
      shop.value = data.shop ?? null
    }
  } catch {
    loadedFor = undefined // on réessaiera à la prochaine ouverture du miroir
  }
}

const same = (a: unknown, b: unknown) =>
  typeof a === 'string' && typeof b === 'string' ? a.toLowerCase() === b.toLowerCase() : a === b

/** élément du catalogue correspondant à une valeur d'un champ du look */
function itemFor(field: keyof AvatarLook, value: unknown): CosmeticItem | undefined {
  const palette = COLOR_FIELDS[field]
  return palette
    ? items.value.find((i) => i.category === 'color' && i.palettes?.includes(palette) && same(i.value, value))
    : items.value.find((i) => i.category === field && same(i.value, value))
}

export function useCosmetics() {
  const { user } = useAuth()
  // les verrous dépendent du joueur : on recharge à la connexion / déconnexion
  watch(() => user.value?.id ?? null, (id) => { if (loadedFor !== undefined) load(id) })

  return {
    /** charge le catalogue (à l'ouverture du miroir) */
    refresh: () => load(user.value?.id ?? null),
    /** recharge le catalogue (après un achat : ce qui est verrouillé a changé) */
    reload: () => load(user.value?.id ?? null, true),
    /** indice de déblocage si la valeur est verrouillée pour ce joueur, sinon null */
    lockHint(field: keyof AvatarLook, value: unknown): string | null {
      const item = itemFor(field, value)
      return item?.locked ? (item.hint ?? 'À débloquer') : null
    },
    /** la valeur peut être portée (débloquée, ou catalogue pas encore chargé) */
    allowed(field: keyof AvatarLook, value: unknown) {
      return !itemFor(field, value)?.locked
    },
    /** nom d'une couleur pour un champ (Bordeaux, Or…), à défaut `fallback` */
    colorLabel(field: keyof AvatarLook, hex: string, fallback: string) {
      return itemFor(field, hex)?.label ?? fallback
    },
    /** éléments verrouillés portés par un look (à retirer avant d'enregistrer) */
    lockedIn(look: AvatarLook) {
      return (Object.keys(look) as (keyof AvatarLook)[])
        .map((field) => ({ field, item: itemFor(field, look[field]) }))
        .filter((x): x is { field: keyof AvatarLook; item: CosmeticItem } => !!x.item?.locked)
    },
    loaded: computed(() => items.value.length > 0),
    /** tout le catalogue, dans l'ordre du serveur (inventaire) */
    items: computed(() => items.value),
    /** élément du catalogue correspondant à une valeur d'un champ du look */
    itemFor,
    /** vitrine de la boutique */
    shop: computed(() => shop.value),
  }
}
