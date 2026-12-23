/**
 * Passages de la galerie vers l'accueil, le rideau noir (pageCurtain) couvrant le changement de page :
 *  - par la fenêtre (lien Accueil de la navbar) : on traverse la fenêtre à barreaux de la cellule
 *    (GalleryView), puis on ressort par une fenêtre éclairée du château, qui recule jusqu'au héros ;
 *  - par la porte (bouton Retour, retour du navigateur) : on recule hors de la galerie, puis on
 *    ressort par la porte du cachot, qui se referme (DungeonSection) — l'inverse de l'entrée.
 * Et dans l'autre sens, de l'accueil vers la galerie (lien Jeux de la navbar) : on fonce dans une
 * fenêtre éclairée du château, puis la galerie recule depuis sa fenêtre à barreaux.
 * Enfin, de la galerie vers un jeu : on s'approche du tableau, fondu au noir, et la fiche du jeu
 * sort d'une fumée épaisse (SmokeBackdrop) ; au retour, la fumée s'épaissit et la galerie recule
 * depuis le tableau de ce jeu. Vers l'accueil (navbar), même sortie dans la fumée, puis l'accueil
 * recule depuis une fenêtre du château.
 * Vers Mon compte / l'authentification : on lève les yeux, le château descend et le ciel de nuit
 * (SkyBackdrop) arrive par le haut ; au retour, les panneaux s'effacent dans le ciel et l'on
 * redescend vers le château.
 * Entre la galerie et Mon compte / l'authentification, par la lune : on traverse la fenêtre à
 * barreaux et l'on ressort dans le ciel, près de la lune, qui recule ; au retour, on fonce vers la
 * lune et l'on rentre par la fenêtre à barreaux.
 */
import { curtainShown, drawCurtain, liftCurtain } from '@/composables/pageCurtain'
import nightSky from '@/assets/images/castle/night-sky.webp'

export type Passage = 'window' | 'door' | 'painting' | 'sky' | 'moon'

let pending: Passage | null = null
/** passage dont l'arrivée est en cours (l'accueil ne doit pas être remis en haut, cf. routeur) */
let arriving: Passage | null = null
let safety = 0
/** jeu dont on ressort (retour d'une fiche vers la galerie) */
let painting: string | null = null

export const reducedMotion = () =>
  document.documentElement.hasAttribute('data-reduced-motion')
  || window.matchMedia('(prefers-reduced-motion: reduce)').matches

/*
 * File d'attente des navigations : pendant une transition, une autre navigation (navbar, lien…)
 * annulerait celle en cours et laisserait le rideau tiré. Elle est donc mise de côté (la dernière
 * demandée), puis jouée une fois la transition finie : destination atteinte, rideau levé,
 * arrivée terminée (cf. routeur). Filet de sécurité : verrou rendu au bout de 8 s.
 */
let lockedTo: string | null = null
let lockTimer = 0
let queued: unknown = null

/** Transition lancée vers `path` : les autres navigations attendront. */
export function lockNavigation(path: string) {
  lockedTo = path
  window.clearTimeout(lockTimer)
  lockTimer = window.setTimeout(releaseNavigation, 8000)
}

/** Transition abandonnée : navigation rendue, file vidée. */
export function releaseNavigation() {
  lockedTo = null
  queued = null
  window.clearTimeout(lockTimer)
}

/** Une transition vers une autre page que `path` est en cours : la navigation doit attendre. */
export const navigationLocked = (path: string) => lockedTo !== null && path !== lockedTo

/** Met une navigation de côté (remplace celle déjà en attente). */
export function queueNavigation(to: unknown) { queued = to }

/**
 * Page `path` atteinte : si c'est la destination de la transition, attend la fin de l'arrivée
 * (rideau entièrement levé, passage terminé ; 3 s au plus), rend la navigation et renvoie celle mise en
 * attente (null s'il n'y en a pas).
 */
export async function settleNavigation(path: string): Promise<unknown> {
  if (lockedTo === null || path !== lockedTo) return null
  const t0 = performance.now()
  while ((curtainShown() || arriving) && performance.now() - t0 < 3000) {
    await new Promise((r) => window.setTimeout(r, 100))
  }
  if (lockedTo !== path) return null // verrou repris entre-temps
  const next = queued
  queued = null
  lockedTo = null
  window.clearTimeout(lockTimer)
  return next
}

