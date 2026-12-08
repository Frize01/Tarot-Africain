/**
 * Édition de l'apparence dans le miroir : on travaille sur un brouillon, affiché en direct
 * dans le reflet ; « Enregistrer » le garde (useAvatarLook), fermer sans enregistrer l'oublie.
 */
import { computed, ref } from 'vue'
import { useAvatarLook } from './useAvatarLook'
import { useCosmetics } from './useCosmetics'
import type { AvatarLook } from '@/core/three/characters'

const { look, setLook } = useAvatarLook()
const cosmetics = useCosmetics()
const draft = ref<AvatarLook>({ ...look.value })
/** éléments verrouillés essayés dans le brouillon : on peut les essayer, pas les enregistrer */
const blocked = computed(() => cosmetics.lockedIn(draft.value))
const savedFlash = ref(false)
let flashTimer: ReturnType<typeof setTimeout> | undefined

export function useLookEditor() {
  return {
    draft,
    /** le brouillon diffère de l'apparence enregistrée */
    dirty: computed(() => JSON.stringify(draft.value) !== JSON.stringify(look.value)),
    /** vient d'être enregistré (pour afficher « Enregistré » un instant) */
    savedFlash,
    /** repart de l'apparence enregistrée (à l'ouverture du miroir) */
    begin() { draft.value = { ...look.value }; cosmetics.refresh() },
    blocked,
    /** pourquoi on ne peut pas enregistrer (premier élément verrouillé et comment le débloquer) */
    blockedMessage: computed(() => {
      const first = blocked.value[0]?.item
      return first ? `« ${first.label} » est verrouillé. ${first.hint ?? ''}`.trim() : ''
    }),
    set<K extends keyof AvatarLook>(key: K, value: AvatarLook[K]) { draft.value = { ...draft.value, [key]: value } },
    setAll(next: AvatarLook) { draft.value = { ...next } },
    save() {
      if (blocked.value.length) return
      setLook(draft.value)
      savedFlash.value = true
      clearTimeout(flashTimer)
      flashTimer = setTimeout(() => { savedFlash.value = false }, 1800)
    },
  }
}
