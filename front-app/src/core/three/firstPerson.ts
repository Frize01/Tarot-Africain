/**
 * Vue à la première personne du joueur local : ses deux avant-bras, la main gauche qui tient
 * l'éventail de cartes (ou se pose sur la table) et la main droite au repos.
 * Tout est exprimé dans le repère de la scène, devant la chaise locale (côté +Z).
 */
import { CylinderGeometry, Euler, Group, Matrix4, Mesh, MeshBasicMaterial, MeshStandardMaterial, PlaneGeometry, Quaternion, Vector3 } from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { handGeometry, handMaterial, gripTransform, type Side } from './hand'
import { FAN_LIFT, fanSlot } from './fan'
import { CARD, type CardObject } from './cards'
import { SKINS, type SkinId } from './characters'
import { damp, lerp, type Transform } from './math'
import { paint, taperedCapsule } from './shapes'

/** Éventail levé (notre tour) et abaissé (on laisse voir le pli au centre). */
export const HELD_FAN: Transform = { position: [0, .3, 1.24], rotation: [1.15, 0, 0] }
// (assez haut pour que la main et la manche restent au-dessus du rebord de la table)
export const LOW_FAN: Transform = { position: [0, .2, 1.38], rotation: [.6, 0, 0] }
/** Mains posées sur la table quand elles ne tiennent rien. */
const REST: Record<Side, Transform> = {
  [-1]: { position: [-.4, .055, 1.5], rotation: [0, -.2, 0] },
  [1]: { position: [.4, .055, 1.5], rotation: [0, .2, 0] },
}
/** Coudes (sous la caméra, un peu en arrière) */
const ELBOW: Record<Side, Vector3> = { [-1]: new Vector3(-.36, -.1, 1.98), [1]: new Vector3(.36, -.1, 1.98) }
const CUFF = '#ece2cc'

/* Cible de survol invisible, figée à la place « au repos » de chaque carte : la carte survolée
 * peut se soulever sans se dérober sous le curseur. */
const HIT_GEO = new PlaneGeometry(CARD.w, CARD.h)
const HIT_MAT = new MeshBasicMaterial({ visible: false })

class Forearm {
  readonly mesh: Mesh
  private readonly q = new Quaternion()
  private readonly dir = new Vector3()
  constructor(coat: string) {
    const L = 1
    // manche (longueur unitaire, étirée selon la distance coude → poignet) + revers de chemise au bout
    const sleeve = paint(taperedCapsule(.05, .043, L, 16, 4).toNonIndexed(), coat)
    const cuff = paint(new CylinderGeometry(.049, .051, .07, 18, 1, true).translate(0, L - .015, 0).toNonIndexed(), CUFF)
    sleeve.deleteAttribute('uv'); cuff.deleteAttribute('uv')
    this.mesh = new Mesh(mergeGeometries([sleeve, cuff])!, new MeshStandardMaterial({ vertexColors: true, roughness: .82 }))
    this.mesh.castShadow = true
    this.mesh.frustumCulled = false
  }
  /** Étire l'avant-bras du coude jusqu'au poignet (le revers s'arrête juste avant la main). */
  set(elbow: Vector3, wrist: Vector3) {
    this.dir.subVectors(wrist, elbow)
    const len = Math.max(.05, this.dir.length() - .03)
    this.mesh.position.copy(elbow)
    this.mesh.quaternion.copy(this.q.setFromUnitVectors(new Vector3(0, 1, 0), this.dir.normalize()))
    this.mesh.scale.set(1, len, 1)
  }
}

export class FirstPersonRig {
  readonly root = new Group()
  /** Cartes tenues par le joueur local (enfants de ce groupe). */
  readonly fan = new Group()
  /** Cibles de survol figées au repos (une par carte). */
  readonly hitProxies: Mesh[] = []
  private readonly hands: Record<Side, Mesh>
  private readonly arms: Record<Side, Forearm>
  private readonly lifts = new Map<string, number>()
  private readonly grip = gripTransform(-1)
  private raise = 1
  private holding = false
  private readonly skinHex: string
  private readonly t = { m: new Matrix4(), p: new Vector3(), q: new Quaternion(), s: new Vector3(), e: new Euler(), wrist: new Vector3() }