/** Fin de la sortie (galerie) : rideau tiré, l'accueil fera l'arrivée. */
export function leaveBy(passage: Passage, slug: string | null = null) {
  drawCurtain()
  pending = passage
  painting = slug
  arriving = passage
  // filet de sécurité : si l'accueil ne s'affiche pas (navigation annulée…), on rend la vue
  window.clearTimeout(safety)
  safety = window.setTimeout(() => {
    if (!pending) return
    pending = null
    arriving = null
    liftCurtain(300, 0)
  }, 5000)
}

/** Par où l'accueil arrive-t-il ? (une seule fois) */
export function takePassage(): Passage | null {
  const was = pending
  pending = null
  window.clearTimeout(safety)
  return was
}

/** Jeu dont on ressort (passage « painting » vers la galerie). */
export const passagePainting = () => painting

/** Arrivée terminée. */
export function endPassage() { arriving = null }

/** Une arrivée par la porte place elle-même la page (sur le cachot) : pas de retour en haut. */
export const holdsScroll = () => arriving === 'door'

/** Recul hors de la galerie (vers la porte) : l'ombre gagne depuis les bords (`vignette`), la pièce
 *  s'éteint et se brouille (`scene`), puis le noir (`black`). Pas de dézoom : il découvrirait les
 *  bords de l'image. */
export async function playStepBack(scene: HTMLElement, vignette: HTMLElement, black: HTMLElement, duration = 850) {
  const fill = 'forwards' as const
  scene.animate(
    [{ filter: 'brightness(1) blur(0)' }, { filter: 'brightness(0.55) blur(2px)' }],
    { duration, easing: 'ease-in', fill },
  )
  vignette.animate([{ opacity: 0 }, { opacity: 1, offset: 0.7 }, { opacity: 1 }], { duration, easing: 'ease-out', fill })
  await black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.4 }, { opacity: 1 }], { duration, easing: 'ease-in', fill }).finished
}

/**
 * Étapes d'un zoom de 1 à `zoom` autour du point (ox, oy) de l'écran, qui amène ce point vers le
 * centre de l'écran sans jamais découvrir les bords de `content` (rectangle à l'écran de ce qui
 * est zoomé) : le recentrage est freiné tant que l'image ne déborde pas assez.
 */
function zoomPath(content: DOMRect, ox: number, oy: number, zoom: number, steps = 10) {
  const vw = window.innerWidth
  const vh = window.innerHeight
  const axis = (o: number, lo: number, hi: number, view: number, want: number, s: number) => {
    const min = view - o - s * (hi - o) // le bord droit (bas) reste au-delà de l'écran
    const max = -o - s * (lo - o) // le bord gauche (haut) reste en deçà
    return min > max ? (min + max) / 2 : Math.min(max, Math.max(min, want))
  }
  return Array.from({ length: steps + 1 }, (_, i) => {
    const p = i / steps
    const s = zoom ** p // progression régulière à l'œil
    const dx = axis(ox, content.left, content.right, vw, (vw / 2 - ox) * p, s)
    const dy = axis(oy, content.top, content.bottom, vh, (vh / 2 - oy) * p, s)
    return `translate(${dx}px, ${dy}px) scale(${s})`
  })
}

/** Fond de la galerie : la caméra fonce dans la fenêtre (élément `scene`, ancre `target`, image
 *  `content`), une lueur de lune discrète monte (`glow`), puis le noir (`black`). */
export async function playWindowExit(
  scene: HTMLElement, content: HTMLElement, target: HTMLElement, glow: HTMLElement, black: HTMLElement, duration = 1300,
) {
  const box = scene.getBoundingClientRect()
  const win = target.getBoundingClientRect()
  const vw = window.innerWidth
  const vh = window.innerHeight
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  // au bout, l'ouverture déborde de l'écran : on passe à travers
  const zoom = Math.max(vw / win.width, vh / win.height) * 0.92 // la fenêtre approche du plein écran sans le remplir
  scene.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const fill = 'forwards' as const
  scene.animate(
    zoomPath(content.getBoundingClientRect(), cx, cy, zoom).map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.45, 0, 0.7, 0.7)', fill },
  )
  glow.style.setProperty('--cx', `${cx}px`)
  glow.style.setProperty('--cy', `${cy}px`)
  glow.animate([{ opacity: 0 }, { opacity: 0.15, offset: 0.4 }, { opacity: 0.45 }], { duration, easing: 'ease-in', fill })
  await black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.62 }, { opacity: 1 }], { duration, easing: 'ease-in', fill }).finished
}

