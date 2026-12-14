import { useCallback, useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner, StatusBadge } from '../components/UiHelpers'
import { dateOffsetIso, formatMoney } from '../components/erpConstants'

export default function EvenementsPage({ user }) {
  const canWrite = ['admin', 'direction', 'utilisateur'].includes(user?.role)
  const [events, setEvents] = useState([])
  const [selected, setSelected] = useState(null)
  const [modeles, setModeles] = useState([])
  const [clients, setClients] = useState([])
  const [lieux, setLieux] = useState([])
  const [users, setUsers] = useState([])
  const [showCreate, setShowCreate] = useState(false)
  const [modeleId, setModeleId] = useState('')
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const [eventForm, setEventForm] = useState(() => ({
    nom: '',
    type_evenement: 'Conférence',
    client_id: '',
    lieu_id: '',
    responsable_id: '',
    date_montage: dateOffsetIso(29),
    date_debut: dateOffsetIso(30),
    date_fin: dateOffsetIso(31),
    date_demontage: dateOffsetIso(32),
    budget_prevu: 15000,
  }))

  const [tacheForm, setTacheForm] = useState(() => ({
    titre: '',
    responsable_id: '',
    depend_de_tache_id: '',
    date_debut: dateOffsetIso(0),
    date_echeance: dateOffsetIso(3),
    priorite: 'normale',
    description: '',
  }))

  const loadAll = useCallback(async () => {
    try {
      const [ev, mod, cl, li, dash] = await Promise.all([
        erpApi.evenements(),
        erpApi.planningModeles(),
        erpApi.clients('?actif=1'),
        erpApi.lieux(),
        erpApi.dashboard(),
      ])
      setEvents(ev.data)
      setModeles(mod.data)
      setClients(cl.data)
      setLieux(li.data.filter((x) => x.actif))
      setUsers(dash.utilisateurs || [])
      if (mod.data[0] && !modeleId) setModeleId(String(mod.data[0].id))
    } catch (err) {
      setError(err.message)
    }
  }, [modeleId])

  useEffect(() => {
    let active = true
    Promise.all([
      erpApi.evenements(),
      erpApi.planningModeles(),
      erpApi.clients('?actif=1'),
      erpApi.lieux(),
      erpApi.dashboard(),
    ])
      .then(([ev, mod, cl, li, dash]) => {
        if (!active) return
        setEvents(ev.data)
        setModeles(mod.data)
        setClients(cl.data)
        setLieux(li.data.filter((x) => x.actif))
        setUsers(dash.utilisateurs || [])
        if (mod.data[0]) setModeleId((prev) => prev || String(mod.data[0].id))
      })
      .catch((err) => {
        if (active) setError(err.message)
      })
    return () => {
      active = false
    }
  }, [])

  const openDetail = async (id) => {
    setError('')
    try {
      const res = await erpApi.evenementShow(id)
      setSelected(res.data)
    } catch (err) {
      setError(err.message)
    }
  }

  const runAction = async (fn, msg) => {
    setError('')
    setSuccess('')
    try {
      await fn()
      setSuccess(msg)
      await loadAll()
      if (selected) {
        const res = await erpApi.evenementShow(selected.id)
        setSelected(res.data)
      }
    } catch (err) {
      setError(err.message)
    }
  }

  const [today] = useState(() => dateOffsetIso(0))

  return (
    <div className="page-stack">
      <div className="page-head">
        <div>
          <h2>M2 — Événements & Rétroplanning</h2>
          <p className="muted">
            Suivi des événements confirmés, génération de rétroplanning par modèle, dépendances et alertes de retard
          </p>
        </div>
        {canWrite ? (
          <button type="button" className="btn-primary" onClick={() => setShowCreate((v) => !v)}>
            {showCreate ? 'Fermer' : '+ Nouvel événement'}
          </button>
        ) : (
          <span className="badge badge-neutral">Mode consultation (Commercial)</span>
        )}
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      {showCreate && (
        <form
          className="panel form-stack"
          onSubmit={(e) => {
            e.preventDefault()
            runAction(async () => {
              const res = await erpApi.createEvenement({
                ...eventForm,
                client_id: Number(eventForm.client_id),
                lieu_id: eventForm.lieu_id ? Number(eventForm.lieu_id) : null,
                responsable_id: Number(eventForm.responsable_id),
                budget_prevu: Number(eventForm.budget_prevu),
              })
              setShowCreate(false)
              setSelected(res.data)
            }, 'Événement créé.')
          }}
        >
          <h3>Créer un événement confirmé (E1)</h3>
          <div className="grid-4">
            <input className="input" placeholder="Nom de l’événement" value={eventForm.nom} onChange={(e) => setEventForm({ ...eventForm, nom: e.target.value })} required />
            <select className="input" value={eventForm.client_id} onChange={(e) => setEventForm({ ...eventForm, client_id: e.target.value })} required>
              <option value="">-- Client --</option>
              {clients.map((c) => <option key={c.id} value={c.id}>{c.nom}</option>)}
            </select>
            <select className="input" value={eventForm.lieu_id} onChange={(e) => setEventForm({ ...eventForm, lieu_id: e.target.value })}>
              <option value="">-- Lieu --</option>
              {lieux.map((l) => <option key={l.id} value={l.id}>{l.nom}</option>)}
            </select>
            <select className="input" value={eventForm.responsable_id} onChange={(e) => setEventForm({ ...eventForm, responsable_id: e.target.value })} required>
              <option value="">-- Responsable --</option>
              {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          </div>
          <div className="grid-5">
            <label className="field"><span>Début montage</span><input type="date" className="input" value={eventForm.date_montage} onChange={(e) => setEventForm({ ...eventForm, date_montage: e.target.value })} required /></label>
            <label className="field"><span>Début événement</span><input type="date" className="input" value={eventForm.date_debut} onChange={(e) => setEventForm({ ...eventForm, date_debut: e.target.value })} required /></label>
            <label className="field"><span>Fin événement</span><input type="date" className="input" value={eventForm.date_fin} onChange={(e) => setEventForm({ ...eventForm, date_fin: e.target.value })} required /></label>
            <label className="field"><span>Fin démontage</span><input type="date" className="input" value={eventForm.date_demontage} onChange={(e) => setEventForm({ ...eventForm, date_demontage: e.target.value })} required /></label>
            <label className="field"><span>Budget prévu (DH)</span><input type="number" min="0" className="input" value={eventForm.budget_prevu} onChange={(e) => setEventForm({ ...eventForm, budget_prevu: e.target.value })} /></label>
          </div>
          <button type="submit" className="btn-primary">Enregistrer l’événement</button>
        </form>
      )}

      <div className="two-col">
        <section className="panel">
          <h3>Événements confirmés ({events.length})</h3>
          <table className="data-table">
            <thead>
              <tr>
                <th>Réf.</th>
                <th>Événement</th>
                <th>Dates</th>
                <th>Budget / Réel</th>
                <th>État</th>
              </tr>
            </thead>
            <tbody>
              {events.map((ev) => (
                <tr
                  key={ev.id}
                  className={selected?.id === ev.id ? 'row-selected' : 'row-clickable'}
                  onClick={() => openDetail(ev.id)}
                >
                  <td><code>{ev.reference}</code></td>
                  <td>
                    <strong>{ev.nom}</strong>
                    <div className="muted small">{ev.client?.nom} · Resp: {ev.responsable?.name}</div>
                  </td>
                  <td className="small">{ev.date_debut} → {ev.date_fin}</td>
                  <td className="small">
                    {formatMoney(ev.budget_prevu)}
                    <div className="muted">Réel: {formatMoney(ev.cout_reel)}</div>
                  </td>
                  <td><StatusBadge status={ev.statut} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className="panel">
          {!selected ? (
            <p className="muted">Sélectionnez un événement pour gérer son rétroplanning, ses tâches et ses alertes.</p>
          ) : (
            <div className="page-stack">
              <div className="panel-head">
                <div>
                  <h3>{selected.reference} — {selected.nom}</h3>
                  <p className="muted small">
                    Montage : {selected.date_montage} · Événement : {selected.date_debut} → {selected.date_fin} · Démontage : {selected.date_demontage}
                  </p>
                </div>
                <select
                  className="input input-sm"
                  value={selected.statut}
                  disabled={!canWrite || selected.statut === 'cloture'}
                  onChange={(e) => runAction(() => erpApi.updateEvenement(selected.id, { statut: e.target.value }), 'État événement mis à jour.')}
                >
                  <option value="a_preparer">À préparer</option>
                  <option value="en_preparation">En préparation</option>
                  <option value="pret">Prêt</option>
                  <option value="cloture">Clôturé (lecture seule)</option>
                  <option value="annule">Annulé</option>
                </select>
              </div>

              {canWrite && selected.statut !== 'cloture' && (
                <div className="subcard form-inline">
                  <select className="input input-sm" value={modeleId} onChange={(e) => setModeleId(e.target.value)}>
                    {modeles.map((m) => (
                      <option key={m.id} value={m.id}>{m.nom} ({m.taches?.length || 0} tâches types)</option>
                    ))}
                  </select>
                  <button
                    type="button"
                    className="btn-primary"
                    onClick={() => runAction(() => erpApi.genererPlanning(selected.id, { modele_id: Number(modeleId) }), 'Rétroplanning généré automatiquement !')}
                  >
                    Générer rétroplanning (R2)
                  </button>
                </div>
              )}

              <h4>Tâches & Chronologie ({(selected.taches || []).length})</h4>
              <table className="data-table compact">
                <thead>
                  <tr>
                    <th>Tâche</th>
                    <th>Dates</th>
                    <th>Prérequis</th>
                    <th>Statut</th>
                  </tr>
                </thead>
                <tbody>
                  {(selected.taches || []).map((t) => {
                    const enRetard = t.statut !== 'terminee' && t.date_echeance < today
                    return (
                      <tr key={t.id} className={enRetard ? 'row-alert' : ''}>
                        <td>
                          <strong>{t.titre}</strong>
                          <div className="muted small">
                            {t.responsable?.name} · Priorité: {t.priorite}
                            {enRetard && <span className="text-danger"> · EN RETARD</span>}
                          </div>
                        </td>
                        <td className="small">{t.date_debut} → {t.date_echeance}</td>
                        <td className="small">{t.prerequis ? `${t.prerequis.titre} (${t.prerequis.statut})` : '—'}</td>
                        <td>
                          <select
                            className="input input-sm"
                            value={t.statut}
                            disabled={!canWrite || selected.statut === 'cloture'}
                            onChange={(e) => runAction(() => erpApi.updateTache(t.id, { statut: e.target.value }), 'Statut tâche mis à jour.')}
                          >
                            <option value="a_faire">À faire</option>
                            <option value="en_cours">En cours</option>
                            <option value="terminee">Terminée</option>
                            <option value="bloquee">Bloquée</option>
                          </select>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>

              {canWrite && selected.statut !== 'cloture' && (
                <form
                  className="subcard form-stack"
                  onSubmit={(e) => {
                    e.preventDefault()
                    runAction(async () => {
                      await erpApi.createTache({
                        ...tacheForm,
                        evenement_id: selected.id,
                        responsable_id: Number(tacheForm.responsable_id),
                        depend_de_tache_id: tacheForm.depend_de_tache_id ? Number(tacheForm.depend_de_tache_id) : null,
                      })
                      setTacheForm((prev) => ({ ...prev, titre: '', description: '' }))
                    }, 'Tâche ajoutée au rétroplanning.')
                  }}
                >
                  <strong>+ Ajouter une tâche manuelle (T1 / D1)</strong>
                  <div className="grid-2">
                    <input className="input input-sm" placeholder="Titre de la tâche" value={tacheForm.titre} onChange={(e) => setTacheForm({ ...tacheForm, titre: e.target.value })} required />
                    <select className="input input-sm" value={tacheForm.responsable_id} onChange={(e) => setTacheForm({ ...tacheForm, responsable_id: e.target.value })} required>
                      <option value="">-- Responsable --</option>
                      {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                    </select>
                  </div>
                  <div className="grid-4">
                    <input type="date" className="input input-sm" value={tacheForm.date_debut} onChange={(e) => setTacheForm({ ...tacheForm, date_debut: e.target.value })} required />
                    <input type="date" className="input input-sm" value={tacheForm.date_echeance} onChange={(e) => setTacheForm({ ...tacheForm, date_echeance: e.target.value })} required />
                    <select className="input input-sm" value={tacheForm.priorite} onChange={(e) => setTacheForm({ ...tacheForm, priorite: e.target.value })}>
                      <option value="basse">Basse</option>
                      <option value="normale">Normale</option>
                      <option value="haute">Haute</option>
                    </select>
                    <select className="input input-sm" value={tacheForm.depend_de_tache_id} onChange={(e) => setTacheForm({ ...tacheForm, depend_de_tache_id: e.target.value })}>
                      <option value="">Sans prérequis</option>
                      {(selected.taches || []).map((t) => <option key={t.id} value={t.id}>Après : {t.titre}</option>)}
                    </select>
                  </div>
                  <button type="submit" className="btn-secondary">Ajouter tâche</button>
                </form>
              )}
            </div>
          )}
        </section>
      </div>
    </div>
  )
}
