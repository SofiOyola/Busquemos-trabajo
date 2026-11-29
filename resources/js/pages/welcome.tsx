import { BtLogo } from '@/components/bt/bt-layout';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Bienvenida" />
            <main className="flex min-h-screen items-center justify-center p-4">
                <section className="bt-glass bt-rise w-full max-w-xl p-8 text-center sm:p-12">
                    <BtLogo className="mx-auto mb-4 size-16 transition-transform duration-500 hover:rotate-[-18deg]" />
                    <p className="bt-kicker">Agente personal de búsqueda de empleo</p>
                    <h1 className="bt-title mt-2 text-5xl font-extrabold text-[var(--color-wine-900)] sm:text-6xl dark:text-[var(--color-blush-100)]">
                        Busquemos trabajo<span className="text-[var(--color-wine-400)]">.</span>
                    </h1>
                    <p className="mx-auto mt-4 max-w-sm text-[var(--color-ash-700)] dark:text-[var(--color-ash-300)]">
                        Vacantes de fuentes permitidas, filtradas y puntuadas con mi propia metodología. Postular siempre lo hago yo.
                    </p>
                    <div className="mt-8 flex justify-center gap-3">
                        {auth.user ? (
                            <Link href={route('dashboard')} className="bt-btn">
                                Ir al inicio →
                            </Link>
                        ) : (
                            <Link href={route('login')} className="bt-btn">
                                Iniciar sesión
                            </Link>
                        )}
                    </div>
                </section>
            </main>
        </>
    );
}
