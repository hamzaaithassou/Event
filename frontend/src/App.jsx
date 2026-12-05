import { useCallback, useEffect, useState } from 'react'
import { authApi, getAuthToken } from './api/client'
import './App.css'

const INITIAL_FORM = {
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
}

function App() {
  const [health, setHealth] = useState({ loading: true, data: null, error: null })
  const [mode, setMode] = useState('login')
  const [form, setForm] = useState(INITIAL_FORM)
  const [user, setUser] = useState(null)
  const [authLoading, setAuthLoading] = useState(false)
  const [authError, setAuthError] = useState('')
  const [authMessage, setAuthMessage] = useState('')

  const checkHealth = useCallback(async () => {
    setHealth({ loading: true, data: null, error: null })
    try {
      const data = await authApi.health()
      setHealth({ loading: false, data, error: null })
    } catch (err) {
      setHealth({
        loading: false,
        data: err.data || null,
        error: err.message || 'Backend inaccessible',
      })
    }
  }, [])

  useEffect(() => {
    let active = true

    authApi
      .health()
      .then((data) => {
        if (active) {
          setHealth({ loading: false, data, error: null })
        }
      })
      .catch((err) => {
        if (active) {
          setHealth({
            loading: false,
            data: err.data || null,
            error: err.message || 'Backend inaccessible',
          })
        }
      })

    if (getAuthToken()) {
      authApi
        .me()
        .then((res) => {
          if (active) {
            setUser(res.user)
          }
        })
        .catch(() => {
          if (active) {
            setUser(null)
          }
        })
    }

    return () => {
      active = false
    }
  }, [])

  const handleChange = (e) => {
    const { name, value } = e.target
    setForm((prev) => ({ ...prev, [name]: value }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setAuthError('')
    setAuthMessage('')
    setAuthLoading(true)

    try {
      const payload =
        mode === 'register'
          ? form
          : { email: form.email, password: form.password }

      const res =
        mode === 'register'
          ? await authApi.register(payload)
          : await authApi.login(payload)

      setUser(res.user)
      setAuthMessage(res.message)
      setForm(INITIAL_FORM)
    } catch (err) {
      setAuthError(err.message)
    } finally {
      setAuthLoading(false)
    }
  }

  const handleLogout = async () => {
    setAuthError('')
    setAuthMessage('')
    setAuthLoading(true)
    try {
      const res = await authApi.logout()
      setUser(null)
      setAuthMessage(res?.message || 'Déconnexion réussie.')
    } catch (err) {
      setUser(null)
      setAuthError(err.message)
    } finally {
      setAuthLoading(false)
    }
  }

  const dbConnected = Boolean(health.data?.database?.connected)

  return (
    <main className="app-shell">
      <header className="app-header">
        <h1>GestEvents</h1>
        <p className="subtitle">React + Laravel 13 REST API (Sanctum) + MySQL</p>
      </header>

      <section className="card status-card">
        <div className="card-header">
          <h2>État de la connexion</h2>
          <button type="button" className="btn-secondary" onClick={checkHealth} disabled={health.loading}>
            {health.loading ? 'Vérification...' : 'Tester'}
          </button>
        </div>

        {health.loading ? (
          <p className="status-text">Connexion à l&apos;API Laravel en cours...</p>
        ) : (
          <div className="status-grid">
            <div className={`status-pill ${health.data ? 'ok' : 'err'}`}>
              <span>API Laravel :</span>
              <strong>{health.data ? 'Connectée' : 'Hors ligne'}</strong>
            </div>
            <div className={`status-pill ${dbConnected ? 'ok' : 'err'}`}>
              <span>Base MySQL :</span>
              <strong>
                {dbConnected
                  ? `Connectée (${health.data.database.name})`
                  : 'Non connectée'}
              </strong>
            </div>
          </div>
        )}

        {(health.error || health.data?.database?.message) && (
          <p className="alert error">
            {health.data?.database?.message || health.error}
          </p>
        )}
      </section>

      <section className="card auth-card">
        {user ? (
          <div className="profile-box">
            <h2>Session active</h2>
            <p>
              Connecté en tant que <strong>{user.name}</strong> ({user.email})
            </p>
            {authMessage && <p className="alert success">{authMessage}</p>}
            {authError && <p className="alert error">{authError}</p>}
            <button
              type="button"
              className="btn-primary"
              onClick={handleLogout}
              disabled={authLoading}
            >
              {authLoading ? 'Déconnexion...' : 'Se déconnecter'}
            </button>
          </div>
        ) : (
          <>
            <div className="tabs">
              <button
                type="button"
                className={mode === 'login' ? 'tab active' : 'tab'}
                onClick={() => {
                  setMode('login')
                  setAuthError('')
                  setAuthMessage('')
                }}
              >
                Connexion
              </button>
              <button
                type="button"
                className={mode === 'register' ? 'tab active' : 'tab'}
                onClick={() => {
                  setMode('register')
                  setAuthError('')
                  setAuthMessage('')
                }}
              >
                Inscription
              </button>
            </div>

            <form className="auth-form" onSubmit={handleSubmit}>
              {mode === 'register' && (
                <label className="field">
                  <span>Nom</span>
                  <input
                    type="text"
                    name="name"
                    value={form.name}
                    onChange={handleChange}
                    required
                    placeholder="Votre nom"
                  />
                </label>
              )}

              <label className="field">
                <span>Email</span>
                <input
                  type="email"
                  name="email"
                  value={form.email}
                  onChange={handleChange}
                  required
                  placeholder="exemple@domaine.com"
                />
              </label>

              <label className="field">
                <span>Mot de passe</span>
                <input
                  type="password"
                  name="password"
                  value={form.password}
                  onChange={handleChange}
                  required
                  minLength={8}
                  placeholder="Minimum 8 caractères"
                />
              </label>

              {mode === 'register' && (
                <label className="field">
                  <span>Confirmer le mot de passe</span>
                  <input
                    type="password"
                    name="password_confirmation"
                    value={form.password_confirmation}
                    onChange={handleChange}
                    required
                    minLength={8}
                    placeholder="Confirmer le mot de passe"
                  />
                </label>
              )}

              {authMessage && <p className="alert success">{authMessage}</p>}
              {authError && <p className="alert error">{authError}</p>}

              <button type="submit" className="btn-primary" disabled={authLoading}>
                {authLoading
                  ? 'Envoi...'
                  : mode === 'register'
                    ? 'Créer un compte'
                    : 'Se connecter'}
              </button>
            </form>
          </>
        )}
      </section>
    </main>
  )
}

export default App
