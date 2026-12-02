import * as THREE from 'three'
import { GOLD, backCanvas, faceCanvas } from './cardArt'

function makeCanvas(w: number, h: number): [HTMLCanvasElement, CanvasRenderingContext2D] {
  const c = document.createElement('canvas')
  c.width = w
  c.height = h
  return [c, c.getContext('2d')!]
}

function toTexture(canvas: HTMLCanvasElement, repeat?: [number, number]) {
  const tex = new THREE.CanvasTexture(canvas)
  tex.colorSpace = THREE.SRGBColorSpace
  tex.anisotropy = 8
  if (repeat) {
    tex.wrapS = tex.wrapT = THREE.RepeatWrapping
    tex.repeat.set(repeat[0], repeat[1])
  }
  return tex
}

/* ---------------- Cartes de tarot (dessin : cardArt.ts, commun avec la 2D) ---------------- */
const cache = new Map<string, THREE.Texture>()

export function cardTexture(id: string) {
  const key = id.startsWith('X') ? 'back' : id
  if (!cache.has(key)) {
    let tex: THREE.Texture
    if (key === 'back') {
      // dos = image dos.webp (design de la 2D), appliquée dès qu'elle est chargée
      tex = toTexture(backCanvas(() => { tex.needsUpdate = true }))
    } else {
      tex = toTexture(faceCanvas(key))
    }
    cache.set(key, tex)
  }
  return cache.get(key)!
}

/* ---------------- Tapis / bois / décor ---------------- */
export function feltTexture() {
  const S = 1024
  const [c, ctx] = makeCanvas(S, S)
  const g = ctx.createRadialGradient(S / 2, S / 2, 40, S / 2, S / 2, S / 2)
  g.addColorStop(0, '#236b46')
  g.addColorStop(0.75, '#1a5236')
  g.addColorStop(1, '#123d28')
  ctx.fillStyle = g
  ctx.fillRect(0, 0, S, S)
  for (let i = 0; i < 40000; i++) {
    ctx.fillStyle = Math.random() < 0.5 ? 'rgba(0,0,0,0.05)' : 'rgba(255,255,255,0.035)'
    ctx.fillRect(Math.random() * S, Math.random() * S, 1.5, 1.5)
  }
  // filets dorés
  ctx.strokeStyle = 'rgba(232,196,106,0.55)'
  ctx.lineWidth = 3
  ctx.beginPath(); ctx.arc(S / 2, S / 2, S * 0.43, 0, Math.PI * 2); ctx.stroke()
  ctx.lineWidth = 1.5
  ctx.beginPath(); ctx.arc(S / 2, S / 2, S * 0.415, 0, Math.PI * 2); ctx.stroke()
  ctx.strokeStyle = 'rgba(232,196,106,0.35)'
  ctx.lineWidth = 2
  ctx.beginPath(); ctx.arc(S / 2, S / 2, S * 0.17, 0, Math.PI * 2); ctx.stroke()
  return toTexture(c)
}

export function woodTexture(base = '#5e2f1a', repeat: [number, number] = [1, 1]) {
  const [c, ctx] = makeCanvas(1024, 1024)
  ctx.fillStyle = base
  ctx.fillRect(0, 0, 1024, 1024)
  for (let i = 0; i < 260; i++) {
    const y = Math.random() * 1024
    const dark = Math.random() < 0.6
    ctx.strokeStyle = dark ? `rgba(30,12,4,${Math.random() * 0.22})` : `rgba(220,150,90,${Math.random() * 0.12})`
    ctx.lineWidth = Math.random() * 3 + 0.5
    ctx.beginPath()
    ctx.moveTo(0, y)
    const amp = Math.random() * 18
    ctx.bezierCurveTo(300, y + amp, 700, y - amp, 1024, y + amp * 0.5)
    ctx.stroke()
  }
  return toTexture(c, repeat)
}

export function plankTexture(repeat: [number, number] = [7, 7]) {
  const [c, ctx] = makeCanvas(1024, 1024)
  const rows = 8
  const h = 1024 / rows
  for (let r = 0; r < rows; r++) {
    let x = -Math.random() * 400
    while (x < 1024) {
      const w = 300 + Math.random() * 300
      ctx.fillStyle = `hsl(22, 40%, ${13 + Math.random() * 7}%)`
      ctx.fillRect(x, r * h, w, h)
      for (let i = 0; i < 14; i++) {
        ctx.strokeStyle = `rgba(0,0,0,${Math.random() * 0.18})`
        ctx.lineWidth = Math.random() * 2
        const y = r * h + Math.random() * h
        ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x + w, y + (Math.random() - 0.5) * 6); ctx.stroke()
      }
      ctx.fillStyle = 'rgba(0,0,0,0.45)'
      ctx.fillRect(x, r * h, 3, h)
      x += w
    }
    ctx.fillStyle = 'rgba(0,0,0,0.5)'
    ctx.fillRect(0, r * h, 1024, 3)
  }
  return toTexture(c, repeat)
}

export function wallpaperTexture(repeat: [number, number] = [14, 1]) {
  const [c, ctx] = makeCanvas(256, 512)
  ctx.fillStyle = '#2a1410'
  ctx.fillRect(0, 0, 256, 512)
  ctx.fillStyle = '#331a14'
  ctx.fillRect(0, 0, 128, 512)
  ctx.fillStyle = 'rgba(240,200,110,0.08)'
  for (let y = 20; y < 380; y += 64) {
    ctx.beginPath(); ctx.arc(64, y, 9, 0, Math.PI * 2); ctx.fill()
    ctx.beginPath(); ctx.arc(192, y + 32, 9, 0, Math.PI * 2); ctx.fill()
  }
  ctx.fillStyle = '#4a2414'
  ctx.fillRect(0, 392, 256, 120)
  ctx.fillStyle = GOLD
  ctx.fillRect(0, 388, 256, 5)
  return toTexture(c, repeat)
}

export function dotTexture() {
  const [c, ctx] = makeCanvas(32, 32)
  const g = ctx.createRadialGradient(16, 16, 0, 16, 16, 16)
  g.addColorStop(0, 'rgba(255,255,255,1)')
  g.addColorStop(1, 'rgba(255,255,255,0)')
  ctx.fillStyle = g
  ctx.fillRect(0, 0, 32, 32)
  return new THREE.CanvasTexture(c)
}
