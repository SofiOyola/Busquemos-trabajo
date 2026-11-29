import BtLayout from '@/components/bt/bt-layout';
import { type VacancyCard, cop, decisionTone, modeLabel, score, shortDate } from '@/components/bt/vacancy';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Criterion = { key: string; label: string; weight: number; points: number | null; grade: number | null; evidence: string | null };

type Props = {
    vacancy: VacancyCard & {
        description: string | null;
        partial: boolean;
        passed_filters: boolean;
        country_restriction: string[];
        job_type: string | null;
        duplicate_of: { id: number; title: string } | null;
    };
    evaluation: {
        provider: string;
        model: string | null;
        complete: boolean;
        salary_assumed: boolean;
        error: string | null;
        updated_at: string | null;
        criteria: Criterion[];
        requirements_met: string[];
        requirements_missing: string[];
    } | null;
    alertLabels: Record<string, string>;
};

const providerLabel = (p: string) => ({ code: 'solo código', manual: 'corrección manual', claude: 'Claude', openai: 'OpenAI' })[p] ?? p;

export default function VacancyShow({ vacancy: v, evaluation: e, alertLabels }: Props) {
    const graded = (k: string) => e?.criteria.find((c) => c.key === k)?.grade ?? 2;

    return (
        <BtLayout>
            <Head title={v.title} />

            <Link href="/vacantes" className="bt-kicker mb-4 inline-block hover:underline">
                ← Vacantes
            </Link>

            {/* Encabezado con el botón siempre a la vista */}
            <section className="bt-glass bt-glass-strong bt-rise z-10 mb-6 flex flex-wrap items-center gap-4 p-4 sm:sticky sm:top-24 sm:flex-nowrap sm:p-5">
                <div className="flex flex-col items-center">
                    <span className="bt-score size-16 text-xl">{score(v.score)}</span>
                    {!v.complete && (
                        <span className="mt-1 font-mono text-[0.6rem] text-[var(--color-ash-500)]">de {score(v.max_possible)} posibles</span>
                    )}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="bt-kicker">{v.company ?? 'Empresa no informada'}</p>
                    <h1 className="bt-title text-2xl leading-tight font-extrabold text-[var(--color-wine-900)] sm:text-3xl dark:text-[var(--color-blush-100)]">
                        {v.title}
                    </h1>
                    {v.decision_label && <span className={`bt-chip mt-2 ${decisionTone[v.decision ?? ''] ?? ''}`}>{v.decision_label}</span>}
                </div>
                <a href={v.url} target="_blank" rel="noreferrer" className="bt-btn w-full justify-center whitespace-nowrap sm:w-auto">
                    Abrir y postularme ↗
                </a>
            </section>

            {v.duplicate_of && (
                <p className="bt-glass mb-6 p-4 text-sm">
                    Esta vacante también llegó por otra fuente y se agrupó con{' '}
                    <Link className="font-semibold underline" href={`/vacantes/${v.duplicate_of.id}`}>
                        {v.duplicate_of.title}
                    </Link>
                    .
                </p>
            )}

            <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                <div className="space-y-6">
                    {/* Datos clave */}
                    <section className="bt-glass bt-rise grid gap-x-6 gap-y-3 p-5 sm:grid-cols-2" style={{ ['--i' as string]: 1 }}>
                        <Fact label="Salario" value={v.salary_text ? `${v.salary_text} (${cop(v.salary_cop_month)})` : cop(v.salary_cop_month)} />
                        <Fact label="Modalidad" value={`${modeLabel(v.work_mode)}${v.location && v.location.toLowerCase() !== modeLabel(v.work_mode).toLowerCase() ? ` · ${v.location}` : ''}`} />
                        <Fact label="Países" value={v.country_restriction.length ? v.country_restriction.join(', ') : 'Sin restricción conocida'} />
                        <Fact label="Publicada" value={shortDate(v.published_at) ?? 'Sin fecha'} />
                    </section>

                    {!v.passed_filters && v.discard_reason && (
                        <section className="bt-glass border-[var(--color-wine-700)] p-5">
                            <p className="bt-kicker">Descartada por filtros</p>
                            <p className="mt-1 text-sm">{v.discard_reason}</p>
                        </section>
                    )}

                    {/* Desglose A–F */}
                    {e && (
                        <section className="bt-glass bt-rise p-5" style={{ ['--i' as string]: 2 }} aria-labelledby="desglose">
                            <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                                <h2 id="desglose" className="bt-title text-2xl font-extrabold">
                                    Por qué este puntaje
                                </h2>
                                <span className="bt-kicker">
                                    {providerLabel(e.provider)}
                                    {e.model && e.provider !== 'manual' ? ` · ${e.model}` : ''}
                                </span>
                            </div>
                            {e.error && <p className="mb-3 text-sm text-red-800">La IA no pudo evaluarla: {e.error}</p>}
                            <ul className="space-y-4">
                                {e.criteria.map((c, i) => (
                                    <li key={c.key}>
                                        <div className="mb-1 flex items-baseline justify-between gap-2 text-sm">
                                            <span>
                                                <span className="font-mono font-bold">{c.key}</span> {c.label}
                                                {c.grade != null && <span className="text-[var(--color-ash-500)]"> · nota {c.grade}/4</span>}
                                            </span>
                                            <span className="font-mono text-xs">
                                                {c.points == null ? '—' : score(c.points)} / {c.weight}
                                            </span>
                                        </div>
                                        <div className="bt-meter" style={{ ['--i' as string]: i }}>
                                            <span style={{ width: `${c.points == null ? 0 : (c.points / c.weight) * 100}%` }} />
                                        </div>
                                        <p className="mt-1 text-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                                            {c.evidence ?? (c.grade == null ? 'Pendiente: la IA aún no la ha leído.' : 'Sin evidencia.')}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                            {e.salary_assumed && (
                                <p className="mt-4 text-xs text-[var(--color-ash-500)]">
                                    El salario no se publica: el criterio A se puntúa con el mínimo.
                                </p>
                            )}
                        </section>
                    )}

                    {/* Requisitos */}
                    {e && (e.requirements_met.length > 0 || e.requirements_missing.length > 0) && (
                        <section className="bt-rise grid gap-4 sm:grid-cols-2" style={{ ['--i' as string]: 3 }}>
                            <Reqs title="Cumples" items={e.requirements_met} mark="✓" />
                            <Reqs title="Te faltan" items={e.requirements_missing} mark="✗" />
                        </section>
                    )}

                    {/* Descripción */}
                    <section className="bt-glass p-5">
                        <h2 className="bt-title mb-2 text-2xl font-extrabold">Descripción</h2>
                        {v.description ? (
                            <p className="text-sm leading-relaxed whitespace-pre-line">{v.description}</p>
                        ) : (
                            <p className="text-sm text-[var(--color-ash-500)]">La fuente no trajo la descripción.</p>
                        )}
                        {(v.partial || !v.description) && <PasteDescription id={v.id} />}
                    </section>
                </div>

                <aside className="space-y-6">
                    {v.alerts.length > 0 && (
                        <section className="bt-glass p-5">
                            <p className="bt-kicker mb-2">Alertas</p>
                            <div className="flex flex-wrap gap-1.5">
                                {v.alerts.map((a) => (
                                    <span key={a} className="bt-chip bt-chip-warn">
                                        {alertLabels[a] ?? a}
                                    </span>
                                ))}
                            </div>
                        </section>
                    )}

                    <section className="bt-glass p-5">
                        <p className="bt-kicker mb-2">Dónde está publicada</p>
                        <ul className="space-y-2 text-sm">
                            {v.links.map((l) => (
                                <li key={l.url}>
                                    <a href={l.url} target="_blank" rel="noreferrer" className="flex justify-between gap-2 hover:underline">
                                        <span>{l.source ?? 'Fuente'}</span>
                                        <span aria-hidden="true">↗</span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </section>

                    {e && v.passed_filters && (
                        <GradesForm
                            id={v.id}
                            initial={{ role: graded('B'), level: graded('C'), growth: graded('D') }}
                            isManual={e.provider === 'manual'}
                        />
                    )}
                </aside>
            </div>
        </BtLayout>
    );
}

function Fact({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="bt-kicker">{label}</p>
            <p className="text-sm font-medium">{value}</p>
        </div>
    );
}

function Reqs({ title, items, mark }: { title: string; items: string[]; mark: string }) {
    return (
        <div className="bt-glass p-5">
            <p className="bt-kicker mb-2">{title}</p>
            {items.length ? (
                <ul className="space-y-1 text-sm">
                    {items.map((r) => (
                        <li key={r} className="flex gap-2">
                            <span aria-hidden="true" className="font-mono font-bold text-[var(--color-wine-700)] dark:text-[var(--color-blush-300)]">
                                {mark}
                            </span>
                            {r}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-[var(--color-ash-500)]">Nada.</p>
            )}
        </div>
    );
}

const GRADE_FIELDS = [
    { key: 'role', label: 'B · Rol y tecnologías' },
    { key: 'level', label: 'C · Nivel junior' },
    { key: 'growth', label: 'D · Experiencia y crecimiento' },
] as const;

function GradesForm({ id, initial, isManual }: { id: number; initial: { role: number; level: number; growth: number }; isManual: boolean }) {
    const { data, setData, put, processing, errors } = useForm({ ...initial, note: '' });
    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        put(`/vacantes/${id}/notas`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="bt-glass p-5" aria-labelledby="corregir">
            <h2 id="corregir" className="bt-title text-xl font-extrabold">
                ¿La IA se equivocó?
            </h2>
            <p className="mb-3 text-xs text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                {isManual ? 'Ya corregiste esta vacante. Puedes ajustarla otra vez.' : 'Corrige las notas (0 a 4). La IA no volverá a cambiarlas.'}
            </p>
            {GRADE_FIELDS.map((f) => (
                <fieldset key={f.key} className="mb-3">
                    <legend className="mb-1 text-sm">{f.label}</legend>
                    <div className="flex gap-1.5">
                        {[0, 1, 2, 3, 4].map((n) => (
                            <label key={n}>
                                <input type="radio" className="sr-only" name={f.key} checked={data[f.key] === n} onChange={() => setData(f.key, n)} />
                                <span className="bt-grade">{n}</span>
                            </label>
                        ))}
                    </div>
                    {errors[f.key] && <p className="text-xs text-red-800">{errors[f.key]}</p>}
                </fieldset>
            ))}
            <label className="mb-3 grid gap-1">
                <span className="bt-kicker">Nota (opcional)</span>
                <input className="bt-input" maxLength={200} value={data.note} onChange={(ev) => setData('note', ev.target.value)} />
            </label>
            <button type="submit" className="bt-btn w-full justify-center" disabled={processing}>
                Guardar y recalcular
            </button>
        </form>
    );
}

function PasteDescription({ id }: { id: number }) {
    const { data, setData, put, processing, errors, reset } = useForm({ description: '' });
    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        put(`/vacantes/${id}/descripcion`, { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="mt-4 border-t border-dashed border-[var(--ink)]/30 pt-4">
            <label className="grid gap-1">
                <span className="bt-kicker">Pegar descripción</span>
                <span className="text-xs text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                    Llegó con poca información. Abre la oferta, copia el texto y pégalo aquí para evaluarla completa.
                </span>
                <textarea
                    className="bt-input min-h-32"
                    value={data.description}
                    onChange={(ev) => setData('description', ev.target.value)}
                    placeholder="Responsabilidades, requisitos, beneficios…"
                />
            </label>
            {errors.description && <p className="mt-1 text-xs text-red-800">{errors.description}</p>}
            <button type="submit" className="bt-btn mt-3" disabled={processing || data.description.trim().length < 80}>
                Guardar y evaluar
            </button>
        </form>
    );
}
