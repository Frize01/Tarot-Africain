/**
 * Côté page : demande les géométries de personnages au worker et les met en cache.
 * Les demandes sont traitées dans l'ordre d'arrivée (un seul worker, file FIFO).
 */
import { BufferAttribute, BufferGeometry } from 'three'
import type { SkinId, Tier } from '../../vendor/secret-table/characters/spec'
import type { CharacterPayload, CharacterRequest } from './characterGeometry.worker'

export type CharacterMesh = { geometry: BufferGeometry; faceTop: number }

let worker: Worker | null = null
let nextId = 1
const pending = new Map<number, (p: CharacterPayload) => void>()
const cache = new Map<string, Promise<CharacterMesh>>()

function getWorker() {
  if (!worker) {
    worker = new Worker(new URL('./characterGeometry.worker.ts', import.meta.url), { type: 'module' })
    worker.onmessage = (e: MessageEvent<CharacterPayload>) => {
      pending.get(e.data.reqId)?.(e.data)
      pending.delete(e.data.reqId)
    }
  }
  return worker
}

function toGeometry(p: CharacterPayload): CharacterMesh {
  const geometry = new BufferGeometry()
  for (const [name, a] of Object.entries(p.attributes)) {
    geometry.setAttribute(name, new BufferAttribute(a.array as Float32Array, a.itemSize))
  }
  if (p.index) geometry.setIndex(new BufferAttribute(p.index as Uint32Array, 1))
  for (const g of p.groups) geometry.addGroup(g.start, g.count, g.materialIndex)
  geometry.computeBoundingSphere()
  return { geometry, faceTop: p.faceTop }
}

/** Géométrie partagée (même personnage + teint + qualité ⇒ même objet). */
export function loadCharacterGeometry(id: string, skin: SkinId, tier: Tier): Promise<CharacterMesh> {
  const key = `${id}:${skin}:${tier}`
  let hit = cache.get(key)
  if (!hit) {
    const reqId = nextId++
    hit = new Promise<CharacterPayload>((resolve) => {
      pending.set(reqId, resolve)
      getWorker().postMessage({ reqId, id, skin, tier } satisfies CharacterRequest)
    }).then(toGeometry)
    cache.set(key, hit)
  }
  return hit
}
