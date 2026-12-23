/**
 * Textures procédurales communes à toutes les pièces, dessinées sur canvas : bois et feutre de la
 * table, plus les outils de dessin (pixels, mix…). Les textures propres à une pièce vivent dans
 * son dossier (cf. building/<pièce>/textures.ts).
 * Chaque texture est créée une seule fois puis partagée ; le tirage aléatoire est reproductible.
 */
import { CanvasTexture, RepeatWrapping, SRGBColorSpace, type Texture } from 'three'
import { drawFelt, drawWood, type FeltColors } from './paint'

export { mix, pixels, type FeltColors, type RGB } from './paint'

export type Quality = 'low' | 'standard'

export function canvasTexture(width: number, height: number, draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void, repeat = false) {
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const ctx = canvas.getContext('2d')
  if (!ctx) throw new Error('Canvas 2D indisponible')
  draw(ctx, width, height)
  const texture = new CanvasTexture(canvas)
  texture.colorSpace = SRGBColorSpace
  texture.anisotropy = 8
  if (repeat) texture.wrapS = texture.wrapT = RepeatWrapping
  return texture
}

const felts = new Map<string, Texture>()
/** Feutre d'une autre couleur (créé une fois par couleur et par qualité). */
export function feltTexture(colors: FeltColors, quality: Quality = 'standard') {
  const key = `${colors.dark}|${colors.light}|${quality}`
  let t = felts.get(key)
  if (!t) {
    const s = quality === 'low' ? 256 : 512
    t = canvasTexture(s, s, (c, w, h) => drawFelt(c, w, h, colors.dark, colors.light), true)
    felts.set(key, t)
  }
  return t
}

/* ------------------------------------------------------------------ */
let shared: Record<string, Texture> | null = null
let sharedQuality: Quality | null = null

/** Textures partagées du mobilier commun (table) et des pièces (créées au 1er appel). */
export function sceneTextures(quality: Quality = 'standard') {
  if (shared && sharedQuality === quality) return shared as SceneTextures
  const s = quality === 'low' ? 256 : 512
  const t = {
    wood: canvasTexture(s, s, (c, w, h) => drawWood(c, w, h, [96, 54, 30], [172, 112, 66], 2), true),
    darkWood: canvasTexture(s, s, (c, w, h) => drawWood(c, w, h, [52, 28, 16], [112, 66, 38], 4), true),
    felt: canvasTexture(s, s, (c, w, h) => drawFelt(c, w, h), true),
  }
  shared = t
  sharedQuality = quality
  return t
}
export type SceneTextures = { wood: Texture; darkWood: Texture; felt: Texture }

/** Texte centré (inscriptions sur le tapis, plaques…). */
export function lettering(ctx: CanvasRenderingContext2D, text: string, x: number, y: number, size: number, color: string, maxWidth?: number) {
  ctx.fillStyle = color
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = `600 ${size}px Georgia, 'Times New Roman', serif`
  ctx.fillText(text, x, y, maxWidth)
}
