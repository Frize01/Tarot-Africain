/**
 * Physical card adapted from Secret Table — `prototype/PhysicalCard.tsx` + `objects/Surface.tsx`
 * (https://github.com/mertertek/secret-table-game, CC BY-NC-SA 4.0).
 * Same build (rounded block + printed face on each side, face = +Y, top edge = −Z).
 *
 * Commun à tous les jeux de cartes : chaque jeu fournit ses illustrations via `cardFactory(texture)`.
 * Identifiant commençant par 'X' = carte inconnue côté client (dos sur les deux faces).
 */
import { Group, Mesh, MeshBasicMaterial, MeshStandardMaterial, PlaneGeometry, type Texture } from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'

export const CARD = { w: .19, t: .008, h: .272 }
const blockGeo = new RoundedBoxGeometry(CARD.w, CARD.t, CARD.h, 2, .004)
const faceGeo = new PlaneGeometry(.183, .265)
const blockMat = new MeshStandardMaterial({ color: '#eee1c7', roughness: .68 })
const glowGeo = new PlaneGeometry(.186, .268)

export interface CardObject extends Group {
  userData: { id: string; hovered: boolean; frontMat: MeshStandardMaterial; hit: Mesh; glow: Mesh }
}

/** Texture d'une carte d'après son identifiant ('X…' = dos). */
export type CardTextureFn = (id: string) => Texture

const printed = (map: Texture) =>
  new MeshStandardMaterial({ map, roughness: .86, polygonOffset: true, polygonOffsetFactor: -1 })

/** Fabrique de cartes 3D aux illustrations d'un jeu. */
export function cardFactory(texture: CardTextureFn) {
  const backMat = printed(texture('X'))

  function createCard(id: string): CardObject {
    const g = new Group() as CardObject
    const hidden = id.startsWith('X')
    const frontMat = hidden ? backMat : printed(texture(id))
    const block = new Mesh(blockGeo, blockMat)
    block.castShadow = block.receiveShadow = true
    const front = new Mesh(faceGeo, frontMat)
    front.rotation.x = -Math.PI / 2
    front.position.y = CARD.t / 2 + .0005
    const back = new Mesh(faceGeo, backMat)
    back.rotation.set(Math.PI / 2, 0, Math.PI)
    back.position.y = -CARD.t / 2 - .0005
    const glow = new Mesh(glowGeo, new MeshBasicMaterial({ color: '#efbf55', transparent: true, opacity: .22, depthWrite: false }))
    glow.rotation.x = -Math.PI / 2
    glow.position.y = CARD.t / 2 + .0015
    glow.visible = false
    g.add(block, front, back, glow)
    g.name = `Card:${id}`
    g.userData = { id, hovered: false, frontMat, hit: block, glow }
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
