import { STATUS_LABELS } from './erpConstants'

export function StatusBadge({ status }) {
  const tone = (() => {
    if (['accepte', 'converti', 'pret', 'terminee', 'retourne', 'validee', 'approuvee', 'auto_approuvee', 'clos', 'livree', 'repare'].includes(status)) {
      return 'badge-success'
    }
    if (['en_attente_validation', 'en_attente', 'en_preparation', 'en_cours', 'sorti', 'soumise', 'pret_a_envoyer', 'envoye', 'reserve', 'en_reparation'].includes(status)) {
      return 'badge-info'
    }
    if (['refuse', 'refusee', 'rejetee', 'annule', 'bloquee', 'ouvert', 'expire', 'perdu'].includes(status)) {
      return 'badge-danger'
    }
    return 'badge-neutral'
  })()

  return <span className={`badge ${tone}`}>{STATUS_LABELS[status] || status}</span>
}

export function AlertBanner({ error, success, onClose }) {
  if (!error && !success) return null
  return (
    <div className={`banner ${error ? 'banner-error' : 'banner-success'}`}>
      <span>{error || success}</span>
      {onClose && (
        <button type="button" className="banner-close" onClick={onClose}>
          ×
        </button>
      )}
    </div>
  )
}
