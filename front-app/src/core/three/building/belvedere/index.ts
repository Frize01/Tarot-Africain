/**
 * Belvédère au sommet de la petite tour du château (cf. l'image de l'accueil) : sol dallé rond,
 * parapet crénelé, 8 poteaux de pierre qui portent un grand toit pointu évasé, lanterne suspendue
 * au-dessus de la table. Tout autour, à l'air libre : le ciel du crépuscule (image peinte sur une
 * sphère) et la grande tour du château, sa couronne de lucarnes à hauteur des yeux, reliée plus bas
 * à notre tour par un pont en treillis.
 * Style de l'accueil : formes simples taillées à plat (facettes visibles), pierre peinte en aplats.
 * Repère : table au centre (origine), joueur local du côté +Z ; la grande tour est devant à droite
 * de la place 0, le couchant devant elle.
 */
import {
  BackSide, CircleGeometry, ConeGeometry, CylinderGeometry, DoubleSide, Fog, Group, Mesh, MeshBasicMaterial,
  MeshStandardMaterial, PlaneGeometry, PointLight, SphereGeometry, type BoxGeometry,
} from 'three'
import type { Quality } from '../../textures'
import { lathe, type Profile } from '../../shapes'
import { FLOOR_Y } from '../../table'
import { Batch, box } from '../kit'
import type { RoomDesign } from '../types'
import { belvedereTextures } from './textures'

const y0 = FLOOR_Y
/** Taille d'un motif de la texture de pierre, en mètres (même échelle partout). */
const STONE_M = 1.4

const R = {
  /** centre du parapet, rayon des poteaux */
  parapet: 3.55, post: 3.5,
  parapetH: .8, merlonH: .38,
  /** bas du toit (dessus des poteaux) */
  eave: y0 + 2.45,
}
const POSTS = 8
/** Toit évasé : profil [rayon, hauteur au-dessus de la sablière], du bord au sommet. */
const ROOF: Profile = [[4.5, -.15], [4.2, 0], [3.4, .45], [2.4, 1.4], [1.4, 2.9], [.6, 4.4], [.12, 5.5], [0, 5.7]]
/** direction de la grande tour, en radians depuis −Z vers +X */
const TOWER_A = Math.PI / 4
/** grande tour : sa couronne de lucarnes (top) est à peu près à hauteur des yeux des joueurs */
const TOWER = { dist: 11, radiusTop: 1.75, radiusBottom: 2.1, top: y0 + 1.1, bottom: y0 - 26 }
/** pont en treillis entre les deux tours, bien plus bas que le belvédère */
const BRIDGE_Y = y0 - 5.5

const ROOM_LIGHTS = {
  // ciel bleuté du crépuscule, sol sombre
  hemisphere: { sky: '#aab6d0', ground: '#4a4c56', intensity: 3.6 },
  // lumière chaude rasante du couchant (devant la place 0), appoint bleu venu du ciel
  key: { position: [-2, 2.2, -6] as [number, number, number], color: '#ffb47a', intensity: 3.2 },
  fill: { position: [3, 6, 4] as [number, number, number], color: '#9ab0da', intensity: 2 },
} as const

const roomFog = () => new Fog('#3a4356', 7, 30)

/** Point du cercle de rayon r dans la direction a (0 = −Z, π/2 = +X). */
const polar = (a: number, r: number): [number, number] => [Math.sin(a) * r, -Math.cos(a) * r]

/** Boîte dont les UV suivent ses dimensions : les blocs de pierre ont la même taille sur chaque face. */
function stoneBox(w: number, h: number, d: number): BoxGeometry {
  const g = box(w, h, d)
  const uv = g.getAttribute('uv')
  // faces dans l'ordre +X, −X, +Y, −Y, +Z, −Z (4 sommets chacune)
  const sizes: [number, number][] = [[d, h], [d, h], [w, d], [w, d], [w, h], [w, h]]
  for (let i = 0; i < uv.count; i++) {
    const [su, sv] = sizes[Math.floor(i / 4)]!
    uv.setXY(i, uv.getX(i) * su / STONE_M, uv.getY(i) * sv / STONE_M)
  }
  return g
}

