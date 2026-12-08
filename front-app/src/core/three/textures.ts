/**
 * Textures procédurales de la scène 3D, dessinées sur canvas. Seules images téléchargées : les
 * tableaux des murs latéraux (quelques dizaines de Ko, peints dans leur texture une fois chargés).
 * Chaque texture est créée une seule fois puis partagée ; le tirage aléatoire est reproductible.
 */
import { CanvasTexture, RepeatWrapping, SRGBColorSpace, type Texture } from 'three'
import { fbm, seeded, valueNoise } from './math'
import wolfUrl from '@/asset/portrait_loup.webp'
import broccoliUrl from '@/asset/nature_morte_brocoli.webp'
import ferretUrl from '@/asset/portrait_furet.webp'
import boxerUrl from '@/asset/portrait_boxer_cheval.webp'
import catUrl from '@/asset/portrait_chat_savane.webp'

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

type RGB = [number, number, number]
const mix = (a: RGB, b: RGB, t: number): RGB => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t]

/** Remplit le canvas pixel par pixel. */
function pixels(ctx: CanvasRenderingContext2D, w: number, h: number, shade: (x: number, y: number) => RGB) {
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
function drawFelt(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const n = valueNoise(11, 64)
  const rnd = seeded(5)
  pixels(ctx, w, h, (x, y) => {
    const cloud = fbm(n, x / w * 64, y / h * 64, 3)
    const speck = rnd()
    const t = cloud * .6 + speck * .4
    return mix([34, 78, 52], [58, 112, 78], t)
  })
}

/* ------------------------------------------------------------------ */
/*  Parquet à point de Hongrie (lames coupées à 45°, sens alterné)     */
/* ------------------------------------------------------------------ */
function drawParquet(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const n = valueNoise(3, 32)
  const cols = 8, W = w / cols, L = h / 3
  const tone = (c: number, r: number) => { const t = Math.sin(c * 12.9898 + r * 78.233) * 43758.5453; return t - Math.floor(t) }
  pixels(ctx, w, h, (x, y) => {
    const col = Math.floor(x / W)
    const local = x - col * W
    const shift = col % 2 === 0 ? local : W - local
    const along = y + shift
    const row = Math.floor(along / L)
    const inPlank = along - row * L
    const seam = local < 1.2 || inPlank < 1.2
    const k = tone(col, ((row % 3) + 3) % 3)
    const grain = fbm(n, x / w * 32, along / h * 3, 2)
    const base = mix([70, 38, 20], [122, 72, 38], k * .7 + grain * .3)
    return seam ? [base[0] * .45, base[1] * .45, base[2] * .45] : base
  })
}

/* ------------------------------------------------------------------ */
/*  Papier peint : rayures vert bouteille et filets dorés              */
/* ------------------------------------------------------------------ */
function drawWallpaper(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const n = valueNoise(9, 32)
  pixels(ctx, w, h, (x, y) => {
    const stripe = Math.floor(x / (w / 8)) % 2
    const base: RGB = stripe ? [28, 52, 40] : [22, 44, 34]
    const k = .9 + fbm(n, x / w * 32, y / h * 32, 2) * .2
    return [base[0] * k, base[1] * k, base[2] * k]
  })
  // filets fins entre les bandes + petits losanges (motif maison)
  ctx.strokeStyle = 'rgba(176,146,84,.35)'
  ctx.lineWidth = 1.5
  for (let i = 0; i <= 8; i++) {
    const x = i * w / 8
    ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, h); ctx.stroke()
  }
  ctx.fillStyle = 'rgba(176,146,84,.22)'
  for (let i = 0; i < 4; i++) {
    for (let j = 0; j < 4; j++) {
      const cx = (i * 2 + 1.5) * w / 8, cy = (j + .5) * h / 4
      ctx.beginPath()
      ctx.moveTo(cx, cy - 10); ctx.lineTo(cx + 6, cy); ctx.lineTo(cx, cy + 10); ctx.lineTo(cx - 6, cy)
      ctx.closePath(); ctx.fill()
    }
  }
}

