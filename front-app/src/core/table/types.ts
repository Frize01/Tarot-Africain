/** Joueur tel qu'affiché dans le rouage (onglet « Partie »), commun à tous les jeux. */
export interface TablePlayer {
  id: string | number
  name: string
  color?: string
  isMe?: boolean
  isHost?: boolean
  /** a quitté l'écran : l'IA joue à sa place */
  away?: boolean
  eliminated?: boolean
  /** info propre au jeu, affichée à droite (Tarot : « 7 ♥ ») */
  detail?: string
}

/** Ligne d'info de la partie (« Manche » : 3, « Cartes par joueur » : 5…) */
export interface TableFact {
  label: string
  value: string | number
}
