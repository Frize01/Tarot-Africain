<script setup lang="ts">
/**
 * Éditeur d'apparence sur mobile : le miroir occupe toute la hauteur de l'écran. On choisit
 * un élément en bas (chapeau, coiffure…), puis les flèches gauche / droite font défiler ses
 * variantes ; la caméra se rapproche de la tête pour les éléments du visage.
 * Les changements restent un brouillon jusqu'à « Enregistrer ». Un élément verrouillé peut être
 * essayé (cadenas + comment le débloquer), mais pas enregistré.
 */
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import CryptMirror from '@/components/CryptMirror.vue'
import VIcon from '@/components/VIcon.vue'
import { useLookEditor } from '@/composables/useLookEditor'
import { LOOK_SLOTS, type LookSlot } from '@/composables/lookSlots'
import { useCosmetics } from '@/composables/useCosmetics'
import { randomLook, type AvatarLook } from '@/core/three/characters'

const MirrorBust = defineAsyncComponent(() => import('@/components/MirrorBust.vue'))
const emit = defineEmits<{ close: [] }>()

const { draft, dirty, savedFlash, setAll, save, blocked, blockedMessage } = useLookEditor()
const { lockHint, colorLabel, allowed } = useCosmetics()
const ready = ref(false)
const confirmQuit = ref(false)

const slots = computed(() => LOOK_SLOTS.filter((s) => !s.when || s.when(draft.value)))
const slotId = ref('hat')
const slot = computed<LookSlot>(() => slots.value.find((s) => s.id === slotId.value) ?? slots.value[0]!)
// un élément qui disparaît (ex. couleur du chapeau quand on retire le chapeau) : on revient au parent
watch(slots, (list) => { if (!list.some((s) => s.id === slotId.value)) slotId.value = 'hat' })

const index = computed(() => slot.value.options.findIndex((o) => o.value === slot.value.get(draft.value)))
const current = computed(() => slot.value.options[index.value])
/** champ du look réglé par l'élément choisi (aucun pour « Modèle ») */
const field = computed(() => (slot.value.id === 'modele' ? null : slot.value.id as keyof AvatarLook))
/** nom affiché : nom de la couleur (catalogue du serveur) plutôt que « Teinte n » */
const currentLabel = computed(() => {
  const c = current.value
  if (!c) return 'Personnalisé'
  return c.color && field.value ? colorLabel(field.value, c.color, c.label) : c.label
})
/** la variante affichée est verrouillée : comment la débloquer */
const currentLock = computed(() => (field.value ? lockHint(field.value, slot.value.get(draft.value)) : null))

function step(dir: 1 | -1) {
  const opts = slot.value.options
  const i = index.value < 0 ? (dir > 0 ? 0 : opts.length - 1) : (index.value + dir + opts.length) % opts.length
  setAll(slot.value.apply(draft.value, opts[i]!.value))
}

/* l'élément choisi reste visible dans la barre (défilement horizontal) */
const bar = ref<HTMLElement | null>(null)
watch(slotId, async () => {
  await nextTick()
  bar.value?.querySelector('.on')?.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' })
})

function close() {
  if (dirty.value) confirmQuit.value = true
  else emit('close')
}

// la page derrière ne défile plus tant que l'éditeur est ouvert
onMounted(() => { document.documentElement.style.overflow = 'hidden' })
onBeforeUnmount(() => { document.documentElement.style.overflow = '' })
</script>

