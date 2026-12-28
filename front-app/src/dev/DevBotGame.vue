<script setup lang="ts">
/**
 * DEV UNIQUEMENT (route /dev/partie) : ouvre une vraie partie « moi + bots » et y entre.
 * Les bots sont joués par l'IA du serveur. Sans session, une session invitée est créée.
 *   ?bots=3   nombre de bots (1 à 4 ; il faut au moins 3 joueurs au total)
 *   ?place=1  mon siège (0 = premier, par défaut) : voir la pièce depuis une autre place
 *   ?vue=2d   force la vue 2D (sinon : préférence enregistrée)
 *   ?piece=belvedere  pièce 3D (cf. core/three/building), salon par défaut
 *   ?jeu=le_tonneau   jeu (slug), Tarot par défaut
 */
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { apiHandler } from '@/api/utils'
import appApi from '@/api/appApi'
import { useAuth } from '@/composables/useAuth'
import { verifySession } from '@/api/session'
import { getGameModule } from '@/core/games/registry'
import { useViewPreference } from '@/composables/useViewPreference'

const route = useRoute()
const router = useRouter()
const { isLoggedIn, loginUser } = useAuth()
const error = ref('')

onMounted(async () => {
  if (route.query.vue === '2d' || route.query.vue === '3d') useViewPreference().mode.value = route.query.vue
  // utilisateur local périmé (session expirée) : on repasse par une connexion invité
  if (!isLoggedIn.value || !(await verifySession(true))) {
    const guest = await appApi.guestLogin('Testeur')
    if (!guest.success) { error.value = guest.message; return }
    loginUser(guest.data.user)
  }
  const bots = Math.min(4, Math.max(2, Number(route.query.bots ?? 3)))
  const place = Math.min(bots, Math.max(0, Number(route.query.place ?? 0) || 0))
  const room = typeof route.query.piece === 'string' ? route.query.piece : undefined
  const game = typeof route.query.jeu === 'string' ? route.query.jeu : undefined
  const res = await apiHandler('post', '/api/dev/bot-game', { bots, place, room, game })
  if (!res.success) { error.value = res.message; return }
  router.replace(getGameModule(res.data.game)!.playPath(res.data.code))
})
</script>

<template>
  <div class="grid min-h-screen place-items-center bg-ink-975 text-parchment-100">
    <p v-if="error" class="text-ruby-300">Impossible de lancer la partie de test : {{ error }}</p>
    <p v-else>Préparation de la partie avec les bots…</p>
  </div>
</template>
