import React, { createContext, useContext, useEffect, useState } from 'react';
import { useAuth } from './AuthContext';
import { api } from '../services/api';

export interface Company {
  id: string;
  tenant_id: string;
  legal_name: string;
  trade_name: string;
  cnpj: string;
  active: number;
}

interface CompanyContextValue {
  companies: Company[];
  selectedCompanyId: string;
  setSelectedCompanyId: (id: string) => void;
  reloadCompanies: () => void;
}

const CompanyContext = createContext<CompanyContextValue | undefined>(undefined);

export function CompanyProvider({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  const [companies, setCompanies] = useState<Company[]>([]);
  const [selectedCompanyId, setSelectedCompanyId] = useState<string>('');

  function reloadCompanies() {
    if (!user) return;
    api.get<{ ok: boolean; data: Company[] }>('/companies').then((res) => {
      if (res.data.ok) setCompanies(res.data.data || []);
    });
  }

  useEffect(() => {
    reloadCompanies();
  }, [user]);

  return (
    <CompanyContext.Provider
      value={{ companies, selectedCompanyId, setSelectedCompanyId, reloadCompanies }}
    >
      {children}
    </CompanyContext.Provider>
  );
}

export function useCompany() {
  const ctx = useContext(CompanyContext);
  if (!ctx) throw new Error('useCompany deve ser usado dentro de CompanyProvider');
  return ctx;
}
