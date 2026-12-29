import { useCallback, useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner, StatusBadge } from '../components/UiHelpers'
import { formatMoney } from '../components/erpConstants'

export default function AchatsPage({ user }) {
  const canCreate = ['admin', 'chef_projet', 'responsable_achats'].includes(user?.role)
  const canValidate = ['admin', 'responsable_achats', 'direction'].includes(user?.role)
  const [demandes, setDemandes] = useState([])
  const [commandes, setCommandes] = useState([])
  const [events, setEvents] = useState([])
  const [fournisseurs, setFournisseurs] = useState([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const [demForm, setDemForm] = useState({ evenement_id: '', fournisseur_id: '', besoin: '', quantite: 1, cout_estime: 0 })
  const [cmdForm, setCmdForm] = useState({ evenement_id: '', fournisseur_id: '', demande_id: '', objet: '', quantite: 1, prix_unitaire: 0 })

  const loadAll = useCallback(async () => {
    try {
      const [d, c, ev, f] = await Promise.all([
        erpApi.demandesAchat(),
        erpApi.commandesAchat(),
        erpApi.evenements(),
        erpApi.fournisseurs('?actif=1'),
      ])
      setDemandes(d.data)
      setCommandes(c.data)
      setEvents(ev.data)
      setFournisseurs(f.data)
    } catch (err) {
      setError(err.message)
    }
  }, [])

  useEffect(() => {
    let active = true
    Promise.all([
      erpApi.demandesAchat(),
      erpApi.commandesAchat(),
      erpApi.evenements(),
      erpApi.fournisseurs('?actif=1'),
    ])
      .then(([d, c, ev, f]) => {
        if (!active) return
        setDemandes(d.data)
        setCommandes(c.data)
        setEvents(ev.data)
        setFournisseurs(f.data)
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
          <h2>M6 — Achats & Sous-traitance</h2>
          <p className="muted">
            Demandes d’achat, commandes prestataires, contrôle budgétaire, validation hors-budget et imputation au coût réel
          </p>
        </div>
        {!canCreate && <span className="badge badge-info">Mode validation Direction</span>}
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      <div className="two-col">
        {/* Demandes d'achat */}
        <section className="panel form-stack">
          <h3>Demandes d’achat (F2-F3)</h3>
          {canCreate && (
            <form
              className="subcard form-stack"
              onSubmit={(e) => {
                e.preventDefault()
                runAction(async () => {
                  await erpApi.createDemandeAchat({
                    ...demForm,
                    evenement_id: Number(demForm.evenement_id),
                    fournisseur_id: Number(demForm.fournisseur_id),
                    quantite: Number(demForm.quantite),
                    cout_estime: Number(demForm.cout_estime),
                  })
                  setDemForm({ evenement_id: '', fournisseur_id: '', besoin: '', quantite: 1, cout_estime: 0 })
                }, 'Demande d’achat enregistrée.')
              }}
            >
              <div className="grid-2">
                <select className="input input-sm" value={demForm.evenement_id} onChange={(e) => setDemForm({ ...demForm, evenement_id: e.target.value })} required>
                  <option value="">-- Événement --</option>
                  {events.map((ev) => <option key={ev.id} value={ev.id}>{ev.nom}</option>)}
                </select>
                <select className="input input-sm" value={demForm.fournisseur_id} onChange={(e) => setDemForm({ ...demForm, fournisseur_id: e.target.value })} required>
                  <option value="">-- Prestataire M0 --</option>
                  {fournisseurs.map((f) => <option key={f.id} value={f.id}>{f.nom}</option>)}
                </select>
              </div>
              <div className="grid-3">
                <input className="input input-sm" placeholder="Besoin" value={demForm.besoin} onChange={(e) => setDemForm({ ...demForm, besoin: e.target.value })} required />
                <input type="number" min="1" className="input input-sm" placeholder="Qté" value={demForm.quantite} onChange={(e) => setDemForm({ ...demForm, quantite: e.target.value })} required />
                <input type="number" min="0" step="0.01" className="input input-sm" placeholder="Coût estimé" value={demForm.cout_estime} onChange={(e) => setDemForm({ ...demForm, cout_estime: e.target.value })} required />
              </div>
              <button type="submit" className="btn-secondary">Soumettre demande</button>
            </form>
          )}

          <table className="data-table compact">
            <thead>
              <tr>
                <th>Réf.</th>
                <th>Besoin / Événement</th>
                <th>Coût est.</th>
                <th>Statut</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {demandes.map((d) => (
                <tr key={d.id}>
                  <td><code>{d.reference}</code></td>
                  <td><strong>{d.besoin}</strong><div className="muted small">{d.evenement?.nom} · {d.fournisseur?.nom}</div></td>
                  <td>{formatMoney(d.cout_estime)}</td>
                  <td><StatusBadge status={d.statut} /></td>
                  <td>
                    {canValidate && d.statut === 'soumise' && (
                      <div className="action-wrap">
                        <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.statutDemandeAchat(d.id, { statut: 'validee' }), 'Demande validée.')}>Valider</button>
                        <button type="button" className="btn-link text-danger" onClick={() => runAction(() => erpApi.statutDemandeAchat(d.id, { statut: 'rejetee' }), 'Demande rejetée.')}>Rejeter</button>
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        {/* Commandes prestataires */}
        <section className="panel form-stack">
          <h3>Commandes & Contrôle budgétaire (F4-F7)</h3>
          {canCreate && (
            <form
              className="subcard form-stack"
              onSubmit={(e) => {
                e.preventDefault()
                runAction(async () => {
                  await erpApi.createCommandeAchat({
                    ...cmdForm,
                    evenement_id: Number(cmdForm.evenement_id),
                    fournisseur_id: Number(cmdForm.fournisseur_id),
                    demande_id: cmdForm.demande_id ? Number(cmdForm.demande_id) : null,
                    quantite: Number(cmdForm.quantite),
                    prix_unitaire: Number(cmdForm.prix_unitaire),
                  })
                  setCmdForm({ evenement_id: '', fournisseur_id: '', demande_id: '', objet: '', quantite: 1, prix_unitaire: 0 })
                }, 'Commande enregistrée avec contrôle budgétaire serveur.')
              }}
            >
              <div className="grid-2">
                <select className="input input-sm" value={cmdForm.evenement_id} onChange={(e) => setCmdForm({ ...cmdForm, evenement_id: e.target.value })} required>
                  <option value="">-- Événement --</option>
                  {events.map((ev) => (
                    <option key={ev.id} value={ev.id}>{ev.nom} (Budget: {formatMoney(ev.budget_prevu)})</option>
                  ))}
                </select>
                <select className="input input-sm" value={cmdForm.fournisseur_id} onChange={(e) => setCmdForm({ ...cmdForm, fournisseur_id: e.target.value })} required>
                  <option value="">-- Prestataire M0 --</option>
                  {fournisseurs.map((f) => <option key={f.id} value={f.id}>{f.nom}</option>)}
                </select>
              </div>
              <div className="grid-3">
                <input className="input input-sm" placeholder="Objet de la commande" value={cmdForm.objet} onChange={(e) => setCmdForm({ ...cmdForm, objet: e.target.value })} required />
                <input type="number" min="1" className="input input-sm" placeholder="Qté" value={cmdForm.quantite} onChange={(e) => setCmdForm({ ...cmdForm, quantite: e.target.value })} required />
                <input type="number" min="0" step="0.01" className="input input-sm" placeholder="PU (DH)" value={cmdForm.prix_unitaire} onChange={(e) => setCmdForm({ ...cmdForm, prix_unitaire: e.target.value })} required />
              </div>
              <button type="submit" className="btn-primary">Créer commande</button>
            </form>
          )}

          <table className="data-table compact">
            <thead>
              <tr>
                <th>N°</th>
                <th>Objet / Événement</th>
                <th>Montant</th>
                <th>Statut / Budget</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {commandes.map((c) => (
                <tr key={c.id} className={c.hors_budget && c.statut === 'en_attente_validation' ? 'row-alert' : ''}>
                  <td><code>{c.numero}</code></td>
                  <td><strong>{c.objet}</strong><div className="muted small">{c.evenement?.nom} · {c.fournisseur?.nom}</div></td>
                  <td>{formatMoney(c.montant_total)}<div className="muted small">{c.impute_cout_reel ? 'Imputé' : 'Non imputé'}</div></td>
                  <td>
                    <StatusBadge status={c.statut} />
                    {c.hors_budget && <div className="text-danger small">Hors budget</div>}
                  </td>
                  <td>
                    {canValidate && c.statut === 'en_attente_validation' && (
                      <div className="action-wrap">
                        <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.validerCommandeHorsBudget(c.id, { decision: 'validee' }), 'Commande hors-budget validée et imputée.')}>Valider</button>
                        <button type="button" className="btn-link text-danger" onClick={() => runAction(() => erpApi.validerCommandeHorsBudget(c.id, { decision: 'refusee' }), 'Commande refusée.')}>Refuser</button>
                      </div>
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