/* ------------------------------------------------------------------ */
/*  Tapis rond sous la table : cercles dorés en pointillés             */
/* ------------------------------------------------------------------ */
function drawRug(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const n = valueNoise(41, 64)
  pixels(ctx, w, h, (x, y) => {
    const t = fbm(n, x / w * 64, y / h * 64, 3)
    return mix([18, 40, 32], [30, 60, 46], t)
  })
  const c = w / 2
  ctx.strokeStyle = 'rgba(196,160,92,.75)'
  ctx.lineWidth = w * .008
  for (const r of [.47, .44]) { ctx.beginPath(); ctx.arc(c, c, r * w, 0, Math.PI * 2); ctx.stroke() }
  ctx.setLineDash([w * .02, w * .025])
  ctx.lineWidth = w * .006
  ctx.beginPath(); ctx.arc(c, c, .38 * w, 0, Math.PI * 2); ctx.stroke()
  ctx.setLineDash([])
  ctx.lineWidth = w * .004
  ctx.beginPath(); ctx.arc(c, c, .33 * w, 0, Math.PI * 2); ctx.stroke()
  // franges : le bord extérieur s'assombrit
  const g = ctx.createRadialGradient(c, c, w * .4, c, c, w * .5)
  g.addColorStop(0, 'rgba(0,0,0,0)')
  g.addColorStop(1, 'rgba(0,0,0,.45)')
  ctx.fillStyle = g
  ctx.fillRect(0, 0, w, h)
}

/* ------------------------------------------------------------------ */
/*  Plafond à caissons                                                 */
/* ------------------------------------------------------------------ */
function drawCeiling(ctx: CanvasRenderingContext2D, w: number, h: number) {
  ctx.fillStyle = '#2b2620'
  ctx.fillRect(0, 0, w, h)
  const m = w * .08
  const g = ctx.createLinearGradient(m, m, w - m, h - m)
  g.addColorStop(0, '#3a332a'); g.addColorStop(1, '#2f2922')
  ctx.fillStyle = g
  ctx.fillRect(m, m, w - 2 * m, h - 2 * m)
  ctx.strokeStyle = 'rgba(0,0,0,.5)'; ctx.lineWidth = 3
  ctx.strokeRect(m, m, w - 2 * m, h - 2 * m)
  ctx.strokeStyle = 'rgba(190,160,110,.18)'; ctx.lineWidth = 2
  ctx.strokeRect(m + 6, m + 6, w - 2 * m - 12, h - 2 * m - 12)
}

/* ------------------------------------------------------------------ */
/*  Fenêtre de nuit : ciel, lune, immeubles éclairés                   */
/* ------------------------------------------------------------------ */
function drawNight(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const rnd = seeded(77)
  const sky = ctx.createLinearGradient(0, 0, 0, h)
  sky.addColorStop(0, '#060b18'); sky.addColorStop(.7, '#132038'); sky.addColorStop(1, '#22314a')
  ctx.fillStyle = sky
  ctx.fillRect(0, 0, w, h)
  for (let i = 0; i < 160; i++) {
    ctx.fillStyle = `rgba(255,255,240,${.25 + rnd() * .6})`
    const s = rnd() < .9 ? 1 : 2
    ctx.fillRect(rnd() * w, rnd() * h * .6, s, s)
  }
  // lune et halo
  const mx = w * .72, my = h * .2, mr = w * .045
  const halo = ctx.createRadialGradient(mx, my, mr, mx, my, mr * 5)
  halo.addColorStop(0, 'rgba(230,230,200,.35)'); halo.addColorStop(1, 'rgba(230,230,200,0)')
  ctx.fillStyle = halo
  ctx.fillRect(0, 0, w, h)
  ctx.fillStyle = '#ecebd8'
  ctx.beginPath(); ctx.arc(mx, my, mr, 0, Math.PI * 2); ctx.fill()
  ctx.fillStyle = 'rgba(180,180,160,.35)'
  ctx.beginPath(); ctx.arc(mx - mr * .3, my - mr * .1, mr * .25, 0, Math.PI * 2); ctx.fill()
  ctx.beginPath(); ctx.arc(mx + mr * .35, my + mr * .3, mr * .18, 0, Math.PI * 2); ctx.fill()
  // deux plans d'immeubles (le plus lointain plus clair)
  for (const [depth, color, lit] of [[.55, '#1a2436', .25], [.68, '#0c121e', .45]] as const) {
    let x = -10
    while (x < w) {
      const bw = w * (.04 + rnd() * .07)
      const top = h * (depth + rnd() * .18)
      ctx.fillStyle = color
      ctx.fillRect(x, top, bw, h - top)
      for (let wy = top + 8; wy < h - 6; wy += 11) {
        for (let wx = x + 5; wx < x + bw - 6; wx += 9) {
          if (rnd() < lit) {
            ctx.fillStyle = rnd() < .8 ? '#f2c66d' : '#fbe7b0'
            ctx.fillRect(wx, wy, 4, 5)
          }
        }
      }
      x += bw + rnd() * 6
    }
  }
}

