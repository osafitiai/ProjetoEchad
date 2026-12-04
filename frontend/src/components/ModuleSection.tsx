import type { LucideIcon } from 'lucide-react';

interface ModuleCardProps {
  title: string;
  description: string;
  endpoint: string;
  icon: LucideIcon;
}

export function ModuleSection({ title, description, endpoint, icon: Icon }: ModuleCardProps) {
  return (
    <section className="rounded-xl border border-slate-800 bg-slate-900/60 p-6">
      <div className="flex items-center gap-3">
        <div className="rounded-lg bg-indigo-500/15 p-2.5 text-indigo-400">
          <Icon className="h-5 w-5" />
        </div>
        <div>
          <h2 className="text-lg font-semibold text-slate-100">{title}</h2>
          <p className="text-sm text-slate-400">{description}</p>
        </div>
      </div>
      <div className="mt-4 rounded-lg border border-slate-800 bg-slate-950 px-3 py-2 text-xs text-slate-400">
        Endpoint conectado: <code className="text-indigo-300">{endpoint}</code>
      </div>
    </section>
  );
}
