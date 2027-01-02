import { useCallback, useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner, StatusBadge } from '../components/UiHelpers'
import { dateOffsetIso, formatMoney } from '../components/erpConstants'

export default function LogistiquePage({ user }) {
  const canWrite = ['admin', 'logisticien'].includes(user?.role)
  const [du, setDu] = useState(() => dateOffsetIso(0))
  const [au, setAu] = useState(() => dateOffsetIso(45))
  const [dispos, setDispos] = useState([])
  const [reservations, setReservations] = useState([])
  const [incidents, setIncidents] = useState([])
  const [events, setEvents] = useState([])
  const [materiels, setMateriels] = useState([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const [resForm, setResForm] = useState({ evenement_id: '', prestation_id: '', quantite: 1 })
  const [incForm, setIncForm] = useState({ evenement_id: '', prestation_id: '', type: 'casse', quantite: 1, cout: 0, description: '' })

  const loadAll = useCallback(async (start = du, end = au) => {
    try {
      const [d, r, i, ev, pr] = await Promise.all([
        erpApi.disponibilites(start, end),
        erpApi.reservations(),
        erpApi.incidents(),
        erpApi.evenements(),
        erpApi.prestations('?type=materiel&actif=1'),
      ])
      setDispos(d.data)
      setReservations(r.data)
      setIncidents(i.data)
      setEvents(ev.data)
      setMateriels(pr.data)
    } catch (err) {
      setError(err.message)
    }
  }, [du, au])

  useEffect(() => {
    let active = true
    Promise.all([
      erpApi.disponibilites(dateOffsetIso(0), dateOffsetIso(45)),
      erpApi.reservations(),
      erpApi.incidents(),
      erpApi.evenements(),
      erpApi.prestations('?type=materiel&actif=1'),
    ])
      .then(([d, r, i, ev, pr]) => {
        if (!active) return
        setDispos(d.data)
        setReservations(r.data)
        setIncidents(i.data)
        setEvents(ev.data)
        setMateriels(pr.data)
      })
      .catch((err) => {
        if (active) setError(err.message)
      })
    return () => {
      active = false
    }
  }, [])

  const runAction = async (fn, msg) => {
    setError('')
    setSuccess('')
    try {
      await fn()
      setSuccess(msg)
      await loadAll()
    } catch (err) {
      setError(err.message)
    }
  }

  return (
    <div className="page-stack">
      <div className="page-head">
        <div>
          <h2>M3 — Parc matériel & Logistique</h2>
          <p className="muted">
            Disponibilité calculée en temps réel sur période, réservations transactionnelles, bons sortie/retour et incidents
          </p>
        </div>
        {!canWrite && <span className="badge badge-neutral">Mode lecture seule (Commercial)</span>}
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      {/* F1 Disponibilités */}
      <section className="panel">
        <div className="panel-head">
          <h3>F1 — Disponibilité du parc sur une période</h3>
          <form
            className="toolbar"
            onSubmit={(e) => {
              e.preventDefault()
              loadAll(du, au)
            }}
          >
            <label className="inline-label">Du <input type="date" className="input input-sm" value={du} onChange={(e) => setDu(e.target.value)} required /></label>
            <label className="inline-label">Au <input type="date" className="input input-sm" value={au} onChange={(e) => setAu(e.target.value)} required /></label>
            <button type="submit" className="btn-secondary">Calculer</button>
          </form>
        </div>

        <table className="data-table compact">
          <thead>
            <tr>
              <th>Réf.</th>
              <th>Matériel</th>
              <th>Parc total</th>
              <th>Réservé / Sorti</th>
              <th>Incident ouvert</th>
              <th>Disponible</th>
            </tr>
          </thead>
          <tbody>
            {dispos.map((d) => (
              <tr key={d.prestation_id}>
                <td><code>{d.reference}</code></td>
                <td><strong>{d.designation}</strong> <span className="muted small">({d.categorie})</span></td>
                <td>{d.parc}</td>
                <td>{d.reserve}</td>
                <td>{d.indisponible}</td>
                <td><strong className={d.disponible > 0 ? 'text-success' : 'text-danger'}>{d.disponible}</strong></td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>

      <div className="two-col">
        {/* F2 / F3 / F4 Réservations */}
        <section className="panel form-stack">
          <h3>F2-F4 — Réservations & Bons sortie / retour</h3>

          {canWrite && (
            <form
              className="subcard form-inline"
              onSubmit={(e) => {
                e.preventDefault()
                runAction(
                  () =>
                    erpApi.createReservation({
                      evenement_id: Number(resForm.evenement_id),
                      prestation_id: Number(resForm.prestation_id),
                      quantite: Number(resForm.quantite),
                    }),
                  'Matériel réservé pour l’événement.',
                )
              }}
            >
              <select className="input input-sm" value={resForm.evenement_id} onChange={(e) => setResForm({ ...resForm, evenement_id: e.target.value })} required>
                <option value="">-- Événement --</option>
                {events.map((ev) => <option key={ev.id} value={ev.id}>{ev.reference} · {ev.nom}</option>)}
              </select>
              <select className="input input-sm" value={resForm.prestation_id} onChange={(e) => setResForm({ ...resForm, prestation_id: e.target.value })} required>
                <option value="">-- Matériel --</option>
                {materiels.map((m) => <option key={m.id} value={m.id}>{m.designation} (parc: {m.quantite_parc})</option>)}
              </select>
              <input type="number" min="1" className="input input-sm" value={resForm.quantite} onChange={(e) => setResForm({ ...resForm, quantite: e.target.value })} required />
              <button type="submit" className="btn-primary">Réserver</button>
            </form>
          )}

          <table className="data-table compact">
            <thead>
              <tr>
                <th>Événement / Matériel</th>
                <th>Qté (Sortie / Retour)</th>
                <th>Statut</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {reservations.map((r) => (
                <tr key={r.id}>
                  <td>
                    <strong>{r.prestation?.designation}</strong>
                    <div className="muted small">{r.evenement?.nom} ({r.date_debut} → {r.date_fin})</div>
                  </td>
                  <td>{r.quantite} <span className="muted small">({r.quantite_sortie} / {r.quantite_retournee})</span></td>
                  <td><StatusBadge status={r.statut} /></td>
                  <td>
                    {canWrite && (
                      <div className="action-wrap">
                        {['reserve', 'sorti'].includes(r.statut) && r.quantite_sortie < r.quantite && (
                          <button
                            type="button"
                            className="btn-link"
                            onClick={() => runAction(() => erpApi.sortieReservation(r.id, r.quantite - r.quantite_sortie), 'Sortie matériel enregistrée.')}
                          >
                            Sortie
                          </button>
                        )}
                        {r.statut === 'sorti' && r.quantite_retournee < r.quantite_sortie && (
                          <button
                            type="button"
                            className="btn-link"
                            onClick={() => runAction(() => erpApi.retourReservation(r.id, r.quantite_sortie - r.quantite_retournee), 'Retour matériel enregistré.')}
                          >
                            Retour
                          </button>
                        )}
                        {r.statut === 'reserve' && (
                          <button
                            type="button"
                            className="btn-link text-danger"
                            onClick={() => runAction(() => erpApi.annulerReservation(r.id), 'Réservation annulée.')}
                          >
                            Annuler
                          </button>
                        )}
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        {/* F5 Incidents */}
        <section className="panel form-stack">
          <h3>F5 — Incidents et réparation du matériel</h3>
          {canWrite && (
            <form
              className="subcard form-stack"
              onSubmit={(e) => {
                e.preventDefault()
                runAction(async () => {
                  await erpApi.createIncident({
                    ...incForm,
                    evenement_id: Number(incForm.evenement_id),
                    prestation_id: Number(incForm.prestation_id),
                    quantite: Number(incForm.quantite),
                    cout: Number(incForm.cout),
                  })
                  setIncForm({ evenement_id: '', prestation_id: '', type: 'casse', quantite: 1, cout: 0, description: '' })
                }, 'Incident déclaré et coût imputé à l’événement.')
              }}
            >
              <div className="grid-2">
                <select className="input input-sm" value={incForm.evenement_id} onChange={(e) => setIncForm({ ...incForm, evenement_id: e.target.value })} required>
                  <option value="">-- Événement --</option>
                  {events.map((ev) => <option key={ev.id} value={ev.id}>{ev.nom}</option>)}
                </select>
                <select className="input input-sm" value={incForm.prestation_id} onChange={(e) => setIncForm({ ...incForm, prestation_id: e.target.value })} required>
                  <option value="">-- Matériel --</option>
                  {materiels.map((m) => <option key={m.id} value={m.id}>{m.designation}</option>)}
                </select>
              </div>
              <div className="grid-3">
                <select className="input input-sm" value={incForm.type} onChange={(e) => setIncForm({ ...incForm, type: e.target.value })}>
                  <option value="casse">Casse</option>
                  <option value="perte">Perte</option>
                </select>
                <input type="number" min="1" className="input input-sm" placeholder="Qté" value={incForm.quantite} onChange={(e) => setIncForm({ ...incForm, quantite: e.target.value })} required />
                <input type="number" min="0" step="0.01" className="input input-sm" placeholder="Coût (DH)" value={incForm.cout} onChange={(e) => setIncForm({ ...incForm, cout: e.target.value })} required />
              </div>
              <button type="submit" className="btn-secondary">Déclarer incident</button>
            </form>
          )}

          <table className="data-table compact">
            <thead>
              <tr>
                <th>Matériel / Événement</th>
                <th>Type / Qté</th>
                <th>Coût</th>
                <th>Statut</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {incidents.map((inc) => (
                <tr key={inc.id}>
                  <td><strong>{inc.prestation?.designation}</strong><div className="muted small">{inc.evenement?.nom}</div></td>
                  <td>{inc.type} × {inc.quantite}</td>
                  <td>{formatMoney(inc.cout)}</td>
                  <td><StatusBadge status={inc.statut} /></td>
                  <td>
                    {canWrite && inc.type === 'casse' && inc.statut === 'ouvert' && (
                      <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.reparationIncident(inc.id), 'Réparation démarrée ; matériel toujours indisponible.')}>
                        Envoyer en réparation
                      </button>
                    )}
                    {canWrite && inc.type === 'casse' && inc.statut === 'en_reparation' && (
                      <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.cloturerIncident(inc.id), 'Réparation terminée ; matériel de nouveau disponible.')}>
                        Marquer réparé
                      </button>
                    )}
                    {canWrite && inc.type === 'perte' && inc.statut === 'ouvert' && (
                      <button type="button" className="btn-link text-danger" onClick={() => runAction(() => erpApi.cloturerIncident(inc.id), 'Perte confirmée ; matériel retiré du parc disponible.')}>
                        Confirmer la perte
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      </div>
    </div>
  )
}
