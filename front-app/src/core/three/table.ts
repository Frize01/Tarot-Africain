/**
 * Table de jeu ovale (tapis vert, rebord en bois verni, jonc doré, deux pieds tournés)
 * et chaise des joueurs. Le dessus du tapis est à y = 0 ; le sol à FLOOR_Y.
 */
import { CircleGeometry, Group, Mesh, MeshStandardMaterial, PlaneGeometry, type BufferGeometry } from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { canvasTexture, feltTexture, lettering, sceneTextures, type FeltColors } from './textures'
import { ellipseSweep, lathe, paint, taperedCapsule, type Profile } from './shapes'

/** Hauteur du sol (le tapis de la table est à 0). */
export const FLOOR_Y = -.78
/** Demi-axes du tapis : table RONDE (tous les sièges sont équivalents, cf. places réelles). */
export const FELT = { rx: 1.42, rz: 1.42 }
/** Largeur du rebord en bois autour du tapis. */
const RIM = .21

const BRASS = '#b48a45'

function shadowed<T extends Mesh>(m: T, cast = true, receive = true): T {
  m.castShadow = cast
  m.receiveShadow = receive
  return m
}

/** Table de jeu ; `felt` : couleur du tapis propre à la pièce (sinon feutre vert). */
export function buildTable(felt?: FeltColors) {
  const { wood, darkWood } = sceneTextures()
  const g = new Group()
  g.name = 'Table'

  // tapis : disque elliptique (cercle mis à l'échelle), texture répétée
  const feltTex = (felt ? feltTexture(felt) : sceneTextures().felt).clone()
  feltTex.repeat.set(3, 3)
  feltTex.needsUpdate = true
  const top = shadowed(new Mesh(new CircleGeometry(1, 96), new MeshStandardMaterial({ map: feltTex, color: felt?.tint ?? '#9fbfa9', roughness: .97, bumpMap: feltTex, bumpScale: .4 })), false)
  top.rotation.x = -Math.PI / 2
  top.scale.set(FELT.rx, FELT.rz, 1)
  g.add(top)

  // léger creux sombre au bord du tapis (là où il rejoint le bois)
  const lip = ellipseSweep(FELT.rx, FELT.rz, [[0, .012], [-.005, .003], [-.04, .0005]], 128)
  g.add(shadowed(new Mesh(lip, new MeshStandardMaterial({ color: felt ? `rgb(${felt.dark.map((c) => Math.round(c * .55)).join(',')})` : '#1d3326', roughness: 1 })), false))

  // rebord : profil tracé dans le sens antihoraire (dessous → extérieur → dessus) pour des normales vers l'extérieur
  const rim: Profile = [
    [.02, -.075], [.12, -.08], [.18, -.07], [RIM - .005, -.045], [RIM + .004, -.015], [RIM, .012],
    [RIM - .02, .03], [RIM - .06, .038], [.1, .036], [.04, .03], [.008, .02], [0, .012],
  ]
  const rimMat = new MeshStandardMaterial({ map: wood, color: '#e2bc98', roughness: .4 })
  g.add(shadowed(new Mesh(ellipseSweep(FELT.rx, FELT.rz, rim, 160), rimMat)))

  // jonc doré sur le dessus du rebord + filet doré sur le tapis
  const brass = new MeshStandardMaterial({ color: BRASS, metalness: .8, roughness: .32 })
  const bead = (d: number, y: number, r: number) => ellipseSweep(FELT.rx, FELT.rz,
    Array.from({ length: 9 }, (_, i) => { const a = -Math.PI / 2 + i / 8 * Math.PI; return [d + Math.cos(a) * r, y + Math.sin(a) * r] as [number, number] }), 160)
  g.add(new Mesh(bead(RIM - .045, .038, .006), brass))
  g.add(new Mesh(bead(-.07, .001, .0035), brass))

  // ceinture sous le plateau et dessous
  const apron: Profile = [[.06, -.2], [.16, -.2], [.17, -.19], [.17, -.08], [.12, -.078]]
  g.add(shadowed(new Mesh(ellipseSweep(FELT.rx, FELT.rz, apron, 96), new MeshStandardMaterial({ map: darkWood, color: '#9a7a62', roughness: .5 }))))
  const under = new Mesh(new CircleGeometry(1, 64), new MeshStandardMaterial({ color: '#1a100a', roughness: 1 }))
  under.rotation.x = Math.PI / 2
  under.position.y = -.19
  under.scale.set(FELT.rx + .13, FELT.rz + .13, 1)
  g.add(under)

  // deux pieds tournés (balustres) sur un patin
  const legProfile: Profile = [
    [0, FLOOR_Y], [.34, FLOOR_Y], [.36, FLOOR_Y + .025], [.33, FLOOR_Y + .05], [.2, FLOOR_Y + .07],
    [.13, FLOOR_Y + .12], [.1, FLOOR_Y + .2], [.13, FLOOR_Y + .3], [.15, FLOOR_Y + .36], [.12, FLOOR_Y + .42],
    [.085, FLOOR_Y + .48], [.095, FLOOR_Y + .5], [.085, -.24], [.14, -.215], [.15, -.2], [0, -.2],
  ]
  const legMat = new MeshStandardMaterial({ map: darkWood, color: '#b08868', roughness: .38 })
  for (const x of [-.8, .8]) {
    const leg = shadowed(new Mesh(lathe(legProfile, 40), legMat))
    leg.position.x = x
    leg.scale.set(1, 1, 1.25)
    g.add(leg)
  }

  // inscription imprimée sur le tapis, côté opposé au joueur local
  const brand = printed(1.2, .09, (ctx, w, h) => {
    lettering(ctx, 'TAROT AFRICAIN', w / 2, h * .46, h * .42, 'rgba(214,190,128,.85)')
    ctx.strokeStyle = 'rgba(214,190,128,.6)'; ctx.lineWidth = 2
    ctx.beginPath(); ctx.moveTo(w * .06, h * .86); ctx.lineTo(w * .94, h * .86); ctx.stroke()
  })
  brand.position.set(0, .002, -.7)
  g.add(brand)
  return g
}

