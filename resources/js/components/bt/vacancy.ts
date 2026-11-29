export type WorkMode = 'remote' | 'hybrid' | 'onsite' | null;

export type VacancyCard = {
    id: number;
    title: string;
    company: string | null;
    source: string | null;
    url: string;
    links: { source: string | null; url: string }[];
    work_mode: WorkMode;
    location: string | null;
    salary_text: string | null;
    salary_cop_month: number | null;
    published_at: string | null;
    first_seen_at: string | null;
    score: number | null;
    max_possible: number | null;
    complete: boolean;
    decision: 'apply_now' | 'apply' | 'maybe' | 'skip' | null;
    decision_label: string | null;
    grades: { role: number | null; level: number | null; growth: number | null } | null;
    alerts: string[];
    discard_reason: string | null;
};

export type Option = { value: string; label: string };

export const cop = (n: number | null) =>
    n == null ? 'Salario no informado' : `${new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 }).format(n)} COP/mes`;

export const modeLabel = (m: WorkMode) => (m ? { remote: 'Remoto', hybrid: 'Híbrido', onsite: 'Presencial' }[m] : 'Modalidad sin dato');

export const score = (n: number | null) => (n == null ? '—' : new Intl.NumberFormat('es-CO', { maximumFractionDigits: 1 }).format(n));

export const shortDate = (iso: string | null) =>
    iso ? new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short', timeZone: 'America/Bogota' }).format(new Date(iso)) : null;

/** Color del sello según la decisión de la metodología. */
export const decisionTone: Record<string, string> = {
    apply_now: 'bg-[var(--color-wine-800)] text-[var(--color-blush-50)]',
    apply: 'bg-[var(--color-blush-300)] text-[var(--color-wine-900)]',
    maybe: 'bg-[var(--color-ash-100)] text-[var(--color-ash-900)]',
    skip: 'bg-transparent text-[var(--color-ash-500)] line-through decoration-1',
};
