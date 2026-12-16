/**
 * Mains procédurales : paume arrondie, doigts en trois phalanges effilées, pouce, ongles.
 * Une main est « cuite » dans une pose (une seule géométrie, couleurs de sommet) et mise en cache.
 *
 * Repère d'une main DROITE : poignet à l'origine, doigts vers −Z, paume vers −Y, pouce côté −X.
 * La main gauche est son miroir (x → −x).
 */
import { BufferGeometry, Euler, Matrix4, MeshStandardMaterial, Quaternion, SphereGeometry, Vector3 } from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { paint, taperedCapsule } from './shapes'

export type Side = -1 | 1

/** Pose d'une main : flexion des doigts (rad, par phalange), écartement, position du pouce. */
export type HandPose = {
  /** index, majeur, annulaire, auriculaire : [base, milieu, bout] */
  curl: [number, number, number][]
  /** écartement des doigts (rad, multiplié par la position du doigt) */
  spread: number
  /** pouce : rotation de la base (lacet, tangage) puis flexion des deux phalanges */
  thumb: { yaw: number; pitch: number; roll: number; curl: [number, number] }
}

export const POSES = {
  /** main posée à plat sur la table, doigts détendus */
  rest: { curl: [[.18, .2, .12], [.15, .18, .1], [.2, .22, .12], [.26, .25, .14]], spread: .08, thumb: { yaw: .55, pitch: -.15, roll: .4, curl: [.1, .15] } },
  /** tient un éventail de cartes : doigts repliés derrière, pouce tendu par-devant */
  hold: { curl: [[.12, .1, .06], [.1, .08, .05], [.14, .1, .06], [.2, .14, .08]], spread: .06, thumb: { yaw: -.25, pitch: -.65, roll: .3, curl: [.1, .15] } },
  /** tient une seule carte entre pouce et index */
  pinch: { curl: [[.5, .45, .3], [.9, .8, .5], [1.1, .9, .5], [1.2, .9, .5]], spread: .04, thumb: { yaw: .35, pitch: .5, roll: .9, curl: [.15, .2] } },
  /** poing fermé : doigts repliés à fond dans la paume, pouce rabattu par-dessus */
  fist: { curl: [[1.55, 1.75, 1.5], [1.55, 1.8, 1.55], [1.55, 1.8, 1.5], [1.6, 1.7, 1.45]], spread: .015, thumb: { yaw: .15, pitch: .35, roll: .7, curl: [.7, 1] } },
} satisfies Record<string, HandPose>
export type PoseName = keyof typeof POSES

/* Dimensions (m) */
const PALM = { w: .074, t: .026, l: .084 }
const FINGERS = [
  { x: -.026, len: [.04, .025, .021], r: .0088 },
  { x: -.009, len: [.044, .028, .022], r: .0092 },
  { x: .009, len: [.041, .026, .021], r: .0088 },
  { x: .025, len: [.032, .02, .018], r: .0078 },
]
const THUMB = { base: new Vector3(-.03, -.006, -.018), len: [.036, .03] as [number, number], r: .0105 }

const tmpM = new Matrix4()
const tmpQ = new Quaternion()
const tmpE = new Euler()
const ONE = new Vector3(1, 1, 1)

/** Phalange (capsule effilée) le long de −Z depuis l'origine, transformée par `m`. */
function segment(r0: number, r1: number, len: number, m: Matrix4) {
  const g = taperedCapsule(r0, r1, len, 12, 4)
  g.rotateX(-Math.PI / 2)
  g.applyMatrix4(m)
  return g
}

