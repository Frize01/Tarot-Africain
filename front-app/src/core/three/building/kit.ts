/**
 * Outils communs pour construire une pièce : regroupement des petits objets peints en un seul
 * maillage par matériau (beaucoup moins d'appels de dessin) et raccourci de boîte.
 */
import { BoxGeometry, Mesh, type BufferGeometry, type Material } from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { paint } from '../shapes'

/** Regroupe des pièces peintes (couleurs de sommet) en un seul maillage par matériau. */
export class Batch {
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

export const box = (w: number, h: number, d: number) => new BoxGeometry(w, h, d)