/* ------------------------------------------------------------------ */
/*  Tranches de livres (atlas : 1 colonne = 1 style de reliure)        */
/* ------------------------------------------------------------------ */
function drawBooks(ctx: CanvasRenderingContext2D, w: number, h: number) {
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, w, h)
  const rnd = seeded(91)
  // nervures dorées en haut et en bas, titre en léger relief au milieu
  const gold = 'rgba(150,120,60,.9)'
  for (const y of [.08, .12, .88, .92]) { ctx.fillStyle = gold; ctx.fillRect(0, h * y, w, h * .012) }
  ctx.fillStyle = 'rgba(0,0,0,.18)'
  ctx.fillRect(w * .2, h * .35, w * .6, h * .3)
  ctx.fillStyle = 'rgba(160,130,70,.6)'
  for (let i = 0; i < 5; i++) ctx.fillRect(w * (.3 + rnd() * .1), h * (.4 + i * .04), w * (.2 + rnd() * .2), h * .012)
}

/* ------------------------------------------------------------------ */
/*  Tableaux (3 côte à côte) et carte ancienne                          */
/* ------------------------------------------------------------------ */
/**
 * Tableaux accrochés côte à côte, de gauche à droite : chaque cadre a le format de son image
 * (portrait 3:4, paysage 4:3) pour ne rien rogner. Hauteur commune PAINTING_H (px).
 */
const PAINTING_H = 480
type Painting = { url: string; w: number; bg: string }
/** un tableau par texture (accrochés séparément, avec du mur entre eux) */
const PAINTINGS = {
  wolf: [{ url: wolfUrl, w: 360, bg: '#2e2418' }],
  ferret: [{ url: ferretUrl, w: 360, bg: '#26301c' }],
  stillLife: [{ url: broccoliUrl, w: 640, bg: '#2a2116' }],
  boxer: [{ url: boxerUrl, w: 360, bg: '#3a3426' }],
  cat: [{ url: catUrl, w: 360, bg: '#6a5634' }],
} satisfies Record<string, Painting[]>

const widthOf = (list: Painting[]) => list.reduce((sum, p) => sum + p.w, 0)
/** largeur / hauteur de chaque tableau (pour les maillages de la pièce) */
export const PAINTINGS_ASPECT = {
  wolf: widthOf(PAINTINGS.wolf) / PAINTING_H,
  ferret: widthOf(PAINTINGS.ferret) / PAINTING_H,
  stillLife: widthOf(PAINTINGS.stillLife) / PAINTING_H,
  boxer: widthOf(PAINTINGS.boxer) / PAINTING_H,
  cat: widthOf(PAINTINGS.cat) / PAINTING_H,
}

function paintingsTexture(list: Painting[]) {
  return withPaintings(canvasTexture(widthOf(list), PAINTING_H, (ctx) => drawPaintings(ctx, list)), list)
}

/** Fond sombre + cadre doré de chaque tableau ; les images arrivent ensuite (cf. withPaintings). */
function drawPaintings(ctx: CanvasRenderingContext2D, list: Painting[]) {
  let x = 0
  for (const p of list) {
    ctx.fillStyle = p.bg; ctx.fillRect(x, 0, p.w, PAINTING_H)
    paintingFrame(ctx, x, p.w)
    x += p.w
  }
}

function paintingFrame(ctx: CanvasRenderingContext2D, x: number, w: number) {
  const b = PAINTING_H * .045
  ctx.strokeStyle = '#a07a3c'; ctx.lineWidth = b
  ctx.strokeRect(x + b / 2, b / 2, w - b, PAINTING_H - b)
  ctx.strokeStyle = '#5a3d1c'; ctx.lineWidth = b * .25
  ctx.strokeRect(x + b, b, w - b * 2, PAINTING_H - b * 2)
}

/** Peint chaque tableau dans la texture dès que son image est chargée (quelques Ko chacune). */
function withPaintings(texture: CanvasTexture, list: Painting[]) {
  const canvas = texture.image as HTMLCanvasElement
  let x = 0
  for (const p of list) {
    const at = x
    const img = new Image()
    img.decoding = 'async'
    img.onload = () => {
      const ctx = canvas.getContext('2d')
      if (!ctx) return
      // l'image a le format du cadre : elle le remplit, le cadre doré se repeint par-dessus
      ctx.drawImage(img, at, 0, p.w, PAINTING_H)
      paintingFrame(ctx, at, p.w)
      texture.needsUpdate = true
    }
    img.src = p.url
    x += p.w
  }
  return texture
}

