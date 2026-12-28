import type { GameModule } from '@/core/games/types'

const SLUG = 'le_tonneau'

/**
 * Module « Le Tonneau » — le tonneau de poudre est devant un joueur (au hasard à la 1re manche, puis
 * là où il a explosé) ;
 * tout le monde choisit en secret 0 ou +1, le tonneau avance d'autant de places vers la gauche et
 * explose devant celui où il s'arrête (une vie en moins). Dernier en jeu gagnant.
 * Partie pilotée par le serveur (moteur backend LeTonneauEngine + events Reverb + lobby commun).
 */
const leTonneau: GameModule = {
  slug: SLUG,
  name: 'Le Tonneau',
  playPath: (code) => `/jeux/${SLUG}/partie/${code}`,
  routes: [
    {
      path: `/jeux/${SLUG}/partie/:gameId`,
      name: 'LeTonneauPartie',
      component: () => import('./views/LeTonneauOnline.vue'),
      props: true,
    },
  ],
}

export default leTonneau
