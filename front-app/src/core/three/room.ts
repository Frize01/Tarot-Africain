/**
 * Salon de jeu nocturne autour de la table : parquet, tapis rond, boiseries et papier peint,
 * grande fenêtre sur la ville, bibliothèques, lampes, tableaux, globe et plante.
 * La table est au centre (origine), le joueur local du côté +Z, la fenêtre au fond (−Z).
 */
import {
  BoxGeometry, CircleGeometry, Color, CylinderGeometry, DoubleSide, Fog, Group, IcosahedronGeometry, InstancedMesh,
  Matrix4, Mesh, MeshBasicMaterial, MeshStandardMaterial, PlaneGeometry, PointLight, Quaternion, SphereGeometry,
  TorusGeometry, Vector3, type BufferGeometry, type Material,
} from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { canvasTexture, PAINTINGS_ASPECT, sceneTextures, type Quality } from './textures'
import { lathe, paint, type Profile } from './shapes'
import { seeded } from './math'
import { FLOOR_Y } from './table'

/** Dimensions de la pièce (murs intérieurs). */
export const ROOM = { x: 4.4, back: -3.8, front: 3.4, ceiling: FLOOR_Y + 3.25, wainscot: .95 }
const FOG = '#120d0a'

export const roomFog = () => new Fog(FOG, 6, 14)

/** Éclairage d'ambiance de la salle (lumières principales posées par la scène). */
export const ROOM_LIGHTS = {
  hemisphere: { sky: '#d9c4a0', ground: '#2a1d14', intensity: 1.3 },
  key: { position: [-2.5, 5, 2.5] as [number, number, number], color: '#ffdcb0', intensity: 2.2 },
  fill: { position: [1, 2, -5] as [number, number, number], color: '#8fb0d0', intensity: 1.1 },
} as const

const y0 = FLOOR_Y

/** Regroupe des pièces peintes (couleurs de sommet) en un seul maillage par matériau. */
class Batch {
  private parts: BufferGeometry[] = []
  constructor(private readonly material: Material) {}
  add(geo: BufferGeometry, color: string, at: [number, number, number], rotY = 0) {
    const g = geo.index ? geo.toNonIndexed() : geo
    if (rotY) g.rotateY(rotY)
    g.translate(...at)
    this.parts.push(paint(g, color))
    return this
  }
  mesh(cast = false, receive = true) {
    // toutes les pièces doivent avoir les mêmes attributs pour être fusionnées
    if (!this.parts.every((p) => p.getAttribute('uv'))) this.parts.forEach((p) => p.deleteAttribute('uv'))
    const m = new Mesh(mergeGeometries(this.parts)!, this.material)
    m.castShadow = cast
    m.receiveShadow = receive
    return m
  }
}

const box = (w: number, h: number, d: number) => new BoxGeometry(w, h, d)

