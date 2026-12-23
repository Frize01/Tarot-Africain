/**
 * Apparence 2D des pièces (vue de dessus, cf. core/table2d/RoomTable2D.vue) : sol peint autour de la
 * table et couleurs du tapis, les mêmes que la pièce 3D. Fichier sans three.js : la vue 2D ne doit
 * pas le charger. Une pièce sans apparence 2D retombe sur le salon.
 */
import type { FeltColors } from '../paint'
import { belvedere2d } from './belvedere/look2d'
import { salon2d } from './salon/look2d'

export interface RoomLook2D {
  readonly felt: FeltColors
  /** Peint le sol vu de dessus sur tout l'écran (w × h en pixels CSS, le contexte est déjà mis à l'échelle). */
  paintFloor(ctx: CanvasRenderingContext2D, w: number, h: number): void
}

const LOOKS: Record<string, RoomLook2D> = { salon: salon2d, belvedere: belvedere2d }

export function getLook2D(id?: string | null): RoomLook2D {
  return (id && LOOKS[id]) || salon2d
}

/** Petite image répétable (créée une fois par clé), pour les motifs et le feutre. */
const tiles = new Map<string, HTMLCanvasElement>()
export function tile(key: string, size: number, draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void) {
  let c = tiles.get(key)
  if (!c) {
    c = document.createElement('canvas')
    c.width = c.height = size
    const ctx = c.getContext('2d')
    if (ctx) draw(ctx, size, size)
    tiles.set(key, c)
  }
  return c
}

/** Lumière chaude au centre (lampe au-dessus de la table) puis bords assombris. */
export function lampAndVignette(ctx: CanvasRenderingContext2D, w: number, h: number, warm: string) {
  const cx = w / 2, cy = h / 2, far = Math.hypot(w, h) / 2
  const lamp = ctx.createRadialGradient(cx, cy, 0, cx, cy, far * .8)
  lamp.addColorStop(0, warm)
  lamp.addColorStop(1, 'rgba(0,0,0,0)')
  ctx.fillStyle = lamp
  ctx.fillRect(0, 0, w, h)
  const v = ctx.createRadialGradient(cx, cy, far * .55, cx, cy, far)
  v.addColorStop(0, 'rgba(0,0,0,0)')
  v.addColorStop(1, 'rgba(0,0,0,.55)')
  ctx.fillStyle = v
  ctx.fillRect(0, 0, w, h)
}
