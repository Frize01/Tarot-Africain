/**
 * Prototype LOCAL du jeu « Le Dernier Verre » (nom provisoire).
 *
 * Bluff + défi + ivresse, sans aucune dépendance backend : toute la logique tourne
 * côté client pour ESSAYER la mécanique (toi contre 3 bots). La version multijoueur
 * passera ensuite par app/Games (un moteur `GameEngine` + des events Reverb) ; ce
 * fichier n'en est que la maquette jouable pour valider le feeling.
 *
 * Règles du prototype :
 *  - Jeu de 20 cartes : 6 As, 6 Dames, 6 Rois, 2 Jokers (joker = joker, vaut n'importe quel rang).
 *  - Chaque manche a un RANG (As / Dame / Roi). On distribue 5 cartes aux joueurs conscients.
 *  - À son tour : poser 1 à 3 cartes face cachée en annonçant « ce sont des <rang> »,
 *    OU crier « Menteur ! » sur la pose précédente.
 *  - Défi : on révèle. Annonce vraie (que des <rang> ou jokers) → l'accusateur a tort.
 *    Sinon → le poseur mentait. Le perdant BOIT.
 *  - Boire = +1 stade d'ivresse, puis tirage de coma à k/6 (6/6 au 6e verre). Coma = éliminé.
 *  - Dernier conscient = vainqueur.
 */

export type Rank = 'as' | 'dame' | 'roi'
export type CardRank = Rank | 'joker'
export interface Card { id: string; rank: CardRank }

export const RANKS: Rank[] = ['as', 'dame', 'roi']
export const RANK_LABEL: Record<CardRank, string> = {
  as: 'As', dame: 'Dame', roi: 'Roi', joker: 'Joker',
}
export const RANK_PIP: Record<CardRank, string> = {
  as: 'A', dame: 'D', roi: 'R', joker: '★',
}

/** 6 stades d'ivresse, identiques pour tous (0 = sobre). Au 6e verre : coma certain. */
export const STAGES = ['Frais', 'Pompette', 'Éméché', 'Bien chargé', 'Fêlé', 'Ivre mort', 'Coma'] as const
export const MAX_DRUNK = 6
/** Probabilité de coma au stade atteint (k/6). */
export const comaChance = (drunk: number): number => Math.min(1, drunk / MAX_DRUNK)

export interface Player {
  id: string
  name: string
  isHuman: boolean
  hand: Card[]
  drunk: number       // 0..6
  out: boolean        // dans le coma éthylique
}

export interface Play {
  by: number          // index du joueur qui a posé
  cards: Card[]
  count: number
}

export interface Reveal {
  play: Play
  challenger: number
  truthful: boolean   // l'annonce était-elle vraie ?
  loser: number
  drunkTo: number
  coma: boolean
}

export type Phase = 'playing' | 'reveal' | 'gameOver'

export interface LogEntry { id: number; text: string; kind?: 'drink' | 'coma' | 'truth' | 'lie' | 'info' }

export interface State {
  players: Player[]
  tableRank: Rank
  current: number
  firstOfRound: boolean   // le joueur courant ouvre la manche (pas de défi possible)
  lastPlay: Play | null
  pile: Card[]            // toutes les cartes posées de la manche (tas central face cachée)
  phase: Phase
  round: number
  reveal: Reveal | null
  winner: number | null
  log: LogEntry[]
  _logSeq: number
}

/** Accès joueur sûr : les index manipulés ici sont toujours valides. */
export function player(s: State, i: number): Player { return s.players[i] as Player }

let cid = 0
function buildDeck(): Card[] {
  const cards: Card[] = []
  for (const r of RANKS) for (let i = 0; i < 6; i++) cards.push({ id: `c${cid++}`, rank: r })
  cards.push({ id: `c${cid++}`, rank: 'joker' }, { id: `c${cid++}`, rank: 'joker' })
  return shuffle(cards)
}

function shuffle<T>(a: T[]): T[] {
  for (let i = a.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1))
    const t = a[i] as T
    a[i] = a[j] as T
    a[j] = t
  }
  return a
}

function log(s: State, text: string, kind?: LogEntry['kind']): void {
  s.log.unshift({ id: s._logSeq++, text, kind })
  if (s.log.length > 40) s.log.pop()
}

function conscious(s: State): number[] {
  return s.players.map((_, i) => i).filter((i) => !player(s, i).out)
}

function nextConscious(s: State, from: number): number {
  const n = s.players.length
  for (let k = 1; k <= n; k++) {
    const i = (from + k) % n
    if (!player(s, i).out) return i
  }
  return from
}

/** Une carte est conforme au rang annoncé si c'est ce rang… ou un joker. */
function isValid(c: Card, rank: Rank): boolean {
  return c.rank === rank || c.rank === 'joker'
}

function randomRank(): Rank {
  return RANKS[Math.floor(Math.random() * RANKS.length)] as Rank
}

export function createGame(humanName = 'Toi'): State {
  const bots = ['Gusto', 'Prosper', 'Lucie']
  const players: Player[] = [
    { id: 'p0', name: humanName, isHuman: true, hand: [], drunk: 0, out: false },
    ...bots.map((nm, i) => ({ id: `p${i + 1}`, name: nm, isHuman: false, hand: [], drunk: 0, out: false })),
  ]
  const s: State = {
    players, tableRank: 'dame', current: 0, firstOfRound: true, lastPlay: null, pile: [],
    phase: 'playing', round: 0, reveal: null, winner: null, log: [], _logSeq: 1,
  }
  startRound(s, 0)
  return s
}

