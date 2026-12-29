/**
 * Personnage assis à la table, assemblé à partir de formes simples (tour, capsules, sphères) :
 * corps et tenue, tête avec coiffure / chapeau / barbe / lunettes, yeux en relief (clignement,
 * regard), sourcils et bouche selon l'expression, bras guidés vers leurs mains (IK à deux os).
 *
 * Repère : origine sous le personnage au niveau du tapis (y = 0), le personnage regarde vers −Z.
 */
import {
  BufferGeometry, CatmullRomCurve3, CylinderGeometry, PlaneGeometry, TubeGeometry, Group, Mesh, type Color, type Material, MeshBasicMaterial, MeshStandardMaterial, Quaternion, SphereGeometry,
  TorusGeometry, Vector3,
} from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { SKINS, type AvatarLook, type Expression } from './characters'
import { handGeometry, handMaterial, gripTransform } from './hand'
import { lathe, paint, taperedCapsule, type Profile } from './shapes'
import { fanSlot } from './fan'
import { FLOOR_Y } from './table'
import { damp } from './math'
import { CARD, type CardObject } from './cards'
import { slamHeight, slamEnvelope, SLAM_DUR } from './firstPerson'

/** Manche à une carte : carte tenue plus grande, et main abaissée pour ne pas cacher le chiffre. */
const BLIND_SCALE = 1.6
const BLIND_HAND_DROP = .07

/* Gabarit (m) */
const HIP_Y = -.27
const NECK_Y = .275
/** centre de la tête, relatif au pivot du cou */
const HEAD_C = new Vector3(0, .12, 0)
const HEAD_R = .15
const UPPER_ARM = .2
const FOREARM = .21

/** Penché vers le centre (lean = 1), à la limite de se lever : bascule du buste (rad), bassin soulevé
 *  et avancé, allonge des mains (m) — le haut du corps passe au-dessus de la table */
const LEAN = { tilt: .6, rise: .16, slide: .1, reach: .26, inward: .25, fanZ: .2, fanY: .02, speed: 3.5 }

/** Bornes de rotation de la tête (rad) */
export const HEAD_LIMITS = { yaw: 1.1, pitchUp: .45, pitchDown: .55 }

type Part = [BufferGeometry, string]
/** or de la couronne et de la médaille (fixe : la couleur du chapeau / du cou habille le reste) */
const CROWN_GOLD = '#d9ad35'
const MEDAL_GOLD = '#d9ad35'

function flat(g: BufferGeometry) { return g.index ? g.toNonIndexed() : g }
/** Fusionne des pièces colorées en une géométrie (couleurs de sommet). */
function merge(parts: Part[]) {
  const geos = parts.map(([g, c]) => { const p = paint(flat(g), c); p.deleteAttribute('uv'); return p })
  const m = mergeGeometries(geos)!
  geos.forEach((g) => g.dispose())
  return m
}
const sphere = (r: number, sx = 1, sy = 1, sz = 1, at: [number, number, number] = [0, 0, 0], w = 20, h = 14) => {
  const g = new SphereGeometry(r, w, h)
  g.scale(sx, sy, sz)
  g.translate(...at)
  return g
}
/** Calotte sphérique (dessus d'une sphère jusqu'à l'angle `theta` depuis le pôle). */
const cap = (r: number, theta: number) => new SphereGeometry(r, 28, 12, 0, Math.PI * 2, 0, theta)
/** hauteur d'un pan de tricorne le long de sa longueur (u de −1 à 1) : haut aux pointes, creusé au milieu */
const cockedTop = (u: number, h: number, sag: number) => h * (1 - sag * (1 - u * u))
/** Pan relevé de tricorne (deux faces), couché le long de x, base à y = 0. */
function cockedWall(len: number, h: number, sag: number) {
  const front = new PlaneGeometry(len, 1, 18, 1)
  const pos = front.attributes.position!
  for (let i = 0; i < pos.count; i++) {
    const u = pos.getX(i) / (len / 2)
    pos.setY(i, pos.getY(i) > 0 ? cockedTop(u, h, sag) : 0)
  }
  front.computeVertexNormals()
  const back = front.clone().rotateY(Math.PI).translate(0, 0, -.006)
  const g = mergeGeometries([flat(front), flat(back)])!
  front.dispose(); back.dispose()
  return g
}
/** Liseré qui suit le haut d'un pan de tricorne. */
function cockedTrim(len: number, h: number, sag: number) {
  const pts: Vector3[] = []
  for (let i = 0; i <= 12; i++) { const u = i / 6 - 1; pts.push(new Vector3(u * len / 2, cockedTop(u, h, sag), -.003)) }
  return new TubeGeometry(new CatmullRomCurve3(pts), 18, .0055, 5)
}

/* ------------------------------------------------------------------ */
/*  Corps (buste, jambes, tenue)                                       */
/* ------------------------------------------------------------------ */
/** Largeur du corps selon la carrure (accentuée : .92 / 1 / 1.12 → mince / moyenne / costaud bien distincts). */
const girth = (build: number) => 1 + (build - 1) * 1.8

function bodyGeometry(def: AvatarLook, skin: string) {
  const { torso, legs } = bodyParts(def, skin)
  return { torso: merge(torso), legs: merge(legs) }
}

