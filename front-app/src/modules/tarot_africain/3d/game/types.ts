/**
 * Identifiant de carte :
 *  - '1' … '21' : atouts
 *  - 'E'        : l'Excuse (vaut 0 ou 22, au choix du joueur)
 *  - 'X…'       : carte inconnue côté client (ex. main adverse en multijoueur) → dos sur les deux faces
 */
export type CardId = string

export interface Player {
  id: number
  name: string
  color: string
  lives: number
  hand: CardId[]
  bet: number | null
  tricks: number
  eliminated: boolean
  isHuman: boolean
  /** le joueur a quitté l'écran : l'IA joue à sa place → on affiche une icône robot */
  away: boolean
  /** host de la partie (multijoueur) */
  isHost?: boolean
  /** id du compte (multijoueur : votes) */
  userId?: string
  /** a abandonné la partie (définitif) : l'IA joue à sa place jusqu'à son élimination */
  abandoned?: boolean
  /** IA ajoutée dans le lobby (pas un humain absent) */
  isBot?: boolean
  /** apparence 3D choisie dans le miroir (brute, à valider avec sanitizeLook) ; absente : selon le siège */
  look?: unknown
}

export interface TrickPlay {
  player: number
  card: CardId
  value: number
}

export type Phase =
  | 'idle'
  | 'dealing'
  | 'betting'
  | 'playing'
  | 'excuse'
  | 'trickEnd'
  | 'roundEnd'
  | 'gameOver'

export interface RoundResult {
  player: number
  bet: number
  tricks: number
  lost: number
  /** vies restantes après la manche */
  lives: number
}

export interface GameState {
  players: Player[]
  /** siège vu face caméra : le joueur local, ou celui qu'il suit en mode spectateur */
  me: number
  /** siège du joueur local (≠ me quand il est éliminé et suit un autre joueur) */
  self: number
  /** mode spectateur : le joueur local est éliminé et regarde la partie depuis la place de `me` */
  spectating: boolean
  round: number
  cardsPerRound: number
  dealer: number
  current: number
  phase: Phase
  /** mode « cartes simultanées » : tout le monde pose en même temps (pas de « c'est à X de jouer ») */
  simultaneous: boolean
  /** mode simultané : le joueur local a déjà posé sa carte pour ce pli (en attente des autres) */
  iCommitted: boolean
  /** manche à 1 carte : on voit les cartes des autres mais pas la sienne */
  blind: boolean
  trick: TrickPlay[]
  /** plis remportés, par joueur (cartes empilées devant lui) */
  wonPiles: CardId[][]
  lastTrickWinner: number | null
  results: RoundResult[]
  winner: number | null
  /** gagnants (sièges) : plusieurs en cas d'égalité (partie arrêtée par un vote) */
  winners: number[]
  /** partie arrêtée par un vote des joueurs */
  stopped: boolean
  /** arrêt voté pendant la manche : celle-ci est la dernière */
  lastRound: boolean
  /** échéance du tour courant en horloge CLIENT (ms, 0 si aucun minuteur actif) */
  turnEndsAt: number
  /** vies au départ de la partie (nombre de cœurs affichés) */
  maxLives: number
  /** le joueur local est l'host : c'est lui qui lance la manche suivante */
  isHost: boolean
  /** prénom de l'host (« En attente de … ») */
  hostName: string
  /** manches terminées, dans l'ordre : joueurs encore en vie au début de chacune (tableau de partie) */
  history: RoundResult[][]
  /** début de la partie (horloge client, ms ; 0 = inconnu) */
  startedAt: number
}

export const isHidden = (id: CardId) => id.startsWith('X')
// 'E' = Excuse (0 par défaut) ; 'E0'/'E22' = Excuse posée à sa valeur ; sinon un atout.
export const cardValue = (id: CardId): number =>
  id[0] === 'E' ? (id.length > 1 ? Number(id.slice(1)) : 0) : Number(id)
