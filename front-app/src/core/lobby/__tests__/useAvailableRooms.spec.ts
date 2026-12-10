import { describe, it, expect, vi, beforeEach } from 'vitest'
import { defineComponent, h } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import { VueQueryPlugin, QueryClient } from '@tanstack/vue-query'

// Mock de l'API : on ne teste pas le réseau, mais le câblage du composable.
vi.mock('@/core/api/rooms', () => ({
  default: { getAvailableRooms: vi.fn(), getLocation: vi.fn() },
}))
import roomsApi from '@/core/api/rooms'
import { useAvailableRooms } from '../useAvailableRooms'

function mountComposable(slug: string) {
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const out: any = {}
  const Comp = defineComponent({
    setup() {
      Object.assign(out, useAvailableRooms(slug))
      return () => h('div')
    },
  })
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  mount(Comp, { global: { plugins: [[VueQueryPlugin, { queryClient }]] } })
  return out
}

describe('useAvailableRooms', () => {
  beforeEach(() => vi.clearAllMocks())

  it('expose les salons renvoyés par l’API', async () => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    ;(roomsApi.getAvailableRooms as any).mockResolvedValue({ success: true, data: [{ id: '1', code: 'AAA' }] })
    const out = mountComposable('tarot_africain')
    await flushPromises()
    expect(out.rooms.value).toEqual([{ id: '1', code: 'AAA' }])
  })

  it('reste une liste vide si l’API échoue (jamais d’undefined propagé à l’UI)', async () => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    ;(roomsApi.getAvailableRooms as any).mockResolvedValue({ success: false, message: 'boom' })
    const out = mountComposable('tarot_africain')
    await flushPromises()
    expect(out.rooms.value).toEqual([])
  })
})