/** Pièces du corps : buste (avec ce qui se porte au cou, rangé à part dans `neck`) et jambes. */
function bodyParts(def: AvatarLook, skin: string) {
  const b = girth(def.build)
  const parts: Part[] = []
  const torso: Profile = [[0, -.31], [.14, -.31], [.17, -.26], [.165, -.12], [.155, 0], [.168, .08], [.172, .12], [.15, .165], [.09, .195], [.05, .205], [0, .21]]
  const t = lathe(torso, 32)
  t.scale(b, 1, .72 * (b * .5 + .5))
  parts.push([t, def.coat])
  const front = -.118 * (b * .5 + .5)
  // plastron (chemise visible dans l'encolure de la veste)
  if (def.shirt !== def.coat) {
    // encolure en V de la veste : la chemise apparaît en triangle pointe en bas
    const v = new CylinderGeometry(.072, .004, .2, 3, 1)
    v.rotateY(Math.PI).scale(1, 1, .3).translate(0, .09, front + .012)
    parts.push([v, def.shirt])
  }
  // boutons de la veste
  if (def.buttons) for (const y of [-.06, -.14, -.22]) parts.push([sphere(.011, 1, 1, .5, [0, y, front - .004], 10, 8), def.buttons])
  // col
  parts.push([new TorusGeometry(.055, .018, 8, 20).rotateX(Math.PI / 2).translate(0, .19, 0), def.shirt])
  // cou
  parts.push([taperedCapsule(.048, .045, .08, 16, 3).translate(0, .18, 0), skin])
  // ce qui se porte au cou
  const neckFrom = parts.length
  const nc = def.neckColor
  if (def.neck === 'cravate') {
    parts.push([sphere(.016, 1, .9, .7, [0, .165, front + .002]), nc])
    const tie = taperedCapsule(.013, .02, .13, 8, 2)
    tie.rotateX(Math.PI).scale(1, 1, .35).translate(0, .155, front - .002)
    parts.push([tie, nc])
  } else if (def.neck === 'noeud') {
    for (const s of [-1, 1]) parts.push([new CylinderGeometry(.002, .026, .04, 10).rotateZ(s * Math.PI / 2).scale(1, 1, .5).translate(s * .02, .165, front + .004), nc])
    parts.push([sphere(.011, 1, 1, .8, [0, .165, front - .004]), nc])
  } else if (def.neck === 'foulard') {
    parts.push([new TorusGeometry(.06, .024, 8, 20).rotateX(Math.PI / 2).translate(0, .175, -.005), nc])
    parts.push([sphere(.03, 1, 1.4, .5, [0, .135, front + .004]), nc])
  } else if (def.neck === 'collier') {
    // perles en arc sous le col, posées à la surface du torse (rayon du profil à leur hauteur)
    const depth = .72 * (b * .5 + .5)
    const radiusAt = (y: number) => y < .165 ? .172 + (y - .12) / .045 * (.15 - .172) : .15 + (y - .165) / .03 * (.09 - .15)
    for (let i = 0; i < 13; i++) {
      const u = i / 12 * 2 - 1
      const x = u * .075, y = .13 + u * u * .055
      const r = radiusAt(y)
      const z = -r * depth * Math.sqrt(Math.max(0, 1 - (x / (r * b)) ** 2)) - .004
      parts.push([sphere(.0095, 1, 1, 1, [x, y, z], 10, 8), nc])
    }
  } else if (def.neck === 'jabot') {
    // dentelle en cascade sous le col : volants de plus en plus petits
    for (let i = 0; i < 4; i++) {
      const y = .168 - i * .026, w = .036 - i * .005
      parts.push([sphere(w, 1.35, .5, .42, [0, y, front - .004 - i * .002], 18, 10), nc])
      for (const s of [-1, 1]) parts.push([sphere(w * .55, 1, .55, .45, [s * w * 1.05, y + .004, front - .002 - i * .002], 12, 8), shade(nc, .9)])
    }
  } else if (def.neck === 'medaille') {
    // ruban en V depuis le col, médaille d'or au bout
    const tip = [0, .075] as const
    for (const s of [-1, 1]) {
      const top = [s * .048, .175] as const
      const dx = tip[0] - top[0], dy = tip[1] - top[1], len = Math.hypot(dx, dy)
      const r = new CylinderGeometry(.012, .012, len, 6).scale(1, 1, .25).rotateZ(Math.atan2(-dx, dy))
      parts.push([r.translate((top[0] + tip[0]) / 2, (top[1] + tip[1]) / 2, front + .002), nc])
    }
    parts.push([new CylinderGeometry(.034, .034, .008, 28).rotateX(Math.PI / 2).translate(0, .055, front - .01), MEDAL_GOLD])
    parts.push([new TorusGeometry(.034, .004, 6, 28).translate(0, .055, front - .014), shade(MEDAL_GOLD, .8)])
    parts.push([sphere(.014, 1, 1, .35, [0, .055, front - .016], 12, 8), shade(MEDAL_GOLD, 1.15)])
  }
  const torsoParts = parts.slice()
  const neckParts = parts.slice(neckFrom)
  parts.length = 0
  // jambes (assis) : cuisses vers l'avant, tibias vers le sol, chaussures
  // pantalon : la couleur de la veste assombrie (gris anthracite sous une veste claire)
  const pants = luminance(def.coat) > .7 ? '#3a3a40' : shade(def.coat, .55)
  for (const s of [-1, 1]) {
    const thigh = taperedCapsule(.075, .065, .36, 14, 4)
    thigh.rotateX(-Math.PI / 2).translate(s * .09 * b, HIP_Y, 0)
    parts.push([thigh, pants])
    const shin = taperedCapsule(.05, .058, HIP_Y - FLOOR_Y - .06, 12, 3)
    shin.rotateX(Math.PI).translate(s * .095 * b, HIP_Y, -.37)
    parts.push([shin, pants])
    parts.push([new RoundedBoxGeometry(.09, .06, .16, 2, .025).translate(s * .095 * b, FLOOR_Y + .03, -.4), '#1d1612'])
  }
  // deux maillages : le buste peut se pencher (pivot aux hanches), les jambes restent assises
  return { torso: torsoParts, neck: neckParts, legs: parts }
}

/* ------------------------------------------------------------------ */
/*  Tête (crâne, oreilles, nez, cheveux, chapeau, barbe, lunettes)     */
/* ------------------------------------------------------------------ */
function headGeometry(def: AvatarLook, skin: string) {
  return merge(headParts(def, skin))
}

