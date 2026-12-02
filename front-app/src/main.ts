import { createApp } from 'vue'
import { createPinia } from 'pinia'


import App from './App.vue'
import router from './router'
import { verifySession } from './api/session'

import Toast, { POSITION, type PluginOptions } from "vue-toastification"
import "vue-toastification/dist/index.css"
// Après le CSS des toasts : main.css les restyle aux couleurs de l'app
import './asset/main.css'

const options: PluginOptions = {
    position: POSITION.BOTTOM_RIGHT,
    timeout: 3000,
    closeOnClick: true,
    pauseOnHover: true,
    draggable: true,
}

const app = createApp(App)

app.use(createPinia())
app.use(router)

app.use(Toast, options)

app.mount('#app')

// verify session on app start to avoid showing expired session errors on first request
verifySession(true)
