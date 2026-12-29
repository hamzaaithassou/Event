import { useEffect, useState } from 'react'
import { authApi, getAuthToken } from './api/client'
import { AlertBanner } from './components/UiHelpers'
import { ROLE_LABELS } from './components/erpConstants'
import AchatsPage from './pages/AchatsPage'
import AdminPage from './pages/AdminPage'
import DashboardPage from './pages/DashboardPage'
import DevisPage from './pages/DevisPage'
import EvenementsPage from './pages/EvenementsPage'
import LogistiquePage from './pages/LogistiquePage'
import ReferentielsPage from './pages/ReferentielsPage'
import SessionsPage from './pages/SessionsPage'
import './App.css'

const NAV_ITEMS = [
  { id: 'dashboard', code: 'DB', label: 'Tableau de bord' },
  { id: 'referentiels', code: 'M0', label: 'Référentiels & Catalogue', roles: ['admin', 'commercial', 'responsable_commercial', 'chef_projet', 'logisticien', 'responsable_achats'] },
  { id: 'devis', code: 'M1', label: 'Commercial & Devis', roles: ['admin', 'commercial', 'responsable_commercial', 'chef_projet', 'direction'] },
  { id: 'evenements', code: 'M2', label: 'Événements & Planning', roles: ['admin', 'direction', 'chef_projet', 'commercial', 'responsable_commercial'] },
  { id: 'logistique', code: 'M3', label: 'Parc Matériel & Logistique', roles: ['admin', 'logisticien', 'chef_projet', 'commercial', 'responsable_commercial'] },
  { id: 'sessions', code: 'M5', label: 'Lieux & Plans de salles', roles: ['admin', 'chef_projet', 'logisticien'] },
  { id: 'achats', code: 'M6', label: 'Achats & Sous-traitance', roles: ['admin', 'chef_projet', 'responsable_achats', 'direction'] },
  { id: 'admin', code: 'ADM', label: 'Paramètres & Rôles', roles: ['admin', 'responsable_commercial', 'direction'] },
]

const DEMO_ACCOUNTS = [
  { email: 'admin@gestevents.ma', label: 'Admin' },
  { email: 'commercial@gestevents.ma', label: 'Commercial' },
  { email: 'resp.commercial@gestevents.ma', label: 'Resp. Commercial' },
  { email: 'chef.projet@gestevents.ma', label: 'Chef de projet' },
  { email: 'logisticien@gestevents.ma', label: 'Logisticien' },
  { email: 'achats@gestevents.ma', label: 'Resp. Achats' },
  { email: 'direction@gestevents.ma', label: 'Direction' },
]

const INITIAL_FORM = { name: '', email: '', password: '', password_confirmation: '' }

