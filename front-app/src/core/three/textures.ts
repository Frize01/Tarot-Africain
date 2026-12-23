/**
 * Textures procédurales communes à toutes les pièces, dessinées sur canvas : bois et feutre de la
 * table, plus les outils de dessin (pixels, mix…). Les textures propres à une pièce vivent dans
 * son dossier (cf. building/<pièce>/textures.ts).
 * Chaque texture est créée une seule fois puis partagée ; le tirage aléatoire est reproductible.
 */
import { CanvasTexture, RepeatWrapping, SRGBColorSpace, type Texture } from 'three'
import { fbm, seeded, valueNoise } from './math'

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

export type RGB = [number, number, number]
export const mix = (a: RGB, b: RGB, t: number): RGB => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t]

/** Remplit le canvas pixel par pixel. */
export function pixels(ctx: CanvasRenderingContext2D, w: number, h: number, shade: (x: number, y: number) => RGB) {
  const img = ctx.createImageData(w, h)
  for (let y = 0; y < h; y++) {
    for (let x = 0; x < w; x++) {
      const [r, g, b] = shade(x, y)
      const i = (y * w + x) * 4
      img.data[i] = r; img.data[i + 1] = g; img.data[i + 2] = b; img.data[i + 3] = 255
    }
  }
  ctx.putImageData(img, 0, 0)
}

/* ------------------------------------------------------------------ */
/*  Bois : veinage étiré dans le sens de la longueur (axe U)           */
/* ------------------------------------------------------------------ */
function drawWood(ctx: CanvasRenderingContext2D, w: number, h: number, dark: RGB, light: RGB, seed: number) {
  const n = valueNoise(seed, 16)
  const n2 = valueNoise(seed + 7, 32)
  pixels(ctx, w, h, (x, y) => {
    const u = x / w * 16, v = y / h * 16
    // le veinage suit des lignes ondulées : on déforme v par un bruit lent, puis anneaux serrés
    const warp = fbm(n, u * .25, v * 1.2, 3) * 6
    const ring = Math.sin((v * 2.2 + warp) * Math.PI)
    const grain = .5 + .5 * ring
    const fine = fbm(n2, u * 4, v * 12, 2)
    const t = Math.min(1, Math.max(0, grain * .55 + fine * .45))
    return mix(dark, light, t * t)
  })
}

/* ------------------------------------------------------------------ */
/*  Tapis de jeu : feutre vert, fibres fines                           */
/* ------------------------------------------------------------------ */
function drawFelt(ctx: CanvasRenderingContext2D, w: number, h: number, dark: RGB = [34, 78, 52], light: RGB = [58, 112, 78]) {
  const n = valueNoise(11, 64)
  const rnd = seeded(5)
  pixels(ctx, w, h, (x, y) => {
    const cloud = fbm(n, x / w * 64, y / h * 64, 3)
    const speck = rnd()
    const t = cloud * .6 + speck * .4
    return mix(dark, light, t)
  })
}

/** Couleur du tapis de jeu propre à une pièce (sinon feutre vert) : teintes sombre/claire des fibres + teinte du matériau. */
export type FeltColors = { dark: RGB; light: RGB; tint: string }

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
