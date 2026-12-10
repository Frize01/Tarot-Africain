import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import roomsApi from '@/core/api/rooms'

/** Rafraîchissement de la liste des salons publics d'un jeu (fiche du jeu). */
const ROOMS_POLL_MS = 10_000

/**
 * Salons publics en attente, tenus à jour en continu (TanStack Query) : un nouveau salon
 * apparaît (et un salon lancé/fermé disparaît) sans action du joueur.
 *  - battement toutes les 10 s tant que la fiche est ouverte et l'onglet visible ;
 *  - re-vérification immédiate au retour sur l'onglet et à la reconnexion réseau ;
 *  - pas de poll en arrière-plan (inutile onglet caché).
 * `loading` n'est vrai qu'au tout premier chargement (squelette) ; les rafraîchissements
 * suivants sont silencieux (pas de clignotement de la liste).
 */
export function useAvailableRooms(slug: string) {
  const query = useQuery({
    queryKey: ['available-rooms', slug],
    queryFn: async () => {
      const res = await roomsApi.getAvailableRooms(slug)
      if (!res.success) throw new Error(res.message || 'salons indisponibles')
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      return (res.data ?? []) as any[]
    },
    refetchInterval: ROOMS_POLL_MS,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
    refetchOnReconnect: true,
    staleTime: 0,
  })

  return {
    rooms: computed(() => query.data.value ?? []),
    loading: query.isLoading,
    refetch: query.refetch,
  }
}
