export enum Phase {
  Rolling = 'rolling',
  Dealing = 'dealing',
  Announcing = 'announcing',
  Playing = 'playing',
  // manche à 1 carte : cartes retournées, le propriétaire de l'Excuse choisit 0 ou 22
  Excuse = 'excuse',
  Resolving = 'resolving',
  Scoring = 'scoring',
  GameOver = 'gameover',
}
