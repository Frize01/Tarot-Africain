<script setup lang="ts">
/**
 * Rouage des paramètres en partie, commun à tous les jeux (coin haut gauche de la table).
 * Au clic, il s'agrandit en panneau à onglets :
 *  - Préférences : affichage 2D / 3D, qualité 3D, son, vibrations (réglages du navigateur) ;
 *  - Partie      : code, infos fournies par le jeu (manche…), joueurs, et les actions :
 *      mettre en pause / reprendre (hôte), quitter (reprenable), proposer un vote
 *      (arrêter la partie, passer un absent en IA), abandonner (définitif).
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import '@/core/settings/settings.css'
import type { TableFact, TablePlayer } from './types'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{
  roomCode: string
  facts: TableFact[]
  players: TablePlayer[]
  /** un vote est déjà en cours (un seul à la fois) */
  votePending?: boolean
  /** l'arrêt est déjà voté : la partie s'arrête à la fin de la manche */
  stopScheduled?: boolean
  /** le joueur local est l'hôte : il peut mettre la partie en pause */
  canPause?: boolean
  /** la partie est en pause */
  paused?: boolean
}>()
const emit = defineEmits<{
  quit: []; abandon: []; vote: [type: 'stop' | 'ai', target?: string]; pause: [paused: boolean]
}>()

const pauseHint = computed(() => props.paused
  ? "Le joueur dont c'est le tour retrouve son temps"
  : "Tout s'arrête, reprise quand tu veux (7 jours max)")

/** Pause / reprise, puis on referme : l'écran de pause s'affiche par-dessus la table. */
function togglePause() {
  emit('pause', !props.paused)
  close()
}

const open = ref(false)
const tab = ref<'prefs' | 'partie'>('prefs')
// action en attente de confirmation (une seule à la fois)
const confirming = ref<'quit' | 'stop' | 'abandon' | null>(null)

function toggle() {
  open.value = !open.value
}
function close() {
  open.value = false
}
// on referme : les confirmations repartent de zéro
watch(open, (v) => { if (!v) confirming.value = null })

function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape' && open.value) close()
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

// copie du code de la partie
const copied = ref(false)
async function copyCode() {
  try {
    await navigator.clipboard.writeText(props.roomCode)
    copied.value = true
    setTimeout(() => (copied.value = false), 1500)
  } catch { /* presse-papiers indisponible : le code reste lisible */ }
}

const alive = computed(() => props.players.filter((p) => !p.eliminated).length)
const me = computed(() => props.players.find((p) => p.isMe))
// proposer un vote : il faut être à table (pas après un abandon), un seul vote à la fois
// éliminé : plus de tour à jouer (pas d'IA à sa place) ni rien à abandonner
const meOut = computed(() => !!me.value?.eliminated || !!me.value?.abandoned)
const canPropose = computed(() => !!me.value && !me.value.abandoned && !props.votePending)
// absents qu'on peut passer en IA (ceux qui ont abandonné y sont déjà)
const canTargetAi = (p: TablePlayer) => !!p.away && !p.isBot && !p.isMe && !p.abandoned && !p.eliminated && !!p.userId

/** Lance le vote puis referme le panneau : le bandeau du vote s'affiche au-dessus de la table. */
function propose(type: 'stop' | 'ai', target?: string) {
  emit('vote', type, target)
  close()
}
</script>