function drawMap(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const rnd = seeded(13)
  const g = ctx.createRadialGradient(w / 2, h / 2, w * .1, w / 2, h / 2, w * .7)
  g.addColorStop(0, '#e6d3a4'); g.addColorStop(1, '#a88a55')
  ctx.fillStyle = g; ctx.fillRect(0, 0, w, h)
  ctx.strokeStyle = 'rgba(90,60,30,.25)'; ctx.lineWidth = 1
  for (let i = 1; i < 12; i++) { ctx.beginPath(); ctx.moveTo(i * w / 12, 0); ctx.lineTo(i * w / 12, h); ctx.stroke() }
  for (let i = 1; i < 8; i++) { ctx.beginPath(); ctx.moveTo(0, i * h / 8); ctx.lineTo(w, i * h / 8); ctx.stroke() }
  // côtes d'un continent imaginaire
  ctx.fillStyle = 'rgba(110,120,70,.55)'; ctx.strokeStyle = 'rgba(70,50,25,.8)'; ctx.lineWidth = 2
  for (const [cx, cy, r] of [[.3, .45, .2], [.7, .6, .14], [.62, .25, .08]] as const) {
    ctx.beginPath()
    for (let k = 0; k <= 40; k++) {
      const a = k / 40 * Math.PI * 2
      const rr = r * (.75 + rnd() * .4)
      const px = (cx + Math.cos(a) * rr) * w, py = (cy + Math.sin(a) * rr * .8) * h
      if (k === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py)
    }
    ctx.closePath(); ctx.fill(); ctx.stroke()
  }
  // route en pointillés
  ctx.setLineDash([6, 6]); ctx.strokeStyle = 'rgba(140,40,30,.8)'; ctx.lineWidth = 2.5
  ctx.beginPath(); ctx.moveTo(w * .18, h * .5); ctx.bezierCurveTo(w * .4, h * .2, w * .55, h * .8, w * .75, h * .55); ctx.stroke()
  ctx.setLineDash([])
  ctx.strokeStyle = '#3a2a18'; ctx.lineWidth = w * .02; ctx.strokeRect(0, 0, w, h)
}

/* ------------------------------------------------------------------ */
let shared: Record<string, Texture> | null = null
let sharedQuality: Quality | null = null

/** Textures partagées de la salle et du mobilier (créées au 1er appel). */
export function sceneTextures(quality: Quality = 'standard') {
  if (shared && sharedQuality === quality) return shared as SceneTextures
  const s = quality === 'low' ? 256 : 512
  const t = {
    wood: canvasTexture(s, s, (c, w, h) => drawWood(c, w, h, [96, 54, 30], [172, 112, 66], 2), true),
    darkWood: canvasTexture(s, s, (c, w, h) => drawWood(c, w, h, [52, 28, 16], [112, 66, 38], 4), true),
    felt: canvasTexture(s, s, drawFelt, true),
    parquet: canvasTexture(s, s, drawParquet, true),
    wallpaper: canvasTexture(s, s, drawWallpaper, true),
    rug: canvasTexture(s, s, drawRug),
    ceiling: canvasTexture(256, 256, drawCeiling, true),
    night: canvasTexture(s * 2, s, drawNight),
    books: canvasTexture(64, 256, drawBooks),
    wolf: paintingsTexture(PAINTINGS.wolf),
    ferret: paintingsTexture(PAINTINGS.ferret),
    stillLife: paintingsTexture(PAINTINGS.stillLife),
    boxer: paintingsTexture(PAINTINGS.boxer),
    cat: paintingsTexture(PAINTINGS.cat),
    map: canvasTexture(512, 340, drawMap),
  }
  shared = t
  sharedQuality = quality
  return t
}
export type SceneTextures = {
  wood: Texture; darkWood: Texture; felt: Texture; parquet: Texture; wallpaper: Texture; rug: Texture
  ceiling: Texture; night: Texture; books: Texture; wolf: Texture; ferret: Texture; stillLife: Texture; boxer: Texture; cat: Texture; map: Texture
}

/** Texte centré (inscriptions sur le tapis, plaques…). */
export function lettering(ctx: CanvasRenderingContext2D, text: string, x: number, y: number, size: number, color: string, maxWidth?: number) {
  ctx.fillStyle = color
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = `600 ${size}px Georgia, 'Times New Roman', serif`
  ctx.fillText(text, x, y, maxWidth)
}
