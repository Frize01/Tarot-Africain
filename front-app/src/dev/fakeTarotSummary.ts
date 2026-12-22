/**
 * Bilan de fin de partie inventé (dev uniquement, /dev/3d?bilan) : une partie simulée manche par manche
 * (vies perdues au hasard jusqu'à ce qu'il reste un joueur), au même format que l'API
 * (App\Games\TarotAfricain\TarotSummary). Rien n'est envoyé au serveur.
 */
import type { Summary, SummaryPlayer } from '@/modules/tarot_africain/summary'
import type { Achievement } from '@/rewards'

export interface FakeOptions {
  names: string[]
  /** vies au départ */
  lives?: number
  /** id du joueur local (les ids sont '1', '2'…) */
  myId?: string
  /** nombre de succès débloqués (0 à 4) ; par défaut au hasard */
  unlocked?: number
}

const rand = (min: number, max: number) => min + Math.floor(Math.random() * (max - min + 1))
const pick = <T>(list: T[]): T => list[Math.floor(Math.random() * list.length)]!

/** Vies perdues en une manche : souvent aucune, parfois une, rarement plus. */
function randomLoss(): number {
  const r = Math.random()
  return r < 0.5 ? 0 : r < 0.8 ? 1 : r < 0.95 ? 2 : 3
}

/** Succès de la plateforme (pour l'encart « Succès débloqués ») */
const ACHIEVEMENTS: Achievement[] = [
  { code: 'first_win', label: 'Baptême du feu', description: 'Remporter une partie', icon: 'flame', tier: 'bronze', hidden: false, titles: [], cosmetics: [] },
  { code: 'regular', label: 'Habitué', description: 'Jouer 10 parties', icon: 'tankard', tier: 'bronze', hidden: false, titles: [],
    cosmetics: [{ code: 'color.pourpre', category: 'color', label: 'Pourpre royal' }] },
  { code: 'veteran', label: 'Vétéran', description: 'Jouer 50 parties', icon: 'laurel', tier: 'silver', hidden: false,
    titles: [{ id: 3, code: 'veteran', label: 'Vétéran' }], cosmetics: [{ code: 'hat.hautdeforme', category: 'hat', label: 'Haut-de-forme' }] },
  { code: 'legend', label: 'Légende', description: 'Remporter 25 parties', icon: 'crown', tier: 'gold', hidden: false,
    titles: [{ id: 4, code: 'legend', label: 'Légende vivante' }], cosmetics: [{ code: 'color.or', category: 'color', label: 'Or' }] },
]

/** Distinctions de fin de partie (mêmes règles que le serveur : meilleure valeur, au-dessus d'un minimum) */
const AWARDS: { key: string; icon: string; title: string; stat: keyof SummaryPlayer['stats']; min: number; text: (v: number) => string }[] = [
  { key: 'precise', icon: '🎯', title: 'Le plus précis', stat: 'accuracy', min: 1, text: (v) => `${v} % des manches sans perdre de vie` },
  { key: 'streak', icon: '🔥', title: 'Série parfaite', stat: 'bestPerfectStreak', min: 2, text: (v) => `${v} manches de suite sans perdre de vie` },
  { key: 'tricks', icon: '🃏', title: 'Ramasseur de plis', stat: 'tricksWon', min: 1, text: (v) => `${v} plis remportés` },
  { key: 'zero', icon: '0️⃣', title: 'Roi du zéro', stat: 'zeroBidsMade', min: 2, text: (v) => `${v} annonces de 0 réussies` },
  { key: 'fall', icon: '💥', title: 'La plus grosse chute', stat: 'biggestLoss', min: 2, text: (v) => `−${v} vies en une seule manche` },
]

