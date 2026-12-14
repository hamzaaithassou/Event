import { useCallback, useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner } from '../components/UiHelpers'

export default function SessionsPage() {
  const [sessions, setSessions] = useState([])
  const [events, setEvents] = useState([])
  const [lieux, setLieux] = useState([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const [form, setForm] = useState({
    evenement_id: '',
    salle_id: '',
    nom: '',
    date_session: '',
    heure_debut: '09:00',
    heure_fin: '11:00',
    type_session: 'pleniere',
    nb_participants_prevu: 50,
    configuration: 'theatre',
  })

  const loadAll = useCallback(async () => {
    try {
      const [s, ev, l] = await Promise.all([erpApi.sessions(), erpApi.evenements(), erpApi.lieux()])
      setSessions(s.data)
      setEvents(ev.data)
      setLieux(l.data.filter((x) => x.actif))
    } catch (err) {
      setError(err.message)
    }
  }, [])

  useEffect(() => {
    let active = true
    Promise.all([erpApi.sessions(), erpApi.evenements(), erpApi.lieux()])
      .then(([s, ev, l]) => {
        if (!active) return
        setSessions(s.data)
        setEvents(ev.data)
        setLieux(l.data.filter((x) => x.actif))
      })
      .catch((err) => {
        if (active) setError(err.message)
      })
    return () => {
      active = false
    }
  }, [])

  const allSalles = lieux.flatMap((l) =>
    (l.salles || []).filter((s) => s.actif).map((s) => ({ ...s, lieuNom: l.nom })),
  )

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    setSuccess('')
    try {
      await erpApi.createSession({
        ...form,
        evenement_id: Number(form.evenement_id),
        salle_id: form.salle_id ? Number(form.salle_id) : null,
        nb_participants_prevu: Number(form.nb_participants_prevu),
      })
      setSuccess('Session créée et salle affectée sans conflit ni dépassement de capacité.')
      setForm((prev) => ({ ...prev, nom: '' }))
      await loadAll()
    } catch (err) {
      setError(err.message)
    }
  }

  return (
    <div className="page-stack">
      <div className="page-head">
        <div>
          <h2>M5 — Lieux & Plans d’implantation (Sessions)</h2>
          <p className="muted">
            Affectation des salles avec règle de chevauchement [début, fin[ et contrôle de capacité par configuration
          </p>
        </div>
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      <div className="two-col-asym">
        <form className="panel form-stack" onSubmit={handleSubmit}>
          <h3>Nouvelle session & affectation salle</h3>
          <select
            className="input"
            value={form.evenement_id}
            onChange={(e) => {
              const ev = events.find((x) => x.id === Number(e.target.value))
              setForm({
                ...form,
                evenement_id: e.target.value,
                date_session: ev?.date_debut || form.date_session,
              })
            }}
            required
          >
            <option value="">-- Événement --</option>
            {events.map((ev) => (
              <option key={ev.id} value={ev.id}>{ev.reference} · {ev.nom} ({ev.date_debut} → {ev.date_fin})</option>
            ))}
          </select>

          <input className="input" placeholder="Nom de la session (ex: Plénière)" value={form.nom} onChange={(e) => setForm({ ...form, nom: e.target.value })} required />

          <div className="grid-2">
            <select className="input" value={form.type_session} onChange={(e) => setForm({ ...form, type_session: e.target.value })}>
              <option value="pleniere">Plénière</option>
              <option value="atelier">Atelier</option>
              <option value="diner">Dîner</option>
              <option value="autre">Autre</option>
            </select>
            <input type="date" className="input" value={form.date_session} onChange={(e) => setForm({ ...form, date_session: e.target.value })} required />
          </div>

          <div className="grid-2">
            <label className="field"><span>Heure début</span><input type="time" className="input" value={form.heure_debut} onChange={(e) => setForm({ ...form, heure_debut: e.target.value })} required /></label>
            <label className="field"><span>Heure fin</span><input type="time" className="input" value={form.heure_fin} onChange={(e) => setForm({ ...form, heure_fin: e.target.value })} required /></label>
          </div>

          <select className="input" value={form.salle_id} onChange={(e) => setForm({ ...form, salle_id: e.target.value })}>
            <option value="">-- Salle (M0) --</option>
            {allSalles.map((s) => (
              <option key={s.id} value={s.id}>
                {s.lieuNom} — {s.nom} (Th:{s.capacite_theatre} / At:{s.capacite_atelier} / Bq:{s.capacite_banquet})
              </option>
            ))}
          </select>

          <div className="grid-2">
            <select className="input" value={form.configuration} onChange={(e) => setForm({ ...form, configuration: e.target.value })}>
              <option value="theatre">Configuration Théâtre</option>
              <option value="classe">Configuration Classe</option>
              <option value="cocktail">Configuration Cocktail</option>
              <option value="banquet">Configuration Banquet</option>
              <option value="atelier">Configuration Atelier</option>
            </select>
            <label className="field">
              <span>Participants prévus</span>
              <input type="number" min="0" className="input" value={form.nb_participants_prevu} onChange={(e) => setForm({ ...form, nb_participants_prevu: e.target.value })} required />
            </label>
          </div>

          <button type="submit" className="btn-primary">Affecter la salle</button>
        </form>

        <div className="panel">
          <h3>Planning des sessions ({sessions.length})</h3>
          <table className="data-table">
            <thead>
              <tr>
                <th>Session</th>
                <th>Événement</th>
                <th>Créneau</th>
                <th>Salle & Config</th>
                <th>Capacité</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {sessions.map((s) => (
                <tr key={s.id}>
                  <td><strong>{s.nom}</strong><div className="muted small">{s.type_session}</div></td>
                  <td>{s.evenement?.nom}</td>
                  <td>{s.date_session}<div className="muted small">{String(s.heure_debut).slice(0, 5)} - {String(s.heure_fin).slice(0, 5)}</div></td>
                  <td>{s.salle ? `${s.salle.lieu?.nom || ''} · ${s.salle.nom}` : 'Non affectée'}<div className="muted small">{s.configuration || '—'}</div></td>
                  <td>{s.nb_participants_prevu} / {s.capacite_max ?? '—'}</td>
                  <td>
                    <button
                      type="button"
                      className="btn-link text-danger"
                      onClick={async () => {
                        try {
                          await erpApi.deleteSession(s.id)
                          await loadAll()
                        } catch (err) {
                          setError(err.message)
                        }
                      }}
                    >
                      Suppr.
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}
