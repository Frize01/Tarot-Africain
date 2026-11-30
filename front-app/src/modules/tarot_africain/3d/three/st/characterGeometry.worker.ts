/**
 * Génère la géométrie des personnages (SDF → marching cubes, ~0,25 s en « low », ~0,6 s en
 * « standard » par personnage) hors du thread principal, pour ne plus geler l'entrée en partie.
 * Le worker garde ses propres caches : une 2e demande identique est instantanée.
 */
import { characterGeometry } from '../../vendor/secret-table/characters/geometry'
import type { SkinId, Tier } from '../../vendor/secret-table/characters/spec'

export type CharacterRequest = { reqId: number; id: string; skin: SkinId; tier: Tier }
export type CharacterPayload = {
  reqId: number
  attributes: Record<string, { array: ArrayLike<number>; itemSize: number }>
  index: ArrayLike<number> | null
  groups: { start: number; count: number; materialIndex?: number }[]
  faceTop: number
}

self.onmessage = (e: MessageEvent<CharacterRequest>) => {
  const { reqId, id, skin, tier } = e.data
  const build = characterGeometry(id, skin, tier)
  const g = build.geometry
  const attributes: CharacterPayload['attributes'] = {}
  for (const [name, attr] of Object.entries(g.attributes)) {
    attributes[name] = { array: attr.array as ArrayLike<number>, itemSize: attr.itemSize }
  }
  const payload: CharacterPayload = {
    reqId,
    attributes,
    index: g.index ? (g.index.array as ArrayLike<number>) : null,
    groups: g.groups.map((gr) => ({ start: gr.start, count: gr.count, materialIndex: gr.materialIndex })),
    faceTop: build.faceTop,
  }
  // Copie structurée (pas de transfert) : les tableaux restent dans le cache du worker.
  self.postMessage(payload)
}