<template>
  <div class="gs" :class="{ open }">
    <Transition name="gs-fade">
      <div v-if="open" class="gs-backdrop" aria-hidden="true" @click="close" />
    </Transition>

    <Transition name="gs-grow">
      <section v-if="open" id="game-settings" class="gs-panel" role="dialog" aria-label="Paramètres de la partie">
        <!-- le titre laisse la place au rouage, posé par-dessus en haut à gauche -->
        <header class="gs-head">
          <h2 class="gs-title">Paramètres</h2>
        </header>
        <!-- onglets pleine largeur, soulignés -->
        <div class="gs-tabs" role="tablist">
          <button
            role="tab" class="gs-tab" :class="{ active: tab === 'prefs' }"
            :aria-selected="tab === 'prefs'" @click="tab = 'prefs'"
          >Préférences</button>
          <button
            role="tab" class="gs-tab" :class="{ active: tab === 'partie' }"
            :aria-selected="tab === 'partie'" @click="tab = 'partie'"
          >Partie</button>
          <span class="gs-tab-bar" :style="{ transform: `translateX(${tab === 'prefs' ? 0 : 100}%)` }" aria-hidden="true" />
        </div>

        <div class="gs-body">
          <!-- ───────── Préférences (communes à la navbar) ───────── -->
          <PlayerPreferences v-if="tab === 'prefs'" in-game role="tabpanel" />

          <!-- ───────── Partie ───────── -->
          <div v-else role="tabpanel" class="gs-list">
            <div class="gs-row">
              <div>
                <p class="gs-label">Code de la partie</p>
                <p class="gs-code">{{ roomCode }}</p>
              </div>
              <button class="gs-btn" @click="copyCode"><template v-if="copied">Copié <VIcon name="check" /></template><template v-else>Copier</template></button>
            </div>

            <dl v-if="facts.length" class="gs-facts">
              <div v-for="f in facts" :key="f.label">
                <dt>{{ f.label }}</dt>
                <dd>{{ f.value }}</dd>
              </div>
            </dl>

            <div>
              <p class="gs-section">Joueurs <span>{{ alive }} en jeu</span></p>
              <ul class="gs-players">
                <li v-for="p in players" :key="p.id" :class="{ out: p.eliminated }">
                  <span class="gs-dot" :style="{ background: p.away ? 'var(--color-mist-700)' : (p.color ?? 'var(--color-gold-500)') }">
                    <VIcon v-if="p.away" name="robot" />
                  </span>
                  <span class="gs-name">{{ p.name }}</span>
                  <span v-if="p.isMe" class="gs-tag">Toi</span>
                  <span v-if="p.isHost" class="gs-tag gold">Host</span>
                  <span v-if="p.abandoned" class="gs-tag red">Abandon</span>
                  <span v-else-if="p.away && !p.isBot && !p.eliminated" class="gs-tag grey" title="A quitté l'écran : l'IA joue à sa place">IA</span>
                  <span v-if="p.eliminated && !p.abandoned" class="gs-tag red">Éliminé</span>
                  <span v-if="p.detail" class="gs-detail">{{ p.detail }}<VIcon v-if="p.detailIcon" :name="p.detailIcon" class="gs-detail-icon" /></span>
                  <button
                    v-if="canTargetAi(p)" class="gs-mini" :disabled="!canPropose"
                    :title="`Proposer aux joueurs présents de laisser l'IA jouer pour ${p.name} sans attendre`"
                    @click="propose('ai', p.userId)"
                  >Passer en IA</button>
                </li>
              </ul>
              <p v-if="votePending" class="gs-hint gs-note">Un vote est en cours.</p>
            </div>

            <div class="gs-danger">
              <!-- Pause (hôte) : tout est gelé, la partie reste reprenable même si tout le monde part -->
              <button v-if="canPause" class="gs-btn wide" @click="togglePause">
                {{ paused ? 'Reprendre la partie' : 'Mettre en pause' }}
                <small>{{ pauseHint }}</small>
              </button>

              <!-- Quitter : on sort, l'IA joue à notre place, partie reprenable depuis l'accueil -->
              <div v-if="confirming === 'quit'" class="gs-confirm" role="alertdialog" aria-label="Quitter la partie">
                <p>{{ meOut ? "Tu es éliminé : tu pourras revenir voir la fin de la partie depuis l'accueil." : "L'IA jouera à ta place, tu pourras revenir depuis l'accueil." }}</p>
                <div class="gs-confirm-actions">
                  <button class="gs-btn" @click="confirming = null">Annuler</button>
                  <button class="gs-btn primary" @click="emit('quit')">Quitter</button>
                </div>
              </div>
              <button v-else class="gs-btn wide" @click="confirming = 'quit'">
                Quitter la partie
                <small>{{ meOut ? 'Tu peux revenir voir la fin' : "L'IA joue à ta place, tu peux revenir" }}</small>
              </button>

              <!-- Arrêter : proposé au vote des joueurs présents -->
              <div v-if="confirming === 'stop'" class="gs-confirm" role="alertdialog" aria-label="Arrêter la partie">
                <p>Les joueurs présents vont voter. Si la majorité accepte, la manche en cours se termine puis la partie s'arrête ; le classement se fait sur les vies à ce moment-là.</p>
                <div class="gs-confirm-actions">
                  <button class="gs-btn" @click="confirming = null">Annuler</button>
                  <button class="gs-btn primary" @click="propose('stop')">Lancer le vote</button>
                </div>
              </div>
              <button v-else class="gs-btn wide" :disabled="!canPropose || stopScheduled" @click="confirming = 'stop'">
                Arrêter la partie
                <small>{{ stopScheduled ? 'Voté : fin de la partie à la fin de la manche' : 'Soumis au vote des joueurs' }}</small>
              </button>

              <!-- Abandonner : définitif -->
              <div v-if="confirming === 'abandon'" class="gs-confirm danger" role="alertdialog" aria-label="Abandonner la partie">
                <p><b>C'est définitif.</b> Tu seras éliminé (l'IA finit la manche en cours à ta place), la défaite compte dans tes stats et tu ne pourras pas revenir dans cette partie.</p>
                <div class="gs-confirm-actions">
                  <button class="gs-btn" @click="confirming = null">Annuler</button>
                  <button class="gs-btn danger" @click="emit('abandon')">Abandonner définitivement</button>
                </div>
              </div>
              <button v-else-if="!meOut" class="gs-btn wide danger-ghost" @click="confirming = 'abandon'">
                Abandonner
                <small>Définitif : tu es éliminé</small>
              </button>
            </div>
          </div>
        </div>
      </section>
    </Transition>

    <button
      class="gs-gear" :aria-expanded="open" aria-controls="game-settings"
      :aria-label="open ? 'Fermer les paramètres' : 'Paramètres de la partie'" @click="toggle"
    >
      <VIcon name="settings" />
    </button>
  </div>
