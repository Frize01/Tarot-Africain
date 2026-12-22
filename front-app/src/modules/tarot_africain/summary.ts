/**
 * Bilan de fin de partie du Tarot Africain, tel que renvoyé par GET /rooms/{id}/summary
 * (App\Games\TarotAfricain\TarotSummary). Affiché par components/TarotGameSummary.vue.
 */
import type { UnlockedInGame } from '@/rewards'
import type { GoldEarned as GoldEarnedData } from '@/core/gold'

export interface SummaryPlayer {
  id: string
  name: string
  rank: number | null
  isWinner: boolean
  final: number
  lives: number[]
  stats: {
    roundsPlayed: number; perfectRounds: number; accuracy: number; livesLost: number; biggestLoss: number
    bestPerfectStreak: number; tricksWon: number; announced: number; zeroBids: number; zeroBidsMade: number
  }
}
export interface Summary {
  reason: string | null
  rounds: number
  startLives: number
  durationSec: number | null
  columns: { label: string; cards: number | null }[]
  players: SummaryPlayer[]
  awards: { key: string; icon: string | null; title: string; text: string; playerIds: string[] }[]
  /** succès et titres obtenus par moi pendant cette partie */
  unlocked?: UnlockedInGame
  /** mes pièces d'or gagnées pendant cette partie (null : moins d'une minute jouée) */
  gold?: GoldEarnedData | null
  /** place de chaque joueur à la table (couleur quand le bilan est revu depuis l'historique) */
  seats?: Record<string, number>
}
