/**
 * Textures du belvédère, peintes à plat comme le château de l'accueil (aplats, pas de bruit fin) :
 * pierre d'ardoise en blocs, dalles du sol, ciel du crépuscule tout autour (une mer de nuages en
 * contrebas), fenêtre allumée de la grande tour.
 */
import type { CanvasTexture, Texture } from 'three'
import nightSkyUrl from '@/assets/images/castle/night-sky.webp'
import { seeded } from '../../math'
import { canvasTexture, mix, pixels, type Quality, type RGB } from '../../textures'

const BLOCKS = ['#7c8494', '#737b8b', '#858d9c', '#6d7484', '#7f8696']

/** Blocs de pierre en rangées décalées : un aplat par bloc, joint sombre, arête haute un peu plus claire. */
function drawStone(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const rnd = seeded(17)
  ctx.fillStyle = '#3a3f4b'
  ctx.fillRect(0, 0, w, h)
  const rows = 4, rh = h / rows, joint = Math.max(2, w / 110)
  for (let r = 0; r < rows; r++) {
    let x = -(r % 2) * w / 4
    while (x < w) {
      const bw = w / 3 * (.7 + rnd() * .6)
      const color = BLOCKS[Math.floor(rnd() * BLOCKS.length)]!
      for (const dx of [0, -w, w]) {
        ctx.fillStyle = color
        ctx.fillRect(x + dx + joint / 2, r * rh + joint / 2, bw - joint, rh - joint)
        ctx.fillStyle = 'rgba(255,255,255,.06)'
        ctx.fillRect(x + dx + joint / 2, r * rh + joint / 2, bw - joint, rh * .18)
      }
      x += bw
    }
  }
}

/** Dalles du sol, plus sombres que les murs. */
function drawFlagstones(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const rnd = seeded(43)
  ctx.fillStyle = '#2f343e'
  ctx.fillRect(0, 0, w, h)
  const rows = 3, rh = h / rows, joint = Math.max(3, w / 80)
  for (let r = 0; r < rows; r++) {
    let x = -(r % 2) * w / 5
    while (x < w) {
      const bw = w / 2.5 * (.7 + rnd() * .6)
      const v = 92 + Math.floor(rnd() * 16)
      for (const dx of [0, -w, w]) {
        ctx.fillStyle = `rgb(${v - 6}, ${v}, ${v + 12})`
        ctx.fillRect(x + dx + joint / 2, r * rh + joint / 2, bw - joint, rh - joint)
      }
      x += bw
    }
  }
}

/**
 * Ciel en projection équirectangulaire (posé sur une sphère autour de la pièce) : l'horizon est au
 * milieu de l'image. Lueur orange du couchant centrée sur u = 0,5, étoiles, longs nuages fins,
 * puis sous l'horizon une mer de nuages. Tout est (presque) périodique en largeur.
 */
function drawSky(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const rnd = seeded(7)
  const hz = h / 2
  // Bleu nuit de l'authentification (night-sky.webp) partout ; un léger orangé monte de sous
  // l'horizon tout autour, plus ou moins haut selon la direction (un peu plus fort vers u = 0,5).
  const TOP: RGB = [17, 27, 37], MID: RGB = [27, 40, 54], LOW: RGB = [38, 52, 68], GLOW: RGB = [214, 142, 86], DEEP: RGB = [14, 20, 30]
  const warmAt = (u: number) => {
    const a = u * Math.PI * 2
    const v = .55 + .15 * Math.cos(a - Math.PI) + .14 * Math.sin(a * 3 + 1.3) + .1 * Math.sin(a * 5 + .4) + .06 * Math.sin(a * 11 + 2.1)
    return Math.min(1, Math.max(.15, v))
  }
  const warm = Array.from({ length: w }, (_, x) => warmAt(x / w))
  pixels(ctx, w, h, (x, y) => {
    const k = warm[x]!
    if (y < hz) {
      const t = (hz - y) / hz // 0 à l'horizon, 1 au zénith
      const base = t > .45 ? mix(MID, TOP, Math.min(1, (t - .45) / .45)) : mix(LOW, MID, t / .45)
      // la lueur monte plus haut là où elle est forte
      const glow = Math.exp(-t / (.012 + .1 * k * k)) * (.12 + .5 * k * k)
      return mix(base, GLOW, Math.min(1, glow))
    }
    // sous l'horizon : la lueur continue un peu (elle vient de plus bas), puis la brume sombre
    const t = (y - hz) / (h - hz)
    const glow = Math.exp(-t / (.02 + .05 * k * k)) * (.12 + .5 * k * k)
    return mix(mix(LOW, DEEP, Math.min(1, t * 2.2)), GLOW, Math.min(1, glow))
  })
  // étoiles, seulement dans le haut du ciel et loin de la lueur
  for (let i = 0; i < w * .3; i++) {
    const x = rnd() * w, y = rnd() * hz * .7
    if (rnd() < warm[Math.floor(x)]! * (y / (hz * .7)) * 1.4) continue
    ctx.fillStyle = `rgba(240,232,214,${.3 + rnd() * .6})`
    const s = rnd() < .08 ? 2.2 : 1.2
    ctx.fillRect(x, y, s, s)
  }
  // nuages comme sur l'image de l'accueil : longues traînées plates et effilées, gris-bleu, la
  // tranche inférieure éclairée en orange près du couchant. Au-dessus de l'horizon quelques-unes,
  // en dessous une couche entière, plus épaisse vers le bas (plus proche).
  const streak = (cx: number, cy: number, len: number, thick: number, tilt: number, color: string, lit: number) => {
    ctx.save()
    ctx.translate(cx, cy)
    ctx.rotate(tilt)
    // fuseau : pointes fines aux deux bouts, ventre décalé vers l'avant
    const body = (t: number) => {
      ctx.beginPath()
      ctx.moveTo(-len / 2, 0)
      ctx.bezierCurveTo(-len * .2, -t * 1.2, len * .25, -t, len / 2, 0)
      ctx.bezierCurveTo(len * .2, t * .6, -len * .25, t * .5, -len / 2, 0)
      ctx.closePath()
      ctx.fill()
    }
    ctx.fillStyle = color
    body(thick)
    if (lit > 0) {
      ctx.fillStyle = `rgba(214,142,96,${.35 * lit})`
      ctx.translate(0, thick * .35)
      body(thick * .45)
    }
    ctx.restore()
  }
  const warmth = (x: number) => Math.max(0, warm[Math.min(w - 1, Math.max(0, Math.floor(x)))]! - .3) / .7
  // traînées hautes, dans le ciel
  for (let i = 0; i < 10; i++) {
    const cx = w * (.05 + rnd() * .9), cy = hz * (.35 + rnd() * .55)
    streak(cx, cy, w * (.12 + rnd() * .22), h * (.008 + rnd() * .01), (rnd() - .5) * .06, 'rgba(40,54,70,.8)', warmth(cx) * (cy / hz))
  }
  // couche sous l'horizon : rangées de traînées, de plus en plus larges et espacées vers le bas
  for (let r = 0; r < 9; r++) {
    const t = r / 8
    const y = hz + h * (.006 + t * t * .36)
    const n = Math.round(9 - t * 4)
    for (let i = 0; i < n; i++) {
      const cx = (i + rnd() * .8) / n * w
      const shade = [40 - t * 22, 54 - t * 30, 70 - t * 36].map(Math.round)
      streak(cx, y + (rnd() - .5) * h * .01, w * (.18 + rnd() * .2) * (1 + t), h * (.006 + t * .03), (rnd() - .5) * .03,
        `rgb(${shade.join(',')})`, warmth(cx) * (1 - t * .8))
    }
  }
}

