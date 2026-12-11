import React, { useEffect, useState } from 'react';
import { MessageSquarePlus, Send, Users } from 'lucide-react';
import { api } from '../../../services/api';
import {
  CulturalValue,
  EligibleRecipient,
  NewFeedbackModal,
  TaskOption,
} from './NewFeedbackModal';

interface FeedbackItem {
  id: string;
  sender_name: string;
  recipient_name: string;
  direction: string;
  feedback_type: string;
  cultural_value_title: string | null;
  cultural_value_color: string | null;
  content: string;
  recipient_reply: string | null;
  created_at: string;
}

interface FeedbackRequestItem {
  id: string;
  requester_name: string;
  target_name: string;
  context_topic: string;
  status: string;
  created_at: string;
}

export function FeedbackTab() {
  const [box, setBox] = useState<'recebidos' | 'enviados' | 'equipe' | 'solicitacoes'>('recebidos');
  const [feedbacks, setFeedbacks] = useState<FeedbackItem[]>([]);
  const [requests, setRequests] = useState<FeedbackRequestItem[]>([]);
  const [recipients, setRecipients] = useState<EligibleRecipient[]>([]);
  const [culturalValues, setCulturalValues] = useState<CulturalValue[]>([]);
  const [tasks, setTasks] = useState<TaskOption[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [replyMap, setReplyMap] = useState<Record<string, string>>({});
  const [reqTopic, setReqTopic] = useState('');
  const [reqTarget, setReqTarget] = useState('');

  async function loadAll() {
    const [eligRes, fbRes, reqRes] = await Promise.all([
      api.get<{
        ok: boolean;
        data: { recipients: EligibleRecipient[]; cultural_values: CulturalValue[]; tasks: TaskOption[] };
      }>('/hr/feedbacks/eligible-recipients'),
      box !== 'solicitacoes'
        ? api.get<{ ok: boolean; data: FeedbackItem[] }>('/hr/feedbacks', { params: { box } })
        : Promise.resolve({ data: { ok: true, data: [] } }),
      api.get<{ ok: boolean; data: FeedbackRequestItem[] }>('/hr/feedback-requests'),
    ]);

    if (eligRes.data.ok) {
      setRecipients(eligRes.data.data.recipients || []);
      setCulturalValues(eligRes.data.data.cultural_values || []);
      setTasks(eligRes.data.data.tasks || []);
    }
    if (fbRes.data.ok) setFeedbacks(fbRes.data.data || []);
    if (reqRes.data.ok) setRequests(reqRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, [box]);

  async function handleReply(id: string) {
    const text = (replyMap[id] || '').trim();
    if (!text) return;
    await api.post(`/hr/feedbacks/${id}/reply`, { recipient_reply: text });
    setReplyMap((prev) => ({ ...prev, [id]: '' }));
    loadAll();
  }

  async function handleCreateRequest(e: React.FormEvent) {
    e.preventDefault();
    if (!reqTarget || !reqTopic.trim()) return;
    await api.post('/hr/feedback-requests', {
      target_employee_id: reqTarget,
      context_topic: reqTopic.trim(),
    });
    setReqTopic('');
    loadAll();
  }

  const hasSubordinates = recipients.some((r) => r.direction === 'gestor_para_subordinado');

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-xl p-3">
        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => setBox('recebidos')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              box === 'recebidos' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Recebidos
          </button>
          <button
            type="button"
            onClick={() => setBox('enviados')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              box === 'enviados' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Enviados
          </button>
          <button
            type="button"
            onClick={() => setBox('solicitacoes')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
              box === 'solicitacoes' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
            }`}
          >
            Solicitações ({requests.filter((r) => r.status === 'pendente').length})
          </button>
          {hasSubordinates && (
            <button
              type="button"
              onClick={() => setBox('equipe')}
              className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-medium cursor-pointer ${
                box === 'equipe' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800'
              }`}
            >
              <Users className="w-3.5 h-3.5" />
              Minha Equipe Direta
            </button>
          )}
        </div>

        <button
          type="button"
          onClick={() => setModalOpen(true)}
          className="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer"
        >
          <MessageSquarePlus className="w-4 h-4" />
          Enviar Feedback
        </button>
      </div>

      {box === 'solicitacoes' ? (
        <div className="space-y-4">
          <form
            onSubmit={handleCreateRequest}
            className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3"
          >
            <select
              required
              value={reqTarget}
              onChange={(e) => setReqTarget(e.target.value)}
              className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Solicitar para...</option>
              {recipients.map((r) => (
                <option key={r.id} value={r.id}>
                  {r.full_name}
                </option>
              ))}
            </select>
            <input
              type="text"
              required
              placeholder="Assunto / Entrega para feedback"
              value={reqTopic}
              onChange={(e) => setReqTopic(e.target.value)}
              className="md:col-span-2 bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <button
              type="submit"
              className="bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
            >
              Solicitar Feedback
            </button>
          </form>

          <div className="space-y-2">
            {requests.map((r) => (
              <div key={r.id} className="bg-slate-900 border border-slate-800 rounded-lg p-4 flex justify-between text-xs">
                <div>
                  <p className="font-medium text-slate-100">{r.context_topic}</p>
                  <p className="text-slate-400">
                    {r.requester_name} → {r.target_name}
                  </p>
                </div>
                <span className="px-2 py-0.5 rounded-full bg-slate-800 text-slate-200 h-fit capitalize">
                  {r.status}
                </span>
              </div>
            ))}
          </div>
        </div>
      ) : (
        <div className="space-y-3">
          {feedbacks.map((f) => (
            <div key={f.id} className="bg-slate-900 border border-slate-800 rounded-xl p-4 space-y-2">
              <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                <div className="flex items-center gap-2">
                  <span className="font-semibold text-slate-100">
                    {f.sender_name} → {f.recipient_name}
                  </span>
                  <span className="px-2 py-0.5 rounded bg-slate-800 text-slate-300 capitalize">
                    {f.feedback_type.replace('_', ' ')}
                  </span>
                  {f.cultural_value_title && (
                    <span
                      className="px-2 py-0.5 rounded text-white text-[11px]"
                      style={{ backgroundColor: f.cultural_value_color || '#2563EB' }}
                    >
                      {f.cultural_value_title}
                    </span>
                  )}
                </div>
                <span className="text-slate-500">{f.created_at}</span>
              </div>
              <p className="text-sm text-slate-200 whitespace-pre-wrap">{f.content}</p>
              {f.recipient_reply ? (
                <div className="bg-slate-950 border border-slate-800 rounded-lg p-3 text-xs text-slate-300">
                  <strong>Resposta:</strong> {f.recipient_reply}
                </div>
              ) : (
                box === 'recebidos' && (
                  <div className="flex gap-2 pt-1">
                    <input
                      type="text"
                      value={replyMap[f.id] || ''}
                      onChange={(e) => setReplyMap((prev) => ({ ...prev, [f.id]: e.target.value }))}
                      placeholder="Registrar ciência ou resposta..."
                      className="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-100"
                    />
                    <button
                      type="button"
                      onClick={() => handleReply(f.id)}
                      className="inline-flex items-center gap-1 bg-indigo-600 hover:bg-indigo-500 text-white text-xs px-3 py-1.5 rounded-lg cursor-pointer"
                    >
                      <Send className="w-3.5 h-3.5" />
                    </button>
                  </div>
                )
              )}
            </div>
          ))}
        </div>
      )}

      <NewFeedbackModal
        open={modalOpen}
        recipients={recipients}
        culturalValues={culturalValues}
        tasks={tasks}
        onClose={() => setModalOpen(false)}
        onCreated={loadAll}
      />
    </div>
  );
}
