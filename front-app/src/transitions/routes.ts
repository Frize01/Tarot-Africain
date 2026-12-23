/**
 * Le graphe des transitions entre pages : pour chaque changement de page, la transition jouée
 * (la première ligne qui correspond). Sans ligne, le fondu habituel entre pages (App.vue).
 * Une nouvelle transition : un fichier dans passages/, une ligne ici, et les pages concernées
 * déclarent leur scène (useTransitionScene).
 */
import type { Edge, RouteTest } from './core/navigation'
import { homeToGallery, galleryToHome } from './passages/window'
import { galleryToDungeon } from './passages/door'
import { galleryToGame, gameToGallery, gameToHome } from './passages/painting'
import { homeToSky, skyToHome } from './passages/sky'
import { galleryToSky, skyToGallery } from './passages/moon'

const page = (name: string): RouteTest => (route) => route.name === name
/** Mon compte, authentification : les pages sous le ciel */
const underSky: RouteTest = (route) => route.meta.backdrop === 'sky'

const home = page('home')
const gallery = page('games')
const game = page('GameDetails')

export const TRANSITIONS: Edge[] = [
  { from: home, to: gallery, transition: homeToGallery },
  { from: home, to: underSky, transition: homeToSky },

  // retour (bouton Retour, navigateur) : par la porte du cachot ; sinon par la fenêtre
  { from: gallery, to: home, transition: ({ back }) => (back ? galleryToDungeon : galleryToHome) },
  { from: gallery, to: underSky, transition: galleryToSky },
  { from: gallery, to: game, transition: galleryToGame },

  { from: game, to: gallery, transition: gameToGallery },
  { from: game, to: home, transition: gameToHome },

  { from: underSky, to: home, transition: skyToHome },
  { from: underSky, to: gallery, transition: skyToGallery },
]
