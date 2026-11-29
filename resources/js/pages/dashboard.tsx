import BtLayout from '@/components/bt/bt-layout';
import { Head, Link, useForm } from '@inertiajs/react';

type Vacancy = {
    id: number;
    title: string;
    company: string | null;
    source: string;
    url: string;
    work_mode: 'remote' | 'hybrid' | 'onsite' | null;
    location: string | null;
    salary_text: string | null;
    salary_cop_month: number | null;
    published_at: string | null;
    score: number | null;
    max_possible: number | null;
    complete: boolean;
    alerts: string[];
};

type Card = { key: string; label: string; via: string; connected: boolean; new_today: number; active: number; top: Vacancy[] };

type Props = {
    cards: Card[];
    top: Vacancy[];
    agent: { last_run_at: string | null; status: 'ok' | 'running' | 'error' | 'never'; errors: { source: string; error: string }[] };
    totals: { active: number; new_today: number; discarded: number };
    alertLabels: Record<string, string>;
};

const cop = (n: number | null) =>
    n == null ? 'Salario no informado' : `${new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 }).format(n)} COP/mes`;
const mode = (m: Vacancy['work_mode']) => ({ remote: 'Remoto', hybrid: 'Híbrido', onsite: 'Presencial' })[m ?? 'remote'] ?? 'Sin dato';

const agentText = {
    ok: 'Al día',
    running: 'Buscando…',
    error: 'Con errores',
    never: 'Aún no ha corrido',
};