/** Morceaux de la tête : crâne, cheveux, chapeau, pilosité, lunettes (`only` : un seul, pour l'aperçu d'un cosmétique). */
type HeadPiece = 'skull' | 'hair' | 'hat' | 'facial' | 'glasses'
function headParts(def: AvatarLook, skin: string, only?: HeadPiece) {
  const parts: Part[] = []
  const want = (p: HeadPiece) => !only || only === p
  const c = HEAD_C
  const at = (x: number, y: number, z: number): [number, number, number] => [c.x + x, c.y + y, c.z + z]
  if (want('skull')) {
  parts.push([sphere(HEAD_R, 1, 1, .96, at(0, 0, 0), 48, 36), skin])
  parts.push([sphere(.122, 1.02, .82, .95, at(0, -.05, -.012), 44, 32), skin]) // joues / mâchoire
  for (const s of [-1, 1]) {
    parts.push([sphere(.034, .45, 1, .8, at(s * .148, -.005, .005)), skin])
    parts.push([sphere(.016, .4, .8, .6, at(s * .152, -.005, .002)), shade(skin, .8)])
  }
  parts.push([sphere(.025, 1, .9, 1, at(0, -.025, -.148)), shade(skin, .94)]) // nez
  }

  const hc = def.hairColor
  const hairCap = (theta: number, tilt: number, r = HEAD_R + .008) => cap(r, theta).rotateX(-tilt).translate(...at(0, .004, .006))
  if (want('hair')) switch (def.hair) {
    case 'court': parts.push([hairCap(Math.PI * .45, -.45), hc]); break
    case 'plaque':
      parts.push([hairCap(Math.PI * .44, -.5), hc])
      parts.push([sphere(.06, 1.4, .55, 1, at(.03, .115, -.07)), hc])
      break
    case 'chignon':
      parts.push([hairCap(Math.PI * .5, -.35), hc])
      parts.push([sphere(.065, 1, .9, 1, at(0, .11, .11)), hc])
      break
    case 'macarons':
      parts.push([hairCap(Math.PI * .47, -.4), hc])
      for (const s of [-1, 1]) parts.push([sphere(.068, 1, 1, 1, at(s * .125, .1, .02)), hc])
      break
    case 'afro':
      // volume rond posé sur le dessus et l'arrière du crâne, le visage reste dégagé ;
      // sous un chapeau il est tassé : seul le bas dépasse sur les côtés et la nuque
      if (def.hat === 'aucun') parts.push([cap(.205, Math.PI * .62).rotateX(.55).scale(1.05, .95, 1).translate(...at(0, .035, .045)), hc])
      else parts.push([cap(.172, Math.PI * .6).rotateX(.6).translate(...at(0, -.005, .03)), hc])
      break
    case 'long':
      parts.push([hairCap(Math.PI * .5, -.4), hc])
      parts.push([sphere(.15, 1.05, 1.3, .6, at(0, -.07, .07)), hc])
      break
    case 'chauve':
      // couronne de cheveux au-dessus des oreilles et sur l'arrière, ouverte sur le front
      // (demi-anneau d'une oreille à l'autre par l'arrière du crâne ; le visage regarde vers −Z)
      parts.push([new TorusGeometry(HEAD_R * .95, .024, 8, 28, Math.PI * .9).rotateX(Math.PI / 2).rotateY(-Math.PI * .05).translate(...at(0, .035, .015)), hc])
      break
    case 'tresses':
      // raie au milieu, deux tresses qui tombent devant les épaules (maillons alternés), un nœud au bout
      parts.push([hairCap(Math.PI * .5, -.38), hc])
      for (const s of [-1, 1]) {
        for (let i = 0; i < 7; i++) {
          const r = .03 - i * .0022
          parts.push([sphere(r, 1, 1.15, 1, at(s * (.128 + (i % 2 ? .006 : -.004)), -.03 - i * .036, .02 - i * .006), 14, 10), hc])
        }
        parts.push([sphere(.014, 1.6, .8, 1, at(s * .13, -.29, -.02), 10, 8), def.hatBand])
      }
      break
  }

  const hat = def.hatColor
  const band = def.hatBand
  if (want('hat')) switch (def.hat) {
    case 'feutre':
      parts.push([new CylinderGeometry(.24, .24, .012, 40).scale(1, 1, .92).translate(...at(0, .085, .01)), hat])
      parts.push([lathe([[.14, 0], [.135, .1], [.11, .13], [0, .118]], 32).translate(...at(0, .085, .01)), hat])
      parts.push([new CylinderGeometry(.142, .142, .03, 32, 1, true).translate(...at(0, .105, .01)), band])
      break
    case 'casquette':
      parts.push([lathe([[.15, 0], [.162, .07], [.17, .08], [0, .085]], 32).translate(...at(0, .08, .01)), hat])
      parts.push([new CylinderGeometry(.153, .153, .022, 32, 1, true).translate(...at(0, .093, .01)), band])
      parts.push([new CylinderGeometry(.12, .12, .01, 24, 1, false, Math.PI / 2, Math.PI).scale(1.1, 1, .7).rotateX(.25).translate(...at(0, .08, -.125)), '#111']); break
    case 'beret':
      parts.push([sphere(.175, 1, .32, 1, at(.02, .125, .01)).rotateZ(-.15), hat])
      parts.push([new CylinderGeometry(.006, .006, .03).translate(...at(.0, .19, .01)), hat])
      break
    case 'kufi':
      parts.push([lathe([[.14, 0], [.15, .085], [.128, .1], [0, .103]], 32).translate(...at(0, .082, .008)), hat])
      parts.push([new CylinderGeometry(.146, .146, .026, 32, 1, true).translate(...at(0, .097, .008)), band])
      break
    case 'hautdeforme':
      // large bord légèrement relevé, haute calotte droite un peu évasée, ruban
      parts.push([lathe([[.0, -.004], [.2, -.004], [.228, .006], [.23, .012], [.2, .008], [0, .008]], 40).scale(1, 1, .92).translate(...at(0, .085, .01)), hat])
      parts.push([lathe([[.128, 0], [.126, .12], [.134, .2], [.128, .206], [0, .206]], 32).translate(...at(0, .085, .01)), hat])
      parts.push([new CylinderGeometry(.1285, .1275, .035, 32, 1, true).translate(...at(0, .108, .01)), band])
      break
    case 'toque':
      parts.push([new CylinderGeometry(.152, .142, .09, 32, 1, true).translate(...at(0, .127, .008)), hat])
      parts.push([sphere(.17, 1, .7, 1, at(0, .217, .008)), hat])
      break
    case 'melon':
      // calotte ronde, bord court roulé, ruban
      parts.push([cap(.15, Math.PI * .5).scale(1, .92, .95).translate(...at(0, .082, .01)), hat])
      parts.push([new CylinderGeometry(.2, .2, .008, 40).scale(1, 1, .9).translate(...at(0, .084, .01)), hat])
      parts.push([new TorusGeometry(.198, .009, 8, 40).rotateX(Math.PI / 2).scale(1, 1, .9).translate(...at(0, .09, .01)), hat])
      parts.push([new CylinderGeometry(.151, .149, .026, 32, 1, true).scale(1, 1, .95).translate(...at(0, .097, .01)), band])
      break
    case 'tricorne': {
      // calotte ; bord relevé en trois pans qui forment un triangle (pointe vers l'avant), plus hauts
      // aux pointes et creusés au milieu, liseré de la couleur du ruban
      parts.push([lathe([[.142, 0], [.14, .085], [.12, .12], [0, .126]], 32).translate(...at(0, .085, .012)), hat])
      const R = .27, H = .1, SAG = .5, TILT = -.22
      const corners = [0, 1, 2].map((k) => [R * Math.sin(k * 2 * Math.PI / 3), -R * Math.cos(k * 2 * Math.PI / 3)] as const)
      parts.push([new CylinderGeometry(R, R, .01, 3).rotateY(Math.PI).translate(...at(0, .086, .012)), hat])
      for (let k = 0; k < 3; k++) {
        const a = corners[k]!, b = corners[(k + 1) % 3]!
        const mx = (a[0] + b[0]) / 2, mz = (a[1] + b[1]) / 2, len = Math.hypot(b[0] - a[0], b[1] - a[1]) * .98
        const yaw = Math.atan2(-mx, -mz)
        parts.push([cockedWall(len, H, SAG).rotateX(TILT).rotateY(yaw).translate(...at(mx, .088, mz + .012)), hat])
        parts.push([cockedTrim(len, H, SAG).rotateX(TILT).rotateY(yaw).translate(...at(mx, .088, mz + .012)), band])
      }
      break
    }
    case 'couronne':
      // bandeau d'or à fleurons, pierres de la couleur du ruban, velours (couleur du chapeau) dedans
      parts.push([cap(.136, Math.PI * .42).translate(...at(0, .07, .01)), hat])
      parts.push([new CylinderGeometry(.152, .148, .05, 36, 1, true).translate(...at(0, .1, .01)), CROWN_GOLD])
      parts.push([new TorusGeometry(.15, .006, 6, 36).rotateX(Math.PI / 2).translate(...at(0, .076, .01)), shade(CROWN_GOLD, .85)])
      for (let i = 0; i < 8; i++) {
        const a = i / 8 * Math.PI * 2, x = Math.sin(a) * .15, z = -Math.cos(a) * .15
        parts.push([new CylinderGeometry(0, .03, .07, 4).rotateY(a).translate(...at(x, .158, z + .01)), CROWN_GOLD])
        parts.push([sphere(.011, 1, 1, 1, at(x * 1.0, .197, z + .01), 10, 8), shade(CROWN_GOLD, 1.12)])
        if (i % 2 === 0) parts.push([sphere(.014, 1, 1, .6, at(x * 1.04, .1, z * 1.04 + .01), 12, 8), band])
      }
      break
  }

  const fc = def.hairColor
  if (!want('facial')) { /* rien */ } else if (def.beard === 'pleine' || def.beard === 'courte') {
    const r = def.beard === 'pleine' ? .132 : .126
    const beard = new SphereGeometry(r, 48, 20, 0, Math.PI * 2, Math.PI * .5, Math.PI * .4)
    beard.scale(1.02, def.beard === 'pleine' ? 1.25 : .95, .98).translate(...at(0, -.035, -.01))
    parts.push([beard, fc])
  } else if (def.beard === 'bouc') {
    parts.push([sphere(.028, 1, 1.25, .6, at(0, -.112, -.1)), fc]) // collé au menton
  } else if (def.beard === 'favoris') {
    // rouflaquettes : devant les oreilles, jusqu'au bas des joues
    for (const s of [-1, 1]) parts.push([sphere(.03, .5, 1.55, .85, at(s * .134, -.045, -.04)), fc])
  }
  if (def.mustache && want('facial')) for (const s of [-1, 1]) parts.push([sphere(.03, 1.1, .38, .6, at(s * .026, -.055, -.142)), fc])

  // lunettes : montures dorées devant les yeux (cf. buildFace pour la position des yeux)
  const GOLD = '#c9a24a'
  if (!want('glasses')) { /* rien */ } else if (def.glasses === 'rondes') {
    for (const s of [-1, 1]) parts.push([new TorusGeometry(.036, .0045, 8, 28).translate(...at(s * .05, .018, -.152)), GOLD])
    parts.push([new CylinderGeometry(.003, .003, .03, 6).rotateZ(Math.PI / 2).translate(...at(0, .026, -.156)), GOLD])
    for (const s of [-1, 1]) parts.push([new CylinderGeometry(.003, .003, .13, 6).rotateX(Math.PI / 2).translate(...at(s * .088, .02, -.085)), GOLD])
  } else if (def.glasses === 'monocle') {
    parts.push([new TorusGeometry(.037, .005, 8, 28).translate(...at(.05, .018, -.153)), GOLD])
    // chaînette qui pend vers le col
    for (let i = 0; i < 8; i++) parts.push([sphere(.003, 1, 1, 1, at(.085 + i * .004, -.02 - i * .018, -.13 + i * .006), 6, 4), GOLD])
  } else if (def.glasses === 'soleil') {
    // verres noirs bombés, monture fine
    const LENS = '#121214', FRAME = '#2a2a2e'
    for (const s of [-1, 1]) {
      parts.push([sphere(.04, 1.08, .86, .32, at(s * .051, .016, -.156), 24, 16), LENS])
      parts.push([new TorusGeometry(.04, .004, 8, 28).scale(1.08, .86, 1).translate(...at(s * .051, .016, -.158)), FRAME])
      parts.push([new CylinderGeometry(.003, .003, .13, 6).rotateX(Math.PI / 2).translate(...at(s * .094, .022, -.088)), FRAME])
    }
    parts.push([new CylinderGeometry(.003, .003, .026, 6).rotateZ(Math.PI / 2).translate(...at(0, .026, -.16)), FRAME])
  }
  return parts
}

