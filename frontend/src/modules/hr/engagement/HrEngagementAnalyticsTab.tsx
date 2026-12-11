import { useEffect, useState } from 'react';
import { Award, CheckCircle2, MessageSquare, Target } from 'lucide-react';
import { api } from '../../../services/api';

interface AnalyticsResponse {
  feedbacks_total: number;
  announcements_acknowledged: number;
  goals: {
    total_goals: number;
    avg_progress: number;
    no_prazo: number;
    em_atencao: number;
    critico: number;
    concluido: number;
  };
  cultural_values_ranking: {
    title: string;
    badge_color: string;
    total: number;
  }[];
}

export function HrEngagementAnalyticsTab() {
  const [data, setData] = useState<AnalyticsResponse | null>(null);

  useEffect(() => {
    api.get<{ ok: boolean; data: AnalyticsResponse }>('/hr/engagement-analytics').then((res) => {
      if (res.data.ok) setData(res.data.data);
    });
  }, []);

  if (!data) {
    return <div className="text-xs text-slate-400">Carregando indicadores de pessoas & cultura...</div>;
  }

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <CheckCircle2 className="w-5 h-5 text-emerald-400 mb-2" />
          <p className="text-xs text-slate-400">Leituras Confirmadas (Comunicados)</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">{data.announcements_acknowledged}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <MessageSquare className="w-5 h-5 text-indigo-400 mb-2" />
          <p className="text-xs text-slate-400">Feedbacks Trocados</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">{data.feedbacks_total}</p>
        </div>
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
          <Target className="w-5 h-5 text-amber-400 mb-2" />
          <p className="text-xs text-slate-400">Progresso Médio das Metas</p>
          <p className="text-2xl font-bold text-slate-100 mt-1">{data.goals.avg_progress || 0}%</p>
        </div>
      </div>

      <div className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
        <h4 className="text-sm font-semibold text-slate-100 flex items-center gap-2">
          <Award className="w-4 h-4 text-amber-400" />
          Valores Culturais Mais Reconhecidos
        </h4>
        <div className="space-y-2">
          {data.cultural_values_ranking.map((cv) => (
            <div key={cv.title} className="flex items-center justify-between text-xs">
              <span
                className="px-2.5 py-1 rounded text-white font-medium"
                style={{ backgroundColor: cv.badge_color || '#2563EB' }}
              >
                {cv.title}
              </span>
              <span className="text-slate-300 font-semibold">{cv.total} reconhecimento(s)</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
