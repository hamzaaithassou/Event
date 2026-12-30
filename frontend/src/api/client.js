const API_BASE_URL = (import.meta.env.VITE_API_URL || '/api').replace(/\/+$/, '');
const TOKEN_KEY = 'gestevents_auth_token';

export function getAuthToken() {
  return localStorage.getItem(TOKEN_KEY);
}

export function setAuthToken(token) {
  if (token) {
    localStorage.setItem(TOKEN_KEY, token);
  } else {
    localStorage.removeItem(TOKEN_KEY);
  }
}

export function clearAuthToken() {
  localStorage.removeItem(TOKEN_KEY);
}

/**
 * Send a JSON request to the Laravel REST API, attaching the Sanctum Bearer token when available.
 */
export async function apiRequest(path, options = {}) {
  const { body, headers = {}, ...rest } = options;
  const token = getAuthToken();

  const requestHeaders = {
    Accept: 'application/json',
    ...headers,
  };

  if (body !== undefined && !(body instanceof FormData)) {
    requestHeaders['Content-Type'] = 'application/json';
  }

  if (token) {
    requestHeaders.Authorization = `Bearer ${token}`;
  }

  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  const response = await fetch(`${API_BASE_URL}${normalizedPath}`, {
    ...rest,
    headers: requestHeaders,
    body: body !== undefined && !(body instanceof FormData) ? JSON.stringify(body) : body,
  });

  const data = await response.json().catch(() => null);

  if (!response.ok) {
    if (response.status === 401) {
      clearAuthToken();
    }
    const validationErrors = data?.errors
      ? Object.values(data.errors).flat().join(' ')
      : null;
    const error = new Error(validationErrors || data?.message || `Erreur HTTP ${response.status}`);
    error.status = response.status;
    error.data = data;
    throw error;
  }

  return data;
}

export const authApi = {
  health: () => apiRequest('/health'),

  async register(payload) {
    const data = await apiRequest('/auth/register', { method: 'POST', body: payload });
    if (data?.token) setAuthToken(data.token);
    return data;
  },

  async login(payload) {
    const data = await apiRequest('/auth/login', { method: 'POST', body: payload });
    if (data?.token) setAuthToken(data.token);
    return data;
  },

  me: () => apiRequest('/auth/me'),

  async logout() {
    try {
      return await apiRequest('/auth/logout', { method: 'POST' });
    } finally {
      clearAuthToken();
    }
  },
};

