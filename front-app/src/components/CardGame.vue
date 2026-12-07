<script setup lang="ts">
  interface Tag {
    id: number
    name: string
    color: string
  }

  defineProps<{
    name?: string
    description?: string
    image?: string
    imageAlt?: string
    tags: Tag[]
  }>()

  const RUNES = [
    'ᚠ','ᚢ','ᚦ','ᚨ','ᚱ','ᚲ','ᚷ','ᚹ','ᚺ',
    'ᚾ','ᛁ','ᛃ','ᛇ','ᛈ','ᛉ','ᛊ','ᛏ',
    'ᛚ','ᛗ','ᛜ','ᛞ','ᛟ'
  ]

  const randomRunes = RUNES
    .toSorted(() => Math.random() - 0.5)
    .slice(0, 5)
    .join(' ')
</script>

<template>
  <div
    class="
      group relative overflow-hidden cursor-pointer border
      border-ember-600/60
      -translate-y-0.5
      shadow-[0_8px_32px_color-mix(in_srgb,_var(--color-black)_70%,_transparent),0_0_20px_color-mix(in_srgb,_var(--color-ember-700)_20%,_transparent)]
      transition-all duration-300
      hover:border-ember-500
      hover:shadow-[0_10px_40px_color-mix(in_srgb,_var(--color-black)_80%,_transparent),0_0_28px_color-mix(in_srgb,_var(--color-ember-600)_25%,_transparent)]"
    style="
      background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--color-ink-975) 85%, transparent),
        color-mix(in srgb, var(--color-ink-950) 90%, transparent),
        color-mix(in srgb, var(--color-ink-975) 85%, transparent)
      );
      backdrop-filter: blur(8px);">

    <div class="
      absolute inset-0 pointer-events-none
      opacity-100
      bg-[radial-gradient(ellipse_at_50%_0%,color-mix(in_srgb,_var(--color-ember-700)_8%,_transparent),transparent_80%)]
      transition-opacity duration-300
      group-hover:opacity-100"/>

    <div :class="['flex', image ? 'flex-row' : 'flex-col']">
      <figure
        v-if="image" class="relative shrink-0 w-36 overflow-hidden">
        <img
          :src="image"
          :alt="imageAlt || name"
          class="
            h-full w-full object-cover
            opacity-80 scale-105
            transition-transform duration-500
            group-hover:scale-110 "/>

        <div class="absolute inset-0 bg-gradient-to-r from-transparent to-black/70"/>
      </figure>

      <div class="flex flex-1 min-w-0 flex-col">
        <div class="flex items-center gap-2 px-4 pt-4">
          <span class="font-serif text-sm tracking-widest text-ember-400/75">
            {{ randomRunes }}
          </span>

          <div
            class="h-px flex-1 bg-gradient-to-r from-ember-700/40 to-transparent"
          />
        </div>

        <div class="flex flex-auto flex-col gap-2 p-6 pt-3 text-sm">
          <h3 class="card-name font-luckiest text-xl tracking-widest text-parchment-50">
            {{ name }}
          </h3>

          <div class="flex items-center gap-2 opacity-70">
            <div class="h-px flex-1 bg-ruby-800" />
            <!-- <span class="text-xs text-ember-400">✦</span> -->
             <span class="text-xs text-ember-400">ᛟ</span>
            <div class="h-px flex-1 bg-ruby-800" />
          </div>

          <p v-if="description" class="line-clamp-3 text-l italic text-parchment-50">
            {{ description }}
          </p>

          <div v-if="tags.length" class="mt-1 flex flex-wrap gap-1.5">
            <span
              v-for="tag in tags"
              :key="tag.id"
              class="inline-flex items-center gap-1.5 rounded-full border border-gold-300/30 bg-ink-975/70 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-parchment-50/85 backdrop-blur-sm">
              <span class="h-1.5 w-1.5 rounded-full" :style="{ background: tag.color }" aria-hidden="true" />{{ tag.name }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <span
      class="
        absolute bottom-0 right-3
        pointer-events-none select-none
        font-serif text-6xl leading-none
        text-ember-700/13
      "
    >
      ᚱ
    </span>
  </div>
</template>
