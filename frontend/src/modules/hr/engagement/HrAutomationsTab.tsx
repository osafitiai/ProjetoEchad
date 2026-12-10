import { Cake, CalendarHeart, Sparkles } from 'lucide-react';

export function HrAutomationsTab() {
  const rules = [
    {
      title: 'Aniversariantes do Dia',
      desc: 'Dispara às 08h00 para colaboradores com allow_birthday_public = 1 usando o template sazonal do mês.',
      icon: Cake,
      status: 'Ativa',
    },
    {
      title: 'Tempo de Casa',
      desc: 'Celebra aniversários de admissão (1, 3, 5, 10 anos) com envio automático.',
      icon: Sparkles,
      status: 'Ativa',
    },
    {
      title: 'Datas Comemorativas',
      desc: 'Campanhas sazonais (Carnaval, Dia das Mães, Outubro Rosa, Natal) via cron_hr_automations.php.',
      icon: CalendarHeart,
      status: 'Configurável',
    },
  ];

  return (
    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
      {rules.map((r) => {
        const Icon = r.icon;
        return (
          <div key={r.title} className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-2">
            <div className="flex items-center justify-between">
              <Icon className="w-5 h-5 text-indigo-400" />
              <span className="text-[11px] px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300">
                {r.status}
              </span>
            </div>
            <h4 className="text-sm font-semibold text-slate-100">{r.title}</h4>
            <p className="text-xs text-slate-400">{r.desc}</p>
          </div>
        );
      })}
    </div>
  );
}
