import { defineStore } from 'pinia'
import rewardsApi from './rewardsApi'
import type { Achievement, MyRewards, Title } from './types'

/**
 * Mes succès et titres (joueur connecté) : chargés depuis l'API, partagés par tous les composants
 * (carte du joueur, choix du titre, blasons…). Changer de titre se voit partout sans recharger.
 */
export const useMyRewards = defineStore('myRewards', {
  state: () => ({
    achievements: [] as Achievement[],
    titles: [] as Title[],
    activeTitleId: null as number | null,
    loaded: false,
    saving: false,
  }),

  getters: {
    activeTitle: (s): Title | null => s.titles.find((t) => t.id === s.activeTitleId) ?? null,
    unlockedCount: (s) => s.achievements.filter((a) => a.earnedAt).length,
    earnedTitlesCount: (s) => s.titles.filter((t) => t.earned).length,
    /** titres obtenus d'abord */
    sortedTitles: (s) => [...s.titles].sort((a, b) => Number(!!b.earned) - Number(!!a.earned)),
  },

  actions: {
    apply(data: MyRewards) {
      this.achievements = data.achievements
      this.titles = data.titles
      this.activeTitleId = data.activeTitleId
      this.loaded = true
    },

    async load() {
      const res = await rewardsApi.getMine()
      if (res.success) this.apply(res.data as MyRewards)
      return res
    },

    /** Change le titre affiché (null = aucun). */
    async setActiveTitle(id: number | null) {
      if (this.saving || id === this.activeTitleId) return { success: true }
      this.saving = true
      try {
        const res = await rewardsApi.setActiveTitle(id)
        if (res.success) this.apply(res.data as MyRewards)
        return res
      } finally {
        this.saving = false
      }
    },
  },
})
