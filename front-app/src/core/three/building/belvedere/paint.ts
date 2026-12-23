/** Dessins du belvédère sans three.js (pierre, dalles, tapis), partagés par la 3D et la 2D. */
import { seeded } from '../../math'
import type { FeltColors } from '../../paint'

/** Tapis bleu nuit du belvédère. */
export const FELT: FeltColors = { dark: [30, 52, 104], light: [52, 80, 142], tint: '#dbe4f8' }

const BLOCKS = ['#7c8494', '#737b8b', '#858d9c', '#6d7484', '#7f8696']

/** Blocs de pierre en rangées décalées : un aplat par bloc, joint sombre, arête haute un peu plus claire. */
export function drawStone(ctx: CanvasRenderingContext2D, w: number, h: number) {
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
export function drawFlagstones(ctx: CanvasRenderingContext2D, w: number, h: number) {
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
