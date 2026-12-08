/** Joueur tel qu'affiché dans le rouage (onglet « Partie »), commun à tous les jeux. */
export interface TablePlayer {
  id: string | number
  /** id du compte (votes) */
  userId?: string
  name: string
  color?: string
  isMe?: boolean
  isHost?: boolean
  /** a quitté l'écran : l'IA joue à sa place */
  away?: boolean
  eliminated?: boolean
  /** a abandonné la partie (définitif) */
  abandoned?: boolean
  /** IA ajoutée dans le lobby : le robot suffit, pas de badge « IA » ni de vote « passer en IA » */
  isBot?: boolean
  /** info propre au jeu, affichée à droite (Tarot : « 7 » + icône cœur) */
  detail?: string
  /** icône affichée après `detail` (src/assets/icons), ex. 'heart' */
  detailIcon?: string
}

/** Ligne d'info de la partie (« Manche » : 3, « Cartes par joueur » : 5…) */
export interface TableFact {
  label: string
  value: string | number
}

/** Vote en cours de partie (GET /state → vote, event VoteUpdated) — cf. back-app Votes.php */
export interface TableVote {
  id: string
  type: 'stop' | 'ai'
  targetId: string | null
  targetName: string | null
  proposerId: string
  proposerName: string
  voters: string[]
  needed: number
  yes: string[]
  no: string[]
  status: 'pending' | 'passed' | 'failed'
  /** échéance (ms, horloge serveur) */
  endsAt: number
  serverNow: number
}
