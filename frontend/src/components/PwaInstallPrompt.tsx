import { useEffect, useState } from 'react'
import { Download, Share, X } from 'lucide-react'

type InstallPromptEvent = Event & {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>
}

function isIosDevice() {
  return /iphone|ipad|ipod/i.test(window.navigator.userAgent)
}

function isStandalone() {
  return window.matchMedia('(display-mode: standalone)').matches ||
    (window.navigator as Navigator & { standalone?: boolean }).standalone === true
}

export default function PwaInstallPrompt() {
  const [installEvent, setInstallEvent] = useState<InstallPromptEvent | null>(null)
  const [ios, setIos] = useState(false)
  const [showIosHelp, setShowIosHelp] = useState(false)
  const [installed, setInstalled] = useState(false)

  useEffect(() => {
    setIos(isIosDevice())
    setInstalled(isStandalone())

    const onBeforeInstall = (event: Event) => {
      event.preventDefault()
      setInstallEvent(event as InstallPromptEvent)
    }
    const onInstalled = () => {
      setInstalled(true)
      setInstallEvent(null)
      setShowIosHelp(false)
    }

    window.addEventListener('beforeinstallprompt', onBeforeInstall)
    window.addEventListener('appinstalled', onInstalled)
    return () => {
      window.removeEventListener('beforeinstallprompt', onBeforeInstall)
      window.removeEventListener('appinstalled', onInstalled)
    }
  }, [])

  if (installed || (!ios && !installEvent)) return null

  async function install() {
    if (installEvent) {
      await installEvent.prompt()
      const choice = await installEvent.userChoice
      if (choice.outcome === 'accepted') setInstalled(true)
      setInstallEvent(null)
      return
    }
    if (ios) setShowIosHelp(true)
  }

  return (
    <>
      <aside className="pwa-install-banner" aria-label="Installer SyndicFlow">
        <div className="pwa-install-copy">
          <span className="pwa-install-icon"><Download size={17}/></span>
          <span><b>Installer l'app</b><small>Accédez à SyndicFlow depuis votre écran d'accueil</small></span>
        </div>
        <button type="button" className="btn primary pwa-install-button" onClick={install}>
          Installer
        </button>
      </aside>

      {showIosHelp && (
        <div className="pwa-help-backdrop" role="presentation" onClick={() => setShowIosHelp(false)}>
          <section className="pwa-help-modal" role="dialog" aria-modal="true" aria-labelledby="pwa-help-title" onClick={event => event.stopPropagation()}>
            <button type="button" className="pwa-help-close" aria-label="Fermer" onClick={() => setShowIosHelp(false)}><X size={18}/></button>
            <div className="pwa-help-symbol"><Share size={22}/></div>
            <h2 id="pwa-help-title">Installer SyndicFlow sur iPhone</h2>
            <p>Safari permet d’ajouter l’application directement à votre écran d’accueil.</p>
            <ol>
              <li><span>1</span><div><b>Appuyez sur Partager</b><small>Le bouton Partager en bas de Safari (carré avec une flèche vers le haut).</small></div></li>
              <li><span>2</span><div><b>Sur l’écran d’accueil</b><small>Choisissez « Sur l’écran d’accueil », puis appuyez sur Ajouter.</small></div></li>
            </ol>
            <button type="button" className="btn primary full" onClick={() => setShowIosHelp(false)}>J'ai compris</button>
          </section>
        </div>
      )}
    </>
  )
}
