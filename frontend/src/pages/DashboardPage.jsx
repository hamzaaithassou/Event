import { useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner, StatusBadge } from '../components/UiHelpers'
import { formatMoney, ROLE_LABELS } from '../components/erpConstants'

export default function DashboardPage({ onNavigate, user }) {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    erpApi
      .dashboard()
      .then((res) => {
        if (active) setData(res)
      })
      .catch((err) => {
        if (active) setError(err.message)
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => {
      active = false
    }
  }, [])

  if (loading) return <div className="panel">Chargement du tableau de bord...</div>
  if (error) return <AlertBanner error={error} />
  if (!data) return null

  const { kpis, devis_par_statut: devisParStatut, taches_en_retard: tachesEnRetard, parametres } = data
  const role = user.role
  const canSeeCommercial = ['admin', 'direction', 'commercial', 'responsable_commercial', 'chef_projet'].includes(role)
  const canSeeReferentiels = ['admin', 'commercial', 'responsable_commercial', 'chef_projet', 'logisticien', 'responsable_achats'].includes(role)
  const canSeeEvenements = ['admin', 'direction', 'chef_projet', 'commercial', 'responsable_commercial'].includes(role)
  const canSeeLogistique = ['admin', 'logisticien', 'chef_projet', 'commercial', 'responsable_commercial'].includes(role)
  const canSeeSessions = ['admin', 'chef_projet', 'logisticien'].includes(role)
  const canSeeAchats = ['admin', 'direction', 'chef_projet', 'responsable_achats'].includes(role)

  return (
    <div className="page-stack">
      <div className="page-head">
        <div>
          <h2>Tableau de bord ERP GestEvents</h2>
          <p className="muted">
            Connecté en tant que <strong>{user.name}</strong> · Rôle :{' '}
            <strong>{ROLE_LABELS[role] || role}</strong>
          </p>
        </div>
        <div className="quick-actions">
          {['admin', 'commercial', 'responsable_commercial'].includes(role) && (
            <button type="button" className="btn-primary" onClick={() => onNavigate('devis')}>
              + Nouveau devis (M1)
            </button>
          )}
          {canSeeEvenements && (
            <button type="button" className="btn-secondary" onClick={() => onNavigate('evenements')}>
              Événements (M2)
            </button>
          )}
          {['admin', 'logisticien'].includes(role) && (
            <button type="button" className="btn-secondary" onClick={() => onNavigate('logistique')}>
              Parc Matériel (M3)
            </button>
          )}
          {['admin', 'responsable_achats', 'direction'].includes(role) && (
            <button type="button" className="btn-secondary" onClick={() => onNavigate('achats')}>
              Achats (M6)
            </button>
          )}
        </div>
      </div>

      <div className="kpi-grid">
        {canSeeReferentiels && (
          <div className="kpi-card" onClick={() => onNavigate('referentiels')}>
            <span className="kpi-label">Clients & Prestations (M0)</span>
            <strong className="kpi-value">
              {kpis.clients_actifs} / {kpis.prestations_actives}
            </strong>
            <span className="kpi-sub">Référentiels actifs</span>
          </div>
        )}

        {canSeeCommercial && (
          <div className="kpi-card" onClick={() => onNavigate('devis')}>
            <span className="kpi-label">CA Devis proposés (M1)</span>
            <strong className="kpi-value">{formatMoney(kpis.devis_ca_propose)}</strong>
            <span className="kpi-sub">
              {kpis.devis_total} devis · Marge moy. {kpis.devis_marge_moyenne}%
            </span>
          </div>
        )}

        {canSeeEvenements && (
          <div className="kpi-card" onClick={() => onNavigate('evenements')}>
            <span className="kpi-label">Événements actifs (M2)</span>
            <strong className="kpi-value">{kpis.evenements_actifs}</strong>
            <span className="kpi-sub">
              {kpis.taches_en_retard} en retard · {kpis.taches_bloquees} bloquée(s)
            </span>
          </div>
        )}

        {canSeeLogistique && (
          <div className="kpi-card" onClick={() => onNavigate('logistique')}>
            <span className="kpi-label">Parc Matériel (M3)</span>
            <strong className="kpi-value">{kpis.reservations_actives}</strong>
            <span className="kpi-sub">
              Réservations actives · {kpis.incidents_ouverts} incident(s) ouvert(s)
            </span>
          </div>
        )}

        {canSeeSessions && (
          <div className="kpi-card" onClick={() => onNavigate('sessions')}>
            <span className="kpi-label">Sessions & Salles (M5)</span>
            <strong className="kpi-value">{kpis.sessions_planifiees}</strong>
            <span className="kpi-sub">Sessions affectées</span>
          </div>
        )}

        {canSeeAchats && (
          <div className="kpi-card" onClick={() => onNavigate('achats')}>
            <span className="kpi-label">Achats & Hors-budget (M6)</span>
            <strong className="kpi-value">{kpis.demandes_achat_en_cours}</strong>
            <span className="kpi-sub">
              Demandes en cours · {kpis.commandes_hors_budget_attente} hors-budget en attente
            </span>
          </div>
        )}
      </div>

      <div className="two-col">
        {canSeeCommercial && (
          <section className="panel">
          <div className="panel-head">
            <h3>Pipeline commercial (M1)</h3>
            <span className="muted">
              Seuil remise : {parametres?.seuil_remise_pourcent || 10}% · Marge min :{' '}
              {parametres?.marge_minimale_pourcent || 15}%
            </span>
          </div>
          {Object.keys(devisParStatut || {}).length === 0 ? (
            <p className="muted">Aucun devis enregistré.</p>
          ) : (
            <table className="data-table">
              <thead>
                <tr>
                  <th>Statut</th>
                  <th>Nombre</th>
                  <th>Montant HT</th>
                </tr>
              </thead>
              <tbody>
                {Object.entries(devisParStatut).map(([statut, row]) => (
                  <tr key={statut}>
                    <td>
                      <StatusBadge status={statut} />
                    </td>
                    <td>{row.total}</td>
                    <td>{formatMoney(row.montant_ht)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          </section>
        )}

        <section className="panel">
          <div className="panel-head">
            <h3>Alertes de retard (M2)</h3>
            <button type="button" className="btn-link" onClick={() => onNavigate('evenements')}>
              Voir planning →
            </button>
          </div>
          {tachesEnRetard.length === 0 ? (
            <p className="muted">Aucune tâche en retard détectée.</p>
          ) : (
            <table className="data-table">
              <thead>
                <tr>
                  <th>Tâche</th>
                  <th>Événement</th>
                  <th>Échéance</th>
                  <th>Statut</th>
                </tr>
              </thead>
              <tbody>
                {tachesEnRetard.map((t) => (
                  <tr key={t.id}>
                    <td>
                      <strong>{t.titre}</strong>
                      <div className="muted small">{t.responsable?.name}</div>
                    </td>
                    <td>{t.evenement?.nom}</td>
                    <td className="text-danger">{t.date_echeance}</td>
                    <td>
                      <StatusBadge status={t.statut} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </section>
      </div>
    </div>
  )
}
