/** Classes partagées par les pages d'administration (sobre, lisible, sur fond nuit). */
export const ui = {
  card: 'rounded-xl border border-mist-50/10 bg-night-900 p-4',
  input: 'w-full rounded-lg border border-mist-50/15 bg-night-950/25 px-3 py-2 text-sm text-mist-50 placeholder-mist-50/35 outline-none transition focus:border-gold-500',
  label: 'mb-1 block text-xs font-bold uppercase tracking-wider text-gold-500',
  muted: 'text-xs text-mist-400',
  h2: 'font-bold text-parchment-100',
  tag: 'rounded px-1.5 py-0.5 text-[10px] font-bold uppercase',
  btnGold: 'rounded-lg bg-ember-300 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-ink-900 transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-40',
  btnGhost: 'rounded-lg border border-mist-50/15 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-mist-300 transition hover:bg-mist-50/10 disabled:cursor-not-allowed disabled:opacity-40',
  btnDanger: 'rounded-lg border border-ruby-500/40 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-ruby-300 transition hover:bg-ruby-500/15 disabled:cursor-not-allowed disabled:opacity-40',
}

export const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' })
