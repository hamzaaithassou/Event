export const ROLE_LABELS = {
  admin: 'Administrateur',
  commercial: 'Commercial',
  responsable_commercial: 'Resp. Commercial',
  chef_projet: 'Chef de projet',
  logisticien: 'Logisticien',
  responsable_achats: 'Resp. Achats',
  direction: 'Direction',
}

export const STATUS_LABELS = {
  brouillon: 'Brouillon',
  en_attente_validation: 'En attente validation',
  pret_a_envoyer: 'Prêt à envoyer',
  envoye: 'Envoyé',
  accepte: 'Accepté',
  refuse: 'Refusé',
  expire: 'Expiré',
  converti: 'Converti',
  a_preparer: 'À préparer',
  en_preparation: 'En préparation',
  pret: 'Prêt',
  cloture: 'Clôturé',
  annule: 'Annulé',
  a_faire: 'À faire',
  en_cours: 'En cours',
  terminee: 'Terminée',
  bloquee: 'Bloquée',
  reserve: 'Réservé',
  sorti: 'Sorti',
  retourne: 'Retourné',
  ouvert: 'Ouvert',
  clos: 'Clos',
  en_reparation: 'En réparation',
  repare: 'Réparé',
  perdu: 'Perdu',
  soumise: 'Soumise',
  validee: 'Validée',
  rejetee: 'Rejetée',
  refusee: 'Refusée',
  livree: 'Livrée',
  en_attente: 'En attente',
  approuvee: 'Approuvée',
  auto_approuvee: 'Auto-approuvée',
}

export function formatMoney(val) {
  const num = Number(val || 0)
  return `${num.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} DH`
}

export function dateOffsetIso(days = 0) {
  return new Date(Date.now() + days * 86400000).toISOString().slice(0, 10)
}