function startRound(s: State, starter: number): void {
  s.round++
  s.tableRank = randomRank()
  const deck = buildDeck()
  for (const p of s.players) p.hand = p.out ? [] : deck.splice(0, 5)
  s.lastPlay = null
  s.pile = []
  s.firstOfRound = true
  s.reveal = null
  s.current = player(s, starter).out ? nextConscious(s, starter) : starter
  s.phase = 'playing'
  log(s, `Manche ${s.round} — rang : ${RANK_LABEL[s.tableRank]}. ${player(s, s.current).name} ouvre.`, 'info')
}

/** Le joueur courant pose 1 à 3 cartes (annonce implicite = le rang de la manche). */
export function play(s: State, cardIds: string[]): void {
  if (s.phase !== 'playing') return
  const p = player(s, s.current)
  const ids = new Set(cardIds)
  const cards = p.hand.filter((c) => ids.has(c.id))
  if (cards.length < 1 || cards.length > 3) return
  p.hand = p.hand.filter((c) => !ids.has(c.id))
  s.lastPlay = { by: s.current, cards, count: cards.length }
  s.pile = [...s.pile, ...cards]   // s'empile au centre (face cachée) jusqu'à la révélation
  s.firstOfRound = false
  log(s, `${p.name} pose ${cards.length} carte${cards.length > 1 ? 's' : ''} : « ${cards.length} × ${RANK_LABEL[s.tableRank]} ».`)
  s.current = nextConscious(s, s.current)
}

/** Le joueur courant crie « Menteur ! » sur la pose précédente. */
export function challenge(s: State): void {
  if (s.phase !== 'playing' || !s.lastPlay || s.firstOfRound) return
  const lp = s.lastPlay
  const challenger = s.current
  const truthful = lp.cards.every((c) => isValid(c, s.tableRank))
  const loser = truthful ? challenger : lp.by
  const loserP = player(s, loser)

  log(s, `${player(s, challenger).name} crie « MENTEUR ! »`)
  log(
    s,
    truthful
      ? `Révélation : c'était vrai. ${player(s, challenger).name} s'est trompé.`
      : `Révélation : bluff démasqué ! ${player(s, lp.by).name} mentait.`,
    truthful ? 'truth' : 'lie',
  )

  loserP.drunk = Math.min(MAX_DRUNK, loserP.drunk + 1)
  log(s, `${loserP.name} boit — ${STAGES[loserP.drunk]} (${loserP.drunk}/6).`, 'drink')
  const coma = Math.random() < comaChance(loserP.drunk)
  if (coma) {
    loserP.out = true
    log(s, `💀 ${loserP.name} sombre dans le coma éthylique !`, 'coma')
  }

  s.reveal = { play: lp, challenger, truthful, loser, drunkTo: loserP.drunk, coma }
  s.phase = 'reveal'
}

/** Après l'animation de révélation : manche suivante, ou fin de partie. */
export function continueAfterReveal(s: State): void {
  if (s.phase !== 'reveal' || !s.reveal) return
  const { loser, coma } = s.reveal
  const alive = conscious(s)
  if (alive.length <= 1) {
    s.winner = alive[0] ?? null
    s.phase = 'gameOver'
    s.reveal = null
    log(s, s.winner != null ? `🏆 ${player(s, s.winner).name} est le dernier debout !` : 'Tout le monde au tapis…', 'info')
    return
  }
  // Le perdant rouvre la manche (ou le suivant s'il est dans le coma).
  const starter = coma ? nextConscious(s, loser) : loser
  startRound(s, starter)
}

/** Décision d'un bot pour son tour (pose ou défi). Mutation en place. */
export function botAction(s: State): void {
  if (s.phase !== 'playing') return
  const me = s.current
  const p = player(s, me)
  if (p.isHuman || p.out) return

  // Défi possible ? Plus l'adversaire annonce de cartes et plus j'en tiens moi-même, plus c'est louche.
  if (s.lastPlay && !s.firstOfRound) {
    const claimed = s.lastPlay.count
    const myValid = p.hand.filter((c) => isValid(c, s.tableRank)).length
    let pChallenge = 0.1 + 0.18 * (claimed - 1) + 0.09 * myValid
    if (p.hand.length === 0) pChallenge = 1 // plus rien à jouer : forcé de défier
    if (Math.random() < Math.min(0.85, pChallenge)) {
      challenge(s)
      return
    }
  }

  if (p.hand.length === 0) { challenge(s); return } // filet de sécurité

  const valid = p.hand.filter((c) => isValid(c, s.tableRank))
  let toPlay: Card[]
  if (valid.length > 0 && Math.random() > 0.2) {
    // jouer franc-jeu : 1 ou 2 cartes conformes
    toPlay = valid.slice(0, 1 + Math.floor(Math.random() * Math.min(2, valid.length)))
  } else {
    // bluffer : poser des cartes non conformes (sinon n'importe lesquelles)
    const bluff = p.hand.filter((c) => !isValid(c, s.tableRank))
    const pool = bluff.length ? bluff : p.hand
    toPlay = pool.slice(0, 1 + Math.floor(Math.random() * Math.min(2, pool.length)))
  }
  play(s, toPlay.map((c) => c.id))
}
