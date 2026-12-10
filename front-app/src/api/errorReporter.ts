import type { App } from 'vue'

/**
 * Remonte les erreurs JavaScript du front vers le back (POST /api/client-error), qui les journalise
 * (et alerte si le canal de logs Slack/Discord est branché). Sans ça, un crash côté navigateur était
 * invisible. Volontairement minimal et défensif : ne relance jamais d'erreur, borne le volume.
 */
const ENDPOINT = `${import.meta.env.VITE_API_ROOT ?? ''}/api/client-error`
const MAX_PER_SESSION = 10
const seen = new Set<string>()
let sent = 0

function report(message: string, stack?: string): void {
  try {
    if (!message || sent >= MAX_PER_SESSION) return
    const signature = (message + (stack ?? '')).slice(0, 300)
    if (seen.has(signature)) return
    seen.add(signature)
    sent++

    // fetch brut (pas authApi) : endpoint public dispensé de CSRF, et on évite tout intercepteur
    // qui pourrait lui-même échouer et reboucler.
    fetch(ENDPOINT, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      credentials: 'include',
      keepalive: true,
      body: JSON.stringify({
        message: message.slice(0, 2000),
        stack: stack?.slice(0, 8000),
        url: location.href,
      }),
    }).catch(() => { /* ne jamais propager une erreur depuis le reporter */ })
  } catch { /* noop */ }
}

export function installErrorReporter(app: App): void {
  // Erreurs levées dans un composant Vue (rendu, watcher, hook…)
  const previous = app.config.errorHandler
  app.config.errorHandler = (err, instance, info) => {
    const e = err as Error | undefined
    console.error(err)
    report(`[vue:${info}] ${e?.message ?? String(err)}`, e?.stack)
    if (typeof previous === 'function') previous(err, instance, info)
  }

  // Erreurs JS globales et promesses rejetées non gérées
  window.addEventListener('error', (ev) => report(ev.message, ev.error?.stack))
  window.addEventListener('unhandledrejection', (ev) => {
    const r = ev.reason as { message?: string; stack?: string } | undefined
    report(`[unhandledrejection] ${r?.message ?? String(ev.reason)}`, r?.stack)
  })
}
