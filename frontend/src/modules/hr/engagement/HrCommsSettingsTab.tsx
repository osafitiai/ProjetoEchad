import React, { useEffect, useState } from 'react';
import { Mail, Palette, Plus, Send, Trash2 } from 'lucide-react';
import { useCompany } from '../../../contexts/CompanyContext';
import { api } from '../../../services/api';

interface SmtpConfig {
  id: string;
  company_name: string | null;
  sender_name: string;
  sender_email: string;
  smtp_host: string;
  smtp_port: number;
}

interface EmailTemplate {
  id: string;
  name: string;
  template_category: string;
  season_month: number | null;
  primary_color: string;
  subject_template: string;
  html_body: string;
}

export function HrCommsSettingsTab() {
  const { companies } = useCompany();
  const [smtps, setSmtps] = useState<SmtpConfig[]>([]);
  const [templates, setTemplates] = useState<EmailTemplate[]>([]);

  const [smtpForm, setSmtpForm] = useState({
    company_id: '',
    sender_name: '',
    sender_email: '',
    smtp_host: '',
    smtp_port: '587',
    smtp_username: '',
    smtp_password: '',
  });

  const [tplForm, setTplForm] = useState({
    name: '',
    template_category: 'aniversario',
    season_month: '',
    primary_color: '#1E3A8A',
    subject_template: 'Feliz Aniversário, {{primeiro_nome}}!',
    html_body: '<h2>Parabéns, {{nome_colaborador}}!</h2><p>A {{empresa_nome}} deseja um excelente dia.</p>',
  });

  async function loadAll() {
    const [sRes, tRes] = await Promise.all([
      api.get<{ ok: boolean; data: SmtpConfig[] }>('/hr/settings/smtp'),
      api.get<{ ok: boolean; data: EmailTemplate[] }>('/hr/settings/email-templates'),
    ]);
    if (sRes.data.ok) setSmtps(sRes.data.data || []);
    if (tRes.data.ok) setTemplates(tRes.data.data || []);
  }

  useEffect(() => {
    loadAll();
  }, []);

  async function handleCreateSmtp(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/settings/smtp', { ...smtpForm, smtp_port: Number(smtpForm.smtp_port || 587) });
    setSmtpForm({
      company_id: '',
      sender_name: '',
      sender_email: '',
      smtp_host: '',
      smtp_port: '587',
      smtp_username: '',
      smtp_password: '',
    });
    loadAll();
  }

  async function handleTestSmtp(id: string) {
    const res = await api.post<{ ok: boolean; message?: string }>(`/hr/settings/smtp/${id}/test`);
    alert(res.data.message || 'Conexão SMTP validada!');
  }

  async function handleCreateTemplate(e: React.FormEvent) {
    e.preventDefault();
    await api.post('/hr/settings/email-templates', tplForm);
    setTplForm({ ...tplForm, name: '' });
    loadAll();
  }

  async function handleDeleteTemplate(id: string) {
    await api.delete(`/hr/settings/email-templates/${id}`);
    loadAll();
  }

  return (
    <div className="space-y-8">
      {/* Configuração SMTP */}
      <div className="space-y-4">
        <h3 className="text-sm font-semibold text-slate-100 flex items-center gap-2">
          <Mail className="w-4 h-4 text-indigo-400" />
          Servidores SMTP (Holding e Empresas)
        </h3>
        <form
          onSubmit={handleCreateSmtp}
          className="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3"
        >
          <select
            value={smtpForm.company_id}
            onChange={(e) => setSmtpForm({ ...smtpForm, company_id: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          >
            <option value="">Holding Osafi (Padrão)</option>
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.trade_name}
              </option>
            ))}
          </select>
          <input
            type="text"
            required
            placeholder="Nome Remetente"
            value={smtpForm.sender_name}
            onChange={(e) => setSmtpForm({ ...smtpForm, sender_name: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="email"
            required
            placeholder="E-mail Remetente"
            value={smtpForm.sender_email}
            onChange={(e) => setSmtpForm({ ...smtpForm, sender_email: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="text"
            required
            placeholder="Host SMTP"
            value={smtpForm.smtp_host}
            onChange={(e) => setSmtpForm({ ...smtpForm, smtp_host: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="number"
            required
            placeholder="Porta (587)"
            value={smtpForm.smtp_port}
            onChange={(e) => setSmtpForm({ ...smtpForm, smtp_port: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="text"
            required
            placeholder="Usuário SMTP"
            value={smtpForm.smtp_username}
            onChange={(e) => setSmtpForm({ ...smtpForm, smtp_username: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <input
            type="password"
            required
            placeholder="Senha SMTP"
            value={smtpForm.smtp_password}
            onChange={(e) => setSmtpForm({ ...smtpForm, smtp_password: e.target.value })}
            className="bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
          />
          <button
            type="submit"
            className="inline-flex items-center justify-center gap-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium rounded-lg px-3 py-2 cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" />
            Salvar SMTP
          </button>
        </form>

        <div className="space-y-2">
          {smtps.map((s) => (
            <div
              key={s.id}
              className="bg-slate-900 border border-slate-800 rounded-lg p-3 flex items-center justify-between text-xs"
            >
              <div>
                <span className="font-semibold text-slate-100">
                  {s.company_name || 'Holding Osafi (Padrão)'}
                </span>{' '}
                — {s.sender_email} ({s.smtp_host}:{s.smtp_port})
              </div>
              <button
                type="button"
                onClick={() => handleTestSmtp(s.id)}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-emerald-300 cursor-pointer"
              >
                <Send className="w-3 h-3" />
                Testar Conexão SMTP
              </button>
            </div>
          ))}
        </div>
      </div>

      {/* Estúdio de Layouts Sazonais */}
      <div className="space-y-4">
        <h3 className="text-sm font-semibold text-slate-100 flex items-center gap-2">
          <Palette className="w-4 h-4 text-amber-400" />
          Estúdio de Layouts Sazonais
        </h3>
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <form
            onSubmit={handleCreateTemplate}
            className="bg-slate-900 border border-slate-800 rounded-xl p-4 space-y-3"
          >
            <input
              type="text"
              required
              placeholder="Nome (ex: Aniversário - Dia das Mães)"
              value={tplForm.name}
              onChange={(e) => setTplForm({ ...tplForm, name: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <div className="grid grid-cols-3 gap-2">
              <select
                value={tplForm.template_category}
                onChange={(e) => setTplForm({ ...tplForm, template_category: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-2 py-2 text-xs text-slate-100"
              >
                <option value="aniversario">Aniversário</option>
                <option value="tempo_casa">Tempo de Casa</option>
                <option value="comunicado">Comunicado</option>
                <option value="boas_vindas">Boas-vindas</option>
                <option value="data_comemorativa">Data Comemorativa</option>
              </select>
              <input
                type="number"
                min="1"
                max="12"
                placeholder="Mês (1-12)"
                value={tplForm.season_month}
                onChange={(e) => setTplForm({ ...tplForm, season_month: e.target.value })}
                className="bg-slate-950 border border-slate-800 rounded-lg px-2 py-2 text-xs text-slate-100"
              />
              <input
                type="color"
                value={tplForm.primary_color}
                onChange={(e) => setTplForm({ ...tplForm, primary_color: e.target.value })}
                className="w-full h-9 bg-slate-950 border border-slate-800 rounded-lg px-1 py-1"
              />
            </div>
            <input
              type="text"
              required
              placeholder="Assunto do e-mail"
              value={tplForm.subject_template}
              onChange={(e) => setTplForm({ ...tplForm, subject_template: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-100"
            />
            <textarea
              rows={4}
              required
              value={tplForm.html_body}
              onChange={(e) => setTplForm({ ...tplForm, html_body: e.target.value })}
              className="w-full bg-slate-950 border border-slate-800 rounded-lg p-3 text-xs font-mono text-slate-100"
            />
            <button
              type="submit"
              className="bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium px-4 py-2 rounded-lg cursor-pointer"
            >
              Salvar Template
            </button>
          </form>

          {/* Preview em tempo real */}
          <div className="bg-white text-slate-900 rounded-xl overflow-hidden border border-slate-700">
            <div className="p-4 text-white font-semibold text-sm" style={{ backgroundColor: tplForm.primary_color }}>
              {tplForm.subject_template.replace('{{primeiro_nome}}', 'Maria')}
            </div>
            <div
              className="p-5 text-sm"
              dangerouslySetInnerHTML={{
                __html: tplForm.html_body
                  .replace('{{nome_colaborador}}', 'Maria Silva')
                  .replace('{{empresa_nome}}', 'Osafi'),
              }}
            />
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
          {templates.map((t) => (
            <div key={t.id} className="bg-slate-900 border border-slate-800 rounded-lg p-3 flex items-center justify-between text-xs">
              <div>
                <p className="font-medium text-slate-100">{t.name}</p>
                <p className="text-slate-400">
                  {t.template_category} {t.season_month ? `· Mês ${t.season_month}` : ''}
                </p>
              </div>
              <button
                type="button"
                onClick={() => handleDeleteTemplate(t.id)}
                className="text-slate-400 hover:text-rose-400 cursor-pointer"
              >
                <Trash2 className="w-4 h-4" />
              </button>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
