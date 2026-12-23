<script setup lang="ts">
const model = defineModel<string>()

withDefaults(defineProps<{
  type?: 'text' | 'email' | 'password' | 'number' | 'tel'
  placeholder?: string
  autocomplete?: string
  required?: boolean
}>(), {
  type: 'text'
})

defineSlots<{ content?: () => any }>()
</script>

<template>
  <label
    class="v-input flex items-center gap-2 bg-transparent border-night-950 focus-within:border-mist-50 focus-within:outline-none"
  >
    <slot name="content" />
    <input
      v-model="model"
      :type="type"
      :placeholder="placeholder"
      :autocomplete="autocomplete"
      :required="required"
      class="min-w-0 grow bg-transparent"
    />
  </label>
</template>
