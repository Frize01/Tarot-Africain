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
          <VIcon name="close" class="h-4 w-4" />
        </v-button>


      </div>

      <slot/>

    </div>
  </div>
</template>

<script setup>
import { defineProps, defineEmits } from 'vue'
import VButton from '@/components/VButton.vue'
import VIcon from '@/components/VIcon.vue'

defineProps({
  isOpen: Boolean
})

const emit = defineEmits(['close'])

function close() {
  emit('close')
}
</script>
