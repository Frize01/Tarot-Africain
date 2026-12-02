<script setup lang="ts">
/**
 * Rouage des paramètres en partie, commun à tous les jeux (coin haut gauche de la table).
 * Au clic, il s'agrandit en panneau à onglets :
 *  - Préférences : affichage 2D / 3D, qualité 3D, son, vibrations (réglages du navigateur) ;
 *  - Partie      : code, infos fournies par le jeu (manche…), joueurs, et les actions :
 *      quitter (reprenable), proposer un vote (arrêter la partie, passer un absent en IA),
 *      abandonner (définitif).
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useViewPreference } from '@/composables/useViewPreference'
import { canVibrate, usePlayerSettings, type Quality3D } from '@/core/settings/usePlayerSettings'
import type { TableFact, TablePlayer } from './types'

const props = defineProps<{
  roomCode: string
  facts: TableFact[]
  players: TablePlayer[]
  /** un vote est déjà en cours (un seul à la fois) */
  votePending?: boolean
  /** l'arrêt est déjà voté : la partie s'arrête à la fin de la manche */
  stopScheduled?: boolean
}>()
const emit = defineEmits<{ quit: []; abandon: []; vote: [type: 'stop' | 'ai', target?: string] }>()

const open = ref(false)
const tab = ref<'prefs' | 'partie'>('prefs')
// action en attente de confirmation (une seule à la fois)
const confirming = ref<'quit' | 'stop' | 'abandon' | null>(null)

const settings = usePlayerSettings()
const { mode, setMode } = useViewPreference()

const QUALITIES: { value: Quality3D; label: string }[] = [
  { value: 'low', label: 'Basse' },
  { value: 'medium', label: 'Moyenne' },
  { value: 'high', label: 'Haute' },
]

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
const canPropose = computed(() => !!me.value && !me.value.abandoned && !props.votePending)
// absents qu'on peut passer en IA (ceux qui ont abandonné y sont déjà)
const canTargetAi = (p: TablePlayer) => !!p.away && !p.isMe && !p.abandoned && !p.eliminated && !!p.userId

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
          <!-- ───────── Préférences ───────── -->
          <div v-if="tab === 'prefs'" role="tabpanel" class="gs-list">
            <div class="gs-row">
              <div>
                <p class="gs-label">Affichage</p>
                <p class="gs-hint">La table bascule aussitôt.</p>
              </div>
              <div class="gs-seg" role="radiogroup" aria-label="Affichage">
                <button role="radio" :aria-checked="mode === '2d'" :class="{ on: mode === '2d' }" @click="setMode('2d')">2D</button>
                <button role="radio" :aria-checked="mode === '3d'" :class="{ on: mode === '3d' }" @click="setMode('3d')">3D</button>
              </div>
            </div>

            <div class="gs-row" :class="{ disabled: mode !== '3d' }">
              <div>
                <p class="gs-label">Qualité 3D</p>
                <p class="gs-hint">{{ mode === '3d' ? 'Recharge la scène (quelques secondes).' : 'Seulement en vue 3D.' }}</p>
              </div>
              <div class="gs-seg" role="radiogroup" aria-label="Qualité 3D">
                <button
                  v-for="q in QUALITIES" :key="q.value" role="radio"
                  :aria-checked="settings.quality === q.value" :class="{ on: settings.quality === q.value }"
                  :disabled="mode !== '3d'" @click="settings.quality = q.value"
                >{{ q.label }}</button>
              </div>
            </div>

            <div class="gs-row gs-col">
              <div class="gs-line">
                <p class="gs-label">Son</p>
                <span class="gs-value">{{ settings.volume }} %</span>
              </div>
              <input
                v-model.number="settings.volume" type="range" min="0" max="100" step="5"
                class="gs-range" aria-label="Volume" :style="{ '--fill': `${settings.volume}%` }"
              />
              <p class="gs-hint">Les sons du jeu arrivent bientôt.</p>
            </div>

            <label v-if="canVibrate" class="gs-row gs-click">
              <div>
                <p class="gs-label">Vibrations</p>
                <p class="gs-hint">Quand c'est à toi de jouer.</p>
              </div>
              <input v-model="settings.vibrations" type="checkbox" class="gs-switch" />
            </label>
          </div>

          <!-- ───────── Partie ───────── -->
          <div v-else role="tabpanel" class="gs-list">
            <div class="gs-row">
              <div>
                <p class="gs-label">Code de la partie</p>
                <p class="gs-code">{{ roomCode }}</p>
              </div>
              <button class="gs-btn" @click="copyCode">{{ copied ? 'Copié ✓' : 'Copier' }}</button>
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
                  <span class="gs-dot" :style="{ background: p.away ? '#4a4a55' : (p.color ?? '#d4a94e') }">
                    {{ p.away ? '🤖' : '' }}
                  </span>
                  <span class="gs-name">{{ p.name }}</span>
                  <span v-if="p.isMe" class="gs-tag">Toi</span>
                  <span v-if="p.isHost" class="gs-tag gold">Host</span>
                  <span v-if="p.abandoned" class="gs-tag red">Abandon</span>
                  <span v-else-if="p.away && !p.eliminated" class="gs-tag grey" title="A quitté l'écran : l'IA joue à sa place">IA</span>
                  <span v-if="p.eliminated && !p.abandoned" class="gs-tag red">Éliminé</span>
                  <span v-if="p.detail" class="gs-detail">{{ p.detail }}</span>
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
              <!-- Quitter : on sort, l'IA joue à notre place, partie reprenable depuis l'accueil -->
              <div v-if="confirming === 'quit'" class="gs-confirm" role="alertdialog" aria-label="Quitter la partie">
                <p>L'IA jouera à ta place, tu pourras revenir depuis l'accueil.</p>
                <div class="gs-confirm-actions">
                  <button class="gs-btn" @click="confirming = null">Annuler</button>
                  <button class="gs-btn primary" @click="emit('quit')">Quitter</button>
                </div>
              </div>
              <button v-else class="gs-btn wide" @click="confirming = 'quit'">
                Quitter la partie
                <small>L'IA joue à ta place, tu peux revenir</small>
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
              <button v-else-if="!me?.abandoned" class="gs-btn wide danger-ghost" @click="confirming = 'abandon'">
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
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
        <circle cx="12" cy="12" r="3" />
      </svg>
    </button>
  </div>