export default function Dashboard({ cards, top, agent, totals, alertLabels }: Props) {
    const search = useForm({});
    const updated = agent.last_run_at
        ? new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Bogota' }).format(
              new Date(agent.last_run_at),
          )
        : 'nunca';

    return (
        <BtLayout>
            <Head title="Inicio" />

            {/* Encabezado */}
            <section className="bt-rise mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p className="bt-kicker">
                        Hoy · {totals.new_today} nuevas · {totals.active} activas
                    </p>
                    <h1 className="bt-title mt-1 text-4xl font-extrabold text-[var(--color-wine-900)] sm:text-6xl dark:text-[var(--color-blush-100)]">
                        Busquemos trabajo<span className="text-[var(--color-wine-400)]">.</span>
                    </h1>
                    <p className="mt-2 flex items-center gap-2 text-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                        <span
                            className={`bt-pulse inline-block size-2.5 rounded-full ${
                                agent.status === 'ok'
                                    ? 'bg-emerald-600 text-emerald-600'
                                    : agent.status === 'error'
                                      ? 'bg-red-600 text-red-600'
                                      : 'bg-amber-500 text-amber-500'
                            }`}
                        />
                        Agente: {agentText[agent.status]} · última búsqueda {updated}
                    </p>
                </div>
                <button
                    type="button"
                    className="bt-btn self-start sm:self-auto"
                    onClick={() => search.post(route('search.now'), { preserveScroll: true })}
                    disabled={search.processing || agent.status === 'running'}
                >
                    <span className={`inline-block ${search.processing || agent.status === 'running' ? 'animate-spin' : ''}`}>↻</span> Buscar ahora
                </button>
            </section>

            {agent.errors.length > 0 && (
                <div className="bt-glass mb-6 border-red-900 bg-red-50/70 p-4 text-sm text-red-900">
                    {agent.errors.map((e) => (
                        <p key={e.source}>
                            <strong>{e.source}:</strong> {e.error}
                        </p>
                    ))}
                </div>
            )}

            {/* Tarjetas por fuente: carrusel en celular, rejilla en computador */}
            <section
                aria-label="Fuentes"
                className="-mx-3 mb-10 flex snap-x snap-mandatory scroll-px-3 gap-4 overflow-x-auto px-3 pb-3 sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-3"
            >
                {cards.map((card, i) => (
                    <article
                        key={card.key}
                        style={{ ['--i' as string]: i }}
                        className={`bt-glass bt-lift bt-rise group w-[82%] shrink-0 snap-start p-4 sm:w-auto ${card.connected ? '' : 'opacity-70'}`}
                    >
                        <header className="mb-3 flex items-start justify-between gap-2">
                            <div>
                                <h2 className="bt-title text-xl font-extrabold text-[var(--color-wine-900)] dark:text-[var(--color-blush-100)]">
                                    <Link href={`/vacantes?fuente=${card.key}`} className="hover:underline">
                                        {card.label}
                                    </Link>
                                </h2>
                                <p className="bt-kicker">{card.via}</p>
                            </div>
                            <span className="bt-score size-12 text-base" title="Vacantes nuevas hoy">
                                {card.new_today}
                            </span>
                        </header>
                        {card.connected ? (
                            card.top.length ? (
                                <ul className="space-y-2">
                                    {card.top.map((v) => (
                                        <li
                                            key={v.id}
                                            className="flex items-baseline justify-between gap-2 border-t border-dashed border-[var(--ink)]/25 pt-2 text-sm"
                                        >
                                            <Link href={`/vacantes/${v.id}`} className="truncate hover:underline">
                                                {v.title}
                                                <span className="text-[var(--color-ash-500)]"> · {v.company ?? '—'}</span>
                                            </Link>
                                            <span className="font-mono text-xs font-bold">{v.score?.toFixed(0)}</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-[var(--color-ash-500)]">Sin vacantes que pasen los filtros.</p>
                            )
                        ) : (
                            <p className="text-sm text-[var(--color-ash-500)]">Sin conectar. Configura el correo de alertas (ver docs/correo.md).</p>
                        )}
                    </article>
                ))}
            </section>

            <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
                {/* Top 5 del día */}
                <section aria-labelledby="top5">
                    <div className="mb-3 flex items-baseline justify-between">
                        <h2 id="top5" className="bt-title text-3xl font-extrabold text-[var(--color-wine-900)] dark:text-[var(--color-blush-100)]">
                            Las 5 mejores
                        </h2>
                        <Link href="/vacantes" className="bt-kicker hover:underline">
                            Ver todas · {totals.discarded} descartadas
                        </Link>
                    </div>
                    {top.length === 0 && <div className="bt-glass p-6 text-sm">Todavía no hay vacantes. Pulsa “Buscar ahora”.</div>}
                    <ol className="space-y-4">
                        {top.map((v, i) => (
                            <li
                                key={v.id}
                                style={{ ['--i' as string]: i + 3 }}
                                className="bt-glass bt-lift bt-rise group flex flex-wrap gap-4 p-4 sm:flex-nowrap"
                            >
                                <div className="flex flex-col items-center gap-1">
                                    <span className="bt-score">{v.score?.toFixed(0) ?? '—'}</span>
                                    {!v.complete && (
                                        <span
                                            className="font-mono text-[0.6rem] text-[var(--color-ash-500)]"
                                            title="Puntaje parcial: falta la evaluación de la IA (B, C y D)"
                                        >
                                            de {v.max_possible?.toFixed(0)}
                                        </span>
                                    )}
                                </div>
                                <div className="min-w-0 flex-1">
                                    <p className="bt-kicker">{v.source}</p>
                                    <h3 className="text-lg leading-tight font-semibold">
                                        <Link href={`/vacantes/${v.id}`} className="hover:underline">
                                            {v.title}
                                        </Link>
                                    </h3>
                                    <p className="text-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                                        {v.company ?? 'Empresa no informada'} · {mode(v.work_mode)} · {cop(v.salary_cop_month)}
                                    </p>
                                    {v.alerts.length > 0 && (
                                        <div className="mt-2 flex flex-wrap gap-1.5">
                                            {v.alerts.map((a) => (
                                                <span key={a} className="bt-chip bt-chip-warn">
                                                    {alertLabels[a] ?? a}
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                </div>
                                <a
                                    href={v.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="bt-btn w-full justify-center self-center whitespace-nowrap sm:w-auto"
                                    aria-label={`Abrir ${v.title} en ${v.source}`}
                                >
                                    Abrir y postularme ↗
                                </a>
                            </li>
                        ))}
                    </ol>
                </section>

                <aside className="space-y-6">
                    <section className="bt-glass bt-rise p-5" style={{ ['--i' as string]: 4 }}>
                        <p className="bt-kicker">Panel verde</p>
                        <h2 className="bt-title text-2xl font-extrabold">Mis postulaciones</h2>
                        <p className="mt-2 text-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                            Llega en la semana 3: marcar como aplicada, estados, CV usado y notas.
                        </p>
                    </section>
                    <section className="bt-glass bt-rise p-5" style={{ ['--i' as string]: 5 }}>
                        <p className="bt-kicker">Panel amarillo</p>
                        <h2 className="bt-title text-2xl font-extrabold">Sugerencias de perfil</h2>
                        <p className="mt-2 text-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">Próximamente (fase 2).</p>
                    </section>
                </aside>
            </div>
        </BtLayout>
    );
}