/** Fenêtre en arc brisé allumée (fond transparent). */
function drawWindow(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const g = ctx.createLinearGradient(0, 0, 0, h)
  g.addColorStop(0, '#fff3c0'); g.addColorStop(1, '#f2a548')
  ctx.fillStyle = g
  ctx.beginPath()
  ctx.moveTo(0, h)
  ctx.lineTo(0, h * .45)
  ctx.quadraticCurveTo(0, h * .12, w / 2, 0)
  ctx.quadraticCurveTo(w, h * .12, w, h * .45)
  ctx.lineTo(w, h)
  ctx.closePath()
  ctx.fill()
}

/**
 * La lune du ciel de l'authentification : découpée dans night-sky.webp (centre ≈ 71 % × 19 %), fondue
 * sur les bords et peinte dans le ciel une fois l'image chargée, un peu au-dessus de l'horizon, à
 * l'opposé de la grande tour (le ciel est tourné pour que u = 0,5 tombe 0,5 rad à gauche de la tour,
 * donc la tour est vers u ≈ 0,42 et son opposé vers u ≈ 0,92). Élargie horizontalement pour compenser la projection (sinon aplatie en hauteur).
 */
export const MOON = { u: .92, elevation: .2 } // u : position sur la largeur ; elevation : 0 horizon, 1 zénith
function withMoon(texture: CanvasTexture) {
  const canvas = texture.image as HTMLCanvasElement
  const img = new Image()
  img.decoding = 'async'
  img.onload = () => {
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    const src = img.naturalWidth / 1344
    const cx = .71 * img.naturalWidth, cy = .19 * img.naturalHeight, half = 70 * src
    const tile = document.createElement('canvas')
    tile.width = tile.height = 140
    const tctx = tile.getContext('2d')
    if (!tctx) return
    tctx.drawImage(img, cx - half, cy - half, half * 2, half * 2, 0, 0, 140, 140)
    // bords fondus : seul le disque de la lune et son halo restent
    tctx.globalCompositeOperation = 'destination-in'
    const fade = tctx.createRadialGradient(70, 70, 34, 70, 70, 70)
    fade.addColorStop(0, 'rgba(0,0,0,1)'); fade.addColorStop(1, 'rgba(0,0,0,0)')
    tctx.fillStyle = fade
    tctx.fillRect(0, 0, 140, 140)
    const w = canvas.width, h = canvas.height
    const lat = MOON.elevation * Math.PI / 2 * .5 // hauteur angulaire (rad)
    const size = 170 * w / 2048
    const y = h / 2 * (1 - MOON.elevation * .5)
    ctx.drawImage(tile, MOON.u * w - size / Math.cos(lat) / 2, y - size / 2, size / Math.cos(lat), size)
    texture.needsUpdate = true
  }
  img.src = nightSkyUrl
  return texture
}

export type BelvedereTextures = { stone: Texture; flagstones: Texture; sky: Texture; window: Texture }

let shared: BelvedereTextures | null = null
let sharedQuality: Quality | null = null

/** Textures du belvédère (créées au 1er appel, recréées si la qualité change). */
export function belvedereTextures(quality: Quality = 'standard'): BelvedereTextures {
  if (shared && sharedQuality === quality) return shared
  const s = quality === 'low' ? 256 : 512
  shared = {
    stone: canvasTexture(s, s, drawStone, true),
    flagstones: canvasTexture(s, s, drawFlagstones, true),
    sky: withMoon(canvasTexture(quality === 'low' ? 1024 : 2048, quality === 'low' ? 512 : 1024, drawSky)),
    window: canvasTexture(64, 128, drawWindow),
  }
  sharedQuality = quality
  return shared
}
