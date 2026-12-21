/**
 * Suit, en continu, si l'élément est à l'écran : sert à mettre en pause les animations de décor
 * (fenêtres du château, torches du cachot) quand on a fait défiler la page ailleurs.
 * Pour un déclenchement unique à l'approche (chargement différé), voir useNearViewport.
 */
import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

export function useInViewport(el: Ref<Element | null>) {
  const visible = ref(true)
  let observer: IntersectionObserver | null = null

  onMounted(() => {
    if (!el.value || typeof IntersectionObserver === 'undefined') return
    observer = new IntersectionObserver(([entry]) => { visible.value = entry?.isIntersecting ?? true })
    observer.observe(el.value)
  })
  onBeforeUnmount(() => observer?.disconnect())

  return visible
}
