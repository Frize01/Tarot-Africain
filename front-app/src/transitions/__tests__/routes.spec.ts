import { describe, it, expect } from 'vitest'
import type { RouteLocationNormalized } from 'vue-router'
import { pickTransition } from '../core/navigation'
import { TRANSITIONS } from '../routes'
import { homeToGallery, galleryToHome } from '../passages/window'
import { galleryToDungeon } from '../passages/door'
import { galleryToGame, gameToGallery, gameToHome } from '../passages/painting'
import { homeToSky, skyToHome } from '../passages/sky'
import { galleryToSky, skyToGallery } from '../passages/moon'

const route = (name: string | undefined, meta: Record<string, unknown> = {}) =>
  ({ name, meta, params: {}, matched: [{}] }) as unknown as RouteLocationNormalized

const home = route('home')
const gallery = route('games')
const game = route('GameDetails')
const account = route('account', { backdrop: 'sky' })
const auth = route(undefined, { backdrop: 'sky' })
const lobby = route('Lobby', { backdrop: 'smoke' })

const pick = (from: RouteLocationNormalized, to: RouteLocationNormalized, back = false) =>
  pickTransition(TRANSITIONS, { from, to, back })

describe('graphe des transitions', () => {
  it('accueil ⇄ galerie : par les fenêtres, retour par la porte', () => {
    expect(pick(home, gallery)).toBe(homeToGallery)
    expect(pick(gallery, home)).toBe(galleryToHome)
    expect(pick(gallery, home, true)).toBe(galleryToDungeon)
  })

  it('galerie ⇄ fiche de jeu : par les tableaux et la fumée', () => {
    expect(pick(gallery, game)).toBe(galleryToGame)
    expect(pick(game, gallery)).toBe(gameToGallery)
    expect(pick(game, home)).toBe(gameToHome)
  })

  it('pages sous le ciel : par le ciel depuis l\'accueil, par la lune depuis la galerie', () => {
    expect(pick(home, account)).toBe(homeToSky)
    expect(pick(home, auth)).toBe(homeToSky)
    expect(pick(account, home)).toBe(skyToHome)
    expect(pick(gallery, auth)).toBe(galleryToSky)
    expect(pick(account, gallery)).toBe(skyToGallery)
  })

  it('ailleurs : pas de transition (fondu habituel)', () => {
    expect(pick(auth, account)).toBeNull()
    expect(pick(game, lobby)).toBeNull()
    expect(pick(lobby, game)).toBeNull()
    expect(pick(account, game)).toBeNull()
  })

  it('chaque transition relie des scènes cohérentes', () => {
    for (const t of [homeToGallery, galleryToHome, galleryToDungeon, galleryToGame, gameToGallery, gameToHome, homeToSky, skyToHome, galleryToSky, skyToGallery]) {
      expect(t.from).not.toBe(t.to)
    }
  })
})
