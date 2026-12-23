/** Salon vu de dessus : parquet à point de Hongrie, tapis rond sous la table, lumière chaude. */
import type { FeltColors } from '../../paint'
import { lampAndVignette, tile, type RoomLook2D } from '../look2d'
import { drawParquet, drawRug } from './paint'

/** Feutre vert du salon (couleurs par défaut du tapis 3D). */
const FELT: FeltColors = { dark: [34, 78, 52], light: [58, 112, 78], tint: '#ffffff' }

function paintFloor(ctx: CanvasRenderingContext2D, w: number, h: number) {
  const pattern = ctx.createPattern(tile('salon-parquet', 256, drawParquet), 'repeat')
  if (pattern) {
    pattern.setTransform(new DOMMatrix().scale(.7))
    ctx.fillStyle = pattern
    ctx.fillRect(0, 0, w, h)
  }
  // tapis rond (étiré en ovale) sous la table
  ctx.drawImage(tile('salon-rug', 512, drawRug), w * .02, h * .04, w * .96, h * .92)
  lampAndVignette(ctx, w, h, 'rgba(255,196,120,.16)')
}

export const salon2d: RoomLook2D = { felt: FELT, paintFloor }