/**
 * Aperçu d'un cosmétique seul (inventaire) : la géométrie d'un morceau du personnage, sans le reste.
 * Coordonnées du personnage (à recentrer par l'appelant).
 */
export function pieceGeometry(look: AvatarLook, piece: 'hair' | 'hat' | 'facial' | 'glasses' | 'neck' | 'torso') {
  const skin = SKINS[look.skin].base
  if (piece === 'neck' || piece === 'torso') {
    const { torso, neck } = bodyParts(look, skin)
    return merge(piece === 'neck' ? neck : torso)
  }
  return merge(headParts(look, skin, piece))
}

/* ------------------------------------------------------------------ */
/*  Visage animé : yeux, sourcils, bouches                             */
/* ------------------------------------------------------------------ */
const eyeWhite = new MeshStandardMaterial({ color: '#f7f4ec', roughness: .35 })
const pupilMat = new MeshStandardMaterial({ color: '#1b120c', roughness: .2 })
const sparkMat = new MeshBasicMaterial({ color: '#ffffff' })
const eyeGeo = new SphereGeometry(.031, 20, 14).scale(1, 1.12, .55)
const pupilGeo = new SphereGeometry(.017, 16, 10).scale(1, 1.1, .45)
const sparkGeo = new SphereGeometry(.0055, 8, 6)
const SHARED_GEOS = new Set<BufferGeometry>([eyeGeo, pupilGeo, sparkGeo])
const SHARED_MATS = new Set<Material>([eyeWhite, pupilMat, sparkMat])