</template>

<style scoped>
.gs {
  --gs-gold: #d4a94e;
  --gs-gold-soft: #f0cf7a;
  --gs-text: #f6ead2;
  --gs-muted: #bfa986;
  --gs-left: max(12px, env(safe-area-inset-left));
  --gs-top: max(12px, env(safe-area-inset-top));
  font-family: 'Poppins', system-ui, sans-serif;
  color: var(--gs-text);
}

/* ---------- rouage ---------- */
.gs-gear {
  position: fixed; z-index: 62;
  top: var(--gs-top); left: var(--gs-left);
  display: grid; place-items: center;
  width: 42px; height: 42px; padding: 0;
  border: none; border-radius: 999px;
  background: rgba(13, 7, 5, 0.6);
  color: #fff; cursor: pointer;
  backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
  transition: background .2s, transform .35s ease;
}
.gs-gear:hover { background: rgba(13, 7, 5, 0.85); }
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
  background: rgba(0, 0, 0, .35);
}
.gs-panel {
  position: fixed; z-index: 61;
  top: var(--gs-top); left: var(--gs-left);
  width: min(380px, calc(100vw - 24px));
  max-height: calc(100dvh - 24px);
  display: flex; flex-direction: column;
  background: linear-gradient(180deg, #3a2112, #22130a); /* opaque : la table ne transparaît pas */
  border: 1.5px solid var(--gs-gold); border-radius: 16px;
  box-shadow: 0 14px 40px rgba(0, 0, 0, .55);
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
  border-top: 1px solid rgba(212, 169, 78, .2);
  border-bottom: 1px solid rgba(212, 169, 78, .2);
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
.gs-list { display: flex; flex-direction: column; gap: 10px; }

.gs-row {
  display: flex; align-items: center; justify-content: space-between; gap: 12px;
  padding: 10px 12px; border-radius: 12px;
  background: rgba(0, 0, 0, .22); border: 1px solid rgba(212, 169, 78, .15);
}
.gs-row.gs-col { flex-direction: column; align-items: stretch; gap: 8px; }
.gs-row.disabled { opacity: .55; }
.gs-click { cursor: pointer; }
.gs-line { display: flex; justify-content: space-between; align-items: baseline; }
.gs-label { font-size: 14px; font-weight: 700; }
.gs-hint { margin-top: 2px; font-size: 11.5px; color: var(--gs-muted); }
.gs-value { font-size: 13px; font-weight: 700; color: var(--gs-gold-soft); font-variant-numeric: tabular-nums; }

/* sélecteur segmenté */
.gs-seg { display: flex; flex-shrink: 0; padding: 3px; gap: 2px; border-radius: 10px; background: rgba(0, 0, 0, .35); }
.gs-seg button {
  padding: 6px 10px; border: none; border-radius: 8px;
  background: transparent; color: var(--gs-muted);
  font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer;
}
.gs-seg button.on { background: var(--gs-gold); color: #2e180b; }
.gs-seg button:disabled { cursor: not-allowed; }

/* barre de son */
.gs-range {
  width: 100%; height: 6px; border-radius: 999px; appearance: none; -webkit-appearance: none;
  background: linear-gradient(90deg, var(--gs-gold) var(--fill), rgba(255, 255, 255, .15) var(--fill));
  cursor: pointer;
}
.gs-range::-webkit-slider-thumb {
  -webkit-appearance: none; width: 18px; height: 18px; border-radius: 50%;
  background: #f3d88a; border: 2px solid #8a6a22;
}
.gs-range::-moz-range-thumb { width: 16px; height: 16px; border-radius: 50%; background: #f3d88a; border: 2px solid #8a6a22; }

/* interrupteur */
.gs-switch {
  appearance: none; -webkit-appearance: none; flex-shrink: 0;
  position: relative; width: 44px; height: 24px; border-radius: 999px;
  background: rgba(255, 255, 255, .18); cursor: pointer; transition: background .2s;
}
.gs-switch::after {
  content: ''; position: absolute; top: 3px; left: 3px;
  width: 18px; height: 18px; border-radius: 50%; background: #fff; transition: transform .2s;
}
.gs-switch:checked { background: var(--gs-gold); }
.gs-switch:checked::after { transform: translateX(20px); }

/* boutons */
.gs-btn {
  padding: 8px 14px; border-radius: 10px; flex-shrink: 0;
  border: 1px solid rgba(212, 169, 78, .5); background: rgba(0, 0, 0, .25);
  color: var(--gs-text); font: inherit; font-size: 13px; font-weight: 700; cursor: pointer;
}
.gs-btn:hover { background: rgba(212, 169, 78, .15); }
.gs-btn.wide { width: 100%; padding: 10px; }
.gs-btn.primary { background: linear-gradient(180deg, #f3d88a, #c9a24a); color: #3a1c0c; border-color: transparent; }
.gs-btn.danger { background: #a8382c; color: #fff; border-color: transparent; }
.gs-btn.danger-ghost { border-color: rgba(220, 110, 95, .55); color: #f0a898; }
.gs-btn.danger-ghost:hover { background: rgba(200, 60, 60, .15); }
.gs-btn:disabled { opacity: .5; cursor: not-allowed; }
.gs-btn.wide { display: flex; flex-direction: column; align-items: center; gap: 1px; }
.gs-btn small { font-size: 11px; font-weight: 500; color: var(--gs-muted); }
.gs-btn.danger-ghost small { color: rgba(240, 168, 152, .75); }
.gs-mini {
  flex-shrink: 0; padding: 3px 8px; border-radius: 8px;
  border: 1px solid rgba(212, 169, 78, .5); background: rgba(0, 0, 0, .25);
  color: var(--gs-gold-soft); font: inherit; font-size: 11px; font-weight: 700; cursor: pointer;
}
.gs-mini:disabled { opacity: .5; cursor: not-allowed; }
.gs-note { margin: 6px 2px 0; }

/* onglet Partie */
.gs-code { margin-top: 2px; font-size: 20px; font-weight: 800; letter-spacing: .18em; color: var(--gs-gold-soft); }
.gs-facts { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
.gs-facts div { padding: 8px 12px; border-radius: 12px; background: rgba(0, 0, 0, .22); border: 1px solid rgba(212, 169, 78, .15); }
.gs-facts dt { font-size: 11px; color: var(--gs-muted); }
.gs-facts dd { font-size: 16px; font-weight: 800; }
.gs-section { display: flex; justify-content: space-between; margin: 4px 2px 6px; font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--gs-gold-soft); }
.gs-section span { text-transform: none; letter-spacing: 0; color: var(--gs-muted); font-weight: 600; }
.gs-players { display: flex; flex-direction: column; gap: 4px; }
.gs-players li {
  display: flex; align-items: center; gap: 8px;
  padding: 7px 10px; border-radius: 10px; background: rgba(0, 0, 0, .18);
}
.gs-players li.out { opacity: .5; }
.gs-dot { display: grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; font-size: 11px; flex-shrink: 0; }
.gs-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; font-weight: 600; }
.gs-tag { flex-shrink: 0; padding: 1px 6px; border-radius: 4px; font-size: 10px; font-weight: 700; text-transform: uppercase; background: rgba(255, 255, 255, .15); }
.gs-tag.gold { background: rgba(212, 169, 78, .3); color: var(--gs-gold-soft); }
.gs-tag.grey { background: rgba(74, 74, 85, .8); }
.gs-tag.red { background: rgba(200, 60, 60, .35); color: #ffb3a8; }
.gs-detail { margin-left: auto; flex-shrink: 0; font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums; }

.gs-danger { display: flex; flex-direction: column; gap: 8px; margin-top: 4px; padding-top: 12px; border-top: 1px solid rgba(212, 169, 78, .2); }
.gs-confirm.danger { border-color: rgba(220, 110, 95, .6); }
.gs-confirm { padding: 12px; border-radius: 12px; background: rgba(0, 0, 0, .3); border: 1px solid rgba(212, 169, 78, .35); }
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