function buildRoom(quality: Quality = 'standard') {
  const low = quality === 'low'
  const tex = belvedereTextures(quality)
  const g = new Group()
  g.name = 'Room'
  const lights: PointLight[] = []
  const stone = new Batch(new MeshStandardMaterial({ map: tex.stone, vertexColors: true, roughness: 1, flatShading: true }))
  const iron = new Batch(new MeshStandardMaterial({ vertexColors: true, roughness: .7, metalness: .3, flatShading: true }))
  const glowMat = new MeshBasicMaterial({ color: '#ffd27a', toneMapped: false })
  const slate = new MeshStandardMaterial({ color: '#2b303b', roughness: .9, flatShading: true, side: DoubleSide })
  const S = '#c8ccd6', S2 = '#b4b9c4' // teintes multipliées par la texture

  /* ---- Ciel tout autour (sans brouillard : c'est lui le lointain) ---- */
  const sky = new Mesh(new SphereGeometry(70, 48, 24), new MeshBasicMaterial({ map: tex.sky, side: BackSide, fog: false, toneMapped: false }))
  // le milieu de l'image (lueur du couchant) regarde +X ; on le tourne vers la direction `sunset`,
  // un peu à gauche de la grande tour vue de la place 0
  const sunset = TOWER_A - .5
  sky.rotation.y = Math.PI / 2 - sunset
  g.add(sky)

  /* ---- Sol dallé et mur extérieur de la tour qui descend dans les nuages ---- */
  const floorTex = tex.flagstones.clone(); floorTex.repeat.set(7.6 / 1.8, 7.6 / 1.8); floorTex.needsUpdate = true
  const floor = new Mesh(new CircleGeometry(R.parapet + .2, 40), new MeshStandardMaterial({ map: floorTex, roughness: 1, flatShading: true }))
  floor.rotation.x = -Math.PI / 2
  floor.position.y = y0
  floor.receiveShadow = true
  g.add(floor)
  const outerTex = tex.stone.clone(); outerTex.repeat.set(2 * Math.PI * 3.8 / STONE_M, 30 / STONE_M); outerTex.needsUpdate = true
  const outer = new Mesh(new CylinderGeometry(R.parapet + .18, R.parapet + .6, 30, 24, 1, true), new MeshStandardMaterial({ map: outerTex, color: S2, roughness: 1, flatShading: true }))
  outer.position.y = y0 + R.parapetH - 15
  g.add(outer)

  /* ---- Parapet crénelé ---- */
  const segs = 32
  const segLen = 2 * Math.PI * R.parapet / segs
  const postAngles = Array.from({ length: POSTS }, (_, k) => (k + .5) / POSTS * Math.PI * 2)
  for (let k = 0; k < segs; k++) {
    const a = (k + .5) / segs * Math.PI * 2
    const [x, z] = polar(a, R.parapet)
    stone.add(stoneBox(segLen + .02, R.parapetH, .36), k % 2 ? S : S2, [x, y0 + R.parapetH / 2, z], -a)
    // merlons un sur deux, pas contre les poteaux
    const nearPost = postAngles.some((p) => Math.abs(Math.atan2(Math.sin(a - p), Math.cos(a - p))) < .14)
    if (k % 2 === 0 && !nearPost) stone.add(stoneBox(segLen * .8, R.merlonH, .4), S, [x, y0 + R.parapetH + R.merlonH / 2, z], -a)
  }

  /* ---- Poteaux, sablière, chevrons, grand toit pointu évasé ---- */
  const postH = R.eave - (y0 + R.parapetH)
  for (const a of postAngles) {
    const [x, z] = polar(a, R.post)
    stone.add(stoneBox(.3, postH, .3), S, [x, y0 + R.parapetH + postH / 2, z], -a)
    stone.add(stoneBox(.4, .08, .4), S2, [x, y0 + R.parapetH + .04, z], -a) // base
    stone.add(stoneBox(.42, .1, .42), S2, [x, R.eave - .05, z], -a) // chapiteau
  }
  g.add(stone.mesh(true))
  const wood = new Batch(new MeshStandardMaterial({ vertexColors: true, roughness: .9, flatShading: true }))
  // sablière : une poutre d'un poteau à l'autre
  for (let k = 0; k < POSTS; k++) {
    const a = k / POSTS * Math.PI * 2
    const [x, z] = polar(a, R.post * Math.cos(Math.PI / POSTS))
    wood.add(box(2 * R.post * Math.sin(Math.PI / POSTS) + .3, .16, .2), '#4a3626', [x, R.eave + .08, z], -a)
  }
  if (!low) {
    // chevrons : du dessus de chaque poteau vers le haut du toit, juste sous la couverture.
    // Construits dans le plan vertical de leur poteau (+Z local = vers l'extérieur), puis tournés.
    const [r0, h0] = [R.post, .3], [r1, h1] = [.5, 4.3]
    const rafterLen = Math.hypot(r0 - r1, h1 - h0)
    for (const a of postAngles) {
      const rafter = box(.1, rafterLen, .1).rotateX(Math.atan2(r1 - r0, h1 - h0))
      const [x, z] = polar(a, (r0 + r1) / 2)
      wood.add(rafter, '#3a2a1e', [x, R.eave + (h0 + h1) / 2, z], Math.PI - a)
    }
  }
  g.add(wood.mesh(true))
  const roof = new Mesh(lathe(ROOF, 16), slate)
  roof.position.y = R.eave + .16
  const spire = new Mesh(new CylinderGeometry(.015, .04, 1.4, 4), slate)
  spire.position.y = R.eave + .16 + 5.7 + .6
  g.add(roof, spire)

  /* ---- Lanterne suspendue au-dessus de la table ---- */
  const lanternY = 1.78
  const chainTop = R.eave + .16 + 4.4
  iron.add(new CylinderGeometry(.012, .012, chainTop - (lanternY + .32), 4), '#1e2026', [0, (chainTop + lanternY + .32) / 2, 0])
  iron.add(new ConeGeometry(.17, .14, 6), '#23262d', [0, lanternY + .25, 0])
  iron.add(new CylinderGeometry(.04, .04, .06, 6), '#23262d', [0, lanternY + .34, 0])
  iron.add(new CylinderGeometry(.13, .1, .05, 6), '#23262d', [0, lanternY - .02, 0])
  for (let k = 0; k < 6; k++) {
    const a = k / 6 * Math.PI * 2
    iron.add(box(.02, .26, .02), '#23262d', [Math.sin(a) * .13, lanternY + .11, Math.cos(a) * .13])
  }
  const flame = new Mesh(new CylinderGeometry(.1, .085, .22, 6), glowMat)
  flame.position.y = lanternY + .11
  g.add(flame)
  const lantern = new PointLight('#ffc274', 9, 10, 1.3)
  lantern.position.set(0, lanternY, 0)
  lights.push(lantern)

  /* ---- Petites lanternes posées sur le parapet (lueur seulement), deux qui éclairent les côtés ---- */
  for (const a0 of postAngles) {
    const [x, z] = polar(a0 + .1, R.parapet - .05)
    const y = y0 + R.parapetH
    iron.add(new CylinderGeometry(.07, .07, .03, 6), '#23262d', [x, y + .015, z])
    iron.add(new ConeGeometry(.09, .08, 6), '#23262d', [x, y + .23, z])
    const glow = new Mesh(new CylinderGeometry(.055, .055, .16, 6), glowMat)
    glow.position.set(x, y + .11, z)
    g.add(glow)
  }
  for (const side of [-1, 1]) {
    const l = new PointLight('#ffb468', 5, 6, 1.4)
    const [x, z] = polar(side * Math.PI / 2, R.parapet - .6)
    l.position.set(x, y0 + 1.3, z)
    lights.push(l)
  }

  /* ---- La grande tour, toute proche ---- */
  const [tx, tz] = polar(TOWER_A, TOWER.dist)
  const tower = new Group()
  tower.position.set(tx, 0, tz)
  // la face « avant » de la tour (+Z local) regarde le belvédère
  tower.rotation.y = -TOWER_A
  const ts = new Batch(new MeshStandardMaterial({ map: tex.stone, vertexColors: true, roughness: 1, flatShading: true }))
  const bodyH = TOWER.top - TOWER.bottom
  const body = new CylinderGeometry(TOWER.radiusTop, TOWER.radiusBottom, bodyH, 14, 1, true)
  const buv = body.getAttribute('uv')
  for (let i = 0; i < buv.count; i++) buv.setXY(i, buv.getX(i) * 2 * Math.PI * TOWER.radiusTop / STONE_M, buv.getY(i) * bodyH / STONE_M)
  ts.add(body, '#d2d6e0', [0, (TOWER.top + TOWER.bottom) / 2, 0])
  // couronne en saillie et corbeaux pointus en dessous
  ts.add(new CylinderGeometry(TOWER.radiusTop + .45, TOWER.radiusTop + .4, .35, 14), '#9ea4b0', [0, TOWER.top + .18, 0])
  for (let k = 0; k < 14; k++) {
    const a = k / 14 * Math.PI * 2
    ts.add(new ConeGeometry(.13, .6, 4).rotateX(Math.PI), '#8f95a2', [Math.sin(a) * (TOWER.radiusTop + .2), TOWER.top - .3, Math.cos(a) * (TOWER.radiusTop + .2)], a)
  }
  // petite tourelle accolée, côté gauche (vu du belvédère), plus bas
  ts.add(new CylinderGeometry(.5, .5, 3, 8), '#a4a9b4', [-TOWER.radiusTop - .2, TOWER.top - 4.6, .5])
  tower.add(ts.mesh(true))
  const towerRoof = new Mesh(lathe([[TOWER.radiusTop + .5, 0], [TOWER.radiusTop + .1, .5], [1, 2.6], [.3, 4.6], [0, 5.3]], 14), slate)
  towerRoof.position.y = TOWER.top + .35
  const turretRoof = new Mesh(new ConeGeometry(.65, 1.6, 8), slate)
  turretRoof.position.set(-TOWER.radiusTop - .2, TOWER.top - 3.1 + .8, .5)
  const finial = new Mesh(new ConeGeometry(.18, .45, 4), slate)
  finial.position.y = TOWER.top + .35 + 5.3 + .15
  tower.add(towerRoof, turretRoof, finial)
  // lucarnes en arc brisé au pied du toit, chacune avec une fenêtre allumée
  const dormerWin = new MeshBasicMaterial({ map: tex.window, transparent: true, toneMapped: false })
  for (let k = 0; k < 5; k++) {
    const a = (k - 2) * .75
    const d = new Group()
    d.position.set(Math.sin(a) * (TOWER.radiusTop + .25), TOWER.top + .35, Math.cos(a) * (TOWER.radiusTop + .25))
    d.rotation.y = a
    const gable = new Mesh(new ConeGeometry(.5, 1.3, 4).rotateY(Math.PI / 4), slate)
    gable.position.y = .65
    gable.scale.set(1, 1, .55)
    const win = new Mesh(new PlaneGeometry(.26, .4), dormerWin)
    win.position.set(0, .35, .26)
    d.add(gable, win)
    tower.add(d)
  }
  // grande fenêtre allumée sous la couronne, et une plus petite plus bas
  const windowMat = new MeshBasicMaterial({ map: tex.window, transparent: true, toneMapped: false, fog: false })
  const facade = (a: number, y: number, w: number, h: number) => {
    const r = TOWER.radiusTop + (TOWER.radiusBottom - TOWER.radiusTop) * (TOWER.top - y) / bodyH + .02
    const win = new Mesh(new PlaneGeometry(w, h), windowMat)
    win.position.set(Math.sin(a) * r, y, Math.cos(a) * r)
    win.rotation.y = a
    tower.add(win)
  }
  facade(.25, TOWER.top - 2.4, .45, 1.5)
  if (!low) facade(.25, TOWER.top - 5.6, .22, .5)
  g.add(tower)

  /* ---- Pont en treillis entre les deux tours, en contrebas ---- */
  const r0 = R.parapet + .4, r1 = TOWER.dist - TOWER.radiusBottom + .1, len = r1 - r0
  const [mx, mz] = polar(TOWER_A, (r0 + r1) / 2)
  const rot = Math.PI / 2 - TOWER_A // axe X de la boîte le long du pont
  const perp: [number, number] = [Math.cos(TOWER_A), Math.sin(TOWER_A)]
  const T = '#24262c', bh = .7
  iron.add(box(len, .12, 1.1), T, [mx, BRIDGE_Y, mz], rot) // tablier
  for (const side of [-1, 1]) {
    const ox = perp[0] * side * .5, oz = perp[1] * side * .5
    iron.add(box(len, .08, .08), T, [mx + ox, BRIDGE_Y + bh, mz + oz], rot) // membrure haute
    const n = 6, step = len / n
    for (let i = 0; i < n; i++) {
      const [px, pz] = polar(TOWER_A, r0 + (i + .5) * step)
      // croix de Saint-André dans chaque travée
      for (const sgn of [-1, 1]) {
        const diag = box(Math.hypot(step, bh), .05, .05).rotateZ(sgn * Math.atan2(bh, step))
        iron.add(diag, T, [px + ox, BRIDGE_Y + bh / 2, pz + oz], rot)
      }
      const [qx, qz] = polar(TOWER_A, r0 + i * step)
      iron.add(box(.06, bh, .06), T, [qx + ox, BRIDGE_Y + bh / 2, qz + oz], rot)
    }
  }
  g.add(iron.mesh(true))

  lights.forEach((l) => g.add(l))
  return { group: g }
}

export const belvedere: RoomDesign = {
  id: 'belvedere',
  name: 'Le belvédère',
  fog: roomFog,
  lights: ROOM_LIGHTS,
  felt: { dark: [30, 52, 104], light: [52, 80, 142], tint: '#dbe4f8' },
  build: buildRoom,
}
