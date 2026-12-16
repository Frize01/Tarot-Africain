/**
 * Illustrations des cartes du « Dernier Verre » pour la fabrique 3D commune
 * (core/three/cards.ts → cardFactory).
 *
 * On réutilise EXACTEMENT le style du Tarot Africain (papier vieilli, double
 * cadre doré, pastilles d'angle, motif de soleil) via les helpers de
 * `tarot_africain/.../cardArt`, et surtout son VRAI dos (image `dos.webp`),
 * pour que les cartes soient identiques à celles du Tarot. Seul le symbole
 * central change (As / Dame / Roi / Joker).
 *
 * Identifiant attendu par la fabrique : `<rang>:<id unique>` (ex. `dame:c12`),
 * ou 'X…' pour le dos (carte cachée / sonde du moteur Tarot). On ne lit que le
 * préfixe <rang>.
 */
import { CanvasTexture, SRGBColorSpace, type Texture } from 'three'
import {
  CW, CH, GOLD, makeCanvas, paper, frame, corner, sun, backCanvas,
} from '@/modules/tarot_africain/3d/three/cardArt'
import { RANK_LABEL, RANK_PIP, type CardRank } from '../engine'

const RED = '#7a1a1a'

// Teinte du cadre par rang, dans le même esprit que les atouts du Tarot.
const RANK_COLOR: Record<CardRank, string> = {
  as: 'hsl(210, 55%, 32%)',   // saphir
  dame: 'hsl(350, 55%, 32%)', // rubis
  roi: 'hsl(275, 48%, 32%)',  // améthyste
  joker: GOLD,                // or
}

/** Face d'une carte, dessinée comme un atout du Tarot (cf. `trumpFront`). */
function faceCanvas(rank: CardRank): HTMLCanvasElement {
  const [c, ctx] = makeCanvas(CW, CH)
  const color = RANK_COLOR[rank]
  const pip = RANK_PIP[rank]
  const isJoker = rank === 'joker'
  const symbolColor = isJoker ? RED : color

  paper(ctx)
  frame(ctx, color)
  corner(ctx, pip, color)
  sun(ctx, CW / 2, CH / 2 - 10, 92, isJoker ? GOLD : color)

  ctx.fillStyle = symbolColor
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = isJoker ? '150px serif' : 'bold 150px Georgia, serif'
  ctx.fillText(pip, CW / 2, CH / 2 - 4)

  ctx.font = 'bold 24px Georgia, serif'
  ctx.fillStyle = RED
  ctx.fillText(RANK_LABEL[rank].toUpperCase(), CW / 2, CH - 62)
  return c
}

function toTexture(cv: HTMLCanvasElement): Texture {
  const t = new CanvasTexture(cv)
  t.colorSpace = SRGBColorSpace
  t.anisotropy = 4
  t.needsUpdate = true
  return t
}

const cache = new Map<string, Texture>()
const KNOWN_RANKS = new Set<string>(['as', 'dame', 'roi', 'joker'])

/** Fonction attendue par cardFactory : identifiant → texture.
 *  'X…' ou tout id inconnu (ex. carte sonde du moteur Tarot) = dos (image du
 *  Tarot) ; sinon le préfixe `<rang>:` donne la face. */
export function cardTexture(id: string): Texture {
  const prefix = id.startsWith('X') ? 'X' : (id.split(':')[0] ?? 'X')
  const key = KNOWN_RANKS.has(prefix) ? prefix : 'X'
  const hit = cache.get(key)
  if (hit) return hit

  if (key === 'X') {
    // Dos identique au Tarot : on rafraîchit la texture quand dos.webp est chargée.
    const tex = toTexture(backCanvas(() => { tex.needsUpdate = true }))
    cache.set(key, tex)
    return tex
  }
  const tex = toTexture(faceCanvas(key as CardRank))
  cache.set(key, tex)
  return tex
}
