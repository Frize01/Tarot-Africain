/**
 * Vignettes des cosmétiques (cartes de l'inventaire) : chaque objet est photographié une fois, de
 * trois quarts, par un seul moteur de rendu partagé, puis gardé en image (data URL). Les demandes
 * passent l'une après l'autre en laissant respirer la page entre deux.
 */
import { DirectionalLight, HemisphereLight, PerspectiveCamera, Scene, WebGLRenderer, ACESFilmicToneMapping, type Object3D } from 'three'
import { cosmeticModel } from './cosmeticModel'
import type { AvatarLook } from './characters'
import type { CosmeticItem } from '@/composables/useCosmetics'

/** même éclairage que l'aperçu qui tourne */
export function addCosmeticLights(scene: Object3D) {
  scene.add(new HemisphereLight('#f3e6cf', '#1b1410', 1.5))
  const key = new DirectionalLight('#ffd9a8', 2.2)
  key.position.set(-1.2, 1.6, 2)
  const rim = new DirectionalLight('#8fd0c8', 1.6)
  rim.position.set(1.5, 1, -2)
  scene.add(key, rim)
}

const SIZE = 128
let renderer: WebGLRenderer | null = null
let scene: Scene
let camera: PerspectiveCamera

function setup() {
  if (renderer) return
  renderer = new WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true })
  renderer.setPixelRatio(1)
  renderer.setSize(SIZE, SIZE, false)
  renderer.toneMapping = ACESFilmicToneMapping
  scene = new Scene()
  addCosmeticLights(scene)
  camera = new PerspectiveCamera(30, 1, .05, 20)
  camera.position.set(0, .2, 2.05)
  camera.lookAt(0, 0, 0)
}

function shoot(item: CosmeticItem, look: AvatarLook, palette?: string | null): string {
  setup()
  const model = cosmeticModel(item, look, palette)
  model.object.rotation.y = -.45
  scene.add(model.object)
  renderer!.render(scene, camera)
  const url = renderer!.domElement.toDataURL('image/png')
  scene.remove(model.object)
  model.dispose()
  return url
}

const cache = new Map<string, Promise<string | null>>()
let chain: Promise<unknown> = Promise.resolve()
const breathe = () => new Promise((r) => setTimeout(r, 0))

/** vignette d'un objet porté par ce personnage (même demande = même promesse) */
export function cosmeticThumb(item: CosmeticItem, look: AvatarLook, palette?: string | null): Promise<string | null> {
  const key = `${item.code}|${palette ?? ''}|${JSON.stringify(look)}`
  let p = cache.get(key)
  if (!p) {
    p = chain.then(breathe).then(() => {
      try { return shoot(item, look, palette) } catch { return null }
    })
    chain = p
    cache.set(key, p)
  }
  return p
}