/** Arrivée à l'accueil : la vue (`hero`) part d'une fenêtre éclairée du château (la plus grande
 *  visible à l'écran) et recule jusqu'à la vue d'ensemble, pendant que le rideau se lève. */
/** Fenêtre éclairée du château (la plus grande entièrement à l'écran), images décodées. */
async function castleWindow(hero: HTMLElement): Promise<DOMRect | null> {
  const lights = [...hero.querySelectorAll<HTMLImageElement>('.castle-windows__light')]
  // vignettes et château décodés : sinon on zoomerait dans du vide
  await Promise.all([...hero.querySelectorAll('img')].map((img) => img.decode().catch(() => {})))
  const vw = window.innerWidth
  const vh = window.innerHeight
  return lights
    .map((img) => img.getBoundingClientRect())
    .filter((r) => r.width > 0 && r.height > 0 && r.left >= 0 && r.right <= vw && r.top >= 0 && r.bottom <= vh)
    .sort((a, b) => b.width * b.height - a.width * a.height)[0] ?? null
}

export async function playWindowArrival(hero: HTMLElement | null, duration = 1700) {
  if (!hero) { liftCurtain(500, 0); endPassage(); return }
  const win = await castleWindow(hero)
  if (!win) { liftCurtain(600, 0); endPassage(); return }
  const vw = window.innerWidth
  const vh = window.innerHeight

  const box = hero.getBoundingClientRect()
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  const zoom = Math.min(30, Math.max(vw / win.width, vh / win.height) * 0.78) // part près de la fenêtre, sans la remplir
  hero.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const anim = hero.animate(
    zoomPath(box, cx, cy, zoom).reverse().map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.25, 0.8, 0.25, 1)' },
  )
  liftCurtain(Math.round(duration * 0.45), 0)
  await anim.finished.catch(() => {})
  hero.style.transformOrigin = ''
  endPassage()
}

/** Défilement doux de la page jusqu'à `y` (résolu une fois arrivé). */
export function smoothScrollTo(y: number): Promise<void> {
  const start = window.scrollY
  const distance = y - start
  if (Math.abs(distance) < 2) return Promise.resolve()
  const duration = Math.min(900, Math.max(400, Math.abs(distance) * 0.6))
  const ease = (t: number) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2)
  return new Promise((resolve) => {
    const t0 = performance.now()
    const step = (now: number) => {
      const t = Math.min(1, (now - t0) / duration)
      window.scrollTo(0, start + distance * ease(t))
      if (t < 1) requestAnimationFrame(step)
      else resolve()
    }
    requestAnimationFrame(step)
  })
}

/** Calque plein écran temporaire (lueur, noir), au-dessus de la page et sous le rideau. */
function overlay(background: string) {
  const el = document.createElement('div')
  el.setAttribute('aria-hidden', 'true')
  Object.assign(el.style, { position: 'fixed', inset: '0', zIndex: '250', pointerEvents: 'none', opacity: '0', background })
  document.body.appendChild(el)
  return el
}

/**
 * Départ de l'accueil vers la galerie : on fonce dans une fenêtre éclairée du château (`hero`), sa
 * lueur chaude monte un peu, puis le noir ; le rideau reste tiré pour la galerie. Faux si aucune
 * fenêtre n'est à l'écran (rien n'a été joué).
 */
export async function playWindowEnter(hero: HTMLElement, duration = 1300): Promise<boolean> {
  const win = await castleWindow(hero)
  if (!win) return false
  const vw = window.innerWidth
  const vh = window.innerHeight
  const box = hero.getBoundingClientRect()
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  const zoom = Math.min(30, Math.max(vw / win.width, vh / win.height) * 0.92) // la fenêtre approche du plein écran sans le remplir
  hero.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const glow = overlay(`radial-gradient(circle at ${cx}px ${cy}px, rgb(255 214 150 / 0.55) 0%, rgb(255 170 90 / 0.25) 22%, transparent 55%)`)
  const black = overlay('var(--color-black)')
  const fill = 'forwards' as const
  hero.animate(zoomPath(box, cx, cy, zoom).map((transform) => ({ transform })), { duration, easing: 'cubic-bezier(0.45, 0, 0.7, 0.7)', fill })
  glow.animate([{ opacity: 0 }, { opacity: 0.15, offset: 0.4 }, { opacity: 0.45 }], { duration, easing: 'ease-in', fill })
  await black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.62 }, { opacity: 1 }], { duration, easing: 'ease-in', fill }).finished
  drawCurtain()
  glow.remove()
  black.remove()
  return true
}

