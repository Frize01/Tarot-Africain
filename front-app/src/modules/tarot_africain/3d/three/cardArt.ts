/**
 * Dessin des cartes du Tarot Africain sur canvas (faces des atouts et de l'Excuse, dos).
 * Sans dépendance à three.js : utilisé par la scène 3D (textures) ET par la table 2D (images).
 */

export function makeCanvas(w: number, h: number): [HTMLCanvasElement, CanvasRenderingContext2D] {
  const c = document.createElement('canvas')
  c.width = w
  c.height = h
  return [c, c.getContext('2d')!]
}

export const CW = 256
export const CH = 372

export const GOLD = '#c9a24a'
const RED = '#7a1a1a'

function hueFor(v: number) {
  return Math.round((v / 21) * 300)
}

export function paper(ctx: CanvasRenderingContext2D) {
  const g = ctx.createRadialGradient(CW / 2, CH / 2, 30, CW / 2, CH / 2, CH * 0.7)
  g.addColorStop(0, '#fbf4e2')
  g.addColorStop(1, '#e6d3ab')
  ctx.fillStyle = g
  ctx.fillRect(0, 0, CW, CH)
  for (let i = 0; i < 1400; i++) {
    ctx.fillStyle = `rgba(90,60,25,${Math.random() * 0.06})`
    ctx.fillRect(Math.random() * CW, Math.random() * CH, 2, 2)
  }
}

export function frame(ctx: CanvasRenderingContext2D, color: string) {
  ctx.strokeStyle = color
  ctx.lineWidth = 7
  ctx.strokeRect(12, 12, CW - 24, CH - 24)
  ctx.lineWidth = 2
  ctx.strokeRect(24, 24, CW - 48, CH - 48)
}

export function corner(ctx: CanvasRenderingContext2D, text: string, color: string) {
  const draw = () => {
    ctx.fillStyle = color
    ctx.beginPath()
    ctx.roundRect(-26, -24, 52, 48, 8)
    ctx.fill()
    ctx.fillStyle = '#fff8e6'
    ctx.font = `bold ${text.length > 1 ? 32 : 36}px Georgia, serif`
    ctx.fillText(text, 0, 2)
  }
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.save(); ctx.translate(52, 54); draw(); ctx.restore()
  ctx.save(); ctx.translate(CW - 52, CH - 54); ctx.rotate(Math.PI); draw(); ctx.restore()
}

export function sun(ctx: CanvasRenderingContext2D, x: number, y: number, r: number, color: string) {
  ctx.save()
  ctx.translate(x, y)
  ctx.strokeStyle = color
  ctx.globalAlpha = 0.35
  ctx.lineWidth = 3
  for (let i = 0; i < 24; i++) {
    ctx.rotate((Math.PI * 2) / 24)
    ctx.beginPath()
    ctx.moveTo(r * 0.75, 0)
    ctx.lineTo(r * (i % 2 ? 1.0 : 1.18), 0)
    ctx.stroke()
  }
  ctx.globalAlpha = 0.18
  ctx.fillStyle = color
  ctx.beginPath(); ctx.arc(0, 0, r * 0.72, 0, Math.PI * 2); ctx.fill()
  ctx.restore()
}

function trumpFront(v: number) {
  const [c, ctx] = makeCanvas(CW, CH)
  const color = `hsl(${hueFor(v)}, 55%, 32%)`
  paper(ctx)
  frame(ctx, color)
  corner(ctx, String(v), color)
  sun(ctx, CW / 2, CH / 2 - 10, 92, color)
  ctx.fillStyle = color
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = `bold ${v > 9 ? 120 : 140}px Georgia, serif`
  ctx.fillText(String(v), CW / 2, CH / 2 - 4)
  ctx.font = 'bold 22px Georgia, serif'
  ctx.fillStyle = RED
  ctx.fillText('ATOUT', CW / 2, CH - 62)
  return c
}

