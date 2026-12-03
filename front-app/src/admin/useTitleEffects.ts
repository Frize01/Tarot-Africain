import { ref } from 'vue'
import adminApi from './adminApi'
import type { TitleEffectOption } from './types'

/** Effets de titre proposés par l'API (GET /api/admin/title-effects), chargés une fois et partagés. */
const effects = ref<TitleEffectOption[]>([])
let loading: Promise<unknown> | null = null

export function useTitleEffects() {
  loading ??= adminApi.getTitleEffects().then((res) => { if (res.success) effects.value = res.data })
  const labelOf = (key: string | null | undefined) => effects.value.find((e) => e.key === key)?.label ?? key ?? ''
  return { effects, labelOf }
}
