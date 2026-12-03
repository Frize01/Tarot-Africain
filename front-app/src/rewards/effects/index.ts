/**
 * Effets visuels des titres (un titre en a un ou aucun) : UN FICHIER PAR EFFET dans ce dossier,
 * nommé d'après sa clé — `shimmer.css` pour l'effet `shimmer`, avec la classe `.title-fx-shimmer`.
 * Ils sont tous chargés et reconnus automatiquement.
 *
 * Ajouter un effet : son nom dans l'API (App\Rewards\TitleEffect, avec son libellé), puis son fichier ici.
 * Un effet sans fichier (API plus récente que le front) n'affiche simplement rien.
 */
const files = import.meta.glob('./*.css', { eager: true })

/** clés des effets présents dans ce dossier */
export const titleEffectKeys: string[] = Object.keys(files).map((path) => path.replace(/^\.\/(.+)\.css$/, '$1'))

/** Classe CSS de l'effet (vide si aucun effet ou effet inconnu). */
export function titleEffectClass(effect: string | null | undefined): string {
  return effect && titleEffectKeys.includes(effect) ? `title-fx-${effect}` : ''
}
