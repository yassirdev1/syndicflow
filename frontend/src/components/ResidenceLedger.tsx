import { useCallback, useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { api, API } from '../api'
import { CreditCard, FileText, MessageCircle, Pencil, Users, Plus } from 'lucide-react'
import Modal from './Modal'

type ResidenceOption = { id: number; name: string; city: string; total_tantiemes: number }
type LedgerLot = {
  lot_id: number; reference: string; owner_id: number | null; owner_name: string | null; owner_email?: string | null; owner_phone: string | null
  occupancy_status: 'owner_occupied' | 'rented' | 'vacant'; renter_name: string | null; renter_phone: string | null
  renter_email: string | null; payer_type: 'owner' | 'renter'; payer_name: string | null; payer_phone: string | null
  amount_due_centimes: number; amount_paid_centimes: number; due_centimes: number; due_date: string | null
  paid_at: string | null; method: string | null; receipt_number: string | null; status: 'paid' | 'partial' | 'unpaid'
  charge_call_item_id: number | null; payable_centimes: number; payments: { id: number; receipt_number: string; paid_at: string; method: string; paid_by_name: string | null; amount_centimes: number }[]
}
type Ledger = {
  residence: ResidenceOption
  stats: { total_lots: number; rented: number; paid: number; unpaid: number; collected_centimes: number; remaining_centimes: number }
  lots: LedgerLot[]
}
const DEFAULT_PAID_AT = new Date().toISOString().slice(0, 10)
const money = (c: number) => new Intl.NumberFormat('fr-MA', { style: 'currency', currency: 'MAD' }).format(c / 100)
const date = (v: string | null) => v ? new Date(v + 'T00:00:00').toLocaleDateString('fr-FR') : '—'
const initials = (name: string | null) => (name || '?').trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase()

export default function ResidenceLedger({ residences, readOnly = false, onResidenceCreated }: { residences: ResidenceOption[]; readOnly?: boolean; onResidenceCreated?: (residence: ResidenceOption) => void }) {
  const [createdResidences, setCreatedResidences] = useState<ResidenceOption[]>([])
  const residenceOptions = useMemo(() => [...residences, ...createdResidences.filter(created => !residences.some(residence => residence.id === created.id))], [residences, createdResidences])
  const [residenceId, setResidenceId] = useState<number>(residences[0]?.id ?? 0)
  const activeResidenceId = residenceOptions.some(residence => residence.id === residenceId) ? residenceId : (residenceOptions[0]?.id ?? 0)
  const [modal, setModal] = useState<'residence' | 'lot' | null>(null)
  const [success, setSuccess] = useState('')
  const [residenceForm, setResidenceForm] = useState({ name: '', city: '', address: '' })
  const [lotForm, setLotForm] = useState({ reference: '', tantiemes: '', owner_name: '', owner_email: '', owner_phone: '' })
  const [ledger, setLedger] = useState<Ledger | null>(null)
  const [filter, setFilter] = useState<'all' | 'paid' | 'unpaid' | 'rented'>('all')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [editing, setEditing] = useState<LedgerLot | null>(null)
  const [form, setForm] = useState({ occupancy_status: 'owner_occupied', renter_name: '', renter_phone: '', renter_email: '', payer_type: 'owner' })
  const [paying, setPaying] = useState<LedgerLot | null>(null)
  const [payment, setPayment] = useState({ amount: '', paid_at: DEFAULT_PAID_AT, method: 'bank_transfer' })

  const load = useCallback(async () => {
    if (!activeResidenceId) return
    setBusy(true); setError('')
    try { setLedger(await api<Ledger>('/api/v1/residences/' + activeResidenceId + '/ledger')) }
    catch (e) { setError((e as Error).message) }
    finally { setBusy(false) }
  }, [activeResidenceId])
  useEffect(() => { if (activeResidenceId) void Promise.resolve().then(load) }, [activeResidenceId, load])
  const visible = useMemo(() => (ledger?.lots || []).filter(l => filter === 'all' || (filter === 'paid' && l.status === 'paid') || (filter === 'unpaid' && l.status !== 'paid') || (filter === 'rented' && l.occupancy_status === 'rented')), [ledger, filter])

  async function createResidence(e: FormEvent) {
    e.preventDefault(); setError(''); setSuccess('')
    try {
      const result = await api<{ residence: ResidenceOption }>('/api/v1/residences', { method: 'POST', body: JSON.stringify(residenceForm) })
      setCreatedResidences(current => [...current, result.residence])
      onResidenceCreated?.(result.residence)
      setResidenceId(result.residence.id)
      setResidenceForm({ name: '', city: '', address: '' })
      setModal(null); setSuccess('Résidence créée avec succès.')
    } catch (e) { setError((e as Error).message) }
  }

  async function createLot(e: FormEvent) {
    e.preventDefault(); setError(''); setSuccess('')
    try {
      await api('/api/v1/lots', { method: 'POST', body: JSON.stringify({
        ...lotForm, residence_id: activeResidenceId, tantiemes: Number(lotForm.tantiemes),
      }) })
      setLotForm({ reference: '', tantiemes: '', owner_name: '', owner_email: '', owner_phone: '' })
      setModal(null); setSuccess('Lot ajouté et copropriétaire associé.')
      await load()
    } catch (e) { setError((e as Error).message) }
  }

  function editLot(lot: LedgerLot) {
    setEditing(lot)
    setForm({ occupancy_status: lot.occupancy_status, renter_name: lot.renter_name || '', renter_phone: lot.renter_phone || '', renter_email: lot.renter_email || '', payer_type: lot.payer_type })
  }
  async function saveOccupancy(e: FormEvent) {
    e.preventDefault()
    if (!editing) return
    setError('')
    try {
      await api('/api/v1/lots/' + editing.lot_id + '/occupancy', { method: 'PATCH', body: JSON.stringify(form) })
      setEditing(null); await load()
    } catch (e) { setError((e as Error).message) }
  }
  async function savePayment(e: React.FormEvent) {
    e.preventDefault()
    if (!paying?.charge_call_item_id) return
    setError('')
    const receiptWindow = window.open('about:blank', '_blank')
    try {
      const result = await api<{ payment: { id: number }; receipt_url: string }>('/api/v1/payments', { method: 'POST', body: JSON.stringify({
        charge_call_item_id: paying.charge_call_item_id, amount_centimes: Math.round(Number(payment.amount) * 100),
        paid_at: payment.paid_at, method: payment.method, payer_type: paying.payer_type,
        paid_by_name: paying.payer_type === 'renter' ? paying.renter_name : paying.owner_name,
        paid_by_phone: paying.payer_type === 'renter' ? paying.renter_phone : paying.owner_phone
      }) })
      setPaying(null); await load(); if (receiptWindow) receiptWindow.location.href = API + result.receipt_url.replace(API, '')
    } catch (e) { receiptWindow?.close(); setError((e as Error).message) }
  }
  async function whatsapp(lot: LedgerLot) {
    if (!lot.owner_id || !lot.charge_call_item_id) return
    const popup = window.open('about:blank', '_blank')
    try {
      const r = await api<{ whatsapp_url: string | null }>('/api/v1/reminders', { method: 'POST', body: JSON.stringify({ owner_id: lot.owner_id, charge_call_item_id: lot.charge_call_item_id, channel: 'whatsapp' }) })
      if (r.whatsapp_url && popup) popup.location.href = r.whatsapp_url
      else popup?.close()
    } catch (e) { popup?.close(); setError((e as Error).message) }
  }

  return <div className="ledger-page">
    <div className="heading ledger-heading">
      <div><div className="eyebrow">Suivi locatif & financier</div><h1>Suivi par Résidence</h1><p className="muted">Propriétaires, locataires, échéances et paiements réunis dans une vue claire.</p></div>
      <div className="ledger-heading-actions">
        <div className="field ledger-select"><label>Résidence</label><select value={activeResidenceId} disabled={!residenceOptions.length} onChange={e => setResidenceId(Number(e.target.value))}>{!residenceOptions.length && <option value={0}>Aucune résidence</option>}{residenceOptions.map(r => <option key={r.id} value={r.id}>{r.name} · {r.city}</option>)}</select></div>
        {!readOnly && <div className="ledger-create-actions"><button className="btn outline" type="button" onClick={() => setModal('residence')}><Plus size={15}/> Nouvelle résidence</button><button className="btn primary" type="button" disabled={!residenceId} onClick={() => setModal('lot')}><Plus size={15}/> Ajouter un lot</button></div>}
      </div>
    </div>
    {error && <div className="alert error">{error}</div>}{success && <div className="alert success-alert">{success}</div>}
    {!residenceOptions.length ? <div className="panel empty">Ce syndic n'a pas encore créé de résidence. Utilisez « Nouvelle résidence » pour commencer.</div> : <>
      <div className="stats ledger-stats">
        <div className="card"><div className="stat-label">Total lots</div><div className="stat-value">{ledger?.stats.total_lots ?? '—'}</div></div>
        <div className="card"><div className="stat-label">Lots loués</div><div className="stat-value">{ledger?.stats.rented ?? '—'}</div><div className="stat-note">Locataires enregistrés</div></div>
        <div className="card"><div className="stat-label">Payés</div><div className="stat-value">{ledger?.stats.paid ?? '—'}</div></div>
        <div className="card"><div className="stat-label">Impayés / partiels</div><div className="stat-value">{ledger?.stats.unpaid ?? '—'}</div></div>
        <div className="card"><div className="stat-label">Total encaissé</div><div className="stat-value">{ledger ? money(ledger.stats.collected_centimes) : '—'}</div></div>
        <div className="card"><div className="stat-label">Total restant</div><div className="stat-value">{ledger ? money(ledger.stats.remaining_centimes) : '—'}</div></div>
      </div>
      <div className="panel">
        <div className="panel-head ledger-toolbar"><div><h2>{ledger?.residence.name || 'Chargement…'}</h2><small className="muted">{ledger?.residence.city || ''} · {ledger?.lots.length ?? 0} lots</small></div>
          <div className="filter-pills">
            {([['all','Tous'],['paid','Payés'],['unpaid','Impayés'],['rented','Locataires (Karyen)']] as const).map(([key,label]) => <button key={key} className={'filter-pill ' + (filter === key ? 'active' : '')} onClick={() => setFilter(key)}>{label}</button>)}
          </div>
        </div>
        <div className="lot-mobile-list md:hidden">{visible.map(l=><article className="lot-mobile-card" key={l.lot_id}>
          <div className="lot-mobile-head"><div><b>{l.reference}</b><small>{l.occupancy_status==='rented'?'Loué':l.occupancy_status==='vacant'?'Vacant':'Occupé propriétaire'}</small></div><span className={'pill '+(l.status==='paid'?'success':l.status==='partial'?'warning':'danger')}>{l.status==='paid'?'Payé':l.status==='partial'?'Partiel':'Impayé'}</span></div>
          <dl><div><dt>Propriétaire</dt><dd>{l.owner_name||'Propriétaire non renseigné'}</dd></div><div><dt>Email</dt><dd className="mobile-full-value">{l.owner_email||'—'}</dd></div><div><dt>Téléphone</dt><dd>{l.owner_phone||'—'}</dd></div>{l.occupancy_status==='rented'&&<><div><dt>Locataire</dt><dd>{l.renter_name||'—'}</dd></div><div><dt>Téléphone locataire</dt><dd>{l.renter_phone||'—'}</dd></div></>}<div><dt>Payé / dû</dt><dd>{money(l.amount_paid_centimes)} / {money(l.amount_due_centimes)}</dd></div><div><dt>Reste</dt><dd>{money(l.due_centimes)}</dd></div><div><dt>Date paiement / échéance</dt><dd>{date(l.paid_at||l.due_date)}</dd></div><div><dt>Reçu</dt><dd>{l.receipt_number||'—'}</dd></div></dl>
          {!readOnly&&<div className="lot-mobile-actions">{l.due_centimes>0&&l.charge_call_item_id&&<button title="Enregistrer paiement" onClick={()=>{setPaying(l);setPayment({...payment,amount:(l.payable_centimes/100).toFixed(2)})}}><CreditCard size={15}/> Paiement</button>}{l.receipt_number&&<button title="Reçu PDF" onClick={()=>window.open(API+'/api/v1/payments/'+l.payments[0]?.id+'/receipt','_blank','noopener,noreferrer')}><FileText size={15}/> Reçu</button>}{l.due_centimes>0&&<button title="Relance WhatsApp" onClick={()=>void whatsapp(l)}><MessageCircle size={15}/> Relancer</button>}<button title="Modifier locataire" onClick={()=>editLot(l)}><Pencil size={15}/> Modifier</button></div>}
        </article>)}</div>
        <div className="table-wrap hidden md:block"><table className="ledger-table"><thead><tr><th>Lot</th><th>Propriétaire & locataire</th><th>Statut paiement</th><th>Montants</th><th>Date paiement / échéance</th><th>Reçu</th><th>Actions</th></tr></thead>
          <tbody>{visible.map(l => <tr key={l.lot_id}>
            <td><b>{l.reference}</b><small>{l.occupancy_status === 'rented' ? 'Loué' : l.occupancy_status === 'vacant' ? 'Vacant' : 'Occupé propriétaire'}</small></td>
            <td><div className="ledger-person"><span className="mini-avatar">{initials(l.owner_name)}</span><span><b>{l.owner_name || 'Propriétaire non renseigné'}</b><small>{l.owner_phone || '—'}</small>{l.occupancy_status === 'rented' && <span className="renter-line"><span className="pill sky"><Users size={11}/> Locataire / Kari</span><b>{l.renter_name}</b><small>{l.renter_phone || 'Téléphone non renseigné'}</small>{l.payer_type === 'renter' && <span className="pill indigo">Payeur</span>}</span>}</span></div></td>
            <td><span className={'pill ' + (l.status === 'paid' ? 'success' : l.status === 'partial' ? 'warning' : 'danger')}>{l.status === 'paid' ? 'Payé' : l.status === 'partial' ? 'Partiel' : 'Impayé'}</span></td>
            <td><b>{money(l.amount_paid_centimes)}</b><small>sur {money(l.amount_due_centimes)}</small><small className="ledger-balance">Reste : {money(l.due_centimes)}</small></td>
            <td>{l.paid_at ? <><b className="date-paid">{date(l.paid_at)}</b><small>{l.method || 'Paiement'}</small></> : <><b>{date(l.due_date)}</b><small>{l.due_date && new Date(l.due_date + 'T00:00:00') < new Date(new Date().toDateString()) ? 'Échéance dépassée' : 'Échéance'}</small></>}</td>
            <td>{l.receipt_number ? <><b>{l.receipt_number}</b><small>{l.payments.length} paiement(s)</small></> : '—'}</td>
            <td><div className="ledger-actions">
              {!readOnly && l.due_centimes > 0 && l.charge_call_item_id && <button title="Enregistrer paiement" onClick={() => { setPaying(l); setPayment({ ...payment, amount: (l.payable_centimes / 100).toFixed(2) }) }}><CreditCard size={14}/></button>}
              {!readOnly && l.receipt_number && <button title="Reçu PDF" onClick={() => window.open(API + '/api/v1/payments/' + l.payments[0]?.id + '/receipt', '_blank', 'noopener,noreferrer')}><FileText size={14}/></button>}
              {!readOnly && l.due_centimes > 0 && <button title="Relance WhatsApp au payeur désigné" onClick={() => void whatsapp(l)}><MessageCircle size={14}/></button>}
              {!readOnly && <button title="Modifier locataire" onClick={() => editLot(l)}><Pencil size={14}/></button>}
            </div></td>
          </tr>)}</tbody>
        </table>{busy && <div className="empty">Chargement du suivi…</div>}{!busy && visible.length === 0 && <div className="empty">Aucun lot pour ce filtre.</div>}</div>
      </div>
    </>}
    {editing && <div className="ledger-modal-backdrop"><form className="ledger-modal" onSubmit={saveOccupancy}><div className="modal-head"><h2>Modifier le locataire · Lot {editing.reference}</h2><button type="button" onClick={() => setEditing(null)}>✕</button></div>
      <div className="field"><label>Occupation</label><select value={form.occupancy_status} onChange={e => setForm({ ...form, occupancy_status: e.target.value })}><option value="owner_occupied">Propriétaire occupant</option><option value="rented">Loué</option><option value="vacant">Vacant</option></select></div>
      {form.occupancy_status === 'rented' && <><div className="field"><label>Nom du locataire / Kari</label><input required value={form.renter_name} onChange={e => setForm({ ...form, renter_name: e.target.value })}/></div><div className="field"><label>Téléphone du locataire</label><input value={form.renter_phone} onChange={e => setForm({ ...form, renter_phone: e.target.value })}/></div><div className="field"><label>Email du locataire</label><input type="email" value={form.renter_email} onChange={e => setForm({ ...form, renter_email: e.target.value })}/></div><div className="field"><label>Qui paie les charges ?</label><select value={form.payer_type} onChange={e => setForm({ ...form, payer_type: e.target.value })}><option value="owner">Propriétaire</option><option value="renter">Locataire</option></select></div></>}
      <button className="btn primary full">Enregistrer le locataire</button></form></div>}
    {modal === 'residence' && <Modal title="Nouvelle résidence" onClose={() => setModal(null)}>
      <form onSubmit={createResidence}>
        <div className="field"><label>Nom de la résidence</label><input required maxLength={255} value={residenceForm.name} onChange={e => setResidenceForm({ ...residenceForm, name: e.target.value })}/></div>
        <div className="field"><label>Ville</label><input required maxLength={80} value={residenceForm.city} onChange={e => setResidenceForm({ ...residenceForm, city: e.target.value })}/></div>
        <div className="field"><label>Adresse (facultatif)</label><input value={residenceForm.address} onChange={e => setResidenceForm({ ...residenceForm, address: e.target.value })}/></div>
        <button className="btn primary full">Créer la résidence</button>
      </form>
    </Modal>}
    {modal === 'lot' && <Modal title="Ajouter un lot" onClose={() => setModal(null)}>
      <form onSubmit={createLot}>
        <p className="muted">Résidence sélectionnée : {residenceOptions.find(r => r.id === residenceId)?.name || '—'}</p>
        <div className="field"><label>Référence du lot</label><input required maxLength={40} placeholder="Ex. A-01" value={lotForm.reference} onChange={e => setLotForm({ ...lotForm, reference: e.target.value })}/></div>
        <div className="field"><label>Tantièmes</label><input required type="number" min="1" step="1" value={lotForm.tantiemes} onChange={e => setLotForm({ ...lotForm, tantiemes: e.target.value })}/></div>
        <div className="field"><label>Nom du copropriétaire</label><input required value={lotForm.owner_name} onChange={e => setLotForm({ ...lotForm, owner_name: e.target.value })}/></div>
        <div className="field"><label>Email (facultatif)</label><input type="email" value={lotForm.owner_email} onChange={e => setLotForm({ ...lotForm, owner_email: e.target.value })}/></div>
        <div className="field"><label>Téléphone (facultatif)</label><input type="tel" value={lotForm.owner_phone} onChange={e => setLotForm({ ...lotForm, owner_phone: e.target.value })}/></div>
        <button className="btn primary full">Ajouter le lot</button>
      </form>
    </Modal>}
    {paying && <div className="ledger-modal-backdrop"><form className="ledger-modal" onSubmit={savePayment}><div className="modal-head"><h2>Paiement · Lot {paying.reference}</h2><button type="button" onClick={() => setPaying(null)}>✕</button></div><p className="muted">Payeur désigné : {paying.payer_type === 'renter' ? paying.renter_name : paying.owner_name}</p>
      <div className="field"><label>Montant reçu (MAD)</label><input required type="number" min="0.01" max={paying.payable_centimes / 100} step="0.01" value={payment.amount} onChange={e => setPayment({ ...payment, amount: e.target.value })}/></div>
      <div className="field"><label>Date exacte du paiement</label><input required type="date" value={payment.paid_at} onChange={e => setPayment({ ...payment, paid_at: e.target.value })}/></div>
      <div className="field"><label>Mode</label><select value={payment.method} onChange={e => setPayment({ ...payment, method: e.target.value })}><option value="bank_transfer">Virement bancaire</option><option value="cash">Espèces</option><option value="cheque">Chèque</option></select></div>
      <button className="btn primary full">Confirmer et générer le reçu</button></form></div>}
  </div>
}

