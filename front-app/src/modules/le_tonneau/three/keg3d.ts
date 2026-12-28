/**
 * Tonneau de poudre en 3D (procédural, sans fichier) et son explosion : boule de feu, fumée, éclats
 * de douelles et flash de lumière. Tout est animé par `update(dt)` depuis la boucle de la scène.
 */
import * as THREE from 'three'
import { drawWood } from '@/core/three/paint'

const H = .3          // hauteur du tonneau (m)
const R_END = .105    // rayon aux fonds
const R_MID = .13     // rayon au ventre

function woodTexture() {
  const c = document.createElement('canvas')
  c.width = c.height = 256
  const ctx = c.getContext('2d')!
  drawWood(ctx, 256, 256, [70, 38, 18], [150, 96, 52], 3)
  // douelles : traits sombres verticaux
  ctx.fillStyle = 'rgba(25,12,4,.55)'
  for (let i = 0; i < 12; i++) ctx.fillRect(Math.round(i * 256 / 12), 0, 2, 256)
  // tête de mort pochée (une fois sur le pourtour)
  ctx.save()
  ctx.translate(64, 128)
  ctx.fillStyle = 'rgba(225,215,190,.72)'
  ctx.beginPath(); ctx.arc(0, -10, 16, 0, Math.PI * 2); ctx.fill()
  ctx.fillRect(-8, 2, 16, 10)
  ctx.fillStyle = 'rgba(40,20,8,.9)'
  ctx.beginPath(); ctx.arc(-6, -11, 4.5, 0, Math.PI * 2); ctx.arc(6, -11, 4.5, 0, Math.PI * 2); ctx.fill()
  ctx.strokeStyle = 'rgba(225,215,190,.72)'; ctx.lineWidth = 5; ctx.lineCap = 'round'
  ctx.beginPath(); ctx.moveTo(-22, 18); ctx.lineTo(22, 34); ctx.moveTo(22, 18); ctx.lineTo(-22, 34); ctx.stroke()
  ctx.restore()
  const t = new THREE.CanvasTexture(c)
  t.colorSpace = THREE.SRGBColorSpace
  t.wrapS = THREE.RepeatWrapping
  return t
}

/** texture ronde floue (étincelle, feu, fumée) */
function softDot(inner: string, outer: string) {
  const c = document.createElement('canvas')
  c.width = c.height = 64
  const ctx = c.getContext('2d')!
  const g = ctx.createRadialGradient(32, 32, 0, 32, 32, 32)
  g.addColorStop(0, inner)
  g.addColorStop(1, outer)
  ctx.fillStyle = g
  ctx.fillRect(0, 0, 64, 64)
  const t = new THREE.CanvasTexture(c)
  t.colorSpace = THREE.SRGBColorSpace
  return t
}

type Puff = { sprite: THREE.Sprite; vel: THREE.Vector3; life: number; age: number; grow: number; smoke: boolean }
type Chip = { mesh: THREE.Mesh; vel: THREE.Vector3; spin: THREE.Vector3; age: number }

export class Keg {
  readonly root = new THREE.Group()
  private body = new THREE.Group()
  private spark: THREE.Sprite
  private sparkLight: THREE.PointLight
  private flash: THREE.PointLight
  private fx = new THREE.Group()
  private puffs: Puff[] = []
  private chips: Chip[] = []
  private fireTex = softDot('rgba(255,246,208,1)', 'rgba(255,120,20,0)')
  private smokeTex = softDot('rgba(70,62,56,.85)', 'rgba(40,36,32,0)')
  private chipGeo = new THREE.BoxGeometry(.05, .012, .1)
  private chipMat: THREE.MeshStandardMaterial
  private t = 0
  private blastAge = -1
  /** vrai pendant l'explosion (le tonneau est caché) */
  exploded = false

