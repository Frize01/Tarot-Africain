/** Classes partagées par les pages d'administration (sobre, lisible, sur fond nuit). */
export const ui = {
  card: 'rounded-xl border border-white/10 bg-[#142131] p-4',
  input: 'w-full rounded-lg border border-white/15 bg-black/25 px-3 py-2 text-sm text-white placeholder-white/35 outline-none transition focus:border-gold-500',
  label: 'mb-1 block text-xs font-bold uppercase tracking-wider text-gold-500',
  muted: 'text-xs text-[#9fb1c2]',
  h2: 'font-bold text-parchment-100',
  tag: 'rounded px-1.5 py-0.5 text-[10px] font-bold uppercase',
  btnGold: 'rounded-lg bg-ember-300 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-[#2a1606] transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-40',
  btnGhost: 'rounded-lg border border-white/15 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-[#c9d6e3] transition hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40',
  btnDanger: 'rounded-lg border border-rose-400/40 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-rose-300 transition hover:bg-rose-500/15 disabled:cursor-not-allowed disabled:opacity-40',
}

export const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' })