/** Construit la géométrie d'une main droite dans une pose (couleurs : peau + ongles). */
function buildHand(pose: HandPose, skin: string): BufferGeometry {
  const parts: BufferGeometry[] = []
  const nail = mixHex(skin, '#fff0ea', .45)
  const push = (g: BufferGeometry, color: string) => parts.push(paint(g.index ? g.toNonIndexed() : g, color))

  // paume (légèrement plus large côté doigts) et talon de la main
  const palm = new RoundedBoxGeometry(PALM.w, PALM.t, PALM.l, 4, .012)
  palm.translate(0, 0, -PALM.l / 2 - .004)
  push(palm, skin)
  const heel = new SphereGeometry(.03, 16, 12)
  heel.scale(1.15, .55, .9)
  heel.translate(0, -.001, -.008)
  push(heel, skin)
  // éminence du pouce
  const mound = new SphereGeometry(.022, 14, 10)
  mound.scale(.9, .7, 1.3)
  mound.translate(-.022, -.008, -.028)
  push(mound, skin)

  FINGERS.forEach((f, i) => {
    const curl = pose.curl[i]!
    const spread = (i - 1.5) * pose.spread
    // base du doigt au bord avant de la paume
    const m = new Matrix4().makeTranslation(f.x, -.002, -PALM.l + .004)
    m.multiply(tmpM.makeRotationY(-spread))
    let r = f.r
    f.len.forEach((len, k) => {
      m.multiply(tmpM.makeRotationX(-curl[k]!))
      const r1 = r * (k === 2 ? .82 : .92)
      push(segment(r, r1, len, m), skin)
      if (k === 2) {
        // ongle : petit disque aplati sur le dessus du bout du doigt
        const n = new SphereGeometry(r1 * .95, 10, 6)
        n.scale(1, .35, 1.25)
        n.translate(0, r1 * .62, -len + r1 * .2)
        n.applyMatrix4(m)
        push(n, nail)
      }
      m.multiply(tmpM.makeTranslation(0, 0, -len))
      r = r1
    })
  })

  // pouce : part vers l'avant-gauche, sous la paume
  const t = pose.thumb
  const m = new Matrix4().compose(THUMB.base, tmpQ.setFromEuler(tmpE.set(t.pitch, t.yaw + .6, t.roll, 'YXZ')), ONE)
  let r = THUMB.r
  THUMB.len.forEach((len, k) => {
    m.multiply(tmpM.makeRotationX(-t.curl[k]!))
    const r1 = r * (k === 1 ? .8 : .93)
    push(segment(r, r1, len, m), skin)
    if (k === 1) {
      const n = new SphereGeometry(r1 * .95, 10, 6)
      n.scale(1, .35, 1.2)
      n.translate(0, r1 * .62, -len + r1 * .25)
      n.applyMatrix4(m)
      push(n, nail)
    }
    m.multiply(tmpM.makeTranslation(0, 0, -len))
    r = r1
  })

  parts.forEach((p) => p.deleteAttribute('uv'))
  const merged = mergeGeometries(parts)!
  parts.forEach((p) => p.dispose())
  return merged
}

/** Inverse l'ordre des sommets des triangles (après un miroir, pour garder les faces vers l'extérieur). */
function flipWinding(g: BufferGeometry) {
  for (const attr of Object.values(g.attributes)) {
    const a = attr.array as Float32Array, s = attr.itemSize
    for (let t = 0; t + 2 < attr.count; t += 3) {
      for (let c = 0; c < s; c++) {
        const i = (t + 1) * s + c, j = (t + 2) * s + c
        const tmp = a[i]!; a[i] = a[j]!; a[j] = tmp
      }
    }
  }
}

const cache = new Map<string, BufferGeometry>()
/** Géométrie partagée d'une main (même pose + teint + côté ⇒ même objet). */
export function handGeometry(pose: PoseName, skin: string, side: Side = 1) {
  const key = `${pose}:${skin}:${side}`
  let g = cache.get(key)
  if (!g) {
    g = buildHand(POSES[pose], skin)
    // miroir : scale() retourne aussi les normales ; on remet l'ordre des sommets à l'endroit
    if (side < 0) { g.scale(-1, 1, 1); flipWinding(g) }
    cache.set(key, g)
  }
  return g
}

/** Matériau des mains (couleurs de sommet), un peu satiné. */
export const handMaterial = new MeshStandardMaterial({ vertexColors: true, roughness: .62, metalness: 0 })

function mixHex(a: string, b: string, t: number) {
  const pa = parseInt(a.slice(1), 16), pb = parseInt(b.slice(1), 16)
  const ch = (s: number) => Math.round(((pa >> s) & 255) * (1 - t) + ((pb >> s) & 255) * t)
  return `#${((ch(16) << 16) | (ch(8) << 8) | ch(0)).toString(16).padStart(6, '0')}`
}

/**
 * Position de la main qui tient un éventail, dans le repère de l'éventail (cf. fan.ts : cartes
 * face +Y, haut vers −Z, prise en (0, 0, 0.2)). La main est derrière les cartes, paume vers
 * elles, doigts à plat dirigés vers le haut de l'éventail en biais ; le pouce passe devant.
 * side −1 = main gauche (joueur local), 1 = main droite (adversaires).
 */
export function gripTransform(side: Side) {
  const q = new Quaternion().setFromAxisAngle(new Vector3(0, 1, 0), side < 0 ? -.5 : .5)
    .multiply(new Quaternion().setFromAxisAngle(new Vector3(0, 0, 1), Math.PI))
  const fingers = new Vector3(0, 0, -1).applyQuaternion(q)
  const position = new Vector3(0, 0, .13).addScaledVector(fingers, -.085).add(new Vector3(0, -.024, 0))
  return { position, quaternion: q }
}