function mouthGeometries(): Record<Expression, BufferGeometry> {
  const line = taperedCapsule(.0065, .0065, .036, 8, 3).rotateZ(Math.PI / 2).translate(.018, 0, 0)
  return {
    neutral: line,
    smile: new TorusGeometry(.034, .0075, 8, 20, Math.PI).rotateZ(Math.PI).translate(0, .02, 0),
    // sourire en coin, du côté de l'œil fermé
    wink: new TorusGeometry(.03, .0072, 8, 20, Math.PI * .8).rotateZ(Math.PI * 1.1).translate(.004, .016, 0),
    grumpy: new TorusGeometry(.024, .0065, 8, 16, Math.PI).translate(0, -.018, 0),
    surprised: new TorusGeometry(.016, .0075, 8, 20).scale(1, 1.25, 1),
    ko: line.clone().rotateZ(.22),
  }
}

/* ------------------------------------------------------------------ */
export class Avatar {
  readonly root = new Group()
  readonly def: AvatarLook
  /** hauteur (au-dessus du tapis) où accrocher la plaque du joueur */
  readonly labelHeight: number
  /** cible du regard (rad) : yaw > 0 = vers la gauche du personnage, pitch < 0 = vers le bas */
  target = { yaw: 0, pitch: 0 }
  /** vitesse de suivi de la cible (1/s) */
  lookSpeed = 6
  /** penché vers le centre de la table, 0 à 1 (le joueur regarde le pli de près) :
   *  buste et tête avancent, les mains glissent sur le tapis */
  lean = 0
  private leanNow = 0
  /** buste (pivot aux hanches) : porte le torse et le cou */
  private readonly spine = new Group()

  private readonly neck = new Group()
  private readonly head = new Group()
  private readonly eyes: Group[] = []
  private readonly pupils: Mesh[] = []
  private readonly koMarks = new Group()
  private readonly brows: Mesh[] = []
  private readonly mouths = new Map<Expression, Mesh>()
  private readonly bodyMat: MeshStandardMaterial
  private readonly arms: { upper: Mesh; fore: Mesh; shoulder: Vector3; side: -1 | 1 }[] = []
  private readonly restHand: Mesh
  /** main droite posée sur la table (quand elle ne tient pas de cartes) */
  private readonly restRight: Mesh
  /** éventail tenu dans la main droite (les cartes en sont les enfants) */
  readonly fan = new Group()
  private readonly gripHand: Mesh
  private look = { yaw: 0, pitch: 0 }
  private mood: Expression
  private alive = true
  private blinkAt = performance.now() + 1500 + Math.random() * 3000
  private phase = Math.random() * 10
  /** Horodatage du coup de poing sur la table (−1 = aucun en cours). */
  private slamAt = -1
  /** teint (pour reconstruire la main en poing pendant la dénonce) */
  private readonly skinHex: string

