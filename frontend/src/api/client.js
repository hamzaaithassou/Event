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
    const data = await apiRequest('/auth/register', {
      method: 'POST',
      body: payload,
    });
    if (data?.token) {
      setAuthToken(data.token);
    }
    return data;
  },

  async login(payload) {
    const data = await apiRequest('/auth/login', {
      method: 'POST',
      body: payload,
    });
    if (data?.token) {
      setAuthToken(data.token);
    }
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

