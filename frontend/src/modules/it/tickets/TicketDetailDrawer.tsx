import React, { useState } from 'react';
import { BookOpen, KanbanSquare, Paperclip, Send, Star, X } from 'lucide-react';
import { api } from '../../../services/api';

export interface TicketDetail {
  id: string;
  ticket_code: string;
  company_name: string;
  requester_name: string;
  assigned_name: string | null;
  assigned_queue: 'ti_interno' | 'resolve';
  priority: 'P1' | 'P2' | 'P3' | 'P4';
  status: string;
  subject: string;
  description: string;
  asset_tag?: string | null;
  asset_model?: string | null;
  resolution_due_at: string;
  sla_paused_at: string | null;
}

export interface TicketComment {
  id: string;
  author_name: string;
  comment_type: string;
  body: string;
  created_at: string;
}

export interface TicketWatcher {
  user_id: string;
  name: string;
  email: string;
  added_via: string;
}

interface MentionUser {
  id: string;
  name: string;
  email: string;
}

interface TicketDetailDrawerProps {
  ticket: TicketDetail;
  comments: TicketComment[];
  watchers: TicketWatcher[];
  onClose: () => void;
  onRefresh: () => void;
}

export function TicketDetailDrawer({
  ticket,
  comments,
  watchers,
  onClose,
  onRefresh,
}: TicketDetailDrawerProps) {
  const [commentText, setCommentText] = useState('');
  const [commentType, setCommentType] = useState<'publico' | 'nota_interna'>('publico');
  const [mentions, setMentions] = useState<MentionUser[]>([]);
  const [csatOpen, setCsatOpen] = useState(false);
  const [csatScore, setCsatScore] = useState(5);

  async function changeStatus(status: string, score?: number) {
    await api.patch(`/it/tickets/${ticket.id}/status`, {
      status,
      ...(score ? { csat_score: score } : {}),
    });
    onRefresh();
  }

  async function handleCommentChange(val: string) {
    setCommentText(val);
    const match = val.match(/@([a-zA-Z0-9._-]{1,20})$/);
    if (match) {
      const res = await api.get<{ ok: boolean; data: MentionUser[] }>(
        `/it/tickets/${ticket.id}/mentionable-users`,
        { params: { q: match[1] } }
      );
      if (res.data.ok) setMentions(res.data.data || []);
    } else {
      setMentions([]);
    }
  }

  async function sendComment(e: React.FormEvent) {
    e.preventDefault();
    if (!commentText.trim()) return;
    await api.post(`/it/tickets/${ticket.id}/comments`, {
      body: commentText.trim(),
      comment_type: commentType,
    });
    setCommentText('');
    setMentions([]);
    onRefresh();
  }

  async function handleAttachment(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    await api.post(`/it/tickets/${ticket.id}/attachments`, fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    await api.post(`/it/tickets/${ticket.id}/comments`, {
      body: `Anexo enviado: ${file.name}`,
      comment_type: 'publico',
    });
    e.target.value = '';
    onRefresh();
  }

  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/60">
      <div className="w-full max-w-2xl bg-slate-900 border-l border-slate-800 h-full p-6 flex flex-col justify-between overflow-y-auto">
        <div className="space-y-4">
          {/* Cabeçalho */}
          <div className="flex items-start justify-between gap-3">
            <div>
              <div className="flex items-center gap-2">
                <span className="text-xs font-mono text-indigo-400">{ticket.ticket_code}</span>
                <span className="text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-200">
                  {ticket.priority}
                </span>
                <span className="text-xs px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300">
                  {ticket.assigned_queue === 'ti_interno' ? 'TI Interno' : 'Resolve'}
                </span>
              </div>
              <h3 className="text-lg font-semibold text-slate-100 mt-1">{ticket.subject}</h3>
            </div>
            <button type="button" onClick={onClose} className="text-slate-400 hover:text-white cursor-pointer">
              <X className="w-5 h-5" />
            </button>
          </div>

          {/* Ações rápidas de transição */}
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={() => changeStatus('em_andamento')}
              className="text-xs px-2.5 py-1.5 rounded-lg bg-indigo-600/20 text-indigo-300 hover:bg-indigo-600/40 cursor-pointer"
            >
              Assumir Atendimento
            </button>
            <button
              type="button"
              onClick={() => changeStatus('aguardando_solicitante')}
              className="text-xs px-2.5 py-1.5 rounded-lg bg-amber-600/20 text-amber-300 hover:bg-amber-600/40 cursor-pointer"
            >
              Aguardar Solicitante
            </button>
            <button
              type="button"
              onClick={() => changeStatus('aguardando_terceiro')}
              className="text-xs px-2.5 py-1.5 rounded-lg bg-amber-600/20 text-amber-300 hover:bg-amber-600/40 cursor-pointer"
            >
              Aguardar Terceiro
            </button>
            <button
              type="button"
              onClick={() => changeStatus('resolvido')}
              className="text-xs px-2.5 py-1.5 rounded-lg bg-emerald-600/20 text-emerald-300 hover:bg-emerald-600/40 cursor-pointer"
            >
              Marcar como Resolvido
            </button>
            <button
              type="button"
              onClick={() => setCsatOpen(true)}
              className="text-xs px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-500 cursor-pointer"
            >
              Confirmar Conclusão (CSAT)
            </button>
            <button
              type="button"
              onClick={async () => {
                await api.post(`/it/tickets/${ticket.id}/convert-to-task`);
                onRefresh();
              }}
              className="inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg bg-slate-800 text-indigo-300 hover:bg-slate-700 cursor-pointer"
            >
              <KanbanSquare className="w-3.5 h-3.5" />
              Converter em Tarefa
            </button>
            {(ticket.status === 'resolvido' || ticket.status === 'concluido') && (
              <button
                type="button"
                onClick={async () => {
                  await api.post(`/it/tickets/${ticket.id}/publish-kb-article`);
                  alert('Artigo publicado no módulo Docs!');
                }}
                className="inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg bg-slate-800 text-sky-300 hover:bg-slate-700 cursor-pointer"
              >
                <BookOpen className="w-3.5 h-3.5" />
                Publicar no Docs
              </button>
            )}
          </div>

          {/* Metadados + Observadores */}
          <div className="grid grid-cols-2 gap-3 bg-slate-950 border border-slate-800 rounded-xl p-3.5 text-xs">
            <div>
              <span className="text-slate-500">Empresa:</span>{' '}
              <span className="text-slate-200">{ticket.company_name}</span>
            </div>
            <div>
              <span className="text-slate-500">Solicitante:</span>{' '}
              <span className="text-slate-200">{ticket.requester_name}</span>
            </div>
            <div>
              <span className="text-slate-500">Equipamento:</span>{' '}
              <span className="text-slate-200">
                {ticket.asset_tag ? `${ticket.asset_tag} (${ticket.asset_model})` : 'Nenhum'}
              </span>
            </div>
            <div>
              <span className="text-slate-500">Observadores:</span>{' '}
              <span className="text-slate-200">
                {watchers.map((w) => w.name.split(' ')[0]).join(', ') || '—'}
              </span>
            </div>
          </div>

          <p className="text-xs text-slate-300 bg-slate-950 border border-slate-800 rounded-lg p-3 whitespace-pre-wrap">
            {ticket.description}
          </p>

          {/* Timeline */}
          <div className="space-y-2">
            <h4 className="text-xs font-semibold uppercase text-slate-400">Timeline de Comentários</h4>
            {comments.map((c) => (
              <div
                key={c.id}
                className={`border rounded-lg p-3 text-xs ${
                  c.comment_type === 'nota_interna'
                    ? 'bg-amber-950/30 border-amber-800/50'
                    : 'bg-slate-950 border-slate-800'
                }`}
              >
                <div className="flex justify-between text-slate-400 mb-1">
                  <span className="font-medium text-slate-200">
                    {c.author_name}{' '}
                    {c.comment_type === 'nota_interna' && (
                      <span className="text-[10px] text-amber-300 ml-1">(Nota Interna)</span>
                    )}
                  </span>
                  <span>{c.created_at}</span>
                </div>
                <p className="text-slate-300 whitespace-pre-wrap">{c.body}</p>
              </div>
            ))}
          </div>
        </div>

        {/* Novo Comentário */}
        <form onSubmit={sendComment} className="pt-4 border-t border-slate-800 space-y-2">
          {mentions.length > 0 && (
            <div className="bg-slate-950 border border-slate-700 rounded-lg p-1.5 space-y-1">
              {mentions.map((u) => (
                <button
                  key={u.id}
                  type="button"
                  onClick={() => {
                    setCommentText((prev) =>
                      prev.replace(/@([a-zA-Z0-9._-]{1,20})$/, `@${u.name.split(' ')[0]} `)
                    );
                    setMentions([]);
                  }}
                  className="w-full text-left text-xs px-2 py-1 rounded hover:bg-slate-800 text-slate-200 cursor-pointer"
                >
                  {u.name} ({u.email})
                </button>
              ))}
            </div>
          )}

          <div className="flex items-center justify-between text-xs">
            <label className="inline-flex items-center gap-1.5 text-slate-400 cursor-pointer">
              <input
                type="checkbox"
                checked={commentType === 'nota_interna'}
                onChange={(e) => setCommentType(e.target.checked ? 'nota_interna' : 'publico')}
              />
              Nota Interna (apenas equipe TI)
            </label>
            <label className="inline-flex items-center gap-1 text-indigo-400 hover:text-indigo-300 cursor-pointer">
              <Paperclip className="w-3.5 h-3.5" />
              Anexar Print/PDF
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,application/pdf"
                onChange={handleAttachment}
                className="hidden"
              />
            </label>
          </div>

          <div className="flex gap-2">
            <input
              type="text"
              value={commentText}
              onChange={(e) => handleCommentChange(e.target.value)}
              placeholder="Responder ou usar @nome para mencionar..."
              className="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button
              type="submit"
              className="inline-flex items-center gap-1 bg-indigo-600 hover:bg-indigo-500 text-white text-xs px-3 py-2 rounded-lg cursor-pointer"
            >
              <Send className="w-3.5 h-3.5" />
            </button>
          </div>
        </form>

        {/* Modal CSAT */}
        {csatOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
            <div className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
              <h4 className="text-sm font-semibold text-slate-100">Avaliação de Atendimento (CSAT)</h4>
              <div className="flex justify-center gap-2">
                {[1, 2, 3, 4, 5].map((n) => (
                  <button
                    key={n}
                    type="button"
                    onClick={() => setCsatScore(n)}
                    className={`p-2 rounded-lg cursor-pointer ${
                      csatScore >= n ? 'text-amber-400' : 'text-slate-600'
                    }`}
                  >
                    <Star className="w-6 h-6 fill-current" />
                  </button>
                ))}
              </div>
              <div className="flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setCsatOpen(false)}
                  className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer"
                >
                  Cancelar
                </button>
                <button
                  type="button"
                  onClick={async () => {
                    await changeStatus('concluido', csatScore);
                    setCsatOpen(false);
                  }}
                  className="px-4 py-1.5 text-xs font-medium bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg cursor-pointer"
                >
                  Concluir Chamado
                </button>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
