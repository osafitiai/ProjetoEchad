import React, { createContext, useContext, useEffect, useState } from 'react';
import { api } from '../services/api';

export interface AuthUser {
  id: string;
  tenant_id: string;
  tenant_name: string;
  tenant_slug: string;
  name: string;
  email: string;
  role_code: string;
}

interface AuthContextValue {
  user: AuthUser | null;
  loading: boolean;
  login: (email: string, password: string) => Promise<void>;
  logout: () => void;
}

const AuthContext = createContext<AuthContextValue | undefined>(undefined);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const token = localStorage.getItem('echad_token');
    if (!token) {
      setLoading(false);
      return;
    }

    api
      .get<{ ok: boolean; user: AuthUser }>('/auth/me')
      .then((res) => {
        if (res.data.ok) {
          setUser(res.data.user);
        }
      })
      .catch(() => {
        localStorage.removeItem('echad_token');
        setUser(null);
      })
      .finally(() => setLoading(false));
  }, []);

  async function login(email: string, password: string) {
    const res = await api.post<{ ok: boolean; token: string; user: AuthUser }>('/auth/login', {
      email,
      password,
    });
    localStorage.setItem('echad_token', res.data.token);
    setUser(res.data.user);
  }

  function logout() {
    localStorage.removeItem('echad_token');
    setUser(null);
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth deve ser usado dentro de AuthProvider');
  }
  return ctx;
}