  constructor(look: AvatarLook) {
    this.def = look
    const def = look
    const skinHex = SKINS[look.skin].base
    this.skinHex = skinHex
    this.mood = def.mood
    this.bodyMat = new MeshStandardMaterial({ vertexColors: true, roughness: .72 })
    this.root.name = 'Avatar'

    const geos = bodyGeometry(def, skinHex)
    const legs = new Mesh(geos.legs, this.bodyMat)
    const torso = new Mesh(geos.torso, this.bodyMat)
    for (const m of [legs, torso]) { m.castShadow = true; m.receiveShadow = true }
    this.spine.position.set(0, HIP_Y, 0)
    torso.position.set(0, -HIP_Y, 0)
    this.spine.add(torso)
    this.root.add(legs, this.spine)

    // cou et tête (pivots séparés : le cou prend 40 % de la rotation, la tête le reste)
    this.neck.position.set(0, .2 - HIP_Y, 0)
    this.neck.rotation.order = 'YXZ'
    this.head.position.set(0, NECK_Y - .2, 0)
    this.head.rotation.order = 'YXZ'
    const headMesh = new Mesh(headGeometry(def, skinHex), this.bodyMat)
    headMesh.castShadow = true
    this.head.add(headMesh)
    this.neck.add(this.head)
    this.spine.add(this.neck)
    this.buildFace(def)

    // bras : épaule fixe, coude calculé à chaque image
    const sleeve = def.coat
    const armMat = new MeshStandardMaterial({ color: sleeve, roughness: .75 })
    const cuffGeo = new CylinderGeometry(.036, .036, .03, 16).translate(0, FOREARM - .02, 0)
    for (const side of [-1, 1] as const) {
      const upper = new Mesh(taperedCapsule(.047, .04, UPPER_ARM, 14, 4), armMat)
      const foreGeo = merge([[taperedCapsule(.04, .033, FOREARM - .02, 14, 4), sleeve], [cuffGeo.clone(), def.shirt]])
      const fore = new Mesh(foreGeo, new MeshStandardMaterial({ vertexColors: true, roughness: .75 }))
      upper.castShadow = fore.castShadow = true
      this.root.add(upper, fore)
      this.arms.push({ upper, fore, shoulder: new Vector3(side * .165 * girth(def.build), .12, .01), side })
    }
    // main gauche posée sur le rebord de la table
    this.restHand = new Mesh(handGeometry('rest', skinHex, -1), handMaterial)
    this.restHand.position.set(-.2 * girth(def.build), .045, -.34)
    this.restHand.rotation.y = -.25
    this.restHand.castShadow = true
    this.restRight = new Mesh(handGeometry('rest', skinHex, 1), handMaterial)
    this.restRight.position.set(.2 * girth(def.build), .045, -.34)
    this.restRight.rotation.y = .25
    this.restRight.castShadow = true
    this.restRight.visible = false
    this.root.add(this.restRight)
    // main droite : tient l'éventail
    this.gripHand = new Mesh(handGeometry('hold', skinHex, 1), handMaterial)
    const grip = gripTransform(1)
    this.gripHand.position.copy(grip.position)
    this.gripHand.quaternion.copy(grip.quaternion)
    this.gripHand.castShadow = true
    this.fan.add(this.gripHand)
    this.fan.rotation.order = 'YXZ'
    this.fan.position.set(.13, .1, -.27)
    this.fan.rotation.set(1.2, -.25, 0)
    this.root.add(this.restHand, this.fan)

    const hatH = { aucun: 0, feutre: .14, casquette: .1, beret: .08, kufi: .07, toque: .22, hautdeforme: .23, melon: .13, tricorne: .13, couronne: .13 }
    this.labelHeight = NECK_Y + HEAD_C.y + HEAD_R + (def.hat !== 'aucun' ? hatH[def.hat] : def.hair === 'afro' || def.hair === 'macarons' ? .06 : .02)
    this.setExpression(this.mood)
  }

  private buildFace(def: AvatarLook) {
    const c = HEAD_C
    for (const s of [-1, 1]) {
      const eye = new Group()
      eye.position.set(c.x + s * .05, c.y + .018, c.z - .128)
      const white = new Mesh(eyeGeo, eyeWhite)
      const pupil = new Mesh(pupilGeo, pupilMat)
      pupil.position.z = -.0135
      const spark = new Mesh(sparkGeo, sparkMat)
      spark.position.set(.006, .008, -.02)
      eye.add(white, pupil, spark)
      this.eyes.push(eye)
      this.pupils.push(pupil)
      this.head.add(eye)
      // sourcil
      const brow = new Mesh(taperedCapsule(.0075, .0055, .042, 8, 3).rotateZ(-s * Math.PI / 2).translate(-s * .021, 0, 0),
        new MeshStandardMaterial({ color: shade(def.hairColor, .9), roughness: .8 }))
      brow.position.set(c.x + s * .05, c.y + .066, c.z - .14)
      this.brows.push(brow)
      this.head.add(brow)
      // croix des yeux « K.O. »
      for (const r of [-1, 1]) {
        const bar = new Mesh(taperedCapsule(.005, .005, .04, 6, 2).translate(0, -.02, 0), pupilMat)
        bar.rotation.z = r * Math.PI / 4
        bar.position.set(c.x + s * .05, c.y + .018, c.z - .142)
        this.koMarks.add(bar)
      }
    }
    this.koMarks.visible = false
    this.head.add(this.koMarks)
    const lip = new MeshStandardMaterial({ color: SKINS[def.skin].lip, roughness: .5 })
    const mouth = new Group()
    mouth.position.set(c.x, c.y - .066, c.z - .135)
    mouth.rotation.x = -.42
    for (const [name, geo] of Object.entries(mouthGeometries()) as [Expression, BufferGeometry][]) {
      const m = new Mesh(geo, lip)
      m.visible = false
      mouth.add(m)
      this.mouths.set(name, m)
    }
    this.head.add(mouth)
  }

  private shown: Expression | null = null

  /** Pour cadrer un aperçu (inventaire) : la tête, ou le buste (torse, cou et tête). */
  focus(part: 'head' | 'bust'): Group {
    return part === 'head' ? this.head : this.spine
  }

  setExpression(mood: Expression) {
    if (mood === this.shown) return
    this.shown = mood
    this.mood = mood
    this.mouths.forEach((m, k) => { m.visible = k === mood })
    const ko = mood === 'ko'
    this.koMarks.visible = ko
    this.eyes.forEach((e) => { e.visible = !ko })
    // sourcils : froncés (grognon), levés (surpris / content)
    this.brows.forEach((b, i) => {
      const s = i === 0 ? -1 : 1
      // clin d'œil : sourcil de l'œil fermé (côté gauche du personnage) baissé, l'autre levé
      const winkSide = mood === 'wink' ? (s === 1 ? -1 : 1) : 0
      const tilt = mood === 'grumpy' ? -.38 : mood === 'surprised' ? .15 : mood === 'smile' ? .08 : mood === 'wink' ? .1 * winkSide : 0
      b.rotation.z = s * tilt
      b.position.y = HEAD_C.y + .066 + (mood === 'surprised' ? .016 : mood === 'grumpy' ? -.006 : winkSide * -.007)
    })
  }