// value indéfini = Excuse non jouée (★, « 0 ou 22 »).
// value = 0 ou 22 = Excuse posée → on affiche le nombre choisi pour que tout le monde le voie.
function excuseFront(value?: number) {
  const [c, ctx] = makeCanvas(CW, CH)
  const played = value != null
  const big = played ? String(value) : '★'
  paper(ctx)
  frame(ctx, GOLD)
  corner(ctx, big, RED)
  sun(ctx, CW / 2, CH / 2 - 20, 96, GOLD)
  ctx.fillStyle = RED
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = played ? 'bold 140px Georgia, serif' : '150px serif'
  ctx.fillText(big, CW / 2, CH / 2 - 20)
  ctx.font = 'bold 30px Georgia, serif'
  ctx.fillText('EXCUSE', CW / 2, CH - 84)
  ctx.font = 'bold 22px Georgia, serif'
  ctx.fillStyle = '#8a6a12'
  ctx.fillText(played ? `VAUT ${value}` : '0  ou  22', CW / 2, CH - 56)
  return c
}

/** Dos dessiné (secours tant que l'image du dos n'est pas chargée). */
function drawnBack() {
  const [c, ctx] = makeCanvas(CW, CH)
  ctx.fillStyle = '#6b1717'
  ctx.fillRect(0, 0, CW, CH)
  ctx.save()
  ctx.beginPath()
  ctx.rect(24, 24, CW - 48, CH - 48)
  ctx.clip()
  ctx.strokeStyle = 'rgba(232,196,106,0.3)'
  ctx.lineWidth = 2
  for (let i = -CH; i < CW + CH; i += 20) {
    ctx.beginPath(); ctx.moveTo(i, 0); ctx.lineTo(i + CH, CH); ctx.stroke()
    ctx.beginPath(); ctx.moveTo(i + CH, 0); ctx.lineTo(i, CH); ctx.stroke()
  }
  ctx.restore()
  frame(ctx, GOLD)
  sun(ctx, CW / 2, CH / 2, 70, '#f0cf7a')
  ctx.beginPath()
  ctx.arc(CW / 2, CH / 2, 50, 0, Math.PI * 2)
  ctx.fillStyle = '#4a0e0e'
  ctx.fill()
  ctx.strokeStyle = GOLD
  ctx.lineWidth = 4
  ctx.stroke()
  ctx.fillStyle = '#f0cf7a'
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = 'bold 38px Georgia, serif'
  ctx.fillText('TA', CW / 2, CH / 2 + 2)
  return c
}

/** Image du dos des cartes (même design qu'en 2D). */
export const BACK_IMAGE = '/tarot_card/dos.webp'

/**
 * Canvas du dos : d'abord le dos dessiné, remplacé par l'image dos.webp dès qu'elle est chargée
 * (`onReady` permet à la 3D de rafraîchir sa texture).
 */
export function backCanvas(onReady?: () => void): HTMLCanvasElement {
  const c = drawnBack()
  const img = new Image()
  img.onload = () => {
    const ctx = c.getContext('2d')!
    // « cover » : l'image remplit la carte sans être déformée
    const scale = Math.max(CW / img.width, CH / img.height)
    const w = img.width * scale
    const h = img.height * scale
    ctx.clearRect(0, 0, CW, CH)
    ctx.drawImage(img, (CW - w) / 2, (CH - h) / 2, w, h)
    onReady?.()
  }
  img.src = BACK_IMAGE
  return c
}

/** Canvas de la face d'une carte : '1'..'21', 'E' (Excuse), 'E0' / 'E22' (Excuse posée). */
export function faceCanvas(id: string): HTMLCanvasElement {
  if (id === 'E') return excuseFront()
  if (id[0] === 'E') return excuseFront(Number(id.slice(1)))
  return trumpFront(Number(id))
}

/** Face d'une carte en image (data URL, mise en cache) pour la table 2D. */
const urlCache = new Map<string, string>()
export function faceUrl(id: string): string {
  let url = urlCache.get(id)
  if (!url) {
    url = faceCanvas(id).toDataURL('image/webp', 0.9)
    urlCache.set(id, url)
  }
  return url
}