</template>

<style scoped>
.gs {
  /* couleurs (--gs-gold…) : core/settings/settings.css */
  --gs-left: max(12px, env(safe-area-inset-left));
  --gs-top: max(12px, env(safe-area-inset-top));
  font-family: 'Poppins', system-ui, sans-serif;
}

/* ---------- rouage ---------- */
.gs-gear {
  position: fixed; z-index: 62;
  top: var(--gs-top); left: var(--gs-left);
  display: grid; place-items: center;
  width: 42px; height: 42px; padding: 0;
  border: none; border-radius: 999px;
  background: color-mix(in srgb, var(--color-ink-975) 60%, transparent);
  color: var(--color-white); cursor: pointer;
  backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
  transition: background .2s, transform .35s ease;
}
.gs-gear:hover { background: color-mix(in srgb, var(--color-ink-975) 85%, transparent); }
.gs-gear svg { width: 22px; height: 22px; transition: transform .35s ease; }
/* ouvert : le rouage fait partie de l'en-tête du panneau (pas de pastille floutée), il tourne d'un quart de tour */
.gs.open .gs-gear,
.gs.open .gs-gear:hover {
  background: transparent; color: var(--gs-gold-soft);
  backdrop-filter: none; -webkit-backdrop-filter: none;
}
.gs.open .gs-gear svg { transform: rotate(90deg); }
.gs-gear:focus-visible { outline: 2px solid var(--gs-gold-soft); outline-offset: 2px; }

