import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'
import { registerSW } from 'virtual:pwa-register'


import App from './App.vue'
import router from './router'
import { queryClient } from './api/queryClient'
import { installErrorReporter } from './api/errorReporter'
import { verifySession } from './api/session'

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
   Une PWA mobile est mise en arrière-plan, pas rechargée : on cherche une nouvelle version au retour
   sur l'app (+ filet horaire). Quand elle est prête, on l'applique tout seul, mais seulement à un
   moment sans risque, jamais en plein salon ni en pleine partie :
   - au prochain changement de page : au lieu de la navigation interne, on charge directement la
     page demandée avec la nouvelle version (ça ressemble à un chargement de page ordinaire) ;
   - quand l'app passe en arrière-plan : on la met à jour en coulisses, elle est neuve au retour.
   Dans un salon ou une partie (route Lobby), on attend d'en sortir. */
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

const updateSW = registerSW({
  immediate: true,
  onNeedRefresh() {
    updateReady = true
    if (document.visibilityState === 'hidden' && !inGame()) applyUpdate()
  },
  onRegisteredSW(_swUrl, registration) {
    if (!registration) return
    const check = () => { registration.update().catch(() => { /* hors ligne : on réessaiera */ }) }
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') check()
    })
    window.addEventListener('focus', check)
    setInterval(check, 60 * 60 * 1000) // filet horaire si l'app reste ouverte longtemps
  },
})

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
