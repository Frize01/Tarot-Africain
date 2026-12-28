/**
 * La galerie « Nos jeux » : une cellule du cachot transformée en galerie de tableaux, un tableau
 * par jeu. Positions relevées dans images/gallery/gallery.webp, en px de son format d'origine
 * (GALLERY_SIZE, le repère) : une version agrandie de la même image peut remplacer le fichier
 * sans rien changer ici.
 */
import type { SceneQuad, SceneSize } from '@/components/scene/scene'

import torch1 from '@/assets/images/gallery/torches/torch-1.webp'
import torch2 from '@/assets/images/gallery/torches/torch-2.webp'
import torch1Off from '@/assets/images/gallery/torches/torch-1-off.webp'
import torch2Off from '@/assets/images/gallery/torches/torch-2-off.webp'
import tarotPainting from '@/assets/images/gallery/paintings/tarot-africain.webp'
import lastDrinkPainting from '@/assets/images/gallery/paintings/le-dernier-verre.webp'
import kegPainting from '@/assets/images/gallery/paintings/le-tonneau.webp'

/** Repère des positions (format d'origine de l'image), pas forcément la taille du fichier. */
export const GALLERY_SIZE: SceneSize = { w: 1248, h: 831 }

export interface GalleryCanvas {
  /** identifiant stable (ancre de défilement, clé) */
  id: string
  /** jeu exposé dans ce cadre ; null = cadre encore vide (« Bientôt ») */
  slug: string | null
  /** toile (intérieur du cadre doré), en perspective : coins haut-gauche, haut-droit, bas-droit,
   *  bas-gauche, relevés sur le bord intérieur du cadre */
  quad: SceneQuad
  /** peinture du jeu (au format de la toile) ; à défaut, toile sombre */
  art?: string
}

/** Toiles de gauche à droite (ordre du parcours sur mobile). */
export const GALLERY_CANVASES: GalleryCanvas[] = [
  { id: 'tarot', slug: 'tarot_africain', quad: [[220, 246.5], [369.4, 263.7], [367.8, 439.8], [220, 441.5]], art: tarotPainting },
  { id: 'le-tonneau', slug: 'le_tonneau', quad: [[456.5, 315.5], [523.5, 320], [523.5, 434], [456.5, 434]], art: kegPainting },
  { id: 'grand-droite', slug: null, quad: [[693.8, 258.8], [826, 241.8], [826, 439.4], [694.1, 438.2]] },
  { id: 'dernier-verre', slug: 'le_dernier_verre', quad: [[919.6, 265.2], [1028, 253.4], [1028, 350.5], [921.1, 356]], art: lastDrinkPainting },
  { id: 'petit-droite', slug: null, quad: [[975.5, 415.1], [1059, 414.8], [1059, 477.2], [977, 474.4]] },
]

/** Ouverture de la fenêtre à barreaux (la lune) : on la traverse pour rejoindre l'accueil. */
export const GALLERY_WINDOW = { x: 118, y: 68, w: 142, h: 94 }

/** Tableau sur lequel on arrive (mobile) : le jeu phare. */
export const GALLERY_START = 'tarot'

export const GALLERY_TORCHES = [
  { sprite: torch1, off: torch1Off, strip: { x: 35, y: 218, w: 108, h: 106 }, cx: 89, cy: 290, flameDuration: 1.3, flameDelay: 0, glowDuration: 2.9, glowDelay: -0.7 },
  { sprite: torch2, off: torch2Off, strip: { x: 1105, y: 223, w: 106, h: 104 }, cx: 1158, cy: 294, flameDuration: 1.45, flameDelay: -0.6, glowDuration: 3.7, glowDelay: -2.1 },
]

/** Flammes des bougies (centre) : seulement leur lumière qui palpite. */
export const GALLERY_CANDLES = [
  { cx: 124, cy: 500, duration: 2.3, delay: -0.4 },
  { cx: 165, cy: 560, duration: 2.7, delay: -1.6 },
  { cx: 1128, cy: 562, duration: 2.5, delay: -0.9 },
  { cx: 1103, cy: 636, duration: 3.1, delay: -2.2 },
]