/* ---------- panneau : grandit depuis le rouage ---------- */
.gs-backdrop {
  position: fixed; inset: 0; z-index: 60;
  background: color-mix(in srgb, var(--color-black) 35%, transparent);
}
.gs-panel {
  position: fixed; z-index: 61;
  top: var(--gs-top); left: var(--gs-left);
  width: min(380px, calc(100vw - 24px));
  max-height: calc(100dvh - 24px);
  display: flex; flex-direction: column;
  background: linear-gradient(180deg, var(--color-ink-900), var(--color-ink-950)); /* opaque : la table ne transparaît pas */
  border: 1.5px solid var(--gs-gold); border-radius: 16px;
  box-shadow: 0 14px 40px color-mix(in srgb, var(--color-black) 55%, transparent);
  transform-origin: 21px 21px; /* centre du rouage */
  overflow: hidden;
}
.gs-grow-enter-active, .gs-grow-leave-active {
  transition: transform .28s cubic-bezier(.2, .9, .3, 1.1), opacity .2s ease, border-radius .28s ease;
}
.gs-grow-enter-from, .gs-grow-leave-to { transform: scale(.11); opacity: 0; border-radius: 999px; }
.gs-fade-enter-active, .gs-fade-leave-active { transition: opacity .2s ease; }
.gs-fade-enter-from, .gs-fade-leave-to { opacity: 0; }

.gs-head {
  /* même hauteur que le rouage (posé par-dessus en haut à gauche) : titre et rouage centrés sur la même ligne */
  display: flex; align-items: center;
  height: 42px; padding: 0 16px 0 46px;
  margin-bottom: 6px;
  flex-shrink: 0;
}
.gs-title { font-size: 17px; line-height: 1; font-weight: 800; letter-spacing: .02em; color: var(--gs-gold-soft); }
.gs-tabs {
  position: relative; display: grid; grid-template-columns: 1fr 1fr; flex-shrink: 0;
  border-top: 1px solid color-mix(in srgb, var(--color-gold-500) 20%, transparent);
  border-bottom: 1px solid color-mix(in srgb, var(--color-gold-500) 20%, transparent);
}
.gs-tab {
  padding: 11px 8px; border: none; background: transparent;
  color: var(--gs-muted); font: inherit; font-size: 14px; font-weight: 700; cursor: pointer;
  transition: color .2s;
}
.gs-tab:hover { color: var(--gs-text); }
.gs-tab.active { color: var(--gs-text); }
.gs-tab:focus-visible { outline: 2px solid var(--gs-gold-soft); outline-offset: -2px; }
/* soulignement qui glisse d'un onglet à l'autre */
.gs-tab-bar {
  position: absolute; left: 0; bottom: -1px; width: 50%; height: 2px;
  background: var(--gs-gold); transition: transform .25s ease;
}

.gs-body { overflow-y: auto; padding: 14px; overscroll-behavior: contain; }
/* lignes, sélecteurs, barre de son, interrupteur : core/settings/settings.css */

