import { describe, it, expect, vi, beforeEach } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import { VueQueryPlugin, QueryClient } from '@tanstack/vue-query'

vi.mock('@/core/api/rooms', () => ({
  default: { getLocation: vi.fn(), getAvailableRooms: vi.fn() },
}))
import roomsApi from '@/core/api/rooms'
import { useRoomLocation } from '../useRoomLocation'

function mountComposable(code: string) {
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const out: any = {}
  const Comp = defineComponent({
    setup() {
      Object.assign(out, useRoomLocation(code, ref(true)))
      return () => h('div')
    },
  })
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  mount(Comp, { global: { plugins: [[VueQueryPlugin, { queryClient }]] } })
  return out
}

describe('useRoomLocation', () => {
  beforeEach(() => vi.clearAllMocks())

  it('expose la localisation renvoyée par le serveur', async () => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    ;(roomsApi.getLocation as any).mockResolvedValue({ success: true, data: { location: 'game', status: 'starting', code: 'ABC' } })
    const out = mountComposable('ABC')
    await flushPromises()
    expect(out.location.value).toBe('game')
  })

  it('laisse la localisation à undefined si l’API échoue (on ne route jamais sur une info incertaine)', async () => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    ;(roomsApi.getLocation as any).mockResolvedValue({ success: false, message: 'réseau' })
    const out = mountComposable('ABC')
    await flushPromises()
    expect(out.location.value).toBeUndefined()
  })
})
