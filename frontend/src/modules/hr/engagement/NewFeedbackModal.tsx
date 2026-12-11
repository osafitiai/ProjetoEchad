import React, { useState } from 'react';
import { ShieldCheck, X } from 'lucide-react';
import { api } from '../../../services/api';

export interface EligibleRecipient {
  id: string;
  full_name: string;
  role_title: string;
  direction: 'gestor_para_subordinado' | 'subordinado_para_gestor';
}

export interface CulturalValue {
  id: string;
  title: string;
  badge_color: string;
}

export interface TaskOption {
  id: string;
  title: string;
}

interface NewFeedbackModalProps {
  open: boolean;
  recipients: EligibleRecipient[];
  culturalValues: CulturalValue[];
  tasks: TaskOption[];
  onClose: () => void;
  onCreated: () => void;
}

export function NewFeedbackModal({
  open,
  recipients,
  culturalValues,
  tasks,
  onClose,
  onCreated,
}: NewFeedbackModalProps) {
  const [form, setForm] = useState({
    recipient_employee_id: '',
    feedback_type: 'elogio',
    cultural_value_id: '',
    related_task_id: '',
    content: '',
  });
  const [submitting, setSubmitting] = useState(false);

  if (!open) return null;

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    try {
      await api.post('/hr/feedbacks', form);
      setForm({
        recipient_employee_id: '',
        feedback_type: 'elogio',
        cultural_value_id: '',
        related_task_id: '',
        content: '',
      });
      onCreated();
      onClose();
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
      <form
        onSubmit={handleSubmit}
        className="w-full max-w-lg bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4"
      >
        <div className="flex items-center justify-between">
          <h4 className="text-sm font-semibold text-slate-100">Enviar Feedback Hierárquico</h4>
          <button type="button" onClick={onClose} className="text-slate-400 cursor-pointer">
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="flex items-start gap-2.5 bg-indigo-950/40 border border-indigo-800/60 rounded-lg p-3 text-xs text-indigo-200">
          <ShieldCheck className="w-4 h-4 text-indigo-400 shrink-0 mt-0.5" />
          <span>
            Política de Privacidade Osafi: feedbacks são permitidos apenas entre Gestor Direto e
            Subordinado Direto da mesma empresa e setor.
          </span>
        </div>

        <div>
          <label className="block text-xs text-slate-400 mb-1">Destinatário Elegível</label>
          <select
            required
            value={form.recipient_employee_id}
            onChange={(e) => setForm({ ...form, recipient_employee_id: e.target.value })}
            className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          >
            <option value="">Selecione...</option>
            {recipients.map((r) => (
              <option key={r.id} value={r.id}>
                {r.full_name} ({r.direction === 'subordinado_para_gestor' ? 'Meu Gestor Direto' : 'Meu Subordinado Direto'})
              </option>
            ))}
          </select>
        </div>

        <div className="grid grid-cols-2 gap-3">
          <div>
            <label className="block text-xs text-slate-400 mb-1">Tipo</label>
            <select
              value={form.feedback_type}
              onChange={(e) => setForm({ ...form, feedback_type: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="elogio">Elogio / Reconhecimento</option>
              <option value="ponto_melhoria">Ponto de Melhoria</option>
              <option value="alinhamento_1on1">Alinhamento 1:1</option>
            </select>
          </div>
          <div>
            <label className="block text-xs text-slate-400 mb-1">Valor Cultural</label>
            <select
              value={form.cultural_value_id}
              onChange={(e) => setForm({ ...form, cultural_value_id: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            >
              <option value="">Opcional...</option>
              {culturalValues.map((cv) => (
                <option key={cv.id} value={cv.id}>
                  {cv.title}
                </option>
              ))}
            </select>
          </div>
        </div>

        <div>
          <label className="block text-xs text-slate-400 mb-1">Tarefa Relacionada (Opcional)</label>
          <select
            value={form.related_task_id}
            onChange={(e) => setForm({ ...form, related_task_id: e.target.value })}
            className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          >
            <option value="">Nenhuma</option>
            {tasks.map((t) => (
              <option key={t.id} value={t.id}>
                {t.title}
              </option>
            ))}
          </select>
        </div>

        <textarea
          rows={4}
          required
          placeholder="Escreva seu feedback..."
          value={form.content}
          onChange={(e) => setForm({ ...form, content: e.target.value })}
          className="w-full bg-slate-950 border border-slate-800 rounded-lg p-3 text-sm text-slate-100"
        />

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="px-3 py-1.5 text-xs text-slate-300 cursor-pointer">
            Cancelar
          </button>
          <button
            type="submit"
            disabled={submitting}
            className="px-4 py-1.5 text-xs font-medium bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg cursor-pointer"
          >
            {submitting ? 'Enviando...' : 'Enviar Feedback'}
          </button>
        </div>
      </form>
    </div>
  );
}