  setAlive(alive: boolean) {
    if (alive === this.alive) return
    this.alive = alive
    this.bodyMat.color.set(alive ? '#ffffff' : '#8a8a8a')
    // Mort nettement visible même sur un personnage personnalisé (dont la tenue/chapeau ne sont pas
    // gris, car portés par d'autres matériaux) : on affaisse le personnage sur le côté — pose sans
    // ambiguïté « éliminé », indépendante des couleurs. Base nulle, propre à cet avatar.
    this.root.rotation.z = alive ? 0 : 0.32
    this.setExpression(alive ? this.def.mood : 'ko')
  }

  /** matériaux d'origine pendant que le personnage est « éteint » (cf. setDimmed) */
  private dimmed: Map<Mesh, Material | Material[]> | null = null

  /**
   * « Éteint » (Tarot : joueur éliminé, qui ne meurt pas) : le personnage reste assis normalement mais
   * plongé dans l'ombre, comme si sa lumière s'était coupée. Ses matériaux sont remplacés par des
   * copies assombries (les matériaux partagés entre personnages ne sont pas touchés), puis rendus.
   */
  setDimmed(dim: boolean) {
    if (dim === !!this.dimmed) return
    if (dim) {
      const saved = new Map<Mesh, Material | Material[]>()
      this.root.traverse((o) => {
        const m = o as Mesh
        if (!m.isMesh || m.parent === this.fan) return
        saved.set(m, m.material)
        const darken = (mat: Material) => {
          const c = mat.clone() as Material & { color?: Color; emissive?: Color }
          c.color?.multiplyScalar(.2)
          c.emissive?.setScalar(0)
          return c
        }
        m.material = Array.isArray(m.material) ? m.material.map(darken) : darken(m.material)
      })
      this.dimmed = saved
    } else {
      this.dimmed!.forEach((orig, m) => {
        (Array.isArray(m.material) ? m.material : [m.material]).forEach((c) => c.dispose())
        m.material = orig
      })
      this.dimmed = null
    }
  }

  /** Expression par défaut du personnage (après un sourire ou une grimace). */
  get defaultExpression() { return this.def.mood }

  /** Déclenche un coup de poing sur la table (dénonce) : la main se ferme en poing, monte haut et frappe. */
  slam(now = performance.now()) {
    this.slamAt = now
    this.restHand.geometry = handGeometry('fist', this.skinHex, -1)
  }

  /**
   * Cartes tenues : disposées en éventail dans la main droite. En manche à une carte (`blind`),
   * la carte est tenue retournée à côté du visage, plus grande, pour que les autres la lisent.
   */
  holdCards(cards: CardObject[], blind: boolean, dt: number, active: boolean, t: number) {
    const n = cards.length
    this.fan.visible = n > 0
    this.restRight.visible = n === 0
    const k = damp(9, dt)
    const s = blind ? BLIND_SCALE : 1
    // carte agrandie autour de son centre : on la remonte (vers −Z, son haut) pour que la main
    // reste sur son bord bas au lieu de passer devant le chiffre
    const shift = (s - 1) * CARD.h / 2
    cards.forEach((card, i) => {
      if (card.parent !== this.fan) this.fan.attach(card)
      const slot = fanSlot(i, n)
      card.position.x += (slot.position[0] - card.position.x) * k
      card.position.y += (slot.position[1] - card.position.y) * k
      card.position.z += (slot.position[2] - shift - card.position.z) * k
      card.scale.x += (s - card.scale.x) * k; card.scale.y += (s - card.scale.y) * k; card.scale.z += (s - card.scale.z) * k
      card.rotation.x += (slot.rotation[0] - card.rotation.x) * k
      card.rotation.y += (slot.rotation[1] - card.rotation.y) * k
      card.rotation.z += ((blind ? Math.PI : 0) - card.rotation.z) * k
    })
    const bob = Math.sin(t * 1.3 + this.phase) * .004
    const lift = active && !blind ? .03 : 0
    // (main plus basse d'autant que la carte est remontée : la carte reste à côté du visage)
    const want = blind ? { x: .2, y: .3 - BLIND_HAND_DROP, z: -.2, rx: 1.45, ry: -.1 } : { x: .13, y: .1 + lift, z: -.27, rx: 1.2 - (active ? .1 : 0), ry: -.25 }
    // penché vers le pli : l'éventail suit le buste
    want.z -= LEAN.fanZ * this.leanNow
    want.y -= LEAN.fanY * this.leanNow
    this.fan.position.x += (want.x - this.fan.position.x) * k
    this.fan.position.y += (want.y + bob - this.fan.position.y) * k
    this.fan.position.z += (want.z - this.fan.position.z) * k
    this.fan.rotation.x += (want.rx - this.fan.rotation.x) * k
    this.fan.rotation.y += (want.ry - this.fan.rotation.y) * k
  }