export function buildRoom(quality: Quality = 'standard') {
  const low = quality === 'low'
  const tex = sceneTextures(quality)
  const g = new Group()
  g.name = 'Room'
  const W = ROOM.x * 2, D = ROOM.front - ROOM.back, H = ROOM.ceiling - y0
  const midZ = (ROOM.front + ROOM.back) / 2

  /* ---- Sol, tapis, plafond ---- */
  const parquet = tex.parquet.clone(); parquet.repeat.set(W / 1.0, D / 1.0); parquet.needsUpdate = true
  const floor = new Mesh(new PlaneGeometry(W, D), new MeshStandardMaterial({ map: parquet, color: '#c9a890', roughness: .55, metalness: .05 }))
  floor.rotation.x = -Math.PI / 2
  floor.position.set(0, y0, midZ)
  floor.receiveShadow = true
  const rug = new Mesh(new CircleGeometry(3.1, 72), new MeshStandardMaterial({ map: tex.rug, roughness: 1 }))
  rug.rotation.x = -Math.PI / 2
  rug.position.y = y0 + .004
  rug.scale.set(1.18, 1, 1)
  rug.receiveShadow = true
  const ceilTex = tex.ceiling.clone(); ceilTex.repeat.set(W / 1.6, D / 1.6); ceilTex.needsUpdate = true
  const ceiling = new Mesh(new PlaneGeometry(W, D), new MeshStandardMaterial({ map: ceilTex, roughness: .95 }))
  ceiling.rotation.x = Math.PI / 2
  ceiling.position.set(0, ROOM.ceiling, midZ)
  g.add(floor, rug, ceiling)

  /* ---- Murs : papier peint en haut, boiseries en bas ---- */
  const walls: { len: number; at: [number, number]; rot: number }[] = [
    { len: W, at: [0, ROOM.back], rot: 0 },
    { len: W, at: [0, ROOM.front], rot: Math.PI },
    { len: D, at: [-ROOM.x, midZ], rot: Math.PI / 2 },
    { len: D, at: [ROOM.x, midZ], rot: -Math.PI / 2 },
  ]
  const paperMat = new MeshStandardMaterial({ map: tex.wallpaper, roughness: .9 })
  const panelMat = new MeshStandardMaterial({ map: tex.darkWood, color: '#c7a184', roughness: .45 })
  const trim = new Batch(new MeshStandardMaterial({ map: tex.darkWood, vertexColors: true, roughness: .42 }))
  for (const wall of walls) {
    const upperH = H - ROOM.wainscot
    const paperTex = tex.wallpaper.clone(); paperTex.repeat.set(wall.len / 1.3, upperH / 1.3); paperTex.needsUpdate = true
    const paper = new Mesh(new PlaneGeometry(wall.len, upperH), paperMat.clone())
    ;(paper.material as MeshStandardMaterial).map = paperTex
    const lower = new Mesh(new PlaneGeometry(wall.len, ROOM.wainscot), panelMat)
    const holder = new Group()
    holder.position.set(wall.at[0], 0, wall.at[1])
    holder.rotation.y = wall.rot
    paper.position.y = y0 + ROOM.wainscot + upperH / 2
    lower.position.y = y0 + ROOM.wainscot / 2
    paper.receiveShadow = lower.receiveShadow = true
    holder.add(paper, lower)
    // moulures : plinthe, cimaise, corniche, cadres des panneaux
    const pieces: [BufferGeometry, number, number, number][] = [
      [box(wall.len, .14, .04), 0, y0 + .07, .02],
      [box(wall.len, .05, .06), 0, y0 + ROOM.wainscot, .03],
      [box(wall.len, .12, .1), 0, ROOM.ceiling - .06, .05],
      [box(wall.len, .03, .14), 0, ROOM.ceiling - .135, .07],
    ]
    const panels = Math.max(1, Math.round(wall.len / 1.1))
    const pw = wall.len / panels
    for (let i = 0; i < panels; i++) {
      const cx = -wall.len / 2 + pw * (i + .5)
      const ph = ROOM.wainscot - .36
      pieces.push([box(pw - .2, .025, .02), cx, y0 + .2, .01], [box(pw - .2, .025, .02), cx, y0 + .2 + ph, .01],
        [box(.025, ph, .02), cx - (pw - .2) / 2, y0 + .2 + ph / 2, .01], [box(.025, ph, .02), cx + (pw - .2) / 2, y0 + .2 + ph / 2, .01])
    }
    for (const [geo, x, y, z] of pieces) {
      // repère du mur → repère de la pièce
      const v = new Vector3(x, y, z).applyAxisAngle(new Vector3(0, 1, 0), wall.rot)
      trim.add(geo, '#8a6448', [wall.at[0] + v.x, v.y, wall.at[1] + v.z], wall.rot)
    }
    g.add(holder)
  }

  /* ---- Fenêtre du fond : ville de nuit, croisillons, rideaux ---- */
  const win = { w: 2.3, h: 1.75, sill: y0 + 1.05 }
  const glass = new Mesh(new PlaneGeometry(win.w, win.h), new MeshBasicMaterial({ map: tex.night, toneMapped: false, fog: false }))
  glass.material.color.setScalar(.85)
  glass.position.set(0, win.sill + win.h / 2, ROOM.back + .01)
  g.add(glass)
  const frame = new Batch(new MeshStandardMaterial({ vertexColors: true, roughness: .5 }))
  const F = '#1e130c'
  frame.add(box(win.w + .16, .1, .12), F, [0, win.sill - .03, ROOM.back + .05])
  frame.add(box(win.w + .3, .06, .22), F, [0, win.sill - .08, ROOM.back + .1])
  frame.add(box(win.w + .16, .1, .1), F, [0, win.sill + win.h + .03, ROOM.back + .05])
  for (const x of [-win.w / 2 - .03, win.w / 2 + .03]) frame.add(box(.1, win.h + .1, .1), F, [x, win.sill + win.h / 2, ROOM.back + .05])
  frame.add(box(.05, win.h, .05), F, [0, win.sill + win.h / 2, ROOM.back + .03])
  for (const fy of [.36, .7]) frame.add(box(win.w, .04, .05), F, [0, win.sill + win.h * fy, ROOM.back + .03])
  for (const fx of [-.25, .25]) frame.add(box(.03, win.h, .04), F, [fx * win.w, win.sill + win.h / 2, ROOM.back + .03])
  // lambrequin au-dessus des rideaux
  frame.add(box(win.w + 1.1, .26, .18), '#4a0f0e', [0, win.sill + win.h + .3, ROOM.back + .12])
  frame.add(box(win.w + 1.14, .035, .2), '#a07a3c', [0, win.sill + win.h + .18, ROOM.back + .12])
  g.add(frame.mesh(true))
  const curtainMat = new MeshStandardMaterial({ color: '#6b1513', roughness: .85, side: DoubleSide })
  for (const side of [-1, 1]) {
    const cw = .62, ch = ROOM.ceiling - .3 - y0
    const geo = new PlaneGeometry(cw, ch, 28, 1)
    const p = geo.getAttribute('position')
    for (let i = 0; i < p.count; i++) {
      const x = p.getX(i)
      const yy = p.getY(i)
      // plis profonds, resserrés vers le bas par l'embrasse
      const gather = yy < 0 ? 1 - .35 * Math.min(1, -yy / ch * 3) : 1
      p.setX(i, x * gather)
      p.setZ(i, Math.sin((x / cw + .5) * Math.PI * 7) * .045 * gather)
    }
    geo.computeVertexNormals()
    const c = new Mesh(geo, curtainMat)
    c.position.set(side * (win.w / 2 + .3), y0 + ch / 2 + .02, ROOM.back + .16)
    c.castShadow = true
    g.add(c)
  }

  /* ---- Bibliothèques de part et d'autre de la fenêtre ---- */
  const shelfMat = new Batch(new MeshStandardMaterial({ map: tex.darkWood, vertexColors: true, roughness: .5 }))
  const bookSlots: { x: number; y: number; z: number; w: number; h: number; d: number; tilt: number; color: string }[] = []
  const rnd = seeded(31)
  const bookColors = ['#5b1d18', '#1f3b2c', '#23324a', '#6b4a1f', '#3c1f2e', '#2a2a24', '#7a5a2a', '#40291a']
  for (const side of [-1, 1]) {
    const cx = side * 2.35, bw = 1.35, bh = 2.35, bd = .36, z = ROOM.back + bd / 2
    const C = '#4a2e1c'
    shelfMat.add(box(bw, bh, .03), '#24160d', [cx, y0 + bh / 2, ROOM.back + .015])
    for (const sx of [-1, 1]) shelfMat.add(box(.05, bh, bd), C, [cx + sx * (bw / 2 - .025), y0 + bh / 2, z])
    shelfMat.add(box(bw + .08, .08, bd + .06), C, [cx, y0 + bh + .04, z + .01])
    shelfMat.add(box(bw, .1, bd), C, [cx, y0 + .05, z])
    const shelves = 5
    for (let s = 0; s < shelves; s++) {
      const sy = y0 + .1 + s * (bh - .1) / shelves
      shelfMat.add(box(bw - .1, .03, bd - .02), C, [cx, sy, z])
      if (low) continue
      // rangée de livres, avec quelques trous et livres penchés
      let x = cx - bw / 2 + .07
      const end = cx + bw / 2 - .07
      while (x < end - .03) {
        const w = .025 + rnd() * .03
        if (rnd() < .08) { x += .08; continue }
        const h = .26 + rnd() * .12
        const tilt = rnd() < .06 ? .25 : 0
        bookSlots.push({ x: x + w / 2, y: sy + .015 + h / 2, z: z + .02 - rnd() * .03, w, h, d: .22 + rnd() * .06, tilt, color: bookColors[Math.floor(rnd() * bookColors.length)]! })
        x += w + .002 + (tilt ? .05 : 0)
      }
    }
  }
  g.add(shelfMat.mesh(true))
  if (bookSlots.length) {
    const books = new InstancedMesh(box(1, 1, 1), new MeshStandardMaterial({ map: tex.books, roughness: .8 }), bookSlots.length)
    const m = new Matrix4(), q = new Quaternion(), s = new Vector3(), p = new Vector3(), axis = new Vector3(0, 0, 1), col = new Color()
    bookSlots.forEach((b, i) => {
      q.setFromAxisAngle(axis, b.tilt)
      books.setMatrixAt(i, m.compose(p.set(b.x, b.y, b.z), q, s.set(b.w, b.h, b.d)))
      books.setColorAt(i, col.set(b.color))
    })
    books.instanceMatrix.needsUpdate = true
    if (books.instanceColor) books.instanceColor.needsUpdate = true
    books.receiveShadow = true
    g.add(books)
  }

  /* ---- Lampes : deux lampadaires, une lampe de bureau, appliques ---- */
  const metal = new Batch(new MeshStandardMaterial({ vertexColors: true, metalness: .75, roughness: .35 }))
  const shadeMat = new MeshStandardMaterial({ color: '#e8d2a6', emissive: '#ffb860', emissiveIntensity: .55, roughness: .9, side: DoubleSide })
  const shade: Profile = [[.32, 0], [.18, .3], [.17, .3]]
  const lights: PointLight[] = []
  for (const side of [-1, 1]) {
    const x = side * 3.75, z = -1.2
    const pole: Profile = [[0, 0], [.2, 0], [.2, .03], [.05, .06], [.022, .1], [.018, 1.55], [.03, 1.6], [0, 1.62]]
    metal.add(lathe(pole, 20), '#8a6a3a', [x, y0, z])
    const s = new Mesh(lathe(shade, 32), shadeMat)
    s.position.set(x, y0 + 1.45, z)
    g.add(s)
    const l = new PointLight('#ffc27a', 6, 5, 1.5)
    l.position.set(x, y0 + 1.5, z)
    lights.push(l)
  }
  // appliques murales (côtés)
  for (const side of [-1, 1]) {
    for (const z of [.4, -2.4]) {
      const x = side * (ROOM.x - .02)
      metal.add(box(.04, .16, .08), '#8a6a3a', [x, y0 + 1.75, z])
      const sc = new Mesh(lathe([[.07, 0], [.05, .14], [.045, .14]], 20), shadeMat)
      sc.position.set(x - side * .12, y0 + 1.78, z)
      g.add(sc)
    }
  }
  // buffet sous la fenêtre avec lampe de banquier, carafe et verres
  const buffet = new Batch(new MeshStandardMaterial({ map: tex.wood, vertexColors: true, roughness: .4 }))
  buffet.add(box(1.9, .78, .44), '#7a5236', [0, y0 + .39, ROOM.back + .3])
  buffet.add(box(1.98, .04, .5), '#5a3a24', [0, y0 + .8, ROOM.back + .3])
  for (const dx of [-.47, .47]) buffet.add(box(.85, .6, .02), '#6a4630', [dx, y0 + .4, ROOM.back + .53])
  g.add(buffet.mesh(true))
  if (!low) {
    const top = y0 + .82
    metal.add(lathe([[0, 0], [.09, 0], [.09, .02], [.015, .03], [.012, .3], [0, .3]], 18), '#b48a45', [-.55, top, ROOM.back + .3])
    const banker = new Mesh(new CylinderGeometry(.04, .14, .1, 24, 1, true), new MeshStandardMaterial({ color: '#1d5a3a', emissive: '#0c2a1a', roughness: .3, metalness: .2, side: DoubleSide }))
    banker.position.set(-.55, top + .3, ROOM.back + .3)
    banker.scale.set(1.3, 1, .7)
    g.add(banker)
    const bulb = new PointLight('#ffd890', 1.2, 2, 2)
    bulb.position.set(-.55, top + .25, ROOM.back + .35)
    lights.push(bulb)
    const glassMat = new MeshStandardMaterial({ color: '#c9d8d0', roughness: .08, metalness: .1, transparent: true, opacity: .55 })
    const decanter = new Mesh(lathe([[0, 0], [.07, 0], [.08, .06], [.07, .14], [.025, .2], [.022, .27], [.03, .28], [0, .28]], 24), glassMat)
    decanter.position.set(.35, top, ROOM.back + .3)
    g.add(decanter)
    for (const dx of [.52, .6, .68]) {
      const glassGeo = new Mesh(lathe([[0, 0], [.03, 0], [.032, .08], [.03, .08], [0, .005]], 18), glassMat)
      glassGeo.position.set(dx, top, ROOM.back + .36)
      g.add(glassGeo)
    }
  }

  /* ---- Murs latéraux : brocoli (gauche), loup + furet + horloge + globe (droite), plante ---- */
  if (!low) {
    // nature morte au brocoli (à la place de l'ancienne carte)
    const stillLife = new Mesh(new PlaneGeometry(1.0 * PAINTINGS_ASPECT.stillLife, 1.0), new MeshStandardMaterial({ map: tex.stillLife, roughness: .7 }))
    stillLife.rotation.y = Math.PI / 2
    stillLife.position.set(-ROOM.x + .02, y0 + 1.85, -1.1)
    g.add(stillLife)
    // tableaux du mur de droite : loup (côté fenêtre) puis furet, hauteur .9 m, 20 cm de mur entre eux
    const GAP = .2, PH = .9
    const wolfW = PH * PAINTINGS_ASPECT.wolf, ferretW = PH * PAINTINGS_ASPECT.ferret
    const start = -1.1 - (wolfW + GAP + ferretW) / 2 // ensemble centré là où étaient les affiches
    for (const [map, w, z] of [[tex.wolf, wolfW, start + wolfW / 2], [tex.ferret, ferretW, start + wolfW + GAP + ferretW / 2]] as const) {
      const painting = new Mesh(new PlaneGeometry(w, PH), new MeshStandardMaterial({ map, roughness: .7 }))
      painting.rotation.y = -Math.PI / 2
      painting.position.set(ROOM.x - .02, y0 + 1.85, z)
      g.add(painting)
    }
    // horloge
    const clockTex = canvasTexture(256, 256, (ctx, w) => {
      ctx.fillStyle = '#efe6cf'; ctx.beginPath(); ctx.arc(w / 2, w / 2, w / 2, 0, Math.PI * 2); ctx.fill()
      ctx.strokeStyle = '#2a1d12'; ctx.lineWidth = 3
      for (let i = 0; i < 12; i++) {
        const a = i / 12 * Math.PI * 2
        ctx.beginPath(); ctx.moveTo(w / 2 + Math.cos(a) * w * .38, w / 2 + Math.sin(a) * w * .38); ctx.lineTo(w / 2 + Math.cos(a) * w * .45, w / 2 + Math.sin(a) * w * .45); ctx.stroke()
      }
      ctx.lineWidth = 6; ctx.beginPath(); ctx.moveTo(w / 2, w / 2); ctx.lineTo(w / 2 + w * .2, w / 2 - w * .08); ctx.stroke()
      ctx.lineWidth = 4; ctx.beginPath(); ctx.moveTo(w / 2, w / 2); ctx.lineTo(w / 2 - w * .05, w / 2 - w * .33); ctx.stroke()
    })
    const clock = new Mesh(new CircleGeometry(.2, 40), new MeshStandardMaterial({ map: clockTex, roughness: .6 }))
    clock.rotation.y = -Math.PI / 2
    clock.position.set(ROOM.x - .05, y0 + 2.55, 1.0)
    g.add(clock)
    metal.add(new TorusGeometry(.2, .02, 10, 40).rotateY(Math.PI / 2), '#a07a3c', [ROOM.x - .05, y0 + 2.55, 1.0])
    // globe sur pied
    const globeTex = tex.map.clone(); globeTex.needsUpdate = true
    const globe = new Mesh(new SphereGeometry(.22, 32, 20), new MeshStandardMaterial({ map: globeTex, color: '#9fb0a0', roughness: .5 }))
    globe.position.set(3.55, y0 + .95, -2.6)
    globe.rotation.z = .4
    g.add(globe)
    metal.add(new TorusGeometry(.25, .01, 8, 40).rotateZ(.4), '#b48a45', [3.55, y0 + .95, -2.6])
    metal.add(lathe([[0, 0], [.18, 0], [.18, .03], [.03, .08], [.025, .68], [0, .7]], 18), '#3a2416', [3.55, y0, -2.6])
    // plante d'angle (feuillage à facettes)
    const pot = new Mesh(lathe([[0, 0], [.17, 0], [.22, .34], [.24, .36], [.23, .38], [0, .38]], 24), new MeshStandardMaterial({ color: '#6b3a26', roughness: .8 }))
    pot.position.set(-3.7, y0, -2.9)
    g.add(pot)
    const leaves = new Batch(new MeshStandardMaterial({ vertexColors: true, roughness: .85, flatShading: true }))
    const lr = seeded(8)
    for (let i = 0; i < 14; i++) {
      const a = lr() * Math.PI * 2, r = lr() * .25
      const size = .16 + lr() * .14
      leaves.add(new IcosahedronGeometry(size, 0), lr() < .5 ? '#2f5a2c' : '#3d6e36', [-3.7 + Math.cos(a) * r, y0 + .5 + lr() * .7, -2.9 + Math.sin(a) * r])
    }
    g.add(leaves.mesh(true))
  }
  g.add(metal.mesh(true))
  g.add(trim.mesh())

  /* ---- Suspension au-dessus de la table ---- */
  const pendant = new Mesh(lathe([[.05, 0], [.42, -.16], [.44, -.2], [.4, -.2]], 40), new MeshStandardMaterial({ color: '#173d2a', metalness: .3, roughness: .35, side: DoubleSide }))
  pendant.position.set(0, 1.9, 0)
  const cord = new Mesh(new CylinderGeometry(.008, .008, ROOM.ceiling - 1.9), new MeshStandardMaterial({ color: '#1a1a1a' }))
  cord.position.set(0, (ROOM.ceiling + 1.9) / 2, 0)
  const glow = new Mesh(new CircleGeometry(.38, 32), new MeshBasicMaterial({ color: '#ffe2a8', toneMapped: false }))
  glow.rotation.x = Math.PI / 2
  glow.position.set(0, 1.71, 0)
  g.add(pendant, cord, glow)
  // la suspension éclaire aussi la pièce (douce, sans ombre : la lampe de la scène fait les ombres)
  const room = new PointLight('#ffd49a', 5, 9, 1.4)
  room.position.set(0, 1.65, 0)
  lights.push(room)

  lights.forEach((l) => g.add(l))
  return { group: g }
}
