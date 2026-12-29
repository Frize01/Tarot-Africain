/**
 * Achat d'un article de la boutique, partagé par la Loge et la boutique (une seule fenêtre,
 * PurchaseDialog) : confirmation, achat (POST /api/shop/purchases), puis « Le porter maintenant ».
 * Après l'achat, le solde est mis à jour et le catalogue rechargé (l'article n'est plus verrouillé).
 */
import { ref } from 'vue'
import type { CosmeticItem } from '@/composables/useCosmetics'
import { useCosmetics } from '@/composables/useCosmetics'
import { setGold } from '@/composables/useAuth'

type Step = 'confirm' | 'buying' | 'done'

const item = ref<CosmeticItem | null>(null)
const step = ref<Step>('confirm')
const error = ref<string | null>(null)
let onWear: (() => void) | null = null

export function useShopPurchase() {
  const cosmetics = useCosmetics()

  return {
    item,
    step,
    error,
    /** ouvre la confirmation ; `wear` : ce que fait « Le porter maintenant » une fois acheté */
    ask(target: CosmeticItem, wear?: () => void) {
      item.value = target
      step.value = 'confirm'
      error.value = null
      onWear = wear ?? null
    },
    async confirm() {
      const target = item.value
      if (!target || step.value === 'buying') return
      step.value = 'buying'
      error.value = null
      try {
        const { default: authApi } = await import('@/api/authApi')
        const { data } = await authApi.post<{ gold: number }>('/api/shop/purchases', { code: target.code })
        setGold(data.gold)
        await cosmetics.reload()
        step.value = 'done'
      } catch (e) {
        const msg = (e as { response?: { data?: { message?: string } } }).response?.data?.message
        error.value = msg ?? 'L’achat n’a pas abouti. Réessaie dans un instant.'
        step.value = 'confirm'
      }
    },
    wear() {
      onWear?.()
      item.value = null
    },
    close() {
      if (step.value !== 'buying') item.value = null
    },
  }
}
