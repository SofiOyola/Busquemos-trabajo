import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

const nav = [
    { label: 'Inicio', href: '/dashboard', ready: true },
    { label: 'Vacantes', href: '/vacantes', ready: true },
    { label: 'Mis postulaciones', href: '#', ready: false },
];

export function BtLogo({ className = '' }: { className?: string }) {
    // Lupa con un "sello" retro: buscar + puntaje
    return (
        <svg viewBox="0 0 40 40" className={className} aria-hidden="true">
            <circle cx="17" cy="17" r="11" fill="var(--color-blush-100)" stroke="var(--ink)" strokeWidth="2.5" />
            <circle cx="17" cy="17" r="5.5" fill="var(--color-wine-800)" />
            <path d="M25.5 25.5 L35 35" stroke="var(--ink)" strokeWidth="4.5" strokeLinecap="round" />
        </svg>
    );
}

export default function BtLayout({ children }: { children: ReactNode }) {
    const { auth, flash } = usePage<SharedData & { flash?: { success?: string | null; error?: string | null } }>().props;
    const current = typeof window !== 'undefined' ? window.location.pathname : '';
    const isCurrent = (href: string) => current === href || (href !== '/dashboard' && current.startsWith(href + '/'));

    return (
        <div className="min-h-screen">
            <header className="sticky top-0 z-20 px-3 pt-3 sm:px-6">
                <div className="bt-glass bt-glass-strong mx-auto flex max-w-6xl items-center gap-3 px-3 py-2 sm:px-5">
                    <Link href="/dashboard" className="flex items-center gap-2">
                        <BtLogo className="size-8 transition-transform duration-300 hover:-rotate-12" />
                        <span className="bt-title text-lg font-extrabold text-[var(--color-wine-900)] dark:text-[var(--color-blush-100)]">
                            Busquemos trabajo
                        </span>
                    </Link>
                    <nav className="ml-auto hidden items-center gap-1 md:flex">
                        {nav.map((item) =>
                            item.ready ? (
                                <Link
                                    key={item.label}
                                    href={item.href}
                                    className={`rounded-full px-3 py-1.5 font-mono text-xs tracking-wider uppercase transition-colors hover:bg-[var(--color-blush-200)] ${
                                        isCurrent(item.href)
                                            ? 'bg-[var(--color-wine-800)] text-[var(--color-blush-50)] hover:bg-[var(--color-wine-700)]'
                                            : ''
                                    }`}
                                >
                                    {item.label}
                                </Link>
                            ) : (
                                <span
                                    key={item.label}
                                    title="Llega en las próximas semanas"
                                    className="cursor-not-allowed rounded-full px-3 py-1.5 font-mono text-xs tracking-wider text-[var(--color-ash-500)] uppercase"
                                >
                                    {item.label}
                                </span>
                            ),
                        )}
                    </nav>
                    <div className="ml-auto flex items-center gap-2 md:ml-2">
                        <Link href={route('profile.edit')} className="bt-chip hover:bg-[var(--color-blush-200)]">
                            {auth.user.name.split(' ')[0]}
                        </Link>
                        <Link href={route('logout')} method="post" as="button" className="bt-chip cursor-pointer hover:bg-[var(--color-blush-200)]">
                            Salir
                        </Link>
                    </div>
                </div>
                {/* En celular la navegación va en una segunda fila */}
                <nav className="mx-auto mt-2 flex max-w-6xl gap-1 overflow-x-auto md:hidden">
                    {nav
                        .filter((item) => item.ready)
                        .map((item) => (
                            <Link
                                key={item.label}
                                href={item.href}
                                className={`bt-chip shrink-0 px-3 py-1 font-mono text-xs uppercase ${
                                    isCurrent(item.href) ? 'bg-[var(--color-wine-800)] text-[var(--color-blush-50)]' : 'bg-[var(--glass-strong)]'
                                }`}
                            >
                                {item.label}
                            </Link>
                        ))}
                </nav>
            </header>
            {(flash?.success || flash?.error) && (
                <div className="pointer-events-none fixed inset-x-0 top-20 z-30 flex justify-center px-3" role="status" aria-live="polite">
                    <p
                        key={flash.success ?? flash.error}
                        className={`bt-toast bt-glass bt-glass-strong px-4 py-2 text-sm font-semibold ${flash.error ? 'text-red-900' : ''}`}
                    >
                        {flash.error ?? flash.success}
                    </p>
                </div>
            )}
            <main className="mx-auto max-w-6xl px-3 py-6 sm:px-6">{children}</main>
        </div>
    );
}
