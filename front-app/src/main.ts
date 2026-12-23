import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'
import { registerSW } from 'virtual:pwa-register'


import App from './App.vue'
import router from './router'
import { queryClient } from './api/queryClient'
import { installErrorReporter } from './api/errorReporter'
import { verifySession } from './api/session'
import UpdateToast from './components/UpdateToast.vue'

import Toast, { POSITION, type PluginOptions, useToast } from "vue-toastification"
import "vue-toastification/dist/index.css"
// Après le CSS des toasts : main.css les restyle aux couleurs de l'app
import './assets/styles/main.css'

const options: PluginOptions = {
    position: POSITION.BOTTOM_RIGHT,
    timeout: 3000,
    closeOnClick: true,
    pauseOnHover: true,
    draggable: true,
}

const app = createApp(App)

installErrorReporter(app)

app.use(createPinia())
app.use(router)
app.use(VueQueryPlugin, { queryClient })

app.use(Toast, options)

app.mount('#app')

// verify session on app start to avoid showing expired session errors on first request
verifySession(true)

// Utilisateur à jour sans recharger la page (pièces créditées par l'admin, rôle admin…) :
// on redemande /api/user à chaque changement de page et au retour sur l'onglet.
// verifySession ne refait l'appel que si le dernier date de plus de 30 s.
router.afterEach(() => { verifySession() })
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') verifySession()
})

/* ───────── Mises à jour de la PWA ─────────
   Selon les recommandations web.dev / Workbox / vite-plugin-pwa (« proposer un rechargement ») :
   - recherche d'une nouvelle version au retour sur l'app et toutes les 15 min, seulement en ligne et
     si le serveur répond (guide « Periodic Service Worker Updates » de vite-plugin-pwa) ; elle se
     télécharge en coulisses (quelques secondes) ;
   - prête : un toast dédié le dit, avec « Mettre à jour » et « Plus tard ». Fermé, il revient : au
     changement de page suivant, au retour sur l'app, et au bout de 3 min, tant que la mise à jour
     n'est pas faite ;
   - appliquée aussi sans rien demander quand ça ne gêne pas : au changement de page (on charge
     directement la page demandée avec la nouvelle version, comme un chargement ordinaire) et quand
     l'app passe en arrière-plan (elle est neuve au retour).
   Dans un salon ou une partie (route Lobby), ni toast ni rechargement : on attend d'en sortir. */
let updateReady = false
let updating = false
/** marqueur posé juste avant de recharger : la nouvelle version l'annonce en arrivant */
const UPDATED_KEY = 'app-updated'
try {
  if (sessionStorage.getItem(UPDATED_KEY)) {
    sessionStorage.removeItem(UPDATED_KEY)
    // une fois la page affichée (avant, le conteneur des toasts n'écoute pas encore)
    void router.isReady().then(() => window.setTimeout(() => {
      useToast().success(`Application mise à jour vers la version ${__APP_VERSION__}`, { timeout: 5000 })
    }, 600))
  }
} catch { /* stockage indisponible (navigation privée…) : pas de message */ }
const inGame = () => router.currentRoute.value.name === 'Lobby'

/** Active la nouvelle version et recharge, sur `url` (par défaut la page actuelle). */
function applyUpdate(url?: string) {
  if (updating) return
  updating = true
  try { sessionStorage.setItem(UPDATED_KEY, '1') } catch { /* sans message, tant pis */ }
  if (url && url !== location.pathname + location.search + location.hash) history.pushState(history.state, '', url)
  void updateSW(true) // le nouveau service worker prend la main, puis la page se recharge
  // filet : si le rechargement n'a pas eu lieu (service worker bloqué…), on recharge nous-mêmes
  window.setTimeout(() => location.reload(), 4000)
}

const UPDATE_TOAST = 'app-update-ready'
/** délai avant de reproposer la mise à jour après « Plus tard » */
const REMIND_MS = 3 * 60 * 1000
let toastShown = false
let remindTimer = 0
/** toast « nouvelle version disponible » (pas dans un salon : on attend d'en sortir) */
function offerUpdate() {
  if (!updateReady || updating || toastShown || inGame()) return
  window.clearTimeout(remindTimer)
  toastShown = true
  useToast()(
    { component: UpdateToast, listeners: { update: () => applyUpdate() } },
    {
      id: UPDATE_TOAST, timeout: false, closeOnClick: false, draggable: false, icon: false,
      // fermé (« Plus tard », croix, glissé) : il reviendra
      onClose: () => {
        toastShown = false
        if (updating) return
        remindTimer = window.setTimeout(offerUpdate, REMIND_MS)
      },
    },
  )
}

let checkForUpdate: () => void = () => {}

const updateSW = registerSW({
  immediate: true,
  onNeedRefresh() {
    updateReady = true
    if (document.visibilityState === 'hidden' && !inGame()) applyUpdate()
    else offerUpdate()
  },
  onRegisteredSW(swUrl, registration) {
    if (!registration) return
    checkForUpdate = async () => {
      if (updateReady || registration.installing || !navigator.onLine) return
      try {
        // le serveur répond-il ? (sinon update() échouerait, ou pire, en pleine coupure réseau)
        const res = await fetch(swUrl, { cache: 'no-store', headers: { 'cache-control': 'no-cache' } })
        if (res.status === 200) await registration.update()
      } catch { /* hors ligne : on réessaiera */ }
    }
    setInterval(checkForUpdate, 15 * 60 * 1000)
  },
})
// retour sur l'app : on cherche une nouvelle version, ou on repropose celle qui attend
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState !== 'visible') return
  checkForUpdate()
  offerUpdate()
})
// changement de page (refusé par le garde ci-dessous si une version attend… sauf d'un salon à l'autre) :
// on repropose la mise à jour, par exemple en sortant d'une partie
router.afterEach((_to, _from, failure) => { if (!failure) offerUpdate() })

// changement de page : on arrive sur la page demandée avec la nouvelle version (un salon se charge
// très bien par son adresse). Pas d'un salon à l'autre : une partie peut s'y enchaîner.
router.beforeEach((to, from) => {
  if (!updateReady || updating || !from.name || (from.name === 'Lobby' && to.name === 'Lobby')) return true
  applyUpdate(to.fullPath)
  return false
})
// app mise en arrière-plan : mise à jour en coulisses
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'hidden' && updateReady && !inGame()) applyUpdate()
})