function App() {
  const [health, setHealth] = useState({ loading: true, data: null, error: null })
  const [user, setUser] = useState(null)
  const [activePage, setActivePage] = useState('dashboard')
  const [mode, setMode] = useState('login')
  const [form, setForm] = useState(INITIAL_FORM)
  const [authLoading, setAuthLoading] = useState(false)
  const [authError, setAuthError] = useState('')

  useEffect(() => {
    let active = true

    authApi
      .health()
      .then((data) => {
        if (active) setHealth({ loading: false, data, error: null })
      })
      .catch((err) => {
        if (active) setHealth({ loading: false, data: err.data || null, error: err.message })
      })

    if (getAuthToken()) {
      authApi
        .me()
        .then((res) => {
          if (active) setUser(res.user)
        })
        .catch(() => {
          if (active) setUser(null)
        })
    }

    return () => {
      active = false
    }
  }, [])

  const handleAuthSubmit = async (e) => {
    e.preventDefault()
    setAuthError('')
    setAuthLoading(true)
    try {
      const res =
        mode === 'register'
          ? await authApi.register(form)
          : await authApi.login({ email: form.email, password: form.password })
      setUser(res.user)
      setForm(INITIAL_FORM)
      setActivePage('dashboard')
    } catch (err) {
      setAuthError(err.message)
    } finally {
      setAuthLoading(false)
    }
  }

  const quickDemoLogin = async (email) => {
    setAuthError('')
    setAuthLoading(true)
    try {
      const res = await authApi.login({ email, password: 'password' })
      setUser(res.user)
      setActivePage('dashboard')
    } catch (err) {
      setAuthError(err.message)
    } finally {
      setAuthLoading(false)
    }
  }

  const handleLogout = async () => {
    await authApi.logout()
    setUser(null)
  }

  const dbConnected = Boolean(health.data?.database?.connected)

  if (!user) {
    return (
      <main className="login-shell">
        <div className="login-card">
          <div className="login-brand">
            <span className="brand-badge">ERP</span>
            <div>
              <h1>GestEvents</h1>
              <p className="muted">Gestion événementielle · Laravel 13 + React + MySQL</p>
            </div>
          </div>

          <div className={`status-line ${dbConnected ? 'ok' : 'err'}`}>
            <span>API & MySQL :</span>
            <strong>
              {health.loading
                ? 'Vérification...'
                : dbConnected
                  ? `Connectée (${health.data.database.name})`
                  : health.error || 'Hors ligne'}
            </strong>
          </div>

          <div className="subtabs">
            <button type="button" className={mode === 'login' ? 'subtab active' : 'subtab'} onClick={() => setMode('login')}>
              Connexion
            </button>
            <button type="button" className={mode === 'register' ? 'subtab active' : 'subtab'} onClick={() => setMode('register')}>
              Inscription
            </button>
          </div>

          <AlertBanner error={authError} onClose={() => setAuthError('')} />

          <form className="form-stack" onSubmit={handleAuthSubmit}>
            {mode === 'register' && (
              <input className="input" placeholder="Nom complet" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
            )}
            <input className="input" type="email" placeholder="Email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />
            <input className="input" type="password" placeholder="Mot de passe" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required minLength={8} />
            {mode === 'register' && (
              <input className="input" type="password" placeholder="Confirmer le mot de passe" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} required minLength={8} />
            )}
            <button type="submit" className="btn-primary" disabled={authLoading}>
              {authLoading ? 'Connexion...' : mode === 'register' ? 'Créer un compte' : 'Se connecter'}
            </button>
          </form>

          <div className="demo-box">
            <p className="muted small">Connexion rapide par rôle (base seedée, mot de passe : <code>password</code>)</p>
            <div className="demo-grid">
              {DEMO_ACCOUNTS.map((acc) => (
                <button
                  key={acc.email}
                  type="button"
                  className="btn-secondary btn-sm"
                  disabled={authLoading}
                  onClick={() => quickDemoLogin(acc.email)}
                >
                  {acc.label}
                </button>
              ))}
            </div>
          </div>
        </div>
      </main>
    )
  }

  const visibleNav = NAV_ITEMS.filter((item) => !item.roles || item.roles.includes(user.role))
  const currentPage = visibleNav.some((item) => item.id === activePage) ? activePage : 'dashboard'

  return (
    <div className="erp-layout">
      <aside className="erp-sidebar">
        <div className="sidebar-brand">
          <span className="brand-badge">GE</span>
          <div>
            <strong>GestEvents</strong>
            <div className="sidebar-sub">ERP Événementiel</div>
          </div>
        </div>

        <nav className="sidebar-nav">
          {visibleNav.map((item) => (
            <button
              key={item.id}
              type="button"
              className={currentPage === item.id ? 'nav-btn active' : 'nav-btn'}
              onClick={() => setActivePage(item.id)}
            >
              <span className="nav-code">{item.code}</span>
              <span>{item.label}</span>
            </button>
          ))}
        </nav>

        <div className="sidebar-footer">
          <div className={`db-dot ${dbConnected ? 'ok' : 'err'}`}>
            ● MySQL {dbConnected ? health.data?.database?.name : 'déconnectée'}
          </div>
        </div>
      </aside>

      <div className="erp-main">
        <header className="erp-topbar">
          <div className="topbar-title">
            {NAV_ITEMS.find((i) => i.id === currentPage)?.label}
          </div>
          <div className="topbar-user">
            <span className="badge badge-info">{ROLE_LABELS[user.role] || user.role}</span>
            <span>{user.name}</span>
            <button type="button" className="btn-secondary btn-sm" onClick={handleLogout}>
              Déconnexion
            </button>
          </div>
        </header>

        <div className="erp-content">
          {currentPage === 'dashboard' && <DashboardPage user={user} onNavigate={setActivePage} />}
          {currentPage === 'referentiels' && <ReferentielsPage user={user} />}
          {currentPage === 'devis' && <DevisPage user={user} />}
          {currentPage === 'evenements' && <EvenementsPage user={user} />}
          {currentPage === 'logistique' && <LogistiquePage user={user} />}
          {currentPage === 'sessions' && <SessionsPage user={user} />}
          {currentPage === 'achats' && <AchatsPage user={user} />}
          {currentPage === 'admin' && <AdminPage user={user} />}
        </div>
      </div>
    </div>
  )
}

export default App