<template>
  <div class="editor fixed inset-0 z-[60] flex flex-col" role="dialog" aria-modal="true" aria-label="Personnaliser votre personnage">
    <!-- barre du haut : fermer, titre, enregistrer -->
    <header class="flex items-center gap-2 px-3 pt-[max(.75rem,env(safe-area-inset-top))]">
      <button type="button" class="round" aria-label="Fermer" @click="close"><VIcon name="close" /></button>
      <h2 class="flex-1 text-center font-luckiest text-xl tracking-wide text-gold-300">Votre personnage</h2>
      <button type="button" class="cst-btn min-h-11 px-4" :disabled="(!dirty && !savedFlash) || blocked.length > 0" @click="save">
        <template v-if="savedFlash"><VIcon name="check" /> Enregistré</template>
        <template v-else>Enregistrer</template>
      </button>
    </header>

    <!-- le miroir sur toute la hauteur disponible, flèches de part et d'autre -->
    <div class="relative flex min-h-0 flex-1 items-center justify-center px-2 py-2">
      <div class="mirror-box h-full">
        <CryptMirror active :loaded="ready" :look="draft">
          <!-- caméra plus reculée que sur grand écran : le miroir occupe tout l'écran -->
          <MirrorBust :look="draft" :focus="slot.focus" :distance="1.45" @ready="ready = true" />
        </CryptMirror>
      </div>
      <button type="button" class="arrow left-2" :aria-label="`${slot.label} précédent`" @click="step(-1)"><VIcon name="chevron-left" /></button>
      <button type="button" class="arrow right-2" :aria-label="`${slot.label} suivant`" @click="step(1)"><VIcon name="chevron-right" /></button>
    </div>

    <!-- valeur affichée pour l'élément choisi ; à gauche, le tirage au hasard (à l'écart de la
         barre des éléments pour ne pas être pris pour « la suite ») -->
    <div class="value-row grid items-center px-3">
      <button type="button" class="dice" aria-label="Personnage au hasard" title="Personnage au hasard" @click="setAll(randomLook(allowed))">
        <VIcon name="dice" />
      </button>
      <div class="flex flex-col items-center gap-1" aria-live="polite">
        <span class="text-xs font-bold uppercase tracking-[.14em] text-gold-300">{{ slot.label }}</span>
        <span class="flex items-center gap-2 text-lg font-semibold text-parchment-50">
          <VIcon v-if="currentLock" name="lock" class="text-gold-300" aria-label="Verrouillé" />
          <span v-if="current?.color" class="dot" :style="{ background: current.color }" />
          {{ currentLabel }}
          <span class="cst-muted text-sm font-normal">{{ index + 1 > 0 ? `${index + 1} / ${slot.options.length}` : '' }}</span>
        </span>
        <!-- verrouillé : on peut l'essayer, voici comment l'obtenir -->
        <span v-if="currentLock" class="lock-hint">{{ currentLock }}</span>
        <span v-else-if="blocked.length" class="lock-hint">{{ blockedMessage }}</span>
      </div>
    </div>

    <!-- choix de l'élément à modifier -->
    <nav ref="bar" class="bar mt-3 flex gap-2 overflow-x-auto px-3 pb-[max(.9rem,env(safe-area-inset-bottom))]" aria-label="Élément à modifier">
      <button
        v-for="s in slots" :key="s.id" type="button" class="chip shrink-0" :class="{ on: s.id === slot.id }"
        :aria-pressed="s.id === slot.id" @click="slotId = s.id"
      >{{ s.label }}</button>
    </nav>

    <!-- fermeture avec des changements non enregistrés -->
    <div v-if="confirmQuit" class="cst-backdrop absolute inset-0 z-10 grid place-items-center p-6">
      <div class="cst-panel w-full max-w-sm p-5 text-center">
        <p class="mb-4 font-semibold">Quitter sans enregistrer vos changements ?</p>
        <div class="flex flex-col gap-2">
          <button v-if="!blocked.length" type="button" class="cst-btn min-h-11" @click="save(); emit('close')">Enregistrer et quitter</button>
          <button type="button" class="cst-btn-ghost min-h-11" @click="emit('close')">Quitter sans enregistrer</button>
          <button type="button" class="cst-link min-h-11" @click="confirmQuit = false">Continuer</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.editor {
  background:
    radial-gradient(ellipse 80% 55% at 50% 40%, color-mix(in srgb, var(--color-mist-700) 35%, transparent), transparent 75%),
    linear-gradient(to bottom, var(--color-night-950), var(--color-black));
  color: var(--color-parchment-50);
}
/* le miroir garde ses proportions : sa hauteur suit l'écran, sa largeur en découle (bornée) */
.mirror-box { aspect-ratio: 800 / 1167; max-width: calc(100vw - 1rem); max-height: 100%; }
.mirror-box :deep(.mirror) { height: 100%; width: auto; max-width: 100%; margin: 0 auto; }

.round {
  display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: 9999px;
  background: color-mix(in srgb, var(--color-black) 35%, transparent); font-size: 1.1rem;
}
.arrow {
  position: absolute; top: 50%; transform: translateY(-50%);
  display: grid; place-items: center; width: 3.25rem; height: 3.25rem; border-radius: 9999px;
  font-size: 1.6rem; color: var(--color-gold-300);
  background: color-mix(in srgb, var(--color-ink-975) 70%, transparent);
  border: 1.5px solid color-mix(in srgb, var(--color-gold-300) 55%, transparent);
  -webkit-tap-highlight-color: transparent;
}
.arrow:active { transform: translateY(-50%) scale(.92); }
/* colonnes : dé | valeur centrée | vide de même largeur que le dé */
.value-row { grid-template-columns: 3rem 1fr 3rem; }
.dice {
  display: grid; place-items: center; width: 3rem; height: 3rem; border-radius: .75rem;
  font-size: 1.5rem; color: var(--color-gold-300);
  background: color-mix(in srgb, var(--color-ink-975) 70%, transparent);
  border: 1.5px solid color-mix(in srgb, var(--color-gold-300) 55%, transparent);
  -webkit-tap-highlight-color: transparent;
}
.dice:active { transform: scale(.92); }
.lock-hint { max-width: 16rem; text-align: center; font-size: .75rem; line-height: 1.3; color: var(--color-gold-300); }
.dot { width: 1.1rem; height: 1.1rem; border-radius: 9999px; border: 2px solid color-mix(in srgb, var(--color-white) 35%, transparent); }

.bar { scrollbar-width: none; }
.bar::-webkit-scrollbar { display: none; }
.chip {
  display: inline-flex; align-items: center; min-height: 2.75rem; padding: 0 1rem; border-radius: 9999px;
  border: 1.5px solid color-mix(in srgb, var(--color-gold-300) 45%, transparent);
  background: color-mix(in srgb, var(--color-black) 30%, transparent);
  font-size: .875rem; font-weight: 600; white-space: nowrap;
}
.chip.on { background: linear-gradient(180deg, var(--color-gold-300), var(--color-gold-500)); border-color: var(--color-gold-300); color: var(--color-ink-900); }
</style>
