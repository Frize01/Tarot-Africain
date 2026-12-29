/**
 * Succès (blasons) et titres côté front : tout ce qu'il faut pour les afficher n'importe où.
 * Les données (libellés, icônes, secrets, indications) viennent toutes de l'API.
 */
export * from './types'
export { useMyRewards } from './useMyRewards'
export { titleEffectKeys, titleEffectClass } from './effects'
export { EMBLEMS, TIERS, isEmblem, tierClass, type Tier } from './emblems'
export { default as rewardsApi } from './rewardsApi'
export { default as TitleBadge } from './components/TitleBadge.vue'
export { default as TitlePicker } from './components/TitlePicker.vue'
export { default as AchievementEmblem } from './components/AchievementEmblem.vue'
export { default as AchievementShield } from './components/AchievementShield.vue'
export { default as AchievementDetail } from './components/AchievementDetail.vue'
export { default as AchievementGrid } from './components/AchievementGrid.vue'
export { default as AchievementShowcase } from './components/AchievementShowcase.vue'
export { default as TitleList } from './components/TitleList.vue'
export { default as AchievementUnlockedPopups } from './components/AchievementUnlockedPopups.vue'
export { default as UnlockedRewards } from './components/UnlockedRewards.vue'
