import { QueryClient } from '@tanstack/vue-query'

/**
 * Client TanStack Query partagé par toute l'app.
 *
 * On l'exporte à part (plutôt que de le créer dans main.ts) pour pouvoir invalider une requête
 * depuis du code hors composant — notamment le store du lobby, qui déclenche une
 * réconciliation (`invalidateQueries(['room-location', code])`) quand un event WebSocket
 * laisse penser que la situation a changé.
 *
 * Défauts pensés pour un jeu temps réel : on se re-synchronise au retour sur l'onglet et à la
 * reconnexion réseau, et on retente les requêtes réseau en cas d'échec passager. Le serveur
 * reste la source de vérité ; le WebSocket n'est qu'une optimisation de latence.
 */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      refetchOnWindowFocus: true,
      refetchOnReconnect: true,
      retry: 3,
      retryDelay: (attempt) => Math.min(1000 * 2 ** attempt, 8000),
    },
  },
})
