import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  Copy,
  Eye,
  EyeOff,
  History,
  KeyRound,
  Plus,
  RefreshCw,
  Search,
  Share2,
  X,
} from 'lucide-react';
import { useCompany } from '../../contexts/CompanyContext';
import { api } from '../../services/api';

interface CredentialMeta {
  id: string;
  company_id: string | null;
  company_name?: string | null;
  department_id: string | null;
  department_name?: string | null;
  system_name: string;
  access_url: string | null;
  expires_at: string | null;
  min_role_level: 'admin_ti' | 'gestor_setor' | 'analista_ti' | 'operacional';
}

interface AuditLog {
  id: string;
  action: string;
  user_name: string | null;
  ip_address: string | null;
  created_at: string;
}

function generateStrongPassword(length = 16): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*_-+=';
  const arr = new Uint32Array(length);
  crypto.getRandomValues(arr);
  return Array.from(arr, (n) => chars[n % chars.length]).join('');
}

export function VaultPage() {
  const { companies, selectedCompanyId } = useCompany();
  const [items, setItems] = useState<CredentialMeta[]>([]);
  const [search, setSearch] = useState('');
  const [revealed, setRevealed] = useState<Record<string, { username: string; password: string }>>({});
  const [copiedId, setCopiedId] = useState<string | null>(null);

  const [modalOpen, setModalOpen] = useState(false);
  const [form, setForm] = useState({
    system_name: '',
    access_url: '',
    company_id: '',
    username: '',
    password: '',
    notes: '',
    expires_at: '',
    min_role_level: 'analista_ti',
  });

  const [shareCredId, setShareCredId] = useState<string | null>(null);
  const [shareResult, setShareResult] = useState<{ token: string; expires_at: string } | null>(null);

  const [auditLogs, setAuditLogs] = useState<AuditLog[] | null>(null);

  async function loadCredentials() {
    const res = await api.get<{ ok: boolean; data: CredentialMeta[] }>('/it/credentials', {
      params: selectedCompanyId ? { company_id: selectedCompanyId } : undefined,
    });
    if (res.data.ok) setItems(res.data.data || []);
  }

  useEffect(() => {
    loadCredentials();
  }, [selectedCompanyId]);

  const { expiredCount, expiringSoonCount } = useMemo(() => {
    const now = new Date();
    now.setHours(0, 0, 0, 0);
    const in15Days = new Date(now.getTime() + 15 * 86400000);
    let expired = 0;
    let soon = 0;
    for (const c of items) {
      if (!c.expires_at) continue;
      const d = new Date(`${c.expires_at}T00:00:00`);
      if (d < now) expired++;
      else if (d <= in15Days) soon++;
    }
    return { expiredCount: expired, expiringSoonCount: soon };
  }, [items]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return items;
    return items.filter(
      (c) =>
        c.system_name.toLowerCase().includes(q) ||
        (c.company_name || '').toLowerCase().includes(q) ||
        (c.department_name || '').toLowerCase().includes(q)
    );
  }, [items, search]);

  async function handleReveal(id: string) {
    if (revealed[id]) {
      setRevealed((prev) => {
        const copy = { ...prev };
        delete copy[id];
        return copy;
      });
      return;
    }
    const res = await api.post<{ ok: boolean; data: { username: string; password: string } }>(
      `/it/credentials/${id}/reveal`,
      { action: 'view_password' }
    );
    if (res.data.ok) {
      setRevealed((prev) => ({ ...prev, [id]: res.data.data }));
    }
  }

  async function handleCopyPassword(id: string) {
    const res = await api.post<{ ok: boolean; data: { password: string } }>(
      `/it/credentials/${id}/reveal`,
      { action: 'copy_password' }
    );
    if (res.data.ok) {
      await navigator.clipboard.writeText(res.data.data.password);
      setCopiedId(id);
      window.setTimeout(() => {
        navigator.clipboard.writeText('').catch(() => {});
        setCopiedId((curr) => (curr === id ? null : curr));
      }, 30000);
    }
  }

  async function handleCreate(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/it/credentials', {
      ...form,
      company_id: form.company_id || selectedCompanyId || null,
    });
    setModalOpen(false);
    setForm({
      system_name: '',
      access_url: '',
      company_id: '',
      username: '',
      password: '',
      notes: '',
      expires_at: '',
      min_role_level: 'analista_ti',
    });
    loadCredentials();
  }

  async function handleShare(id: string) {
    setShareCredId(id);
    setShareResult(null);
    const res = await api.post<{ ok: boolean; data: { token: string; expires_at: string } }>(
      `/it/credentials/${id}/share`,
      { expires_minutes: 60, max_views: 1 }
    );
    if (res.data.ok) setShareResult(res.data.data);
  }

  async function openAudit(id: string) {
    const res = await api.get<{ ok: boolean; data: AuditLog[] }>(`/it/credentials/${id}/audit`);
    if (res.data.ok) setAuditLogs(res.data.data || []);
  }

  return (
    <div className="space-y-5">
      {/* Alertas de expiração */}
      {(expiredCount > 0 || expiringSoonCount > 0) && (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
          {expiredCount > 0 && (
            <div className="flex items-center gap-3 bg-rose-950/50 border border-rose-800 rounded-xl p-4 text-sm text-rose-300">
              <AlertTriangle className="w-5 h-5 shrink-0" />
              <span>
                <strong>{expiredCount}</strong> credencial(is) expirada(s) exigem rotação imediata.
              </span>
            </div>
          )}
          {expiringSoonCount > 0 && (
            <div className="flex items-center gap-3 bg-amber-950/50 border border-amber-800 rounded-xl p-4 text-sm text-amber-300">
              <AlertTriangle className="w-5 h-5 shrink-0" />
              <span>
                <strong>{expiringSoonCount}</strong> credencial(is) vencem nos próximos 15 dias.
              </span>
            </div>
          )}
        </div>
      )}

      {/* Barra superior */}
      <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-xl p-4">
        <div className="relative flex-1 min-w-[220px] max-w-md">
          <Search className="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Buscar sistema, empresa ou setor..."
            className="w-full bg-slate-950 border border-slate-800 rounded-lg pl-9 pr-3 py-2 text-xs text-slate-100"
          />
        </div>
        <button
          type="button"
          onClick={() => setModalOpen(true)}
          className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          Nova Credencial
        </button>
      </div>

      {/* Tabela */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-slate-800 text-xs text-slate-400 bg-slate-950/40">
              <th className="py-3 px-4">Sistema</th>
              <th className="py-3 px-3">Empresa / Setor</th>
              <th className="py-3 px-3">Credencial</th>
              <th className="py-3 px-3">Expiração</th>
              <th className="py-3 px-4 text-right">Ações</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-800/70">
            {filtered.map((c) => {
              const rev = revealed[c.id];
              return (
                <tr key={c.id} className="hover:bg-slate-800/30">
                  <td className="py-3 px-4">
                    <div className="flex items-center gap-2">
                      <KeyRound className="w-4 h-4 text-indigo-400 shrink-0" />
                      <div>
                        <p className="font-medium text-slate-100">{c.system_name}</p>
                        {c.access_url && (
                          <p className="text-xs text-slate-400 truncate max-w-[200px]">
                            {c.access_url}
                          </p>
                        )}
                      </div>
                    </div>
                  </td>
                  <td className="py-3 px-3 text-xs text-slate-300">
                    {c.company_name || 'Grupo'} · {c.department_name || 'TI'}
                  </td>
                  <td className="py-3 px-3 text-xs font-mono text-slate-200">
                    {rev ? (
                      <div>
                        <span className="text-slate-400">usr:</span> {rev.username} ·{' '}
                        <span className="text-emerald-300">{rev.password}</span>
                      </div>
                    ) : (
                      <span className="text-slate-500">••••••••••••</span>
                    )}
                  </td>
                  <td className="py-3 px-3 text-xs text-slate-400">{c.expires_at || 'Sem prazo'}</td>
                  <td className="py-3 px-4 text-right space-x-1.5">
                    <button
                      type="button"
                      onClick={() => handleReveal(c.id)}
                      className="p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer"
                      title={rev ? 'Ocultar' : 'Revelar'}
                    >
                      {rev ? <EyeOff className="w-3.5 h-3.5" /> : <Eye className="w-3.5 h-3.5" />}
                    </button>
                    <button
                      type="button"
                      onClick={() => handleCopyPassword(c.id)}
                      className="p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer"
                      title="Copiar senha (limpa em 30s)"
                    >
                      <Copy className="w-3.5 h-3.5" />
                    </button>
                    {copiedId === c.id && (
                      <span className="text-[11px] text-emerald-400">Copiada!</span>
                    )}
                    <button
                      type="button"
                      onClick={() => handleShare(c.id)}
                      className="p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer"
                      title="Compartilhar com prazo"
                    >
                      <Share2 className="w-3.5 h-3.5" />
                    </button>
                    <button
                      type="button"
                      onClick={() => openAudit(c.id)}
                      className="p-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 cursor-pointer"
                      title="Logs de auditoria"
                    >
                      <History className="w-3.5 h-3.5" />
                    </button>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>

      {/* Modal Nova Credencial */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form
            onSubmit={handleCreate}
            className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3"
          >
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Nova Credencial no Cofre</h4>
              <button type="button" onClick={() => setModalOpen(false)} className="text-slate-400">
                <X className="w-4 h-4" />
              </button>
            </div>
            <input
              type="text"
              required
              placeholder="Nome do sistema (ex: KingHost Painel)"
              value={form.system_name}
              onChange={(e) => setForm({ ...form, system_name: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <input
              type="url"
              placeholder="URL de acesso"
              value={form.access_url}
              onChange={(e) => setForm({ ...form, access_url: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <select
              value={form.company_id}
              onChange={(e) => setForm({ ...form, company_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Empresa do grupo...</option>
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.trade_name}
                </option>
              ))}
            </select>
            <input
              type="text"
              required
              placeholder="Usuário / Login"
              value={form.username}
              onChange={(e) => setForm({ ...form, username: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <div className="flex gap-2">
              <input
                type="text"
                required
                placeholder="Senha"
                value={form.password}
                onChange={(e) => setForm({ ...form, password: e.target.value })}
                className="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100 font-mono"
              />
              <button
                type="button"
                onClick={() => setForm({ ...form, password: generateStrongPassword(16) })}
                className="inline-flex items-center gap-1 bg-slate-800 hover:bg-slate-700 text-xs text-slate-200 px-3 rounded-lg cursor-pointer"
                title="Gerar senha forte"
              >
                <RefreshCw className="w-3.5 h-3.5" />
                Gerar
              </button>
            </div>
            <input
              type="date"
              value={form.expires_at}
              onChange={(e) => setForm({ ...form, expires_at: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setModalOpen(false)}
                className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="submit"
                className="px-4 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer"
              >
                Salvar no Cofre
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Modal Compartilhar */}
      {shareCredId && shareResult && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <div className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Link Autodestrutivo Gerado</h4>
              <button
                type="button"
                onClick={() => setShareCredId(null)}
                className="text-slate-400 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <p className="text-xs text-slate-400">
              Expira em: {shareResult.expires_at} (1 visualização)
            </p>
            <input
              type="text"
              readOnly
              value={`/api/it/shared-secret/${shareResult.token}`}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs font-mono text-emerald-300"
            />
          </div>
        </div>
      )}

      {/* Gaveta de Auditoria */}
      {auditLogs && (
        <div className="fixed inset-0 z-50 flex justify-end bg-black/60">
          <div className="w-full max-w-md bg-slate-900 border-l border-slate-800 h-full p-5 overflow-y-auto space-y-4">
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Logs de Auditoria</h4>
              <button
                type="button"
                onClick={() => setAuditLogs(null)}
                className="text-slate-400 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="space-y-2">
              {auditLogs.map((log) => (
                <div key={log.id} className="bg-slate-950 border border-slate-800 rounded-lg p-3 text-xs">
                  <div className="flex justify-between text-slate-200 font-medium">
                    <span>{log.action}</span>
                    <span className="text-slate-400">{log.created_at}</span>
                  </div>
                  <p className="text-slate-400 mt-1">
                    {log.user_name || 'Acesso externo'} · IP: {log.ip_address || '—'}
                  </p>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