  /** Par image : clignement, regard lissé, bras. */
  update(dt: number, now = performance.now()) {
    // clignement (paupières : l'œil s'écrase verticalement)
    let lid = 1
    if (this.alive && this.mood !== 'surprised') {
      const e = now - this.blinkAt
      if (e >= 0 && e < 140) lid = .12 + Math.abs(e / 70 - 1) * .88
      else if (e >= 140) this.blinkAt = now + 2200 + Math.random() * 3800
    }
    const lidOpen = this.mood === 'grumpy' ? .62 : this.mood === 'surprised' ? 1.12 : 1
    // clin d'œil : l'œil gauche du personnage (x > 0) reste fermé
    this.eyes.forEach((eye, i) => { eye.scale.y = this.mood === 'wink' && i === 1 ? .1 : lid * lidOpen })

    const k = damp(this.lookSpeed, Math.min(dt, .05))
    this.look.yaw += (this.target.yaw - this.look.yaw) * k
    this.look.pitch += (this.target.pitch - this.look.pitch) * k
    // penché vers le centre : le buste bascule depuis les hanches
    this.leanNow += (this.lean - this.leanNow) * damp(LEAN.speed, Math.min(dt, .05))
    const lean = this.leanNow
    const yaw = Math.max(-HEAD_LIMITS.yaw, Math.min(HEAD_LIMITS.yaw, this.look.yaw))
    // le regard reste celui demandé (par rapport à la pièce) : le cou compense la bascule du buste
    const pitch = Math.max(-HEAD_LIMITS.pitchDown, Math.min(HEAD_LIMITS.pitchUp, this.look.pitch + LEAN.tilt * lean))
    this.neck.rotation.set(pitch * .4, yaw * .4, 0)
    this.head.rotation.set(pitch * .6, yaw * .6, 0)
    // les pupilles anticipent un peu le mouvement de la tête
    const px = (this.target.yaw - this.look.yaw) * -.02, py = (this.target.pitch - this.look.pitch) * .02
    this.pupils.forEach((p) => { p.position.x = Math.max(-.008, Math.min(.008, px)); p.position.y = Math.max(-.006, Math.min(.006, py)) })

    // Coup de poing sur la table (dénonce) : la main gauche (libre, la droite tient l'éventail) se
    // ferme en poing, monte haut puis frappe sèchement le tapis.
    let slamY = 0, slamEnv = 0
    if (this.slamAt >= 0) {
      const u = (now - this.slamAt) / SLAM_DUR
      if (u >= 1) { this.slamAt = -1; this.restHand.geometry = handGeometry('rest', this.skinHex, -1) }
      else { slamY = slamHeight(u); slamEnv = slamEnvelope(u) }
    }
    // penché vers le centre : buste basculé, bassin soulevé, les mains glissent sur le tapis
    this.spine.rotation.x = -LEAN.tilt * lean
    this.spine.position.y = HIP_Y + LEAN.rise * lean
    this.spine.position.z = -LEAN.slide * lean
    const reach = LEAN.reach * lean, inward = 1 - LEAN.inward * lean
    const b = girth(this.def.build)
    this.restRight.position.set(.2 * b * inward, .045, -.34 - reach)
    this.restHand.position.x = -.2 * b * inward
    this.restHand.position.y = .045 + slamY * .4
    this.restHand.position.z = -.34 - reach + slamY * .1
    // poing basculé sur sa tranche (+90° de roulis pour la main gauche) → frappe du côté auriculaire
    this.restHand.rotation.set(slamEnv * .2, -.25, Math.PI / 2 * slamEnv)

    this.root.updateMatrixWorld()
    this.spine.updateMatrix()
    this.solveArm(this.arms[0]!, this.wristOf(this.restHand))
    this.solveArm(this.arms[1]!, this.wristOf(this.fan.visible ? this.gripHand : this.restRight))
  }

  private readonly tmp = { s: new Vector3(), a: new Vector3(), b: new Vector3(), d: new Vector3(), e: new Vector3(), pole: new Vector3(), q: new Quaternion(), up: new Vector3(0, 1, 0) }

  /** Poignet d'une main, dans le repère du personnage. */
  private wristOf(hand: Mesh) {
    return this.root.worldToLocal(hand.getWorldPosition(new Vector3()))
  }

  /** IK à deux os : place le coude (vers l'extérieur et le bas), puis oriente bras et avant-bras. */
  private solveArm(arm: { upper: Mesh; fore: Mesh; shoulder: Vector3; side: -1 | 1 }, wrist: Vector3) {
    const { d, e, pole, q, up } = this.tmp
    // épaule portée par le buste (qui peut être penché) : repère du buste → repère du personnage
    const s = this.tmp.s.copy(arm.shoulder)
    s.y -= HIP_Y
    s.applyMatrix4(this.spine.matrix)
    d.subVectors(wrist, s)
    const dist = Math.min(d.length(), UPPER_ARM + FOREARM - .002)
    d.normalize()
    const a = (UPPER_ARM * UPPER_ARM - FOREARM * FOREARM + dist * dist) / (2 * dist)
    const h = Math.sqrt(Math.max(0, UPPER_ARM * UPPER_ARM - a * a))
    // direction du coude : vers l'extérieur et le bas, orthogonale au segment épaule → poignet
    pole.set(arm.side * .8, -1, .35)
    pole.addScaledVector(d, -pole.dot(d)).normalize()
    e.copy(s).addScaledVector(d, a).addScaledVector(pole, h)
    arm.upper.position.copy(s)
    arm.upper.quaternion.copy(q.setFromUnitVectors(up, this.tmp.a.subVectors(e, s).normalize()))
    arm.fore.position.copy(e)
    arm.fore.quaternion.copy(q.setFromUnitVectors(up, this.tmp.b.subVectors(wrist, e).normalize()))
  }

  /**
   * Libère les géométries et matériaux propres à ce personnage (pas ceux partagés entre
   * personnages : yeux, mains). Utile quand on le reconstruit (miroir de personnalisation).
   */
  dispose() {
    this.setDimmed(false)
    this.root.traverse((o) => {
      const m = o as Mesh
      if (!m.isMesh) return
      if (!SHARED_GEOS.has(m.geometry) && m.material !== handMaterial) m.geometry.dispose()
      const mats = Array.isArray(m.material) ? m.material : [m.material]
      mats.forEach((mat) => { if (!SHARED_MATS.has(mat) && mat !== handMaterial) mat.dispose() })
    })
  }
}

/** Assombrit (k < 1) ou éclaircit (k > 1) une couleur hexadécimale. */
function luminance(hex: string) {
  const n = parseInt(hex.slice(1), 16)
  return (.299 * ((n >> 16) & 255) + .587 * ((n >> 8) & 255) + .114 * (n & 255)) / 255
}

function shade(hex: string, k: number) {
  const n = parseInt(hex.slice(1), 16)
  const ch = (s: number) => Math.max(0, Math.min(255, Math.round(((n >> s) & 255) * k)))
  return `#${((ch(16) << 16) | (ch(8) << 8) | ch(0)).toString(16).padStart(6, '0')}`
}