export function randomTarotSummary({ names, lives = 5, myId = '1', unlocked: unlockedCount }: FakeOptions): Summary {
  const n = names.length
  const ids = names.map((_, i) => String(i + 1))
  const track = names.map(() => [lives])
  const out = names.map(() => -1) // manche d'élimination (-1 : encore en jeu)
  const st = names.map(() => ({ roundsPlayed: 0, perfectRounds: 0, livesLost: 0, biggestLoss: 0, streak: 0, bestPerfectStreak: 0, tricksWon: 0, announced: 0, zeroBids: 0, zeroBidsMade: 0 }))
  const columns: Summary['columns'] = [{ label: 'Départ', cards: null }]

  let round = 0
  const alive = () => ids.map((_, i) => i).filter((i) => track[i]!.at(-1)! > 0)
  while (alive().length > 1 && round < 20) {
    round++
    const cards = 5 - ((round - 1) % 5) // 5, 4, 3, 2, 1, 5…
    columns.push({ label: `M${round}`, cards })
    const playing = alive()
    const losses = playing.map((i) => Math.min(randomLoss(), track[i]!.at(-1)!))
    // jamais tout le monde éliminé d'un coup : le mieux placé garde une vie
    if (playing.every((i, k) => track[i]!.at(-1)! - losses[k]! <= 0)) {
      const best = playing.reduce((a, b) => (track[b]!.at(-1)! > track[a]!.at(-1)! ? b : a))
      losses[playing.indexOf(best)] = track[best]!.at(-1)! - 1
    }
    let tricksLeft = cards
    ids.forEach((_, i) => {
      const k = playing.indexOf(i)
      const before = track[i]!.at(-1)!
      if (k < 0) { track[i]!.push(before); return }
      const loss = losses[k]!
      const s = st[i]!
      track[i]!.push(before - loss)
      s.roundsPlayed++
      s.livesLost += loss
      s.biggestLoss = Math.max(s.biggestLoss, loss)
      s.streak = loss === 0 ? s.streak + 1 : 0
      s.bestPerfectStreak = Math.max(s.bestPerfectStreak, s.streak)
      if (loss === 0) s.perfectRounds++
      const won = Math.min(tricksLeft, rand(0, 2)); tricksLeft -= won; s.tricksWon += won
      s.announced++
      if (Math.random() < 0.25) { s.zeroBids++; if (loss === 0) s.zeroBidsMade++ }
      if (before - loss <= 0) out[i] = round
    })
  }

  // classement : le dernier en vie, puis du plus tard au plus tôt éliminé (ex aequo à la même manche)
  const order = ids.map((_, i) => i).sort((a, b) => (out[a] === -1 ? -1 : out[b] === -1 ? 1 : out[b]! - out[a]!))
  const rank = (i: number) => (out[i] === -1 ? 1 : 1 + order.filter((j) => out[j] === -1 || out[j]! > out[i]!).length)

  const players: SummaryPlayer[] = ids.map((id, i) => {
    const s = st[i]!
    return {
      id, name: names[i]!, rank: rank(i), isWinner: out[i] === -1, final: track[i]!.at(-1)!, lives: track[i]!,
      stats: {
        roundsPlayed: s.roundsPlayed, perfectRounds: s.perfectRounds,
        accuracy: s.roundsPlayed ? Math.round((s.perfectRounds / s.roundsPlayed) * 100) : 0,
        livesLost: s.livesLost, biggestLoss: s.biggestLoss, bestPerfectStreak: s.bestPerfectStreak,
        tricksWon: s.tricksWon, announced: s.announced, zeroBids: s.zeroBids, zeroBidsMade: s.zeroBidsMade,
      },
    }
  }).sort((a, b) => (a.rank ?? 99) - (b.rank ?? 99))

  const awards = AWARDS.flatMap((d) => {
    const best = Math.max(...players.map((p) => p.stats[d.stat]))
    if (best < d.min) return []
    return [{ key: d.key, icon: d.icon, title: d.title, text: d.text(best), playerIds: players.filter((p) => p.stats[d.stat] === best).map((p) => p.id) }]
  })

  const iWon = players.find((p) => p.id === myId)?.isWinner ?? false
  const unlocked = unlockedCount !== undefined
    ? ACHIEVEMENTS.slice(0, Math.min(ACHIEVEMENTS.length, Math.max(0, unlockedCount)))
    : [...(iWon ? [ACHIEVEMENTS[0]!] : []), ...ACHIEVEMENTS.slice(1).filter(() => Math.random() < 0.3)]
  const minutes = rand(4, 40)
  const coins = Math.min(minutes, 120)

  return {
    reason: null,
    rounds: round,
    startLives: lives,
    durationSec: minutes * 60 + rand(0, 59),
    columns,
    players,
    awards,
    unlocked: { achievements: unlocked },
    gold: { minutes, coins, bonus: pick([0, 10]), capped: Math.random() < 0.15, balance: rand(50, 2000) },
    seats: Object.fromEntries(ids.map((id, i) => [id, i])),
  }
}