/** Arrivée dans la galerie par sa fenêtre : la pièce (`scene`, image `content`) part collée à la
 *  fenêtre à barreaux (`target`) et recule jusqu'à la vue d'ensemble, pendant que le rideau se lève. */
export async function playGalleryArrival(scene: HTMLElement, content: HTMLElement, target: HTMLElement, duration = 1700) {
  const img = content instanceof HTMLImageElement ? content : null
  await img?.decode().catch(() => {})
  const vw = window.innerWidth
  const vh = window.innerHeight
  const box = scene.getBoundingClientRect()
  const win = target.getBoundingClientRect()
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  const zoom = Math.max(vw / win.width, vh / win.height) * 0.78 // part près de la fenêtre, sans la remplir
  scene.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const anim = scene.animate(
    zoomPath(content.getBoundingClientRect(), cx, cy, zoom).reverse().map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.25, 0.8, 0.25, 1)' },
  )
  liftCurtain(Math.round(duration * 0.45), 0)
  // venue du ciel (par la lune) : le sombre tient lieu de rideau et s'efface de même
  document.getElementById(SKY_ID)?.remove()
  clearMoonDark(Math.round(duration * 0.45))
  await anim.finished.catch(() => {})
  scene.style.transformOrigin = ''
  endPassage()
}

/** Zoom vers un tableau : il occupe une bonne part de l'écran, sans le remplir. */
function paintingZoom(r: DOMRect) {
  return Math.max(1.2, Math.min(3, (window.innerWidth * 0.7) / r.width, (window.innerHeight * 0.7) / r.height))
}

/** Galerie → jeu : on s'approche du tableau (`target`) sans y entrer, puis fondu au noir (`black`) ;
 *  le rideau reste tiré pour la fiche du jeu. */
export async function playPaintingEnter(scene: HTMLElement, content: HTMLElement, target: HTMLElement, black: HTMLElement, duration = 950) {
  const box = scene.getBoundingClientRect()
  const r = target.getBoundingClientRect()
  const vw = window.innerWidth
  const vh = window.innerHeight
  const cx = r.left + r.width / 2
  const cy = r.top + r.height / 2
  const zoom = paintingZoom(r)
  scene.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const fill = 'forwards' as const
  scene.animate(
    zoomPath(content.getBoundingClientRect(), cx, cy, zoom).map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.4, 0, 0.3, 1)', fill },
  )
  await black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.45 }, { opacity: 1 }], { duration, easing: 'ease-in', fill }).finished
  leaveBy('painting')
}

/** Sortie d'une fiche de jeu : la page s'efface (`content`) dans la fumée qui s'épaissit, puis le
 *  noir ; le rideau reste tiré pour la page suivante, qui arrive par `passage` (galerie : depuis
 *  le tableau du jeu `slug` ; accueil : par une fenêtre du château). */
export async function playSmokeExit(
  content: HTMLElement, passage: Passage, slug: string | null, thicken: (ms: number) => Promise<void>, duration = 900,
) {
  const fill = 'forwards' as const
  const black = overlay('var(--color-black)')
  content.animate([{ opacity: 1 }, { opacity: 0 }], { duration: duration * 0.6, easing: 'ease-in', fill })
  black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.5 }, { opacity: 1 }], { duration, easing: 'ease-in', fill })
  await thicken(duration)
  leaveBy(passage, slug)
  black.remove()
}

/** Arrivée dans la galerie par un tableau (retour d'une fiche) : la pièce part rapprochée du
 *  tableau (`target`) et recule jusqu'à la vue habituelle, pendant que le rideau se lève. */
export async function playPaintingArrival(scene: HTMLElement, content: HTMLElement, target: HTMLElement, duration = 1300) {
  const img = content instanceof HTMLImageElement ? content : null
  await img?.decode().catch(() => {})
  const box = scene.getBoundingClientRect()
  const r = target.getBoundingClientRect()
  const cx = r.left + r.width / 2
  const cy = r.top + r.height / 2
  scene.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const anim = scene.animate(
    zoomPath(content.getBoundingClientRect(), cx, cy, paintingZoom(r)).reverse().map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.25, 0.8, 0.25, 1)' },
  )
  liftCurtain(Math.round(duration * 0.55), 0)
  await anim.finished.catch(() => {})
  scene.style.transformOrigin = ''
  endPassage()
}

// ─── Le ciel : accueil ⇄ Mon compte / authentification ───

const SKY_ID = 'sky-veil'

