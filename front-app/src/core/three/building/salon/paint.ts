/** Dessins du salon sans three.js (parquet, tapis rond), partagés par la 3D et la 2D. */
import { fbm, valueNoise } from '../../math'
import { mix, pixels } from '../../paint'

/* ------------------------------------------------------------------ */
/*  Parquet à point de Hongrie (lames coupées à 45°, sens alterné)     */
/* ------------------------------------------------------------------ */
export function drawParquet(ctx: CanvasRenderingContext2D, w: number, h: number) {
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
/*  Tapis rond sous la table : cercles dorés en pointillés             */
/* ------------------------------------------------------------------ */
export function drawRug(ctx: CanvasRenderingContext2D, w: number, h: number) {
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