/* boutons */
.gs-btn {
  padding: 8px 14px; border-radius: 10px; flex-shrink: 0;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 50%, transparent); background: color-mix(in srgb, var(--color-black) 25%, transparent);
  color: var(--gs-text); font: inherit; font-size: 13px; font-weight: 700; cursor: pointer;
}
.gs-btn:hover { background: color-mix(in srgb, var(--color-gold-500) 15%, transparent); }
.gs-btn.wide { width: 100%; padding: 10px; }
.gs-btn.primary { background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500)); color: var(--color-ink-900); border-color: transparent; }
.gs-btn.danger { background: var(--color-ruby-800); color: var(--color-white); border-color: transparent; }
.gs-btn.danger-ghost { border-color: color-mix(in srgb, var(--color-ruby-500) 55%, transparent); color: var(--color-ruby-300); }
.gs-btn.danger-ghost:hover { background: color-mix(in srgb, var(--color-ruby-600) 15%, transparent); }
.gs-btn:disabled { opacity: .5; cursor: not-allowed; }
.gs-btn.wide { display: flex; flex-direction: column; align-items: center; gap: 1px; }
.gs-btn small { font-size: 11px; font-weight: 500; color: var(--gs-muted); }
.gs-btn.danger-ghost small { color: color-mix(in srgb, var(--color-ruby-300) 75%, transparent); }
.gs-mini {
  flex-shrink: 0; padding: 3px 8px; border-radius: 8px;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 50%, transparent); background: color-mix(in srgb, var(--color-black) 25%, transparent);
  color: var(--gs-gold-soft); font: inherit; font-size: 11px; font-weight: 700; cursor: pointer;
}
.gs-mini:disabled { opacity: .5; cursor: not-allowed; }
.gs-note { margin: 6px 2px 0; }

/* onglet Partie */
.gs-code { margin-top: 2px; font-size: 20px; font-weight: 800; letter-spacing: .18em; color: var(--gs-gold-soft); }
.gs-facts { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
.gs-facts div { padding: 8px 12px; border-radius: 12px; background: color-mix(in srgb, var(--color-black) 22%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 15%, transparent); }
.gs-facts dt { font-size: 11px; color: var(--gs-muted); }
.gs-facts dd { font-size: 16px; font-weight: 800; }
.gs-section { display: flex; justify-content: space-between; margin: 4px 2px 6px; font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--gs-gold-soft); }
.gs-section span { text-transform: none; letter-spacing: 0; color: var(--gs-muted); font-weight: 600; }
.gs-players { display: flex; flex-direction: column; gap: 4px; }
.gs-players li {
  display: flex; align-items: center; gap: 8px;
  padding: 7px 10px; border-radius: 10px; background: color-mix(in srgb, var(--color-black) 18%, transparent);
}
.gs-players li.out { opacity: .5; }
.gs-dot { display: grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; font-size: 11px; flex-shrink: 0; }
.gs-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; font-weight: 600; }
.gs-tag { flex-shrink: 0; padding: 1px 6px; border-radius: 4px; font-size: 10px; font-weight: 700; text-transform: uppercase; background: color-mix(in srgb, var(--color-white) 15%, transparent); }
.gs-tag.gold { background: color-mix(in srgb, var(--color-gold-500) 30%, transparent); color: var(--gs-gold-soft); }
.gs-tag.grey { background: color-mix(in srgb, var(--color-mist-700) 80%, transparent); }
.gs-tag.red { background: color-mix(in srgb, var(--color-ruby-600) 35%, transparent); color: var(--color-ruby-300); }
.gs-detail { margin-left: auto; flex-shrink: 0; display: inline-flex; align-items: center; gap: 3px; font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums; }
.gs-detail-icon { width: .9em; height: .9em; color: var(--color-ruby-500); }

.gs-danger { display: flex; flex-direction: column; gap: 8px; margin-top: 4px; padding-top: 12px; border-top: 1px solid color-mix(in srgb, var(--color-gold-500) 20%, transparent); }
.gs-confirm.danger { border-color: color-mix(in srgb, var(--color-ruby-500) 60%, transparent); }
.gs-confirm { padding: 12px; border-radius: 12px; background: color-mix(in srgb, var(--color-black) 30%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 35%, transparent); }
.gs-confirm p { font-size: 13px; line-height: 1.4; }
.gs-confirm-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }

@media (max-width: 820px) {
  .gs-gear { width: 36px; height: 36px; }
  .gs-gear svg { width: 19px; height: 19px; }
  .gs-panel { transform-origin: 18px 18px; }
  .gs-head { height: 36px; padding-left: 40px; }
  .gs-title { font-size: 16px; }
}
</style>
