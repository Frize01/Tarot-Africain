/**
 * Carte à jouer 3D, commune à tous les jeux : chaque jeu fournit ses illustrations via
 * `cardFactory(texture)`. Repère d'une carte : face imprimée vers +Y, bord du haut vers −Z.
 * Identifiant commençant par 'X' = carte inconnue côté client (dos sur les deux faces).
 */
import { ExtrudeGeometry, Group, Mesh, MeshBasicMaterial, MeshStandardMaterial, ShapeGeometry, type Texture } from 'three'
// @ts-expect-error -- `Shape` existe bien dans three ; il manque seulement au paquet @types/three installé (extras/core absent)
import { Shape } from 'three'

export const CARD = { w: .19, t: .006, h: .272 }
const RADIUS = .014

/** Rectangle aux coins arrondis, centré. */
function roundedRect(w: number, h: number, r: number) {
  const s = new Shape()
  const x = -w / 2, y = -h / 2
  s.moveTo(x + r, y)
  s.lineTo(x + w - r, y); s.quadraticCurveTo(x + w, y, x + w, y + r)
  s.lineTo(x + w, y + h - r); s.quadraticCurveTo(x + w, y + h, x + w - r, y + h)
  s.lineTo(x + r, y + h); s.quadraticCurveTo(x, y + h, x, y + h - r)
  s.lineTo(x, y + r); s.quadraticCurveTo(x, y, x + r, y)
  return s
}

const outline = roundedRect(CARD.w, CARD.h, RADIUS)
/** Tranche de la carte (carton crème), extrudée puis couchée à plat. */
const edgeGeo = new ExtrudeGeometry(outline, { depth: CARD.t - .001, bevelEnabled: true, bevelThickness: .0005, bevelSize: .0005, bevelSegments: 1, curveSegments: 6 })
edgeGeo.translate(0, 0, -(CARD.t - .001) / 2)
edgeGeo.rotateX(-Math.PI / 2)
/** Faces imprimées : même contour arrondi, coordonnées de texture 0..1 sur toute la carte. */
function faceGeometry() {
  const g = new ShapeGeometry(outline, 6)
  const pos = g.getAttribute('position')
  const uv = g.getAttribute('uv')
  for (let i = 0; i < pos.count; i++) uv.setXY(i, pos.getX(i) / CARD.w + .5, pos.getY(i) / CARD.h + .5)
  return g
}
const frontGeo = faceGeometry()
frontGeo.rotateX(-Math.PI / 2)
frontGeo.translate(0, CARD.t / 2 + .0002, 0)
const backGeo = faceGeometry()
backGeo.rotateX(Math.PI / 2)
backGeo.rotateY(Math.PI)
backGeo.translate(0, -CARD.t / 2 - .0002, 0)
const glowGeo = new ShapeGeometry(roundedRect(CARD.w + .01, CARD.h + .01, RADIUS + .005), 6)
glowGeo.rotateX(-Math.PI / 2)
glowGeo.translate(0, CARD.t / 2 + .0006, 0)

const edgeMat = new MeshStandardMaterial({ color: '#efe3c8', roughness: .7 })

export interface CardObject extends Group {
  userData: { id: string; hovered: boolean; frontMat: MeshStandardMaterial; hit: Mesh; glow: Mesh }
}

/** Texture d'une carte d'après son identifiant ('X…' = dos). */
export type CardTextureFn = (id: string) => Texture

const printed = (map: Texture) => new MeshStandardMaterial({ map, roughness: .62, metalness: 0 })

/** Fabrique de cartes 3D aux illustrations d'un jeu. */
export function cardFactory(texture: CardTextureFn) {
  const backMat = printed(texture('X'))

  function createCard(id: string): CardObject {
    const g = new Group() as CardObject
    const frontMat = id.startsWith('X') ? backMat : printed(texture(id))
    const edge = new Mesh(edgeGeo, edgeMat)
    edge.castShadow = edge.receiveShadow = true
    const front = new Mesh(frontGeo, frontMat)
    const back = new Mesh(backGeo, backMat)
    front.receiveShadow = back.receiveShadow = true
    const glow = new Mesh(glowGeo, new MeshBasicMaterial({ color: '#efbf55', transparent: true, opacity: .22, depthWrite: false }))
    glow.visible = false
    g.add(edge, front, back, glow)
    g.name = `Card:${id}`
    g.userData = { id, hovered: false, frontMat, hit: edge, glow }
    return g
  }

  function disposeCard(card: CardObject) {
    if (card.userData.frontMat !== backMat) card.userData.frontMat.dispose()
    ;(card.userData.glow.material as MeshBasicMaterial).dispose()
  }

  return { createCard, disposeCard }
}

export function setGlow(card: CardObject, on: boolean, color = '#efbf55') {
  card.userData.glow.visible = on
  ;(card.userData.glow.material as MeshBasicMaterial).color.set(color)
}
