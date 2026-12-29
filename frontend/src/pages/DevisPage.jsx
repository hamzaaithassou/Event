import { useCallback, useEffect, useMemo, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner, StatusBadge } from '../components/UiHelpers'
import { dateOffsetIso, formatMoney } from '../components/erpConstants'

export default function DevisPage({ user }) {
  const canWriteDevis = ['admin', 'commercial', 'responsable_commercial'].includes(user?.role)
  const canValidateRemise = ['admin', 'responsable_commercial', 'direction'].includes(user?.role)
  const [devisList, setDevisList] = useState([])
  const [selected, setSelected] = useState(null)
  const [clients, setClients] = useState([])
  const [lieux, setLieux] = useState([])
  const [prestations, setPrestations] = useState([])
  const [packages, setPackages] = useState([])
  const [filterStatut, setFilterStatut] = useState('')
  const [search, setSearch] = useState('')
  const [showCreate, setShowCreate] = useState(false)
  const [pdfPreview, setPdfPreview] = useState(null)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const [form, setForm] = useState(() => ({
    intitule: '',
    type_evenement: 'Conférence',
    client_id: '',
    lieu_id: '',
    date_validite: dateOffsetIso(30),
    date_debut_souhaitee: dateOffsetIso(45),
    date_fin_souhaitee: dateOffsetIso(46),
    taux_tva: 20,
    lignes: [],
  }))

  const [remiseForm, setRemiseForm] = useState({
    type_remise: 'pourcentage',
    valeur: 5,
    commentaire: '',
  })

  const loadData = useCallback(async () => {
    try {
      const [d, c, l, p, pk] = await Promise.all([
        erpApi.devisList(),
        erpApi.clients('?actif=1'),
        erpApi.lieux(),
        erpApi.prestations('?actif=1'),
        erpApi.packages(),
      ])
      setDevisList(d.data)
      setClients(c.data)
      setLieux(l.data.filter((x) => x.actif))
      setPrestations(p.data)
      setPackages(pk.data.filter((x) => x.actif))
    } catch (err) {
      setError(err.message)
    }
  }, [])

  useEffect(() => {
    let active = true
    Promise.all([
      erpApi.devisList(),
      erpApi.clients('?actif=1'),
      erpApi.lieux(),
      erpApi.prestations('?actif=1'),
      erpApi.packages(),
    ])
      .then(([d, c, l, p, pk]) => {
        if (!active) return
        setDevisList(d.data)
        setClients(c.data)
        setLieux(l.data.filter((x) => x.actif))
        setPrestations(p.data)
        setPackages(pk.data.filter((x) => x.actif))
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
      const res = await erpApi.devisShow(id)
      setSelected(res.data)
    } catch (err) {
      setError(err.message)
    }
  }

  const addDraftLine = (kind, id) => {
    if (!id) return
    if (kind === 'prestation') {
      const p = prestations.find((x) => x.id === Number(id))
      if (!p) return
      setForm((prev) => ({
        ...prev,
        lignes: [
          ...prev.lignes,
          {
            prestation_id: p.id,
            label: p.designation,
            quantite: 1,
            prix_vente_unitaire: Number(p.prix_vente),
            cout_estime: Number(p.cout_estime),
          },
        ],
      }))
    } else {
      const pk = packages.find((x) => x.id === Number(id))
      if (!pk) return
      const cout = (pk.prestations || []).reduce(
        (acc, pr) => acc + Number(pr.cout_estime) * Number(pr.pivot?.quantite || 1),
        0,
      )
      setForm((prev) => ({
        ...prev,
        lignes: [
          ...prev.lignes,
          {
            package_id: pk.id,
            label: `Package : ${pk.nom}`,
            quantite: 1,
            prix_vente_unitaire: Number(pk.prix_package),
            cout_estime: cout,
          },
        ],
      }))
    }
  }

  const draftTotals = useMemo(() => {
    const ht = form.lignes.reduce((s, l) => s + Number(l.quantite) * Number(l.prix_vente_unitaire), 0)
    const cout = form.lignes.reduce((s, l) => s + Number(l.quantite) * Number(l.cout_estime), 0)
    const marge = ht - cout
    const tauxMarge = ht > 0 ? (marge / ht) * 100 : 0
    return { ht, cout, marge, tauxMarge }
  }, [form.lignes])

  const filteredDevis = devisList.filter((d) => {
    if (filterStatut && d.statut !== filterStatut) return false
    if (search.trim()) {
      const q = search.toLowerCase()
      return (
        d.numero.toLowerCase().includes(q) ||
        d.intitule.toLowerCase().includes(q) ||
        (d.client?.nom || '').toLowerCase().includes(q)
      )
    }
    return true
  })

  const runAction = async (fn, msg) => {
    setError('')
    setSuccess('')
    try {
      const res = await fn()
      setSuccess(msg)
      await loadData()
      if (selected) {
        const detail = await erpApi.devisShow(selected.id)
        setSelected(detail.data)
      }
      return res
    } catch (err) {
      setError(err.message)
      return null
    }
  }

  const handleCreateDevis = async (e) => {
    e.preventDefault()
    if (form.lignes.length === 0) {
      setError('Ajoutez au moins une prestation ou un package du catalogue M0.')
      return
    }
    const res = await runAction(async () => {
      const created = await erpApi.createDevis({
        ...form,
        client_id: Number(form.client_id),
        lieu_id: form.lieu_id ? Number(form.lieu_id) : null,
        taux_tva: Number(form.taux_tva),
        lignes: form.lignes.map((l) => ({
          prestation_id: l.prestation_id || null,
          package_id: l.package_id || null,
          quantite: Number(l.quantite),
          prix_vente_unitaire: Number(l.prix_vente_unitaire),
        })),
      })
      setShowCreate(false)
      setForm((prev) => ({ ...prev, intitule: '', lignes: [] }))
      setSelected(created.data)
      return created
    }, 'Devis créé avec succès.')
    return res
  }

  const handleNewVersion = async () => {
    if (!selected?.version_courante?.lignes) return
    const motif = window.prompt('Motif de la nouvelle version :', 'Ajustement commercial')
    if (motif === null) return
    await runAction(
      () =>
        erpApi.createDevisVersion(selected.id, {
          motif,
          lignes: selected.version_courante.lignes.map((l) => ({
            prestation_id: l.prestation_id,
            package_id: l.package_id,
            quantite: l.quantite,
            prix_vente_unitaire: Number(l.prix_vente_unitaire),
          })),
        }),
      'Nouvelle version créée en conservant l’historique.',
    )
  }

  return (
    <div className="page-stack">
      <div className="page-head">
        <div>
          <h2>M1 — Commercial & Devis</h2>
          <p className="muted">
            Chiffrage catalogue M0, calcul de marge, remises avec validation, versions, PDF et conversion M2/M3
          </p>
        </div>
        {canWriteDevis ? (
          <button type="button" className="btn-primary" onClick={() => setShowCreate((v) => !v)}>
            {showCreate ? 'Fermer le formulaire' : '+ Créer un devis'}
          </button>
        ) : (
          <span className="badge badge-info">Mode supervision & validation Direction</span>
        )}
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      {showCreate && (
        <form className="panel form-stack" onSubmit={handleCreateDevis}>
          <h3>Nouveau devis commercial (F1 & F2)</h3>
          <div className="grid-3">
            <label className="field">
              <span>Intitulé du projet</span>
              <input className="input" value={form.intitule} onChange={(e) => setForm({ ...form, intitule: e.target.value })} required placeholder="Ex: Séminaire Annuel" />
            </label>
            <label className="field">
              <span>Client (M0)</span>
              <select className="input" value={form.client_id} onChange={(e) => setForm({ ...form, client_id: e.target.value })} required>
                <option value="">-- Sélectionner --</option>
                {clients.map((c) => <option key={c.id} value={c.id}>{c.nom}</option>)}
              </select>
            </label>
            <label className="field">
              <span>Lieu envisagé (M0)</span>
              <select className="input" value={form.lieu_id} onChange={(e) => setForm({ ...form, lieu_id: e.target.value })}>
                <option value="">-- Optionnel --</option>
                {lieux.map((l) => <option key={l.id} value={l.id}>{l.nom} ({l.ville})</option>)}
              </select>
            </label>
          </div>
          <div className="grid-4">
            <label className="field"><span>Date validité</span><input type="date" className="input" value={form.date_validite} onChange={(e) => setForm({ ...form, date_validite: e.target.value })} required /></label>
            <label className="field"><span>Début souhaité</span><input type="date" className="input" value={form.date_debut_souhaitee} onChange={(e) => setForm({ ...form, date_debut_souhaitee: e.target.value })} /></label>
            <label className="field"><span>Fin souhaitée</span><input type="date" className="input" value={form.date_fin_souhaitee} onChange={(e) => setForm({ ...form, date_fin_souhaitee: e.target.value })} /></label>
            <label className="field"><span>TVA (%)</span><input type="number" className="input" min="0" max="100" value={form.taux_tva} onChange={(e) => setForm({ ...form, taux_tva: e.target.value })} /></label>
          </div>

          <div className="field-row">
            <select className="input" defaultValue="" onChange={(e) => { addDraftLine('prestation', e.target.value); e.target.value = '' }}>
              <option value="">+ Ajouter une prestation / matériel M0...</option>
              {prestations.map((p) => (
                <option key={p.id} value={p.id}>
                  [{p.type}] {p.designation} — {formatMoney(p.prix_vente)} (coût: {formatMoney(p.cout_estime)})
                </option>
              ))}
            </select>
            <select className="input" defaultValue="" onChange={(e) => { addDraftLine('package', e.target.value); e.target.value = '' }}>
              <option value="">+ Ajouter un package M0...</option>
              {packages.map((pk) => (
                <option key={pk.id} value={pk.id}>{pk.nom} — {formatMoney(pk.prix_package)}</option>
              ))}
            </select>
          </div>

          {form.lignes.length > 0 && (
            <table className="data-table compact">
              <thead>
                <tr>
                  <th>Ligne (instantané M0)</th>
                  <th>Quantité</th>
                  <th>Prix vente unitaire</th>
                  <th>Sous-total HT</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {form.lignes.map((l, idx) => (
                  <tr key={idx}>
                    <td>{l.label}</td>
                    <td>
                      <input
                        type="number"
                        min="1"
                        className="input input-sm"
                        value={l.quantite}
                        onChange={(e) => {
                          const next = [...form.lignes]
                          next[idx] = { ...next[idx], quantite: Math.max(1, Number(e.target.value)) }
                          setForm({ ...form, lignes: next })
                        }}
                      />
                    </td>
                    <td>
                      <input
                        type="number"
                        min="0"
                        step="0.01"
                        className="input input-sm"
                        value={l.prix_vente_unitaire}
                        onChange={(e) => {
                          const next = [...form.lignes]
                          next[idx] = { ...next[idx], prix_vente_unitaire: Math.max(0, Number(e.target.value)) }
                          setForm({ ...form, lignes: next })
                        }}
                      />
                    </td>
                    <td>{formatMoney(l.quantite * l.prix_vente_unitaire)}</td>
                    <td>
                      <button
                        type="button"
                        className="btn-link text-danger"
                        onClick={() => setForm({ ...form, lignes: form.lignes.filter((_, i) => i !== idx) })}
                      >
                        Retirer
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          <div className="summary-bar">
            <span>Total HT : <strong>{formatMoney(draftTotals.ht)}</strong></span>
            <span>Coût estimé : <strong>{formatMoney(draftTotals.cout)}</strong></span>
            <span>Marge : <strong>{formatMoney(draftTotals.marge)} ({draftTotals.tauxMarge.toFixed(2)}%)</strong></span>
            <button type="submit" className="btn-primary">Enregistrer le devis (brouillon)</button>
          </div>
        </form>
      )}

      <div className="two-col">
        <section className="panel">
          <div className="panel-head">
            <h3>Liste des devis</h3>
            <div className="toolbar">
              <input className="input input-sm" placeholder="N° ou client..." value={search} onChange={(e) => setSearch(e.target.value)} />
              <select className="input input-sm" value={filterStatut} onChange={(e) => setFilterStatut(e.target.value)}>
                <option value="">Tous statuts</option>
                <option value="brouillon">Brouillon</option>
                <option value="en_attente_validation">En attente validation</option>
                <option value="pret_a_envoyer">Prêt à envoyer</option>
                <option value="envoye">Envoyé</option>
                <option value="accepte">Accepté</option>
                <option value="converti">Converti</option>
                <option value="refuse">Refusé</option>
              </select>
            </div>
          </div>

          <table className="data-table">
            <thead>
              <tr>
                <th>Numéro</th>
                <th>Client / Projet</th>
                <th>Total HT</th>
                <th>Marge</th>
                <th>Statut</th>
              </tr>
            </thead>
            <tbody>
              {filteredDevis.map((d) => (
                <tr
                  key={d.id}
                  className={selected?.id === d.id ? 'row-selected' : 'row-clickable'}
                  onClick={() => openDetail(d.id)}
                >
                  <td><code>{d.numero}</code></td>
                  <td><strong>{d.intitule}</strong><div className="muted small">{d.client?.nom}</div></td>
                  <td>{formatMoney(d.total_ht)}</td>
                  <td>{formatMoney(d.marge)} <span className="muted small">({d.taux_marge}%)</span></td>
                  <td><StatusBadge status={d.statut} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className="panel">
          {!selected ? (
            <p className="muted">Sélectionnez un devis pour consulter le chiffrage, les versions, les remises et le convertir.</p>
          ) : (
            <div className="page-stack">
              <div className="panel-head">
                <div>
                  <h3>{selected.numero} — {selected.intitule}</h3>
                  <p className="muted small">
                    Client : {selected.client?.nom} · Validité : {selected.date_validite} · Commercial : {selected.commercial?.name}
                  </p>
                </div>
                <StatusBadge status={selected.statut} />
              </div>

              <div className="kpi-mini-row">
                <div><span className="muted small">Total HT</span><strong>{formatMoney(selected.total_ht)}</strong></div>
                <div><span className="muted small">TTC</span><strong>{formatMoney(selected.total_ttc)}</strong></div>
                <div><span className="muted small">Coût estimé</span><strong>{formatMoney(selected.cout_estime)}</strong></div>
                <div><span className="muted small">Marge</span><strong>{formatMoney(selected.marge)} ({selected.taux_marge}%)</strong></div>
              </div>

              <table className="data-table compact">
                <thead>
                  <tr>
                    <th>Prestation / Package</th>
                    <th>Qté</th>
                    <th>PU Vente</th>
                    <th>Total HT</th>
                  </tr>
                </thead>
                <tbody>
                  {(selected.version_courante?.lignes || []).map((l) => (
                    <tr key={l.id}>
                      <td>{l.libelle_snapshot} <span className="muted small">({l.type_snapshot})</span></td>
                      <td>{l.quantite}</td>
                      <td>{formatMoney(l.prix_vente_unitaire)}</td>
                      <td>{formatMoney(l.total_ligne)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>

              <div className="action-wrap">
                {['brouillon', 'pret_a_envoyer'].includes(selected.statut) && (
                  <>
                    <button type="button" className="btn-secondary" onClick={() => runAction(() => erpApi.validerDevis(selected.id), 'Devis validé en interne.')}>
                      Valider interne
                    </button>
                    {canWriteDevis && (
                      <button type="button" className="btn-primary" onClick={() => runAction(() => erpApi.envoyerDevis(selected.id), 'Devis envoyé au client.')}>
                        Envoyer au client
                      </button>
                    )}
                  </>
                )}
                {canWriteDevis && ['envoye', 'pret_a_envoyer', 'brouillon'].includes(selected.statut) && (
                  <>
                    <button type="button" className="btn-primary" onClick={() => runAction(() => erpApi.updateDevisStatut(selected.id, { statut: 'accepte' }), 'Devis accepté par le client.')}>
                      Marquer Accepté
                    </button>
                    <button type="button" className="btn-secondary" onClick={() => runAction(() => erpApi.updateDevisStatut(selected.id, { statut: 'refuse' }), 'Devis marqué refusé.')}>
                      Refuser
                    </button>
                  </>
                )}
                {canWriteDevis && !['accepte', 'converti'].includes(selected.statut) && (
                  <button type="button" className="btn-secondary" onClick={handleNewVersion}>
                    + Nouvelle version (F3)
                  </button>
                )}
                {selected.statut === 'accepte' && (
                  <button type="button" className="btn-primary" onClick={() => runAction(() => erpApi.convertirDevis(selected.id), 'Devis converti en événement M2 + réservations matériel M3 !')}>
                    Convertir en Événement (M1 → M2 → M3)
                  </button>
                )}
                <button
                  type="button"
                  className="btn-secondary"
                  onClick={async () => {
                    const res = await erpApi.devisPdf(selected.id)
                    setPdfPreview(res)
                  }}
                >
                  Aperçu / Export PDF
                </button>
              </div>

              {selected.evenement && (
                <div className="banner banner-success">
                  Événement lié : <strong>{selected.evenement.reference} — {selected.evenement.nom}</strong> ({selected.evenement.statut})
                </div>
              )}

              {/* Remises (F4) */}
              {canWriteDevis && !['accepte', 'refuse', 'converti'].includes(selected.statut) && (
                <form
                  className="subcard form-inline"
                  onSubmit={(e) => {
                    e.preventDefault()
                    runAction(
                      () => erpApi.applyRemise(selected.id, { ...remiseForm, valeur: Number(remiseForm.valeur) }),
                      'Remise soumise.',
                    )
                  }}
                >
                  <select className="input input-sm" value={remiseForm.type_remise} onChange={(e) => setRemiseForm({ ...remiseForm, type_remise: e.target.value })}>
                    <option value="pourcentage">Remise %</option>
                    <option value="montant">Remise DH</option>
                  </select>
                  <input type="number" step="0.01" min="0" className="input input-sm" value={remiseForm.valeur} onChange={(e) => setRemiseForm({ ...remiseForm, valeur: e.target.value })} />
                  <input className="input input-sm" placeholder="Motif" value={remiseForm.commentaire} onChange={(e) => setRemiseForm({ ...remiseForm, commentaire: e.target.value })} />
                  <button type="submit" className="btn-secondary">Appliquer remise (F4)</button>
                </form>
              )}

              {(selected.version_courante?.remises || []).length > 0 && (
                <div className="subcard">
                  <strong>Remises sur la version courante :</strong>
                  {selected.version_courante.remises.map((r) => (
                    <div key={r.id} className="remise-row">
                      <span>
                        {r.valeur} {r.type_remise === 'pourcentage' ? '%' : 'DH'} ({formatMoney(r.montant_calcule)}) — <StatusBadge status={r.statut_validation} />
                      </span>
                      {r.statut_validation === 'en_attente' && canValidateRemise && (
                        <div className="action-wrap">
                          <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.validateRemise(r.id, { decision: 'approuvee' }), 'Remise approuvée.')}>Approuver</button>
                          <button type="button" className="btn-link text-danger" onClick={() => runAction(() => erpApi.validateRemise(r.id, { decision: 'refusee' }), 'Remise refusée.')}>Refuser</button>
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              )}

              {/* Historique des versions */}
              <div className="subcard">
                <strong>Historique des versions ({(selected.versions || []).length})</strong>
                {(selected.versions || []).map((v) => (
                  <div key={v.id} className="small muted">
                    v{v.numero_version} · {formatMoney(v.total_ht)} HT · Marge {v.taux_marge}% · {v.auteur?.name} — {v.motif}
                  </div>
                ))}
              </div>
            </div>
          )}
        </section>
      </div>

      {pdfPreview && (
        <div className="modal-backdrop" onClick={() => setPdfPreview(null)}>
          <div className="modal-sheet" onClick={(e) => e.stopPropagation()}>
            <div className="modal-head">
              <h3>Aperçu document commercial — {pdfPreview.devis.numero}</h3>
              <div className="action-wrap">
                <button type="button" className="btn-primary" onClick={() => window.print()}>Imprimer / Enregistrer PDF</button>
                <button type="button" className="btn-secondary" onClick={() => setPdfPreview(null)}>Fermer</button>
              </div>
            </div>
            <div className="pdf-doc">
              <div className="pdf-top">
                <div>
                  <strong>{pdfPreview.agence.nom}</strong>
                  <div>{pdfPreview.agence.adresse}</div>
                  <div>{pdfPreview.agence.email} · {pdfPreview.agence.telephone}</div>
                </div>
                <div>
                  <strong>Client : {pdfPreview.devis.client?.nom}</strong>
                  <div>{pdfPreview.devis.client?.adresse}</div>
                  <div>{pdfPreview.devis.client?.email}</div>
                </div>
              </div>
              <hr />
              <p><strong>Devis :</strong> {pdfPreview.devis.numero} · <strong>Émission :</strong> {pdfPreview.devis.date_creation} · <strong>Validité :</strong> {pdfPreview.devis.date_validite}</p>
              <table className="data-table compact">
                <thead>
                  <tr><th>Désignation</th><th>Qté</th><th>PU HT</th><th>Total HT</th></tr>
                </thead>
                <tbody>
                  {(pdfPreview.devis.version_courante?.lignes || []).map((l) => (
                    <tr key={l.id}>
                      <td>{l.libelle_snapshot}</td>
                      <td>{l.quantite}</td>
                      <td>{formatMoney(l.prix_vente_unitaire)}</td>
                      <td>{formatMoney(l.total_ligne)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <div className="pdf-totals">
                <div>Total HT : <strong>{formatMoney(pdfPreview.devis.total_ht)}</strong></div>
                <div>TVA ({pdfPreview.devis.taux_tva}%) : <strong>{formatMoney(pdfPreview.devis.total_tva)}</strong></div>
                <div>Total TTC : <strong>{formatMoney(pdfPreview.devis.total_ttc)}</strong></div>
              </div>
              <p className="small muted">Conditions : {pdfPreview.devis.conditions_paiement}</p>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
