import { useCallback, useEffect, useState } from 'react'
import { erpApi } from '../api/client'
import { AlertBanner } from '../components/UiHelpers'
import { ROLE_LABELS } from '../components/erpConstants'

export default function AdminPage({ user }) {
  const [params, setParams] = useState([])
  const [users, setUsers] = useState([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const load = useCallback(async () => {
    try {
      const pRes = await erpApi.parametres()
      setParams(pRes.data)
      if (user.role === 'admin') {
        const uRes = await erpApi.users()
        setUsers(uRes.data)
      }
    } catch (err) {
      setError(err.message)
    }
  }, [user.role])

  useEffect(() => {
    let active = true
    erpApi
      .parametres()
      .then((pRes) => {
        if (active) setParams(pRes.data)
      })
      .catch((err) => {
        if (active) setError(err.message)
      })
    if (user.role === 'admin') {
      erpApi
        .users()
        .then((uRes) => {
          if (active) setUsers(uRes.data)
        })
        .catch((err) => {
          if (active) setError(err.message)
        })
    }
    return () => {
      active = false
    }
  }, [user.role])

  const handleSaveParams = async (e) => {
    e.preventDefault()
    setError('')
    setSuccess('')
    try {
      await erpApi.updateParametres(params.map((p) => ({ cle: p.cle, valeur: p.valeur })))
      setSuccess('Paramètres commerciaux enregistrés.')
    } catch (err) {
      setError(err.message)
    }
  }

  const handleRoleChange = async (userId, role) => {
    setError('')
    setSuccess('')
    try {
      await erpApi.updateUserRole(userId, { role })
      setSuccess('Rôle utilisateur mis à jour.')
      await load()
    } catch (err) {
      setError(err.message)
    }
  }

  return (
    <div className="page-stack">
      <div className="page-head">
        <div>
          <h2>Administration & Paramètres</h2>
          <p className="muted">Seuils commerciaux (M1) et matrice des rôles de sécurité (M0/M1/M3/M6)</p>
        </div>
      </div>

      <AlertBanner error={error} success={success} onClose={() => { setError(''); setSuccess('') }} />

      <div className="two-col">
        <form className="panel form-stack" onSubmit={handleSaveParams}>
          <h3>Paramètres commerciaux (M1)</h3>
          {params.map((p, idx) => (
            <label key={p.cle} className="field">
              <span>{p.description || p.cle}</span>
              <input
                className="input"
                value={p.valeur}
                onChange={(e) => {
                  const next = [...params]
                  next[idx] = { ...next[idx], valeur: e.target.value }
                  setParams(next)
                }}
              />
            </label>
          ))}
          <button type="submit" className="btn-primary">Enregistrer les seuils</button>
        </form>

        {user.role === 'admin' && (
          <div className="panel">
            <h3>Utilisateurs & Rôles</h3>
            <table className="data-table">
              <thead>
                <tr>
                  <th>Utilisateur</th>
                  <th>Email</th>
                  <th>Rôle</th>
                </tr>
              </thead>
              <tbody>
                {users.map((u) => (
                  <tr key={u.id}>
                    <td><strong>{u.name}</strong></td>
                    <td>{u.email}</td>
                    <td>
                      <select
                        className="input"
                        value={u.role}
                        onChange={(e) => handleRoleChange(u.id, e.target.value)}
                      >
                        {Object.entries(ROLE_LABELS).map(([k, label]) => (
                          <option key={k} value={k}>{label}</option>
                        ))}
                      </select>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  )
}
