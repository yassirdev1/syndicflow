import type { ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { X } from 'lucide-react'

type ModalProps = {
  title: string
  onClose: () => void
  children: ReactNode
}

export default function Modal({ title, onClose, children }: ModalProps) {
  return createPortal(
    <div
      className="fixed inset-0 z-[9999] flex items-center justify-center bg-slate-900/50 p-4"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) onClose()
      }}
      role="presentation"
    >
      <section
        aria-modal="true"
        aria-labelledby="app-modal-title"
        className="modal-panel relative w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl"
        role="dialog"
      >
        <div className="modal-head">
          <h2 id="app-modal-title">{title}</h2>
          <button type="button" onClick={onClose} aria-label="Fermer la fenêtre">
            <X size={18} />
          </button>
        </div>
        {children}
      </section>
    </div>,
    document.body,
  )
}
