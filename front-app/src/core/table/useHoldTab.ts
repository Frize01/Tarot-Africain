/**
 * « Maintenir Tab » en partie (comme dans les jeux vidéo) sans casser la navigation au clavier :
 *  - appui bref sur Tab (ou Maj+Tab) → le focus passe à l'élément suivant (précédent), comme d'habitude ;
 *  - Tab maintenu plus de HOLD_MS → `held` passe à true jusqu'au relâchement.
 * Ignoré quand on écrit dans un champ, quand un autre composant a déjà géré la touche (piège de focus
 * d'une fenêtre), ou si le joueur l'a coupé (Préférences → Tableau de partie).
 * Échap, la perte du focus de la fenêtre ou un onglet masqué referment.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { usePlayerSettings } from '@/core/settings/usePlayerSettings'

const HOLD_MS = 160

const TABBABLE = [
  'a[href]', 'button:not([disabled])', 'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])', 'textarea:not([disabled])', '[tabindex]', '[contenteditable="true"]',
].join(',')

function isEditable(el: Element | null): boolean {
  if (!(el instanceof HTMLElement)) return false
  if (el.isContentEditable || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) return true
  return el instanceof HTMLInputElement && !['checkbox', 'radio', 'button', 'submit', 'range', 'reset'].includes(el.type)
}

/** Éléments atteignables avec Tab, dans l'ordre du document (limités à la fenêtre modale ouverte, s'il y en a une). */
function tabbables(): HTMLElement[] {
  const active = document.activeElement
  const scope = (active instanceof HTMLElement && active.closest('[aria-modal="true"]'))
    || document.querySelector('[aria-modal="true"]')
    || document.body
  return Array.from(scope.querySelectorAll<HTMLElement>(TABBABLE)).filter((el) =>
    el.tabIndex >= 0
    && !el.closest('[inert], [aria-hidden="true"]')
    && el.getClientRects().length > 0
    && getComputedStyle(el).visibility !== 'hidden')
}

/** Ce qu'aurait fait le navigateur pour un appui bref sur Tab. */
function moveFocus(back: boolean) {
  const list = tabbables()
  if (!list.length) return
  const i = list.indexOf(document.activeElement as HTMLElement)
  const next = i < 0
    ? (back ? list[list.length - 1] : list[0])
    : list[(i + (back ? -1 : 1) + list.length) % list.length]
  next?.focus()
}

/** @param enabled raccourci actif à cet instant (ex. pas pendant le bilan de fin de partie) */
export function useHoldTab(enabled: () => boolean = () => true) {
  const settings = usePlayerSettings()
  const held = ref(false)
  let timer = 0
  let pending: { back: boolean } | null = null

  function release() {
    window.clearTimeout(timer)
    pending = null
    held.value = false
  }

  function onKeyDown(e: KeyboardEvent) {
    if (e.key === 'Escape') { if (held.value) release(); return }
    if (e.key !== 'Tab' || e.ctrlKey || e.altKey || e.metaKey) return
    if (!settings.tabBoard || !enabled() || e.defaultPrevented || isEditable(e.target as Element)) return
    e.preventDefault()
    if (e.repeat || pending || held.value) return // touche maintenue : on attend le relâchement
    pending = { back: e.shiftKey }
    timer = window.setTimeout(() => { pending = null; held.value = true }, HOLD_MS)
  }

  function onKeyUp(e: KeyboardEvent) {
    if (e.key !== 'Tab') return
    const tap = pending
    release()
    if (tap) moveFocus(tap.back) // appui bref : navigation habituelle
  }

  const onHide = () => { if (document.hidden) release() }

  onMounted(() => {
    window.addEventListener('keydown', onKeyDown)
    window.addEventListener('keyup', onKeyUp)
    window.addEventListener('blur', release)
    document.addEventListener('visibilitychange', onHide)
  })
  onBeforeUnmount(() => {
    release()
    window.removeEventListener('keydown', onKeyDown)
    window.removeEventListener('keyup', onKeyUp)
    window.removeEventListener('blur', release)
    document.removeEventListener('visibilitychange', onHide)
  })

  return { held }
}
