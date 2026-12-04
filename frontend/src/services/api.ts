const API_BASE_URL = import.meta.env.VITE_API_URL ?? '/api';

export async function apiRequest<T>(
  endpoint: string,
  options: RequestInit = {},
): Promise<T> {
  const token = localStorage.getItem('echad_token');
  const headers = new Headers(options.headers);

  if (!headers.has('Content-Type') && options.body) {
    headers.set('Content-Type', 'application/json');
  }
  if (token) {
    headers.set('Authorization', `Bearer ${token}`);
  }

  const response = await fetch(`${API_BASE_URL}${endpoint}`, {
    ...options,
    headers,
  });

  if (!response.ok) {
    const data = (await response.json().catch(() => null)) as { erro?: string } | null;
    throw new Error(data?.erro ?? 'Erro ao comunicar com a API do Echad.');
  }

  return (await response.json()) as T;
}
