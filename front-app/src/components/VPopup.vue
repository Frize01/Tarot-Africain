<template>
  <div
    v-if="isOpen"
    class="cst-backdrop fixed inset-0 z-50 flex items-center justify-center transition-all duration-300"
    @click.self="close"
  >
    <div
      class="cst-panel relative w-full max-w-md mx-4 overflow-hidden p-6 animate-in fade-in zoom-in-95 duration-200"
    >

      <div class="flex justify-between items-center mb-6">
        <v-button
          aria-label="Fermer le popup"
          size="btn-sm"
          class="!p-1 w-16 rounded-full bg-transparent text-[#e8b863]/60 hover:text-[#e8b863] transition-colors absolute top-4 right-4"
          @click="close"
        >
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round " stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </v-button>


      </div>

      <slot/>

    </div>
  </div>
</template>

<script setup>
import { defineProps, defineEmits } from 'vue'
import VButton from '@/components/VButton.vue'

defineProps({
  isOpen: Boolean
})

const emit = defineEmits(['close'])

function close() {
  emit('close')
}
</script>