  constructor(skin: SkinId, coat = '#3b2a22') {
    this.skinHex = SKINS[skin].base
    this.hands = { [-1]: new Mesh(handGeometry('rest', this.skinHex, -1), handMaterial), [1]: new Mesh(handGeometry('rest', this.skinHex, 1), handMaterial) }
    this.arms = { [-1]: new Forearm(coat), [1]: new Forearm(coat) }
    for (const side of [-1, 1] as Side[]) {
      const h = this.hands[side]
      h.castShadow = true
      h.position.set(...REST[side].position)
      h.rotation.set(...REST[side].rotation)
      this.root.add(h, this.arms[side].mesh)
    }
    this.fan.position.set(...HELD_FAN.position)
    this.fan.rotation.set(...HELD_FAN.rotation)
    this.root.name = 'FirstPersonRig'
    this.root.add(this.fan)
  }

  /**
   * @param cards   main locale, dans l'ordre
   * @param hovered carte sous le pointeur (seulement quand on peut jouer)
   * @param blind   manche à 1 carte : on tient sa carte face aux autres
   * @param raised  1 = éventail levé, 0 = abaissé (continu)
   */
  update(cards: CardObject[], hovered: CardObject | null, blind: boolean, dt: number, raised = 1) {
    const n = cards.length
    const k = damp(10, dt)
    this.raise += (raised - this.raise) * damp(5, dt)
    const r = this.raise
    this.fan.position.set(
      0,
      lerp(LOW_FAN.position[1], HELD_FAN.position[1], r),
      lerp(LOW_FAN.position[2], HELD_FAN.position[2], r),
    )
    this.fan.rotation.set(lerp(LOW_FAN.rotation[0], HELD_FAN.rotation[0], r), 0, 0)

    cards.forEach((card, i) => {
      if (card.parent !== this.fan) this.fan.attach(card)
      const id = card.userData.id
      const prev = this.lifts.get(id) ?? 0
      const lift = prev + ((card === hovered ? FAN_LIFT : 0) - prev) * k
      this.lifts.set(id, lift)
      const slot = fanSlot(i, n, lift)
      card.position.x += (slot.position[0] - card.position.x) * k
      card.position.y += (slot.position[1] - card.position.y) * k
      card.position.z += (slot.position[2] - card.position.z) * k
      card.scale.x += (1 - card.scale.x) * k; card.scale.y += (1 - card.scale.y) * k; card.scale.z += (1 - card.scale.z) * k
      this.t.q.setFromEuler(this.t.e.set(slot.rotation[0], slot.rotation[1], blind ? Math.PI : 0))
      card.quaternion.slerp(this.t.q, k)
    })

    while (this.hitProxies.length < n) {
      const m = new Mesh(HIT_GEO, HIT_MAT)
      m.rotation.order = 'YXZ'
      this.fan.add(m)
      this.hitProxies.push(m)
    }
    this.hitProxies.forEach((m, i) => {
      m.visible = i < n
      if (i >= n) { m.userData.cardId = undefined; return }
      const rest = fanSlot(i, n, 0)
      m.position.set(...rest.position)
      m.rotation.set(-Math.PI / 2, rest.rotation[1], 0)
      m.userData.cardId = cards[i]!.userData.id
    })

    // main gauche : vient tenir l'éventail dès qu'il y a des cartes, sinon se repose sur la table
    const holding = n > 0
    if (holding !== this.holding) {
      this.holding = holding
      this.hands[-1].geometry = handGeometry(holding ? 'hold' : 'rest', this.skinHex, -1)
    }
    const left = this.hands[-1]
    const { m, p, q, s } = this.t
    if (holding) {
      this.fan.updateMatrixWorld()
      m.compose(this.grip.position, this.grip.quaternion, s.set(1, 1, 1)).premultiply(this.fan.matrixWorld)
      m.decompose(p, q, s)
    } else {
      p.set(...REST[-1].position)
      q.setFromEuler(this.t.e.set(...REST[-1].rotation))
    }
    const kh = damp(14, dt)
    left.position.lerp(p, kh)
    left.quaternion.slerp(q, kh)

    for (const side of [-1, 1] as Side[]) this.arms[side].set(ELBOW[side], this.hands[side].position)
  }
}
