import React, { useEffect, useState } from 'react';
import { Check, CheckCircle2, Megaphone, Plus, X } from 'lucide-react';
import { useCompany } from '../../../contexts/CompanyContext';
import { api } from '../../../services/api';

interface Announcement {
  id: string;
  origin_scope: 'holding' | 'empresa' | 'setor';
  company_name: string | null;
  author_name: string;
  title: string;
  content_html: string;
  require_acknowledgment: number;
  status: string;
  published_at: string | null;
}

export function AnnouncementsTab() {
  const { companies } = useCompany();
  const [feed, setFeed] = useState<Announcement[]>([]);
  const [pending, setPending] = useState<Announcement[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [form, setForm] = useState({
    origin_scope: 'holding',
    target_company_id: '',
    title: '',
    content_html: '',
    require_acknowledgment: false,
    send_email: true,
  });

  async function loadAll() {
    const [fRes, pRes] = await Promise.all([
      api.get<{ ok: boolean; data: Announcement[] }>('/hr/announcements/feed'),
      api.get<{ ok: boolean; data: Announcement[] }>('/hr/announcements/pending-approval'),
    ]);
    if (fRes.data.ok) setFeed(fRes.data.data || []);
    if (pRes.data.ok) setPending(pRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, []);

  async function handleCreate(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/announcements', form);
    setModalOpen(false);
    setForm({
      origin_scope: 'holding',
      target_company_id: '',
      title: '',
      content_html: '',
      require_acknowledgment: false,
      send_email: true,
    });
    loadAll();
  }

  async function handleApprove(id: string) {
    await api.post(`/hr/announcements/${id}/approve`);
    loadAll();
  }

  async function handleReject(id: string) {
    await api.post(`/hr/announcements/${id}/reject`, { review_notes: 'Ajustar conteúdo.' });
    loadAll();
  }

  async function handleAck(id: string) {
    await api.post(`/hr/announcements/${id}/acknowledge`);
    alert('Leitura confirmada!');
  }

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-semibold text-slate-100 flex items-center gap-2">
          <Megaphone className="w-4 h-4 text-indigo-400" />
          Mural & Comunicados Internos
        </h3>
        <button
          type="button"
          onClick={() => setModalOpen(true)}
          className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          Novo Comunicado
        </button>
      </div>

      {/* Fila de Aprovação RH */}
      {pending.length > 0 && (
        <div className="bg-amber-950/30 border border-amber-800/60 rounded-xl p-4 space-y-3">
          <h4 className="text-xs font-semibold text-amber-300 uppercase">
            Aguardando Aprovação do RH ({pending.length})
          </h4>
          {pending.map((p) => (
            <div key={p.id} className="bg-slate-900 border border-slate-800 rounded-lg p-3 flex items-center justify-between gap-3">
              <div>
                <p className="text-sm font-medium text-slate-100">{p.title}</p>
                <p className="text-xs text-slate-400">
                  Por {p.author_name} · Escopo: {p.origin_scope}
                </p>
              </div>
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={() => handleApprove(p.id)}
                  className="p-1.5 rounded bg-emerald-600/20 text-emerald-300 hover:bg-emerald-600/40 cursor-pointer"
                  title="Aprovar e Publicar"
                >
                  <Check className="w-4 h-4" />
                </button>
                <button
                  type="button"
                  onClick={() => handleReject(p.id)}
                  className="p-1.5 rounded bg-rose-600/20 text-rose-300 hover:bg-rose-600/40 cursor-pointer"
                  title="Rejeitar"
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Feed */}
      <div className="space-y-4">
        {feed.map((item) => (
          <div key={item.id} className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div className="flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <span className="text-[11px] px-2 py-0.5 rounded-full bg-indigo-500/20 text-indigo-300 uppercase font-medium">
                  {item.origin_scope === 'holding' ? 'Holding Osafi' : item.company_name || item.origin_scope}
                </span>
                <span className="text-xs text-slate-400">{item.published_at}</span>
              </div>
              <span className="text-xs text-slate-500">Por {item.author_name}</span>
            </div>
            <h4 className="text-base font-semibold text-slate-100">{item.title}</h4>
            <div className="text-sm text-slate-300 whitespace-pre-wrap">{item.content_html}</div>
            {Boolean(item.require_acknowledgment) && (
              <div className="pt-2">
                <button
                  type="button"
                  onClick={() => handleAck(item.id)}
                  className="inline-flex items-center gap-1.5 text-xs bg-emerald-600/20 hover:bg-emerald-600/40 text-emerald-300 px-3 py-1.5 rounded-lg cursor-pointer"
                >
                  <CheckCircle2 className="w-3.5 h-3.5" />
                  Li e estou ciente
                </button>
              </div>
            )}
          </div>
        ))}
      </div>

      {/* Modal Novo Comunicado */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <form
            onSubmit={handleCreate}
            className="w-full max-w-lg bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3"
          >
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-semibold text-slate-100">Novo Comunicado</h4>
              <button type="button" onClick={() => setModalOpen(false)} className="text-slate-400 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <select
                value={form.origin_scope}
                onChange={(e) => setForm({ ...form, origin_scope: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
              >
                <option value="holding">Holding Osafi (Geral)</option>
                <option value="empresa">Empresa Específica</option>
                <option value="setor">Setor Específico</option>
              </select>
              {form.origin_scope !== 'holding' && (
                <select
                  value={form.target_company_id}
                  onChange={(e) => setForm({ ...form, target_company_id: e.target.value })}
                  className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
                >
                  <option value="">Empresa...</option>
                  {companies.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.trade_name}
                    </option>
                  ))}
                </select>
              )}
            </div>
            <input
              type="text"
              required
              placeholder="Título do comunicado"
              value={form.title}
              onChange={(e) => setForm({ ...form, title: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-100"
            />
            <textarea
              rows={5}
              required
              placeholder="Conteúdo do comunicado..."
              value={form.content_html}
              onChange={(e) => setForm({ ...form, content_html: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg p-3 text-sm text-slate-100"
            />
            <div className="flex items-center gap-4 text-xs text-slate-300">
              <label className="inline-flex items-center gap-1.5 cursor-pointer">
                <input
                  type="checkbox"
                  checked={form.require_acknowledgment}
                  onChange={(e) => setForm({ ...form, require_acknowledgment: e.target.checked })}
                />
                Exigir "Li e estou ciente"
              </label>
              <label className="inline-flex items-center gap-1.5 cursor-pointer">
                <input
                  type="checkbox"
                  checked={form.send_email}
                  onChange={(e) => setForm({ ...form, send_email: e.target.checked })}
                />
                Disparar por E-mail
              </label>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setModalOpen(false)} className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer">
                Cancelar
              </button>
              <button type="submit" className="px-4 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer">
                Publicar / Enviar para Aprovação
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
