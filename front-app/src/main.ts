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
   Problème visé : une PWA mobile est mise en arrière-plan, pas rechargée ; le service worker ne
   cherchait une maj qu'au (re)lancement, obligeant à tuer l'app pour l'obtenir.
   Solution : on vérifie au retour sur l'app (+ filet horaire), et quand une version est prête on
   affiche un toast persistant. L'utilisateur touche → updateSW(true) applique et recharge. Pas de
   rechargement surprise en pleine partie. */
const updateSW = registerSW({
  immediate: true,
  onNeedRefresh() {
    useToast().info('Nouvelle version disponible — touche pour mettre à jour.', {
      timeout: false,
      closeOnClick: false,
      draggable: false,
      onClick: () => updateSW(true),
    })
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
