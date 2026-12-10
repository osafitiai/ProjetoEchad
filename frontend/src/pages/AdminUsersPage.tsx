import React, { useEffect, useState } from 'react';
import { Building2, Plus, ShieldCheck } from 'lucide-react';
import { useCompany } from '../contexts/CompanyContext';
import { api } from '../services/api';

interface AdminUser {
  id: string;
  name: string;
  email: string;
  role_code: string;
  active: number;
}

const RBAC_ROLES = [
  { value: 'ADMIN', label: 'Admin Geral' },
  { value: 'ADMIN_TI', label: 'Admin TI' },
  { value: 'GESTOR_SETOR', label: 'Gestor de Setor' },
  { value: 'ANALISTA_TI', label: 'Analista de TI' },
  { value: 'RH', label: 'RH' },
  { value: 'FINANCEIRO', label: 'Financeiro' },
  { value: 'COLABORADOR', label: 'Colaborador' },
];

export function AdminUsersPage() {
  const { companies, reloadCompanies } = useCompany();
  const [users, setUsers] = useState<AdminUser[]>([]);
  const [form, setForm] = useState({ name: '', email: '', password: '', role_code: 'COLABORADOR' });
  const [compForm, setCompForm] = useState({ legal_name: '', trade_name: '', cnpj: '' });

  async function loadUsers() {
    const res = await api.get<{ ok: boolean; data: AdminUser[] }>('/admin/users');
    if (res.data.ok) setUsers(res.data.data || []);
  }

  useEffect(() => {
    loadUsers();
  }, []);

  async function handleCreateUser(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/admin/users', form);
    setForm({ name: '', email: '', password: '', role_code: 'COLABORADOR' });
    loadUsers();
  }

  async function handleCreateCompany(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/companies', compForm);
    setCompForm({ legal_name: '', trade_name: '', cnpj: '' });
    reloadCompanies();
  }

  async function toggleActive(u: AdminUser) {
    await api.patch(`/admin/users/${u.id}`, { active: !u.active });
    loadUsers();
  }

  async function changeRole(u: AdminUser, role_code: string) {
    await api.patch(`/admin/users/${u.id}`, { role_code });
    loadUsers();
  }

  return (
    <div className="space-y-8">
      {/* Usuários e Perfis RBAC */}
      <div className="space-y-4">
        <div className="flex items-center gap-2 text-slate-200">
          <ShieldCheck className="w-5 h-5 text-indigo-400" />
          <h3 className="text-base font-semibold">Administração de Usuários e Perfis RBAC</h3>
        </div>

        <form
          onSubmit={handleCreateUser}
          className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-5 gap-3"
        >
          <input
            type="text"
            required
            placeholder="Nome"
            value={form.name}
            onChange={(e) => setForm({ ...form, name: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="email"
            required
            placeholder="E-mail"
            value={form.email}
            onChange={(e) => setForm({ ...form, email: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="password"
            required
            placeholder="Senha inicial"
            value={form.password}
            onChange={(e) => setForm({ ...form, password: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <select
            value={form.role_code}
            onChange={(e) => setForm({ ...form, role_code: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          >
            {RBAC_ROLES.map((r) => (
              <option key={r.value} value={r.value}>
                {r.label}
              </option>
            ))}
          </select>
          <button
            type="submit"
            className="inline-flex items-center justify-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" />
            Criar Usuário
          </button>
        </form>

        <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                <th className="py-3 px-4">Nome</th>
                <th className="py-3 px-3">E-mail</th>
                <th className="py-3 px-3">Perfil RBAC</th>
                <th className="py-3 px-4 text-right">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {users.map((u) => (
                <tr key={u.id} className="hover:bg-slate-800/30">
                  <td className="py-3 px-4 font-medium text-slate-100">{u.name}</td>
                  <td className="py-3 px-3 text-xs text-slate-400">{u.email}</td>
                  <td className="py-3 px-3">
                    <select
                      value={u.role_code}
                      onChange={(e) => changeRole(u, e.target.value)}
                      className="bg-slate-950 border border-slate-800 rounded px-2 py-1 text-xs text-slate-200"
                    >
                      {RBAC_ROLES.map((r) => (
                        <option key={r.value} value={r.value}>
                          {r.label}
                        </option>
                      ))}
                    </select>
                  </td>
                  <td className="py-3 px-4 text-right">
                    <button
                      type="button"
                      onClick={() => toggleActive(u)}
                      className={`text-xs px-2.5 py-1 rounded-full cursor-pointer ${
                        u.active
                          ? 'bg-emerald-500/20 text-emerald-300'
                          : 'bg-rose-500/20 text-rose-300'
                      }`}
                    >
                      {u.active ? 'Ativo' : 'Inativo'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Empresas do Grupo */}
      <div className="space-y-4">
        <div className="flex items-center gap-2 text-slate-200">
          <Building2 className="w-5 h-5 text-emerald-400" />
          <h3 className="text-base font-semibold">Empresas do Grupo</h3>
        </div>

        <form
          onSubmit={handleCreateCompany}
          className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3"
        >
          <input
            type="text"
            required
            placeholder="Razão Social"
            value={compForm.legal_name}
            onChange={(e) => setCompForm({ ...compForm, legal_name: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="text"
            required
            placeholder="Nome Fantasia (ex: Osafi)"
            value={compForm.trade_name}
            onChange={(e) => setCompForm({ ...compForm, trade_name: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="text"
            required
            placeholder="CNPJ (ex: 00.000.000/0001-00)"
            value={compForm.cnpj}
            onChange={(e) => setCompForm({ ...compForm, cnpj: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <button
            type="submit"
            className="inline-flex items-center justify-center gap-1.5 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" />
            Adicionar Empresa
          </button>
        </form>

        <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
                <th className="py-3 px-4">Nome Fantasia</th>
                <th className="py-3 px-3">Razão Social</th>
                <th className="py-3 px-4">CNPJ</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {companies.map((c) => (
                <tr key={c.id} className="hover:bg-slate-800/30">
                  <td className="py-3 px-4 font-medium text-slate-100">{c.trade_name}</td>
                  <td className="py-3 px-3 text-xs text-slate-300">{c.legal_name}</td>
                  <td className="py-3 px-4 text-xs font-mono text-slate-400">{c.cnpj}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
