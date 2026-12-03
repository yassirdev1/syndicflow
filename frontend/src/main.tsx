/// <reference types="vite-plugin-pwa/client" />
import { registerSW } from 'virtual:pwa-register'
import React, { Component } from 'react'
import type { ErrorInfo, ReactNode } from 'react'
import ReactDOM from 'react-dom/client'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import App from './App'
import './index.css'
import './mobile-polish.css'

registerSW({ immediate: true })

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, refetchOnWindowFocus: false },
  },
})

type BoundaryState = { error: Error | null }

class ErrorBoundary extends Component<{ children: ReactNode }, BoundaryState> {
  state: BoundaryState = { error: null }

  static getDerivedStateFromError(error: Error): BoundaryState {
    return { error }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error('[SyndicFlow] React render error:', error, info.componentStack)
  }

  render() {
    if (this.state.error) {
      return (
        <main style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, background: '#f5f7fb', fontFamily: 'system-ui, sans-serif' }}>
          <section role="alert" style={{ width: 'min(620px, 100%)', padding: 28, border: '1px solid #f0c9c5', borderRadius: 14, background: '#fff', color: '#24364b', boxShadow: '0 12px 40px #102b4615' }}>
            <p style={{ margin: '0 0 8px', color: '#b3443d', fontWeight: 800 }}>SyndicFlow n’a pas pu afficher l’interface</p>
            <h1 style={{ margin: '0 0 12px', fontSize: 22 }}>Une erreur React est survenue</h1>
            <pre style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', padding: 12, borderRadius: 8, background: '#fff5f3', fontSize: 12 }}>{this.state.error.message}</pre>
            <button onClick={() => window.location.reload()} style={{ marginTop: 12, border: 0, borderRadius: 8, padding: '11px 16px', background: '#087e69', color: '#fff', fontWeight: 700, cursor: 'pointer' }}>Recharger l’application</button>
          </section>
        </main>
      )
    }
    return this.props.children
  }
}

const rootElement = document.getElementById('root')
if (!rootElement) {
  throw new Error('Élément #root introuvable dans index.html')
}

ReactDOM.createRoot(rootElement).render(
  <React.StrictMode>
    <ErrorBoundary>
      <QueryClientProvider client={queryClient}>
        <App />
      </QueryClientProvider>
    </ErrorBoundary>
  </React.StrictMode>,
)