export const erpApi = {
  dashboard: () => apiRequest('/v1/dashboard'),

  // M0 — Référentiels
  clients: (params = '') => apiRequest(`/v1/clients${params}`),
  createClient: (body) => apiRequest('/v1/clients', { method: 'POST', body }),
  toggleClient: (id) => apiRequest(`/v1/clients/${id}/toggle`, { method: 'POST' }),

  prestations: (params = '') => apiRequest(`/v1/catalogue/prestations${params}`),
  createPrestation: (body) => apiRequest('/v1/catalogue/prestations', { method: 'POST', body }),
  togglePrestation: (id) => apiRequest(`/v1/catalogue/prestations/${id}/toggle`, { method: 'POST' }),

  packages: () => apiRequest('/v1/catalogue/packages'),
  createPackage: (body) => apiRequest('/v1/catalogue/packages', { method: 'POST', body }),
  togglePackage: (id) => apiRequest(`/v1/catalogue/packages/${id}/toggle`, { method: 'POST' }),

  lieux: () => apiRequest('/v1/lieux'),
  createLieu: (body) => apiRequest('/v1/lieux', { method: 'POST', body }),
  toggleLieu: (id) => apiRequest(`/v1/lieux/${id}/toggle`, { method: 'POST' }),
  createSalle: (lieuId, body) => apiRequest(`/v1/lieux/${lieuId}/salles`, { method: 'POST', body }),
  toggleSalle: (id) => apiRequest(`/v1/salles/${id}/toggle`, { method: 'POST' }),

  fournisseurs: (params = '') => apiRequest(`/v1/fournisseurs${params}`),
  createFournisseur: (body) => apiRequest('/v1/fournisseurs', { method: 'POST', body }),
  toggleFournisseur: (id) => apiRequest(`/v1/fournisseurs/${id}/toggle`, { method: 'POST' }),

  // M1 — Commercial & Devis
  devisList: (params = '') => apiRequest(`/v1/devis${params}`),
  devisShow: (id) => apiRequest(`/v1/devis/${id}`),
  createDevis: (body) => apiRequest('/v1/devis', { method: 'POST', body }),
  createDevisVersion: (id, body) => apiRequest(`/v1/devis/${id}/versions`, { method: 'POST', body }),
  applyRemise: (id, body) => apiRequest(`/v1/devis/${id}/remises`, { method: 'POST', body }),
  validateRemise: (remiseId, body) => apiRequest(`/v1/validations-remise/${remiseId}`, { method: 'PATCH', body }),
  validerDevis: (id) => apiRequest(`/v1/devis/${id}/valider`, { method: 'POST' }),
  envoyerDevis: (id) => apiRequest(`/v1/devis/${id}/envoyer`, { method: 'POST' }),
  updateDevisStatut: (id, body) => apiRequest(`/v1/devis/${id}/statut`, { method: 'PATCH', body }),
  devisPdf: (id) => apiRequest(`/v1/devis/${id}/pdf`),
  convertirDevis: (id) => apiRequest(`/v1/devis/${id}/convertir`, { method: 'POST' }),

  // M2 — Événements & Rétroplanning
  evenements: () => apiRequest('/v1/evenements'),
  evenementShow: (id) => apiRequest(`/v1/evenements/${id}`),
  createEvenement: (body) => apiRequest('/v1/evenements', { method: 'POST', body }),
  updateEvenement: (id, body) => apiRequest(`/v1/evenements/${id}`, { method: 'PATCH', body }),
  planningModeles: () => apiRequest('/v1/planning-modeles'),
  genererPlanning: (eventId, body) => apiRequest(`/v1/evenements/${eventId}/generer-planning`, { method: 'POST', body }),
  taches: (params = '') => apiRequest(`/v1/taches${params}`),
  createTache: (body) => apiRequest('/v1/taches', { method: 'POST', body }),
  updateTache: (id, body) => apiRequest(`/v1/taches/${id}`, { method: 'PATCH', body }),
  deleteTache: (id) => apiRequest(`/v1/taches/${id}`, { method: 'DELETE' }),

  // M3 — Parc matériel & Logistique
  disponibilites: (du, au) => apiRequest(`/v1/materiel/disponibilites?du=${encodeURIComponent(du)}&au=${encodeURIComponent(au)}`),
  reservations: (params = '') => apiRequest(`/v1/reservations${params}`),
  createReservation: (body) => apiRequest('/v1/reservations', { method: 'POST', body }),
  annulerReservation: (id) => apiRequest(`/v1/reservations/${id}/annuler`, { method: 'POST' }),
  sortieReservation: (id, quantite) => apiRequest(`/v1/reservations/${id}/sortie`, { method: 'POST', body: { quantite } }),
  retourReservation: (id, quantite) => apiRequest(`/v1/reservations/${id}/retour`, { method: 'POST', body: { quantite } }),
  incidents: () => apiRequest('/v1/incidents'),
  createIncident: (body) => apiRequest('/v1/incidents', { method: 'POST', body }),
  reparationIncident: (id) => apiRequest(`/v1/incidents/${id}/reparation`, { method: 'POST' }),
  cloturerIncident: (id) => apiRequest(`/v1/incidents/${id}/cloturer`, { method: 'PATCH' }),

  // M5 — Sessions & Salles
  sessions: (params = '') => apiRequest(`/v1/sessions${params}`),
  createSession: (body) => apiRequest('/v1/sessions', { method: 'POST', body }),
  deleteSession: (id) => apiRequest(`/v1/sessions/${id}`, { method: 'DELETE' }),

  // M6 — Achats & Sous-traitance
  demandesAchat: () => apiRequest('/v1/achats/demandes'),
  createDemandeAchat: (body) => apiRequest('/v1/achats/demandes', { method: 'POST', body }),
  statutDemandeAchat: (id, body) => apiRequest(`/v1/achats/demandes/${id}/statut`, { method: 'PATCH', body }),
  commandesAchat: () => apiRequest('/v1/achats/commandes'),
  createCommandeAchat: (body) => apiRequest('/v1/achats/commandes', { method: 'POST', body }),
  validerCommandeHorsBudget: (id, body) => apiRequest(`/v1/achats/commandes/${id}/valider`, { method: 'PATCH', body }),

  // Admin
  parametres: () => apiRequest('/v1/parametres'),
  updateParametres: (parametres) => apiRequest('/v1/parametres', { method: 'PATCH', body: { parametres } }),
  users: () => apiRequest('/v1/users'),
  updateUserRole: (id, body) => apiRequest(`/v1/users/${id}`, { method: 'PATCH', body }),
};