  constructor() {
    // corps bombé : profil tourné (lathe)
    const pts: THREE.Vector2[] = []
    for (let i = 0; i <= 16; i++) {
      const y = i / 16
      pts.push(new THREE.Vector2(R_END + (R_MID - R_END) * Math.sin(Math.PI * y), y * H))
    }
    const wood = woodTexture()
    const woodMat = new THREE.MeshStandardMaterial({ map: wood, roughness: .82, metalness: 0 })
    this.chipMat = woodMat
    const shell = new THREE.Mesh(new THREE.LatheGeometry(pts, 32), woodMat)
    shell.castShadow = shell.receiveShadow = true
    this.body.add(shell)
    // fonds
    const lidMat = new THREE.MeshStandardMaterial({ color: '#6d4122', roughness: .9 })
    const lid = new THREE.Mesh(new THREE.CircleGeometry(R_END * .97, 28), lidMat)
    lid.rotation.x = -Math.PI / 2
    lid.position.y = H - .004
    this.body.add(lid)
    // cerclages de fer
    const iron = new THREE.MeshStandardMaterial({ color: '#2f2e33', roughness: .45, metalness: .8 })
    for (const y of [.06, .24, .012, .288]) {
      const r = R_END + (R_MID - R_END) * Math.sin(Math.PI * y / H) + .003
      const band = new THREE.Mesh(new THREE.TorusGeometry(r, .006, 6, 36), iron)
      band.rotation.x = Math.PI / 2
      band.position.y = y
      this.body.add(band)
    }
    // corde
    const rope = new THREE.MeshStandardMaterial({ color: '#7d6846', roughness: 1 })
    for (const y of [.1, .2]) {
      const band = new THREE.Mesh(new THREE.TorusGeometry(R_END + (R_MID - R_END) * Math.sin(Math.PI * y / H) + .002, .006, 6, 36), rope)
      band.rotation.x = Math.PI / 2
      band.position.y = y
      this.body.add(band)
    }
    // mèche
    const curve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(0, H, 0), new THREE.Vector3(.01, H + .05, 0), new THREE.Vector3(.04, H + .085, .01), new THREE.Vector3(.07, H + .095, .015),
    ])
    const fuse = new THREE.Mesh(new THREE.TubeGeometry(curve, 12, .005, 5, false), rope)
    this.body.add(fuse)
    this.spark = new THREE.Sprite(new THREE.SpriteMaterial({ map: this.fireTex, blending: THREE.AdditiveBlending, depthWrite: false, transparent: true }))
    this.spark.position.set(.07, H + .095, .015)
    this.spark.scale.setScalar(.05)
    this.body.add(this.spark)
    this.sparkLight = new THREE.PointLight('#ffb347', .6, .9, 2)
    this.sparkLight.position.copy(this.spark.position)
    this.body.add(this.sparkLight)

    this.root.add(this.body)
    this.flash = new THREE.PointLight('#ffa040', 0, 5, 1.6)
    this.flash.position.y = .25
    this.root.add(this.flash, this.fx)
  }

  /** mèche allumée ou non (fin de partie : éteinte) */
  setLit(lit: boolean) {
    this.spark.visible = lit
    this.sparkLight.visible = lit
  }

  /** Explosion : le tonneau disparaît dans une boule de feu, fumée et éclats. */
  explode() {
    this.exploded = true
    this.body.visible = false
    this.blastAge = 0
    this.clearFx()
    for (let i = 0; i < 26; i++) {
      const smoke = i >= 12
      const sprite = new THREE.Sprite(new THREE.SpriteMaterial({
        map: smoke ? this.smokeTex : this.fireTex, transparent: true, depthWrite: false,
        blending: smoke ? THREE.NormalBlending : THREE.AdditiveBlending,
      }))
      sprite.position.set((Math.random() - .5) * .08, .12 + Math.random() * .1, (Math.random() - .5) * .08)
      sprite.scale.setScalar(.05)
      const dir = new THREE.Vector3(Math.random() - .5, .55 + Math.random() * .8, Math.random() - .5).normalize()
      this.fx.add(sprite)
      this.puffs.push({
        sprite, smoke,
        vel: dir.multiplyScalar(smoke ? .35 + Math.random() * .35 : .9 + Math.random() * .9),
        life: smoke ? 1.8 + Math.random() * 1.2 : .45 + Math.random() * .35,
        age: smoke ? -Math.random() * .25 : 0,
        grow: smoke ? .5 + Math.random() * .4 : .7 + Math.random() * .5,
      })
    }
    for (let i = 0; i < 10; i++) {
      const mesh = new THREE.Mesh(this.chipGeo, this.chipMat)
      mesh.position.set(0, .15, 0)
      mesh.castShadow = true
      const a = Math.random() * Math.PI * 2
      this.fx.add(mesh)
      this.chips.push({
        mesh, age: 0,
        vel: new THREE.Vector3(Math.cos(a) * (.6 + Math.random() * .8), 1 + Math.random() * 1.2, Math.sin(a) * (.6 + Math.random() * .8)),
        spin: new THREE.Vector3(Math.random() * 14, Math.random() * 14, Math.random() * 14),
      })
    }
  }

  /** Nouveau tonneau intact (nouvelle manche). */
  reset() {
    this.exploded = false
    this.body.visible = true
    this.blastAge = -1
    this.flash.intensity = 0
    this.clearFx()
  }

  private clearFx() {
    this.puffs.forEach((p) => { this.fx.remove(p.sprite); p.sprite.material.dispose() })
    this.chips.forEach((c) => this.fx.remove(c.mesh))
    this.puffs = []
    this.chips = []
  }

  update(dt: number) {
    this.t += dt
    if (this.spark.visible) {
      const f = .75 + Math.random() * .5
      this.spark.scale.setScalar(.035 + .025 * f)
      this.sparkLight.intensity = .35 + .4 * f
    }
    if (this.blastAge < 0) return
    this.blastAge += dt
    // flash : très fort puis s'éteint en ~0,6 s
    this.flash.intensity = this.blastAge < .6 ? 14 * Math.pow(1 - this.blastAge / .6, 2) : 0
    for (const p of this.puffs) {
      p.age += dt
      if (p.age < 0) { p.sprite.visible = false; continue }
      p.sprite.visible = true
      const k = Math.min(1, p.age / p.life)
      p.sprite.position.addScaledVector(p.vel, dt)
      p.vel.multiplyScalar(Math.exp(-dt * (p.smoke ? 1.2 : 3.5)))
      if (p.smoke) p.vel.y += dt * .12
      p.sprite.scale.setScalar(.06 + p.grow * Math.sqrt(k))
      p.sprite.material.opacity = (1 - k) * (p.smoke ? .8 : 1)
    }
    for (const c of this.chips) {
      c.age += dt
      if (c.mesh.position.y <= .006 && c.age > .1) { c.mesh.position.y = .006; continue } // posé sur le tapis
      c.vel.y -= 4.2 * dt
      c.mesh.position.addScaledVector(c.vel, dt)
      c.mesh.rotation.x += c.spin.x * dt; c.mesh.rotation.y += c.spin.y * dt; c.mesh.rotation.z += c.spin.z * dt
    }
  }

  dispose() {
    this.clearFx()
    this.root.traverse((o) => {
      const m = o as THREE.Mesh
      m.geometry?.dispose()
      const mats = m.material ? (Array.isArray(m.material) ? m.material : [m.material]) : []
      mats.forEach((mat) => { (mat as THREE.MeshStandardMaterial).map?.dispose(); mat.dispose() })
    })
    this.chipGeo.dispose()
    this.fireTex.dispose()
    this.smokeTex.dispose()
  }
}
