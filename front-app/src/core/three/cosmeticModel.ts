/**
 * Modèle 3D d'un cosmétique pour l'inventaire (aperçu qui tourne, vignettes des cartes) :
 * l'objet porté par le personnage du joueur, cadré sur ce qui compte.
 *  - coiffure, chapeau, barbe, moustache, lunettes, teint, humeur : la tête ;
 *  - carrure, tenue, chemise, détails : le buste ;
 *  - accessoire au cou : l'objet seul.
 * Une couleur se montre sur l'élément choisi (`palette`, sinon sa 1re palette), portée avec l'objet
 * `base` s'il y en a un (ex. : les macarons, dans cette couleur de cheveux).
 * Le modèle est recentré à l'origine et tient dans un cube d'environ 1.
 */
import { Box3, Group, Mesh, MeshStandardMaterial, Vector3, type Object3D } from 'three'
import { Avatar, pieceGeometry } from './avatar'
import type { AvatarLook, Mood } from './characters'
import type { CosmeticItem } from '@/composables/useCosmetics'

export type CosmeticModel = {
  /** à ajouter à la scène ; tourner autour de y le fait pivoter sur lui-même */
  object: Group
  update(dt: number): void
  dispose(): void
}

type Plan =
  | { piece: 'neck'; look: AvatarLook }
  | { avatar: AvatarLook; focus: 'head' | 'bust'; mood?: Mood }

/** ce qu'on montre, et comment le cadrer */
/** le look avec cet objet porté */
function wear(look: AvatarLook, item: CosmeticItem): AvatarLook {
  const v = item.value as never
  switch (item.category) {
    case 'hat': return { ...look, hat: v }
    case 'hair': return { ...look, hair: v }
    case 'beard': return { ...look, beard: v }
    case 'mustache': return { ...look, mustache: true }
    case 'glasses': return { ...look, glasses: v }
    case 'neck': return { ...look, neck: v }
    case 'skin': return { ...look, skin: v }
    case 'mood': return { ...look, mood: v }
    case 'build': return { ...look, build: Number(item.value) }
    default: return look
  }
}

function plan(item: CosmeticItem, mine: AvatarLook, palette?: string | null, base?: CosmeticItem | null): Plan {
  // le personnage du joueur sans accessoires (seul l'objet compte), expression calme
  let look: AvatarLook = { ...mine, hat: 'aucun', glasses: 'aucunes', beard: 'aucune', mustache: false, neck: 'rien', mood: 'neutral' }
  if (base && item.category === 'color') look = wear(look, base)
  const v = item.value as never
  const head = (l: AvatarLook): Plan => ({ avatar: l, focus: 'head' })
  const bust = (l: AvatarLook): Plan => ({ avatar: l, focus: 'bust' })
  switch (item.category) {
    case 'hat': return head({ ...look, hat: v })
    case 'hair': return head({ ...look, hair: v })
    case 'beard': return head({ ...look, beard: v })
    case 'mustache': return head({ ...look, mustache: true })
    case 'glasses': return head({ ...look, glasses: v })
    case 'skin': return head({ ...look, hair: mine.hair, skin: v })
    case 'mood': return { avatar: { ...look, mood: v }, focus: 'head', mood: v }
    case 'build': return bust({ ...look, build: Number(item.value) })
    case 'neck': return v === 'rien' ? bust(look) : { piece: 'neck', look: { ...look, neck: v } }
    case 'color': {
      const hex = String(item.value)
      switch (palette ?? item.palettes?.[0]) {
        case 'hair': return head({ ...look, hair: look.hair === 'chauve' ? 'court' : look.hair, hairColor: hex })
        case 'hat': {
          const hat = look.hat !== 'aucun' ? look.hat : mine.hat !== 'aucun' ? mine.hat : 'feutre'
          return head({ ...look, hat, hatColor: hex })
        }
        case 'outfit': return bust({ ...look, coat: hex })
        case 'shirt': return bust({ ...look, shirt: hex })
        // détails : bandeau, boutons et accessoire au cou (un nœud s'il n'en porte pas)
        default: return bust({ ...look, neck: look.neck === 'rien' ? 'noeud' : look.neck, neckColor: hex, buttons: hex })
      }
    }
    default: return bust(mine)
  }
}

/** boîte des maillages visibles de `focus`, dans le repère de `root` */
function visibleBox(root: Object3D, focus: Object3D) {
  root.updateWorldMatrix(true, true)
  const inv = root.matrixWorld.clone().invert()
  const box = new Box3()
  const part = new Box3()
  focus.traverseVisible((o) => {
    const m = o as Mesh
    if (!m.isMesh) return
    m.geometry.computeBoundingBox()
    part.copy(m.geometry.boundingBox!).applyMatrix4(m.matrixWorld).applyMatrix4(inv)
    box.union(part)
  })
  return box
}

/** recentre `inner` sur `box` et le met à l'échelle : `box` tient dans un cube de côté `span` */
function fit(inner: Group, box: Box3, span = 1) {
  const size = box.getSize(new Vector3())
  const center = box.getCenter(new Vector3())
  const s = span / Math.max(size.x, size.y, size.z, .001)
  inner.scale.setScalar(s)
  inner.position.copy(center).multiplyScalar(-s)
}

const pieceMaterial = new MeshStandardMaterial({ vertexColors: true, roughness: .65 })

export function cosmeticModel(item: CosmeticItem, mine: AvatarLook, palette?: string | null, base?: CosmeticItem | null): CosmeticModel {
  const p = plan(item, mine, palette, base)
  const object = new Group()
  const inner = new Group()
  object.add(inner)

  if ('piece' in p) {
    const geo = pieceGeometry(p.look, p.piece)
    const mesh = new Mesh(geo, pieceMaterial)
    inner.add(mesh)
    fit(inner, visibleBox(inner, mesh))
    return { object, update: () => {}, dispose: () => geo.dispose() }
  }

  const avatar = new Avatar(p.avatar)
  avatar.setExpression(p.mood ?? 'neutral')
  avatar.root.rotation.y = Math.PI // de face (le personnage regarde vers −Z)
  avatar.target.pitch = -.03
  avatar.update(0)
  inner.add(avatar.root)
  // buste : cadré plus serré (le vêtement compte, pas les jambes ni les mains sur la table)
  fit(inner, visibleBox(inner, avatar.focus(p.focus)), p.focus === 'bust' ? 1.35 : 1)
  return { object, update: (dt) => avatar.update(dt), dispose: () => avatar.dispose() }
}
