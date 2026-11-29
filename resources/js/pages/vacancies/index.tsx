import BtLayout from '@/components/bt/bt-layout';
import { type Option, type VacancyCard, cop, decisionTone, modeLabel, score, shortDate } from '@/components/bt/vacancy';
import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type Filters = {
    tab: 'activas' | 'descartadas';
    fuente?: string;
    decision?: string;
    modalidad?: string;
    alerta?: string;
    salario_min?: number | string;
    dias?: number | string;
    q?: string;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    vacancies: Paginated<VacancyCard>;
    filters: Filters;
    counts: { activas: number; descartadas: number };
    options: { sources: Option[]; decisions: Option[]; alerts: Option[] };
    alertLabels: Record<string, string>;
};

type Query = Record<string, string | number>;
const clean = (f: Partial<Record<string, string | number | null>>): Query =>
    Object.fromEntries(Object.entries(f).filter((e): e is [string, string | number] => e[1] !== '' && e[1] != null));

export default function VacanciesIndex({ vacancies, filters, counts, options, alertLabels }: Props) {
    const [form, setForm] = useState<Filters>(filters);
    const set = (k: keyof Filters, v: string) => setForm((f) => ({ ...f, [k]: v }));

    const apply = (next: Filters) =>
        router.get('/vacantes', clean({ ...next, tab: next.tab === 'activas' ? undefined : next.tab }), {
            preserveState: true,
            preserveScroll: true,
        });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply(form);
    };

    const active = Object.entries(clean({ ...filters, tab: undefined })).length;

    return (
        <BtLayout>
            <Head title="Vacantes" />

            <section className="bt-rise mb-6">
                <p className="bt-kicker">
                    {vacancies.total} {vacancies.total === 1 ? 'resultado' : 'resultados'}
                    {active > 0 && ` · ${active} ${active === 1 ? 'filtro' : 'filtros'}`}
                </p>
                <h1 className="bt-title text-4xl font-extrabold text-[var(--color-wine-900)] sm:text-5xl dark:text-[var(--color-blush-100)]">
                    Vacantes<span className="text-[var(--color-wine-400)]">.</span>
                </h1>
            </section>

            {/* Filtros */}
            <form
                onSubmit={submit}
                className="bt-glass bt-rise mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4"
                style={{ ['--i' as string]: 1 }}
                aria-label="Filtros"
            >
                <label className="grid gap-1 sm:col-span-2">
                    <span className="bt-kicker">Buscar</span>
                    <input
                        className="bt-input"
                        type="search"
                        placeholder="Cargo o empresa"
                        value={form.q ?? ''}
                        onChange={(e) => set('q', e.target.value)}
                    />
                </label>
                <Select label="Fuente" value={form.fuente} onChange={(v) => set('fuente', v)} options={options.sources} />
                <Select label="Decisión" value={form.decision} onChange={(v) => set('decision', v)} options={options.decisions} />
                <Select
                    label="Modalidad"
                    value={form.modalidad}
                    onChange={(v) => set('modalidad', v)}
                    options={[
                        { value: 'remote', label: 'Remoto' },
                        { value: 'hybrid', label: 'Híbrido' },
                    ]}
                />
                <Select label="Alerta" value={form.alerta} onChange={(v) => set('alerta', v)} options={options.alerts} />
                <Select
                    label="Salario mínimo"
                    value={form.salario_min?.toString()}
                    onChange={(v) => set('salario_min', v)}
                    options={[3_000_000, 4_000_000, 5_000_000, 7_000_000].map((n) => ({ value: String(n), label: cop(n) }))}
                />
                <Select
                    label="Publicadas"
                    value={form.dias?.toString()}
                    onChange={(v) => set('dias', v)}
                    options={[
                        { value: '1', label: 'Hoy' },
                        { value: '3', label: 'Últimos 3 días' },
                        { value: '7', label: 'Última semana' },
                        { value: '30', label: 'Último mes' },
                    ]}
                />
                <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-4 lg:justify-end">
                    {active > 0 && (
                        <button type="button" className="bt-btn bt-btn-ghost" onClick={() => apply({ tab: filters.tab })}>
                            Limpiar
                        </button>
                    )}
                    <button type="submit" className="bt-btn">
                        Filtrar
                    </button>
                </div>
            </form>

            {/* Pestañas */}
            <div className="flex gap-1 border-b-[1.5px] border-[var(--ink)] px-2" role="tablist">
                {(['activas', 'descartadas'] as const).map((t) => (
                    <Link
                        key={t}
                        href="/vacantes"
                        data={clean({ ...filters, tab: t === 'activas' ? undefined : t })}
                        preserveScroll
                        className="bt-tab"
                        aria-current={filters.tab === t ? 'page' : undefined}
                    >
                        {t === 'activas' ? 'Activas' : 'Descartadas'} · {counts[t]}
                    </Link>
                ))}
            </div>

            <ol className="mt-5 space-y-4">
                {vacancies.data.length === 0 && (
                    <li className="bt-glass p-6 text-sm">
                        {active > 0 ? 'Ninguna vacante coincide con estos filtros.' : 'Todavía no hay vacantes. Pulsa “Buscar ahora” en Inicio.'}
                    </li>
                )}
                {vacancies.data.map((v, i) => (
                    <li key={v.id} style={{ ['--i' as string]: Math.min(i, 8) }} className="bt-glass bt-lift bt-rise group relative p-4">
                        <div className="flex flex-wrap gap-4 sm:flex-nowrap">
                            <div className="flex w-14 flex-col items-center gap-1">
                                <span className="bt-score">{score(v.score)}</span>
                                {!v.complete && (
                                    <span
                                        className="font-mono text-[0.6rem] text-[var(--color-ash-500)]"
                                        title="Falta la evaluación de la IA (B, C y D)"
                                    >
                                        de {score(v.max_possible)}
                                    </span>
                                )}
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="bt-kicker flex flex-wrap gap-x-2">
                                    <span>{v.links.map((l) => l.source).join(' · ') || v.source}</span>
                                    {shortDate(v.first_seen_at) && (
                                        <span className="text-[var(--color-ash-500)]">vista {shortDate(v.first_seen_at)}</span>
                                    )}
                                </p>
                                <h2 className="text-lg leading-tight font-semibold">
                                    {/* El enlace cubre la tarjeta: toda ella lleva al detalle */}
                                    <Link href={`/vacantes/${v.id}`} className="after:absolute after:inset-0 after:rounded-[inherit] hover:underline">
                                        {v.title}
                                    </Link>
                                </h2>
                                <p className="text-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                                    {v.company ?? 'Empresa no informada'} · {modeLabel(v.work_mode)} · {cop(v.salary_cop_month)}
                                </p>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {v.decision_label && (
                                        <span className={`bt-chip ${decisionTone[v.decision ?? ''] ?? ''}`}>{v.decision_label}</span>
                                    )}
                                    {!v.complete && !v.decision_label && <span className="bt-chip">Esperando la IA</span>}
                                    {v.alerts.map((a) => (
                                        <span key={a} className="bt-chip bt-chip-warn">
                                            {alertLabels[a] ?? a}
                                        </span>
                                    ))}
                                </div>
                                {filters.tab === 'descartadas' && v.discard_reason && (
                                    <p className="mt-2 text-sm text-[var(--color-wine-700)] dark:text-[var(--color-blush-300)]">{v.discard_reason}</p>
                                )}
                            </div>
                            <a
                                href={v.url}
                                target="_blank"
                                rel="noreferrer"
                                className="bt-btn relative z-10 w-full justify-center self-center whitespace-nowrap sm:w-auto"
                                aria-label={`Abrir ${v.title} y postularme`}
                            >
                                Abrir y postularme ↗
                            </a>
                        </div>
                    </li>
                ))}
            </ol>

            {vacancies.last_page > 1 && (
                <nav className="mt-6 flex items-center justify-between gap-3" aria-label="Páginas">
                    <PageLink href={vacancies.prev_page_url} label="← Anteriores" />
                    <span className="bt-kicker">
                        {vacancies.from}–{vacancies.to} de {vacancies.total}
                    </span>
                    <PageLink href={vacancies.next_page_url} label="Siguientes →" />
                </nav>
            )}
        </BtLayout>
    );
}

function Select({ label, value, onChange, options }: { label: string; value?: string; onChange: (v: string) => void; options: Option[] }) {
    return (
        <label className="grid gap-1">
            <span className="bt-kicker">{label}</span>
            <select className="bt-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
                <option value="">Todas</option>
                {options.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

function PageLink({ href, label }: { href: string | null; label: string }) {
    return href ? (
        <Link href={href} preserveScroll={false} className="bt-btn bt-btn-ghost">
            {label}
        </Link>
    ) : (
        <span className="bt-btn bt-btn-ghost pointer-events-none opacity-40">{label}</span>
    );
}
