/**
 * Disposition des cartes tenues en éventail (repère de l'éventail : cartes à plat, face +Y,
 * haut vers −Z). Les cartes pivotent autour d'un point situé sous leur bord bas, comme
 * lorsqu'on les tient entre le pouce et l'index.
 */
import type { Transform } from './math'

/** Distance entre le pivot (la prise) et le centre des cartes. */
const PIVOT = .2
/** Écart angulaire entre deux cartes voisines (rad) et ouverture maximale de l'éventail. */
const STEP = .26
const MAX_SPREAD = 1.1 // 7 cartes : 0,18 rad entre deux cartes (lisibles sans trop s'étaler)
/** Soulèvement maximal d'une carte survolée (m). */
export const FAN_LIFT = .065

/**
 * Place la carte `index` d'un éventail de `count` cartes.
 * @param lift soulèvement de la carte (0 = au repos, FAN_LIFT = carte survolée sortie de l'éventail)
 * @param raiseStack `true` (défaut) : la carte levée remonte dans la pile et passe au-dessus de ses
 *   voisines ; `false` : elle sort de l'éventail mais garde sa hauteur de repos, donc reste SOUS ses
 *   voisines (ordre d'empilement inchangé).
 */
export function fanSlot(index: number, count: number, lift = 0, raiseStack = true): Transform {
  const step = count > 1 ? Math.min(STEP, MAX_SPREAD / (count - 1)) : 0
  const slot = index - (count - 1) / 2
  const raised = Math.min(1, lift / FAN_LIFT)
  // la carte survolée se redresse un peu et sort de l'éventail dans son propre axe
  const angle = -slot * step * (1 - .35 * raised)
  const out = PIVOT + lift * 1.3
  return {
    position: [
      Math.sin(angle) * -out,
      slot * .0045 + (raiseStack ? lift * .4 : 0),
      PIVOT - Math.cos(angle) * out,
    ],
    rotation: [0, angle, 0],
  }
}

