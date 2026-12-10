import { computed, type Ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import roomsApi from '@/core/api/rooms'

/** Où le serveur dit que ce joueur doit être, pour une room donnée. */
export type RoomLocation = 'gone' | 'not_member' | 'lobby' | 'game' | 'finished'

export interface RoomLocationData {
  location: RoomLocation
  status: string | null
  code: string
}

/** Battement de réconciliation : tant qu'on est au lobby, on revérifie toutes les 5 s. */
const RECONCILE_INTERVAL_MS = 5_000

/**
 * Source de vérité du routage lobby↔table, portée par TanStack Query.
 *
 * Garantit la transition « 100 % dans toutes les situations » indépendamment du WebSocket :
 *  - battement toutes les 5 s tant que le composant est monté et l'onglet visible ;
 *  - re-vérification immédiate au retour sur l'onglet (refetchOnWindowFocus) — le cas PWA :
 *    l'app revient au premier plan après le lancement et se route aussitôt vers la table ;
 *  - re-vérification immédiate à la reconnexion réseau (refetchOnReconnect) ;
 *  - possibilité d'invalider la requête depuis un event WebSocket (GameStarted, départ de
 *    l'hôte…) pour un routage instantané — l'event n'est alors qu'une optimisation de latence.
 *
 * On ne poll pas en arrière-plan (refetchIntervalInBackground: false) : inutile de solliciter
 * le serveur onglet caché, le retour au premier plan déclenche une vérification immédiate.
 */
export function useRoomLocation(code: string, enabled: Ref<boolean>) {
  const query = useQuery({
    queryKey: ['room-location', code],
    queryFn: async (): Promise<RoomLocationData> => {
      const res = await roomsApi.getLocation(code)
      // Erreur réseau / serveur : on lève pour laisser le retry de TanStack Query jouer,
      // sans jamais router le joueur sur une info incertaine.
      if (!res.success) throw new Error(res.message || 'room location indisponible')
      return res.data as RoomLocationData
    },
    enabled,
    refetchInterval: () => (enabled.value ? RECONCILE_INTERVAL_MS : false),
    refetchIntervalInBackground: false,
    staleTime: 0,
    gcTime: 0,
  })

  return {
    /** Dernière localisation connue (undefined tant qu'aucune réponse n'est encore arrivée). */
    location: computed<RoomLocation | undefined>(() => query.data.value?.location),
    data: query.data,
    refetch: query.refetch,
  }
}