/**
 * Calque du ciel de nuit, identique au décor SkyBackdrop (même cadrage, même assombrissement) :
 * au-dessus des pages, sous la navbar. Prolongé vers le bas d'un dégradé qui le fond dans le ciel
 * du château pendant le mouvement (le bas du ciel de nuit est plus clair).
 */
function skyVeil(): HTMLElement {
  document.getElementById(SKY_ID)?.remove()
  const veil = document.createElement('div')
  veil.id = SKY_ID
  veil.setAttribute('aria-hidden', 'true')
  Object.assign(veil.style, {
    position: 'fixed', left: '0', right: '0', top: '0', height: '100lvh', zIndex: '45',
    pointerEvents: 'none', background: '#141c26',
  })
  veil.innerHTML = `
    <img src="${nightSky}" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:70% 50%">
    <div style="position:absolute;inset:0;background:linear-gradient(to bottom, transparent 40%, rgb(10 14 20 / 0.35) 100%)"></div>
    <div style="position:absolute;left:0;right:0;top:100%;height:30vh;background:linear-gradient(to bottom, #33363a, rgb(23 49 66 / 0))"></div>`
  document.body.appendChild(veil)
  return veil
}

/** Passage tenu (le calque du ciel couvre le changement de page) jusqu'à ce que la page d'arrivée
 *  le retire ; filet de sécurité : on rend la vue au bout de 5 s. */
function hold(passage: Passage) {
  pending = passage
  arriving = passage
  window.clearTimeout(safety)
  safety = window.setTimeout(() => {
    pending = null
    arriving = null
    document.getElementById(SKY_ID)?.remove()
    document.getElementById(MOON_DARK_ID)?.remove()
    liftCurtain(300, 0)
  }, 5000)
}
const holdSky = () => hold('sky')

const SKY_EASE = 'cubic-bezier(0.55, 0, 0.3, 1)'

/** Accueil → Mon compte / authentification : on lève les yeux, la page (`page`, en haut) descend
 *  et sort par le bas pendant que le ciel arrive par le haut ; le ciel reste pour la page suivante. */
export async function playSkyRise(page: HTMLElement, duration = 1300) {
  const veil = skyVeil()
  const img = veil.querySelector('img')
  await img?.decode().catch(() => {})
  const fill = 'forwards' as const
  const drop = veil.getBoundingClientRect().height
  veil.animate([{ transform: 'translateY(-100%)' }, { transform: 'translateY(0)' }], { duration, easing: SKY_EASE, fill })
  await page.animate([{ transform: 'translateY(0)' }, { transform: `translateY(${drop}px)` }], { duration, easing: SKY_EASE, fill }).finished
  holdSky()
}

/** Arrivée sous le ciel (SkyBackdrop affiché) : le calque s'efface, la page apparaît dessous. */
export async function arriveUnderSky() {
  const veil = document.getElementById(SKY_ID)
  if (!veil) return
  await veil.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 450, easing: 'ease-out', fill: 'forwards' }).finished
  veil.remove()
  endPassage()
}

/** Mon compte / authentification → accueil : les panneaux s'effacent dans le ciel ; l'accueil
 *  fera la descente (playSkyDescent). */
export async function playSkyLeave(duration = 450) {
  const veil = skyVeil()
  await veil.querySelector('img')?.decode().catch(() => {})
  await veil.animate([{ opacity: 0 }, { opacity: 1 }], { duration, easing: 'ease-in', fill: 'forwards' }).finished
  holdSky()
}

/** Arrivée à l'accueil depuis le ciel : on redescend, le ciel part par le haut et la page (`page`)
 *  remonte depuis le bas. */
export async function playSkyDescent(page: HTMLElement, duration = 1300) {
  const veil = document.getElementById(SKY_ID)
  if (!veil) { endPassage(); return }
  const drop = veil.getBoundingClientRect().height
  const fill = 'forwards' as const
  veil.animate([{ transform: 'translateY(0)' }, { transform: 'translateY(-100%)' }], { duration, easing: SKY_EASE, fill })
  await page.animate([{ transform: `translateY(${drop}px)` }, { transform: 'translateY(0)' }], { duration, easing: SKY_EASE }).finished
  veil.remove()
  endPassage()
}

// ─── La lune : galerie ⇄ Mon compte / authentification ───

/** La lune dans l'image du ciel de nuit (fraction de sa largeur et de sa hauteur) et sa taille. */
const MOON = { x: 965 / 1344, y: 135 / 756 }
const SKY_SIZE = { w: 1344, h: 756 }
const MOON_ZOOM = 3.2
const MOON_DARK_ID = 'moon-dark'

