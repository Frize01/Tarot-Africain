/**
 * Belvédère vu de dessus : dalles en anneaux autour de la table, parapet de pierre en cercle et ses
 * 8 poteaux, ciel bleu nuit dans les coins (au-delà du parapet), lueur de la lanterne au centre.
 */
import { seeded } from '../../math'
import { lampAndVignette, type RoomLook2D } from '../look2d'
import { FELT } from './paint'

function paintFloor(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const rnd = seeded(29)
  const cx = w / 2, cy = h / 2
  // le parapet frôle les bords longs de l'écran : seuls les coins montrent le ciel
  const R = Math.max(w, h) / 2 * 1.04
  const P = Math.max(26, R * .05) // épaisseur du parapet

  // ciel bleu nuit (couleurs du ciel de l'authentification) et quelques traînées de nuages
  const sky = ctx.createRadialGradient(cx, cy, R * .9, cx, cy, Math.hypot(w, h) / 2)
  sky.addColorStop(0, '#1e2c3a')
  sky.addColorStop(1, '#111b25')
  ctx.fillStyle = sky
  ctx.fillRect(0, 0, w, h)
  ctx.fillStyle = 'rgba(52,68,86,.45)'
  for (let i = 0; i < 10; i++) {
    const a = rnd() * Math.PI * 2, r = R + P + rnd() * R * .3
    ctx.beginPath()
    ctx.ellipse(cx + Math.cos(a) * r, cy + Math.sin(a) * r, 40 + rnd() * 80, 4 + rnd() * 5, a + Math.PI / 2, 0, Math.PI * 2)
    ctx.fill()
  }

  // dalles en anneaux concentriques
  ctx.save()
  ctx.beginPath()
  ctx.arc(cx, cy, R - P, 0, Math.PI * 2)
  ctx.clip()
  ctx.fillStyle = '#23272f'
  ctx.fillRect(0, 0, w, h)
  const ring = 58, joint = 3
  for (let r = 0; r < R; r += ring) {
    const n = Math.max(1, Math.round(Math.PI * 2 * (r + ring / 2) / 80))
    const off = rnd() * Math.PI * 2
    for (let k = 0; k < n; k++) {
      const v = 64 + Math.floor(rnd() * 16)
      ctx.fillStyle = `rgb(${v - 6}, ${v}, ${v + 12})`
      const a0 = off + k / n * Math.PI * 2, a1 = off + (k + 1) / n * Math.PI * 2
      const gap = n > 1 ? joint / 2 / (r + ring / 2) : 0
      ctx.beginPath()
      ctx.arc(cx, cy, r + ring - joint / 2, a0 + gap, a1 - gap)
      if (r > 0) ctx.arc(cx, cy, r + joint / 2, a1 - gap, a0 + gap, true)
      else ctx.lineTo(cx, cy)
      ctx.closePath()
      ctx.fill()
    }
  }
  // ombre du parapet sur les dalles
  const shade = ctx.createRadialGradient(cx, cy, R - P - 50, cx, cy, R - P)
  shade.addColorStop(0, 'rgba(0,0,0,0)')
  shade.addColorStop(1, 'rgba(0,0,0,.45)')
  ctx.fillStyle = shade
  ctx.fillRect(0, 0, w, h)
  ctx.restore()

  // parapet : blocs de pierre en cercle, merlons (plus clairs) en alternance
  const blocks = Math.round(Math.PI * 2 * R / 64)
  for (let k = 0; k < blocks; k++) {
    const a0 = k / blocks * Math.PI * 2, a1 = (k + 1) / blocks * Math.PI * 2, gap = 2 / R
    ctx.fillStyle = k % 2 ? '#8a91a0' : '#666d7c'
    ctx.beginPath()
    ctx.arc(cx, cy, R, a0 + gap, a1 - gap)
    ctx.arc(cx, cy, R - P, a1 - gap, a0 + gap, true)
    ctx.closePath()
    ctx.fill()
  }
  // 8 poteaux de pierre contre le parapet
  for (let k = 0; k < 8; k++) {
    const a = (k + .5) / 8 * Math.PI * 2
    ctx.save()
    ctx.translate(cx + Math.cos(a) * (R - P - 14), cy + Math.sin(a) * (R - P - 14))
    ctx.rotate(a)
    ctx.fillStyle = '#4a505c'
    ctx.fillRect(-24, -24, 48, 48)
    ctx.fillStyle = '#9aa1ae'
    ctx.fillRect(-20, -20, 40, 40)
    ctx.restore()
  }

  lampAndVignette(ctx, w, h, 'rgba(255,190,110,.2)')
}

export const belvedere2d: RoomLook2D = { felt: FELT, paintFloor }