/** Plan imprimé posé à plat sur le tapis. */
function printed(width: number, height: number, draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void) {
  const res = 1024
  const tex = canvasTexture(res, Math.round(res * height / width), draw)
  const m = new Mesh(new PlaneGeometry(width, height), new MeshStandardMaterial({ map: tex, transparent: true, roughness: .95, depthWrite: false }))
  m.rotation.x = -Math.PI / 2
  return m
}

/* ------------------------------------------------------------------ */
/*  Chaise : assise et dossier capitonnés en cuir, pieds tournés       */
/* ------------------------------------------------------------------ */
const SEAT_H = .46
let chairGeo: BufferGeometry | null = null
const chairMat = new MeshStandardMaterial({ vertexColors: true, roughness: .55 })

const flat = (g: BufferGeometry) => (g.index ? g.toNonIndexed() : g)

function chairGeometry() {
  const LEATHER = '#5a1f1a', FRAME = '#3a2216'
  const parts: BufferGeometry[] = []
  const add = (geo: BufferGeometry, color: string, x: number, y: number, z: number, rx = 0) => {
    if (rx) geo.rotateX(rx)
    geo.translate(x, y, z)
    parts.push(paint(flat(geo), color))
  }
  // assise
  add(new RoundedBoxGeometry(.5, .07, .48, 3, .03), LEATHER, 0, SEAT_H, 0)
  add(new RoundedBoxGeometry(.52, .04, .5, 2, .015), FRAME, 0, SEAT_H - .05, 0)
  // pieds légèrement effilés
  for (const [x, z] of [[-.22, -.2], [.22, -.2], [-.22, .2], [.22, .2]] as const) {
    add(taperedCapsule(.022, .03, SEAT_H - .08, 10, 3), FRAME, x, 0, z)
  }
  // montants et dossier inclinés vers l'arrière (+Z = derrière le joueur) : rotateX positif
  // envoie le haut vers +Z, comme les montants, pour que dossier et traverse restent fixés dessus
  const tilt = .12
  for (const x of [-.22, .22]) {
    const post = taperedCapsule(.025, .022, .5, 10, 3)
    post.rotateX(tilt)
    post.translate(x, SEAT_H - .02, .22)
    parts.push(paint(flat(post), FRAME))
  }
  const back = new RoundedBoxGeometry(.42, .34, .06, 3, .025)
  back.rotateX(tilt)
  back.translate(0, SEAT_H + .3, .25)
  parts.push(paint(flat(back), LEATHER))
  const crest = new RoundedBoxGeometry(.5, .05, .05, 2, .02)
  crest.rotateX(tilt)
  crest.translate(0, SEAT_H + .49, .275)
  parts.push(paint(flat(crest), FRAME))
  // boutons du capitonnage
  for (const [x, y] of [[-.1, .22], [.1, .22], [0, .32], [-.1, .4], [.1, .4]] as const) {
    const b = new RoundedBoxGeometry(.018, .018, .01, 1, .005)
    b.rotateX(tilt)
    b.translate(x, SEAT_H + y, .25 - .033 + (y - .3) * Math.sin(tilt))
    parts.push(paint(flat(b), '#2a0d0a'))
  }
  for (const p of parts) p.deleteAttribute('uv')
  return mergeGeometries(parts)!
}

/** Chaise, origine au sol, dossier vers +Z. */
export function buildChair() {
  chairGeo ??= chairGeometry()
  const m = shadowed(new Mesh(chairGeo, chairMat))
  m.name = 'Chair'
  return m
}
