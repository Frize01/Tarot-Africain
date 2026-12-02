import * as THREE from 'three'
import { backCanvas, faceCanvas } from './cardArt'

function toTexture(canvas: HTMLCanvasElement, repeat?: [number, number]) {
  const tex = new THREE.CanvasTexture(canvas)
  tex.colorSpace = THREE.SRGBColorSpace
  tex.anisotropy = 8
  if (repeat) {
    tex.wrapS = tex.wrapT = THREE.RepeatWrapping
    tex.repeat.set(repeat[0], repeat[1])
  }
  return tex
}

/* Textures 3D des cartes du Tarot (dessin : cardArt.ts, commun avec la 2D). Mise en cache par carte. */
const cache = new Map<string, THREE.Texture>()

export function cardTexture(id: string) {
  const key = id.startsWith('X') ? 'back' : id
  if (!cache.has(key)) {
    let tex: THREE.Texture
    if (key === 'back') {
      // dos = image dos.webp (design de la 2D), appliquée dès qu'elle est chargée
      tex = toTexture(backCanvas(() => { tex.needsUpdate = true }))
    } else {
      tex = toTexture(faceCanvas(key))
    }
    cache.set(key, tex)
  }
  return cache.get(key)!
}
