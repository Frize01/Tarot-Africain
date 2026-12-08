/**
 * Passe à true (une fois pour toutes) quand l'élément arrive à moins de `margin` de l'écran :
 * sert à ne télécharger les images d'une section qu'à l'approche (masques CSS, que le navigateur
 * ne sait pas charger en différé comme un <img loading="lazy">).
 */
import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

export function useNearViewport(el: Ref<Element | { $el?: Element } | null>, margin = '800px') {
  const near = ref(false)
  let observer: IntersectionObserver | null = null

  onMounted(() => {
    const target = el.value instanceof Element ? el.value : el.value?.$el
    if (!target || typeof IntersectionObserver === 'undefined') {
      near.value = true
      return
    }
    observer = new IntersectionObserver(([entry]) => {
      if (entry?.isIntersecting) {
        near.value = true
        observer?.disconnect()
        observer = null
      }
    }, { rootMargin: `${margin} 0px` })
    observer.observe(target)
  })
  onBeforeUnmount(() => observer?.disconnect())

  return near
}
