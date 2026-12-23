/**
 * Diagnostic de l'écran (cf. components/ViewportDebug.vue) : ouvert ou fermé en touchant 5 fois le
 * numéro de version en bas du panneau Paramètres. Gardé d'une ouverture de l'app à l'autre.
 */
import { ref, watch } from 'vue'

const KEY = 'viewport-debug'
export const viewportDebug = ref(localStorage.getItem(KEY) === '1')
watch(viewportDebug, (on) => {
  if (on) localStorage.setItem(KEY, '1')
  else localStorage.removeItem(KEY)
})

let taps = 0
let last = 0
/** 5 touches rapprochées (moins d'une seconde entre deux) : bascule le diagnostic. */
export function tapForViewportDebug() {
  const now = Date.now()
  taps = now - last < 1000 ? taps + 1 : 1
  last = now
  if (taps >= 5) {
    taps = 0
    viewportDebug.value = !viewportDebug.value
  }
}
