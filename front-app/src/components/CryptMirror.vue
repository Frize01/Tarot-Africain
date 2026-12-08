<script setup lang="ts">
/**
 * Miroir de la crypte (page d'accueil) : cadre en pierre, vitre sombre et brumeuse.
 * Avant le clic, aucune 3D n'est chargée : la vitre montre de la brume, un reflet et la silhouette
 * floue d'un personnage — aux couleurs du look du joueur si `look` est fourni (MirrorGhost, en SVG),
 * sinon une ombre. Le clic émet `open` (chargement du personnage 3D) ; la silhouette reste le temps
 * que le personnage apparaisse.
 * Le contenu de la vitre (slot) est découpé à sa forme exacte par un masque (crypt_mirror_glass).
 * Une fois ouvert, le miroir n'est plus un bouton (le personnage se manipule au doigt / à la souris) ;
 * la brume reste jusqu'à ce que le personnage soit chargé (`loaded`). Sa largeur est celle du parent.
 */
import { ref } from 'vue'
import frame from '@/asset/crypt_mirror.webp'
import glass from '@/asset/crypt_mirror_glass.webp'
import MirrorGhost from '@/components/MirrorGhost.vue'
import type { AvatarLook } from '@/core/three/characters'
import { useNearViewport } from '@/composables/useNearViewport'

defineProps<{
  /** look du joueur : sa silhouette se devine dans la vitre avant le chargement de la 3D */
  look?: AvatarLook
  /** le personnage est affiché (ou en cours de chargement) : plus d'invitation à cliquer */
  active?: boolean
  /** le personnage 3D est affiché : la brume se dissipe */
  loaded?: boolean
}>()
defineEmits<{ open: [] }>()

/** cadre et masque de la vitre téléchargés seulement à l'approche du miroir */
const root = ref<Element | null>(null)
const near = useNearViewport(root)
</script>

<template>
  <component
    :is="active ? 'div' : 'button'"
    ref="root"
    :type="active ? undefined : 'button'"
    class="mirror group relative block aspect-[800/1167] w-full select-none"
    :class="{ 'is-active': active, 'cursor-pointer': !active }"
    :aria-label="active ? 'Votre personnage dans le miroir' : 'Toucher le miroir pour afficher votre personnage'"
    @click="!active && $emit('open')"
  >
    <!-- la vitre, découpée à la forme intérieure du cadre -->
    <div class="mirror-glass absolute inset-0" :style="near ? { '--glass-mask': `url(${glass})` } : undefined" aria-hidden="true">
      <slot />
      <Transition name="mist">
        <MirrorGhost v-if="look && !loaded" :look="look" class="ghost-look pointer-events-none absolute inset-0 h-full w-full" />
        <div v-else-if="!look && !active" class="ghost absolute inset-0" />
      </Transition>
      <Transition name="mist">
        <div v-if="!loaded" class="pointer-events-none absolute inset-0">
          <div class="fog fog-a absolute inset-0" />
          <div class="fog fog-b absolute inset-0" />
        </div>
      </Transition>
      <div class="sheen pointer-events-none absolute inset-0" />
      <span
        v-if="!loaded" class="hint pointer-events-none absolute inset-x-0 bottom-[19%] text-center font-luckiest text-sm uppercase tracking-[0.2em] text-mist-50 sm:text-base"
      >
        {{ active ? 'Le reflet apparaît…' : 'Touchez le miroir' }}
      </span>
    </div>
    <!-- le cadre en pierre, par-dessus -->
    <img v-if="near" :src="frame" alt="" class="pointer-events-none absolute inset-0 h-full w-full" draggable="false" />
  </component>
</template>

<style scoped>
.mirror {
  filter: drop-shadow(0 18px 30px color-mix(in srgb, var(--color-black) 70%, transparent));
  transition: filter .4s, transform .4s;
}
.mirror:not(.is-active):hover,
.mirror:not(.is-active):focus-visible {
  /* la vitre s'éclaire d'une lueur bleu-vert, comme la brume de la crypte */
  filter: drop-shadow(0 18px 30px color-mix(in srgb, var(--color-black) 70%, transparent))
          drop-shadow(0 0 22px color-mix(in srgb, var(--color-mist-300) 25%, transparent));
  transform: translateY(-2px);
}
.mirror:focus-visible { outline: none; }
.mist-leave-active { transition: opacity 1.2s ease; }
.mist-leave-to { opacity: 0; }

.mirror-glass {
  -webkit-mask: var(--glass-mask) center / 100% 100% no-repeat;
  mask: var(--glass-mask) center / 100% 100% no-repeat;
  /* verre sombre, teinté comme la crypte, plus clair au centre */
  background:
    radial-gradient(ellipse 70% 55% at 50% 45%, color-mix(in srgb, var(--color-mist-600) 35%, var(--color-night-950)), transparent 75%),
    linear-gradient(to bottom, var(--color-night-900), var(--color-night-950));
  overflow: hidden;
}

/* silhouette floue d'un personnage en buste, comme un reflet qu'on devine */
.ghost {
  background:
    radial-gradient(ellipse 15% 11% at 50% 40%, color-mix(in srgb, var(--color-black) 55%, transparent) 60%, transparent 100%),
    radial-gradient(ellipse 30% 20% at 50% 66%, color-mix(in srgb, var(--color-black) 50%, transparent) 55%, transparent 100%);
  filter: blur(6px);
  opacity: .8;
}

/* le reflet du joueur, deviné à travers la buée */
.ghost-look { filter: blur(5px) saturate(.7) brightness(.75); opacity: .6; transition: opacity .4s, filter .4s; }
.mirror:not(.is-active):hover .ghost-look { filter: blur(3.5px) saturate(.8) brightness(.85); opacity: .75; }

/* deux nappes de brume qui dérivent lentement en sens contraire */
.fog {
  inset: -10% -40%;
  opacity: .55;
  background:
    radial-gradient(ellipse 30% 18% at 30% 70%, color-mix(in srgb, var(--color-mist-300) 35%, transparent), transparent 70%),
    radial-gradient(ellipse 25% 14% at 70% 55%, color-mix(in srgb, var(--color-mist-400) 30%, transparent), transparent 70%),
    radial-gradient(ellipse 35% 16% at 50% 88%, color-mix(in srgb, var(--color-mist-300) 40%, transparent), transparent 70%);
  filter: blur(8px);
  animation: fog-drift 18s ease-in-out infinite alternate;
}
.fog-b {
  opacity: .4;
  transform: scaleX(-1);
  animation-duration: 24s;
  animation-direction: alternate-reverse;
}
@keyframes fog-drift {
  from { translate: -12% 0; }
  to { translate: 12% -3%; }
}
.mirror:not(.is-active):hover .fog { opacity: .75; }

/* reflet oblique du verre */
.sheen {
  background: linear-gradient(115deg, transparent 30%, color-mix(in srgb, var(--color-white) 7%, transparent) 42%, transparent 50%,
                              transparent 58%, color-mix(in srgb, var(--color-white) 4%, transparent) 63%, transparent 70%);
}

.hint {
  text-shadow: 0 0 12px color-mix(in srgb, var(--color-mist-300) 70%, transparent), 0 2px 0 var(--color-night-950);
  animation: hint-pulse 2.8s ease-in-out infinite;
}
@keyframes hint-pulse {
  0%, 100% { opacity: .45; }
  50% { opacity: .95; }
}

@media (prefers-reduced-motion: reduce) {
  .fog, .hint { animation: none; }
  .hint { opacity: .8; }
}
</style>