/** Le sombre qui cache la fin d'un zoom (la fenêtre ou la lune ne sont jamais atteintes) : il
 *  monte sur la seconde moitié du zoom, puis la page d'arrivée l'efface. */
function moonDark(duration: number) {
  const dark = overlay('#05070a')
  dark.id = MOON_DARK_ID
  return dark.animate([{ opacity: 0 }, { opacity: 0, offset: 0.45 }, { opacity: 1 }], { duration, easing: 'ease-in', fill: 'forwards' }).finished
}
function clearMoonDark(duration: number) {
  const dark = document.getElementById(MOON_DARK_ID)
  dark?.animate([{ opacity: 1 }, { opacity: 0 }], { duration, easing: 'ease-out', fill: 'forwards' })
    .finished.then(() => dark.remove(), () => dark.remove())
}

/** Étapes du zoom du calque du ciel vers la lune (cadrage de SkyBackdrop : cover, 70 % 50 %). */
function moonFrames(veil: HTMLElement) {
  // boîte du calcul sans la transformation en cours (le calque peut déjà être agrandi) ; il est fixé en haut à gauche
  const r = new DOMRect(0, 0, veil.offsetWidth, veil.offsetHeight)
  const s = Math.max(r.width / SKY_SIZE.w, r.height / SKY_SIZE.h)
  const w = SKY_SIZE.w * s
  const h = SKY_SIZE.h * s
  const mx = r.left + (r.width - w) * 0.7 + MOON.x * w
  const my = r.top + (r.height - h) * 0.5 + MOON.y * h
  veil.style.transformOrigin = `${mx - r.left}px ${my - r.top}px`
  return zoomPath(r, mx, my, MOON_ZOOM).map((transform) => ({ transform }))
}

/** Galerie → Mon compte / authentification : on fonce dans la fenêtre à barreaux (comme vers
 *  l'accueil), tout devient sombre, et l'on ressort dans le ciel, tout près de la lune. */
export async function playWindowToSky(
  scene: HTMLElement, content: HTMLElement, target: HTMLElement, glow: HTMLElement, duration = 1300,
) {
  const veil = skyVeil()
  veil.style.opacity = '0'
  await veil.querySelector('img')?.decode().catch(() => {})
  const frames = moonFrames(veil)
  veil.style.transform = frames[frames.length - 1]!.transform
  const box = scene.getBoundingClientRect()
  const win = target.getBoundingClientRect()
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  const zoom = Math.max(window.innerWidth / win.width, window.innerHeight / win.height) * 0.92
  scene.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const fill = 'forwards' as const
  scene.animate(
    zoomPath(content.getBoundingClientRect(), cx, cy, zoom).map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.45, 0, 0.7, 0.7)', fill },
  )
  glow.style.setProperty('--cx', `${cx}px`)
  glow.style.setProperty('--cy', `${cy}px`)
  glow.animate([{ opacity: 0 }, { opacity: 0.15, offset: 0.4 }, { opacity: 0.45 }], { duration, easing: 'ease-in', fill })
  await moonDark(duration)
  veil.style.opacity = '1'
  hold('moon')
}

/** Arrivée sous le ciel depuis la galerie : la vue recule depuis la lune jusqu'au ciel entier,
 *  puis le calque s'efface sur la page. */
export async function arriveFromMoon(duration = 1500) {
  const veil = document.getElementById(SKY_ID)
  if (!veil) { endPassage(); return }
  const frames = moonFrames(veil).reverse()
  clearMoonDark(600)
  await veil.animate(frames, { duration, easing: 'cubic-bezier(0.25, 0.8, 0.25, 1)', fill: 'forwards' }).finished
  await veil.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 350, easing: 'ease-out', fill: 'forwards' }).finished
  veil.remove()
  endPassage()
}

/** Mon compte / authentification → galerie : les panneaux s'effacent dans le ciel, on fonce vers
 *  la lune, tout devient sombre ; la galerie recule ensuite depuis sa fenêtre à barreaux (playGalleryArrival). */
export async function playSkyToMoon(duration = 1100) {
  const veil = skyVeil()
  await veil.querySelector('img')?.decode().catch(() => {})
  const fill = 'forwards' as const
  await veil.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 400, easing: 'ease-in', fill }).finished
  veil.animate(moonFrames(veil), { duration, easing: 'cubic-bezier(0.45, 0, 0.7, 0.7)', fill })
  await moonDark(duration)
  hold('window')
}
