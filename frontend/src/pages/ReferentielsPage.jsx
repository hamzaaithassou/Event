import { useCallback, useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner } from '../components/UiHelpers'
import { formatMoney } from '../components/erpConstants'

const TABS = [
  { id: 'clients', label: 'Clients' },
  { id: 'prestations', label: 'Prestations & Matériel' },
  { id: 'packages', label: 'Packages' },
  { id: 'lieux', label: 'Lieux & Salles' },
  { id: 'fournisseurs', label: 'Fournisseurs' },
]

export default function ReferentielsPage() {
  const [tab, setTab] = useState('clients')
  const [search, setSearch] = useState('')
  const [showArchived, setShowArchived] = useState(true)
  const [clients, setClients] = useState([])
  const [prestations, setPrestations] = useState([])
  const [packages, setPackages] = useState([])
  const [lieux, setLieux] = useState([])
  const [fournisseurs, setFournisseurs] = useState([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const [clientForm, setClientForm] = useState({
    code: '',
    nom: '',
    type: 'entreprise',
    contact: '',
    email: '',
    telephone: '',
    adresse: '',
  })
  const [prestForm, setPrestForm] = useState({
    reference: '',
    categorie: 'Technique',
    designation: '',
    unite: 'unité',
    type: 'service',
    quantite_parc: 0,
    prix_vente: 0,
    cout_estime: 0,
  })
  const [pkgForm, setPkgForm] = useState({
    code: '',
    nom: '',
    description: '',
    prix_package: 0,
    prestation_id: '',
    quantite: 1,
  })
  const [lieuForm, setLieuForm] = useState({
    code: '',
    nom: '',
    adresse: '',
    ville: 'Casablanca',
    capacite: 100,
    contact: '',
    email: '',
  })
  const [salleForm, setSalleForm] = useState({
    lieu_id: '',
    nom: '',
    capacite_theatre: 100,
    capacite_classe: 50,
    capacite_cocktail: 120,
    capacite_banquet: 60,
    capacite_atelier: 30,
  })
  const [fournForm, setFournForm] = useState({
    code: '',
    nom: '',
    categorie_service: 'Traiteur',
    contact: '',
    email: '',
    telephone: '',
    conditions_paiement: '30 jours fin de mois',
  })

  const loadAll = useCallback(async () => {
    try {
      const [c, p, pk, l, f] = await Promise.all([
        erpApi.clients(),
        erpApi.prestations(),
        erpApi.packages(),
        erpApi.lieux(),
        erpApi.fournisseurs(),
      ])
      setClients(c.data)
      setPrestations(p.data)
      setPackages(pk.data)
      setLieux(l.data)
      setFournisseurs(f.data)
    } catch (err) {
      setError(err.message)
    }
  }, [])

  useEffect(() => {
    let active = true
    Promise.all([
      erpApi.clients(),
      erpApi.prestations(),
      erpApi.packages(),
      erpApi.lieux(),
      erpApi.fournisseurs(),
    ])
      .then(([c, p, pk, l, f]) => {
        if (!active) return
        setClients(c.data)
        setPrestations(p.data)
        setPackages(pk.data)
        setLieux(l.data)
        setFournisseurs(f.data)
      })
      .catch((err) => {
        if (active) setError(err.message)
      })
    return () => {
      active = false
    }
  }, [])

  const filterList = (list, fields) =>
    list.filter((item) => {
      if (!showArchived && !item.actif) return false
      if (!search.trim()) return true
      const q = search.toLowerCase()
      return fields.some((f) => String(item[f] || '').toLowerCase().includes(q))
    })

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
          <h2>M0 — Référentiels & Catalogue</h2>
          <p className="muted">
            Données maîtres uniques (RG1-RG6 : désactivation sans suppression pour préserver l&apos;historique)
          </p>
        </div>
        <div className="toolbar">
          <input
            type="search"
            className="input"
            placeholder="Rechercher..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
          <label className="checkbox-inline">
            <input
              type="checkbox"
              checked={showArchived}
              onChange={(e) => setShowArchived(e.target.checked)}
            />
            <span>Afficher archivés</span>
          </label>
        </div>
      </div>

      <div className="subtabs">
        {TABS.map((t) => (
          <button
            key={t.id}
            type="button"
            className={tab === t.id ? 'subtab active' : 'subtab'}
            onClick={() => setTab(t.id)}
          >
            {t.label}
          </button>
        ))}
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      {tab === 'clients' && (
        <div className="two-col-asym">
          <form
            className="panel form-stack"
            onSubmit={(e) => {
              e.preventDefault()
              runAction(async () => {
                await erpApi.createClient(clientForm)
                setClientForm({ code: '', nom: '', type: 'entreprise', contact: '', email: '', telephone: '', adresse: '' })
              }, 'Client créé dans le référentiel.')
            }}
          >
            <h3>Nouveau client</h3>
            <input className="input" placeholder="Code unique (ex: CLI-003)" value={clientForm.code} onChange={(e) => setClientForm({ ...clientForm, code: e.target.value })} required />
            <input className="input" placeholder="Nom / Raison sociale" value={clientForm.nom} onChange={(e) => setClientForm({ ...clientForm, nom: e.target.value })} required />
            <select className="input" value={clientForm.type} onChange={(e) => setClientForm({ ...clientForm, type: e.target.value })}>
              <option value="entreprise">Entreprise</option>
              <option value="institution">Institution</option>
              <option value="particulier">Particulier</option>
            </select>
            <input className="input" placeholder="Contact principal" value={clientForm.contact} onChange={(e) => setClientForm({ ...clientForm, contact: e.target.value })} />
            <input className="input" type="email" placeholder="Email unique" value={clientForm.email} onChange={(e) => setClientForm({ ...clientForm, email: e.target.value })} required />
            <input className="input" placeholder="Téléphone" value={clientForm.telephone} onChange={(e) => setClientForm({ ...clientForm, telephone: e.target.value })} />
            <input className="input" placeholder="Adresse" value={clientForm.adresse} onChange={(e) => setClientForm({ ...clientForm, adresse: e.target.value })} />
            <button type="submit" className="btn-primary">Enregistrer client</button>
          </form>

          <div className="panel">
            <h3>Liste des clients ({filterList(clients, ['code', 'nom', 'email']).length})</h3>
            <table className="data-table">
              <thead>
                <tr>
                  <th>Code</th>
                  <th>Client</th>
                  <th>Type</th>
                  <th>Contact / Email</th>
                  <th>État</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                {filterList(clients, ['code', 'nom', 'email']).map((c) => (
                  <tr key={c.id} className={!c.actif ? 'row-muted' : ''}>
                    <td><code>{c.code}</code></td>
                    <td><strong>{c.nom}</strong></td>
                    <td>{c.type}</td>
                    <td>{c.contact}<div className="muted small">{c.email}</div></td>
                    <td><span className={`badge ${c.actif ? 'badge-success' : 'badge-neutral'}`}>{c.actif ? 'Actif' : 'Archivé'}</span></td>
                    <td>
                      <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.toggleClient(c.id), 'Statut client mis à jour.')}>
                        {c.actif ? 'Désactiver' : 'Réactiver'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {tab === 'prestations' && (
        <div className="two-col-asym">
          <form
            className="panel form-stack"
            onSubmit={(e) => {
              e.preventDefault()
              runAction(async () => {
                await erpApi.createPrestation({
                  ...prestForm,
                  quantite_parc: prestForm.type === 'materiel' ? Number(prestForm.quantite_parc) : 0,
                  prix_vente: Number(prestForm.prix_vente),
                  cout_estime: Number(prestForm.cout_estime),
                })
                setPrestForm({ reference: '', categorie: 'Technique', designation: '', unite: 'unité', type: 'service', quantite_parc: 0, prix_vente: 0, cout_estime: 0 })
              }, 'Prestation / Matériel ajouté au catalogue.')
            }}
          >
            <h3>Nouvelle prestation / matériel</h3>
            <input className="input" placeholder="Référence unique (ex: MAT-04)" value={prestForm.reference} onChange={(e) => setPrestForm({ ...prestForm, reference: e.target.value })} required />
            <input className="input" placeholder="Désignation" value={prestForm.designation} onChange={(e) => setPrestForm({ ...prestForm, designation: e.target.value })} required />
            <input className="input" placeholder="Catégorie" value={prestForm.categorie} onChange={(e) => setPrestForm({ ...prestForm, categorie: e.target.value })} required />
            <div className="field-row">
              <select className="input" value={prestForm.type} onChange={(e) => setPrestForm({ ...prestForm, type: e.target.value })}>
                <option value="service">Service</option>
                <option value="materiel">Matériel (Parc M3)</option>
              </select>
              <input className="input" placeholder="Unité" value={prestForm.unite} onChange={(e) => setPrestForm({ ...prestForm, unite: e.target.value })} required />
            </div>
            {prestForm.type === 'materiel' && (
              <label className="field">
                <span>Quantité parc (M3)</span>
                <input className="input" type="number" min="0" value={prestForm.quantite_parc} onChange={(e) => setPrestForm({ ...prestForm, quantite_parc: e.target.value })} required />
              </label>
            )}
            <div className="field-row">
              <label className="field">
                <span>Prix vente (DH)</span>
                <input className="input" type="number" min="0" step="0.01" value={prestForm.prix_vente} onChange={(e) => setPrestForm({ ...prestForm, prix_vente: e.target.value })} required />
              </label>
              <label className="field">
                <span>Coût estimé (DH)</span>
                <input className="input" type="number" min="0" step="0.01" value={prestForm.cout_estime} onChange={(e) => setPrestForm({ ...prestForm, cout_estime: e.target.value })} required />
              </label>
            </div>
            <button type="submit" className="btn-primary">Enregistrer</button>
          </form>

          <div className="panel">
            <h3>Catalogue ({filterList(prestations, ['reference', 'designation', 'categorie']).length})</h3>
            <table className="data-table">
              <thead>
                <tr>
                  <th>Réf.</th>
                  <th>Désignation</th>
                  <th>Type</th>
                  <th>Parc</th>
                  <th>Prix vente</th>
                  <th>Coût estimé</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                {filterList(prestations, ['reference', 'designation', 'categorie']).map((p) => (
                  <tr key={p.id} className={!p.actif ? 'row-muted' : ''}>
                    <td><code>{p.reference}</code></td>
                    <td><strong>{p.designation}</strong><div className="muted small">{p.categorie} · {p.unite}</div></td>
                    <td><span className={`badge ${p.type === 'materiel' ? 'badge-info' : 'badge-neutral'}`}>{p.type}</span></td>
                    <td>{p.type === 'materiel' ? p.quantite_parc : '—'}</td>
                    <td>{formatMoney(p.prix_vente)}</td>
                    <td>{formatMoney(p.cout_estime)}</td>
                    <td>
                      <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.togglePrestation(p.id), 'Statut catalogue mis à jour.')}>
                        {p.actif ? 'Désactiver' : 'Réactiver'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {tab === 'packages' && (
        <div className="two-col-asym">
          <form
            className="panel form-stack"
            onSubmit={(e) => {
              e.preventDefault()
              runAction(async () => {
                await erpApi.createPackage({
                  code: pkgForm.code,
                  nom: pkgForm.nom,
                  description: pkgForm.description,
                  prix_package: Number(pkgForm.prix_package),
                  items: [{ prestation_id: Number(pkgForm.prestation_id), quantite: Number(pkgForm.quantite) }],
                })
                setPkgForm({ code: '', nom: '', description: '', prix_package: 0, prestation_id: '', quantite: 1 })
              }, 'Package créé (RG5 vérifiée).')
            }}
          >
            <h3>Nouveau package</h3>
            <input className="input" placeholder="Code unique (ex: PKG-02)" value={pkgForm.code} onChange={(e) => setPkgForm({ ...pkgForm, code: e.target.value })} required />
            <input className="input" placeholder="Nom du package" value={pkgForm.nom} onChange={(e) => setPkgForm({ ...pkgForm, nom: e.target.value })} required />
            <input className="input" placeholder="Description" value={pkgForm.description} onChange={(e) => setPkgForm({ ...pkgForm, description: e.target.value })} />
            <label className="field">
              <span>Prix package (DH)</span>
              <input className="input" type="number" min="0" step="0.01" value={pkgForm.prix_package} onChange={(e) => setPkgForm({ ...pkgForm, prix_package: e.target.value })} required />
            </label>
            <select className="input" value={pkgForm.prestation_id} onChange={(e) => setPkgForm({ ...pkgForm, prestation_id: e.target.value })} required>
              <option value="">-- Prestation active incluse (RG5) --</option>
              {prestations.filter((p) => p.actif).map((p) => (
                <option key={p.id} value={p.id}>{p.designation} ({formatMoney(p.prix_vente)})</option>
              ))}
            </select>
            <input className="input" type="number" min="1" placeholder="Quantité" value={pkgForm.quantite} onChange={(e) => setPkgForm({ ...pkgForm, quantite: e.target.value })} required />
            <button type="submit" className="btn-primary">Créer package</button>
          </form>

          <div className="panel">
            <h3>Packages disponibles</h3>
            <table className="data-table">
              <thead>
                <tr>
                  <th>Code</th>
                  <th>Package</th>
                  <th>Composition</th>
                  <th>Tarif</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                {filterList(packages, ['code', 'nom']).map((pk) => (
                  <tr key={pk.id} className={!pk.actif ? 'row-muted' : ''}>
                    <td><code>{pk.code}</code></td>
                    <td><strong>{pk.nom}</strong><div className="muted small">{pk.description}</div></td>
                    <td>
                      {(pk.prestations || []).map((pr) => (
                        <div key={pr.id} className="small">• {pr.pivot?.quantite}× {pr.designation}</div>
                      ))}
                    </td>
                    <td>{formatMoney(pk.prix_package)}</td>
                    <td>
                      <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.togglePackage(pk.id), 'Statut package mis à jour.')}>
                        {pk.actif ? 'Désactiver' : 'Réactiver'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {tab === 'lieux' && (
        <div className="two-col-asym">
          <div className="form-stack">
            <form
              className="panel form-stack"
              onSubmit={(e) => {
                e.preventDefault()
                runAction(async () => {
                  await erpApi.createLieu({ ...lieuForm, capacite: Number(lieuForm.capacite) })
                  setLieuForm({ code: '', nom: '', adresse: '', ville: 'Casablanca', capacite: 100, contact: '', email: '' })
                }, 'Lieu enregistré.')
              }}
            >
              <h3>Nouveau lieu</h3>
              <input className="input" placeholder="Code (ex: LIEU-02)" value={lieuForm.code} onChange={(e) => setLieuForm({ ...lieuForm, code: e.target.value })} required />
              <input className="input" placeholder="Nom du lieu" value={lieuForm.nom} onChange={(e) => setLieuForm({ ...lieuForm, nom: e.target.value })} required />
              <input className="input" placeholder="Adresse" value={lieuForm.adresse} onChange={(e) => setLieuForm({ ...lieuForm, adresse: e.target.value })} required />
              <div className="field-row">
                <input className="input" placeholder="Ville" value={lieuForm.ville} onChange={(e) => setLieuForm({ ...lieuForm, ville: e.target.value })} required />
                <input className="input" type="number" min="0" placeholder="Capacité" value={lieuForm.capacite} onChange={(e) => setLieuForm({ ...lieuForm, capacite: e.target.value })} required />
              </div>
              <button type="submit" className="btn-primary">Enregistrer lieu</button>
            </form>

            <form
              className="panel form-stack"
              onSubmit={(e) => {
                e.preventDefault()
                runAction(async () => {
                  await erpApi.createSalle(salleForm.lieu_id, {
                    nom: salleForm.nom,
                    capacite_theatre: Number(salleForm.capacite_theatre),
                    capacite_classe: Number(salleForm.capacite_classe),
                    capacite_cocktail: Number(salleForm.capacite_cocktail),
                    capacite_banquet: Number(salleForm.capacite_banquet),
                    capacite_atelier: Number(salleForm.capacite_atelier),
                  })
                  setSalleForm({ ...salleForm, nom: '' })
                }, 'Salle ajoutée au lieu (utilisable dans M5).')
              }}
            >
              <h3>Ajouter une salle (M5)</h3>
              <select className="input" value={salleForm.lieu_id} onChange={(e) => setSalleForm({ ...salleForm, lieu_id: e.target.value })} required>
                <option value="">-- Choisir le lieu --</option>
                {lieux.filter((l) => l.actif).map((l) => (
                  <option key={l.id} value={l.id}>{l.nom} ({l.ville})</option>
                ))}
              </select>
              <input className="input" placeholder="Nom de la salle" value={salleForm.nom} onChange={(e) => setSalleForm({ ...salleForm, nom: e.target.value })} required />
              <div className="field-row">
                <label className="field"><span>Théâtre</span><input className="input" type="number" min="0" value={salleForm.capacite_theatre} onChange={(e) => setSalleForm({ ...salleForm, capacite_theatre: e.target.value })} /></label>
                <label className="field"><span>Banquet</span><input className="input" type="number" min="0" value={salleForm.capacite_banquet} onChange={(e) => setSalleForm({ ...salleForm, capacite_banquet: e.target.value })} /></label>
                <label className="field"><span>Atelier</span><input className="input" type="number" min="0" value={salleForm.capacite_atelier} onChange={(e) => setSalleForm({ ...salleForm, capacite_atelier: e.target.value })} /></label>
              </div>
              <button type="submit" className="btn-secondary">Ajouter la salle</button>
            </form>
          </div>

          <div className="panel">
            <h3>Lieux & configurations de salles</h3>
            {filterList(lieux, ['code', 'nom', 'ville']).map((l) => (
              <div key={l.id} className="subcard">
                <div className="subcard-head">
                  <div>
                    <code>{l.code}</code> <strong>{l.nom}</strong> — {l.ville} (Capacité : {l.capacite})
                  </div>
                  <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.toggleLieu(l.id), 'Statut lieu mis à jour.')}>
                    {l.actif ? 'Désactiver' : 'Réactiver'}
                  </button>
                </div>
                {(l.salles || []).length > 0 && (
                  <table className="data-table compact">
                    <thead>
                      <tr>
                        <th>Salle</th>
                        <th>Théâtre</th>
                        <th>Classe</th>
                        <th>Cocktail</th>
                        <th>Banquet</th>
                        <th>Atelier</th>
                      </tr>
                    </thead>
                    <tbody>
                      {l.salles.map((s) => (
                        <tr key={s.id}>
                          <td>{s.nom}</td>
                          <td>{s.capacite_theatre}</td>
                          <td>{s.capacite_classe}</td>
                          <td>{s.capacite_cocktail}</td>
                          <td>{s.capacite_banquet}</td>
                          <td>{s.capacite_atelier}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'fournisseurs' && (
        <div className="two-col-asym">
          <form
            className="panel form-stack"
            onSubmit={(e) => {
              e.preventDefault()
              runAction(async () => {
                await erpApi.createFournisseur(fournForm)
                setFournForm({ code: '', nom: '', categorie_service: 'Traiteur', contact: '', email: '', telephone: '', conditions_paiement: '30 jours fin de mois' })
              }, 'Fournisseur enregistré.')
            }}
          >
            <h3>Nouveau fournisseur</h3>
            <input className="input" placeholder="Code unique (ex: FRN-003)" value={fournForm.code} onChange={(e) => setFournForm({ ...fournForm, code: e.target.value })} required />
            <input className="input" placeholder="Nom du prestataire" value={fournForm.nom} onChange={(e) => setFournForm({ ...fournForm, nom: e.target.value })} required />
            <input className="input" placeholder="Catégorie de service" value={fournForm.categorie_service} onChange={(e) => setFournForm({ ...fournForm, categorie_service: e.target.value })} required />
            <input className="input" placeholder="Contact" value={fournForm.contact} onChange={(e) => setFournForm({ ...fournForm, contact: e.target.value })} />
            <input className="input" type="email" placeholder="Email" value={fournForm.email} onChange={(e) => setFournForm({ ...fournForm, email: e.target.value })} required />
            <input className="input" placeholder="Conditions de paiement" value={fournForm.conditions_paiement} onChange={(e) => setFournForm({ ...fournForm, conditions_paiement: e.target.value })} />
            <button type="submit" className="btn-primary">Enregistrer fournisseur</button>
          </form>

          <div className="panel">
            <h3>Fournisseurs & prestataires</h3>
            <table className="data-table">
              <thead>
                <tr>
                  <th>Code</th>
                  <th>Prestataire</th>
                  <th>Catégorie</th>
                  <th>Paiement</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                {filterList(fournisseurs, ['code', 'nom', 'categorie_service']).map((f) => (
                  <tr key={f.id} className={!f.actif ? 'row-muted' : ''}>
                    <td><code>{f.code}</code></td>
                    <td><strong>{f.nom}</strong><div className="muted small">{f.email}</div></td>
                    <td>{f.categorie_service}</td>
                    <td>{f.conditions_paiement}</td>
                    <td>
                      <button type="button" className="btn-link" onClick={() => runAction(() => erpApi.toggleFournisseur(f.id), 'Statut fournisseur mis à jour.')}>
                        {f.actif ? 'Désactiver' : 'Réactiver'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  )
}
