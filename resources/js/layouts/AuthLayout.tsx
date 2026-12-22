import type { PropsWithChildren } from 'react';
import LoginForm from '../pages/auth/partials/LoginForm';
import RegisterForm from '../pages/auth/partials/RegisterForm';

export default function AuthLayout({ mode, children }: PropsWithChildren<{ mode: 'login' | 'register' }>) {
    const isLogin = mode === 'login';
    return (
        <div className="min-h-dvh bg-zinc-950 px-4 py-8 sm:px-8">
            <div className="mx-auto grid min-h-[calc(100dvh-4rem)] max-w-5xl items-center gap-8 md:grid-cols-[1fr_1fr] md:gap-16">
                <div className="md:pb-28">
                    <div className="mb-8 flex items-center gap-3 text-lg font-semibold text-white">
                        <span className="ledger-brandmark"><svg viewBox="0 0 24 24" className="h-5 w-5" stroke="currentColor" strokeWidth="1.8" fill="none" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3"/></svg></span>
                        SubManager
                    </div>
                    <h1 className="max-w-md text-3xl font-semibold leading-tight tracking-tight text-white sm:text-5xl">Suas assinaturas, em dia.</h1>
                    <p className="mt-4 max-w-md text-base leading-relaxed text-zinc-300">Acompanhe suas cobranças recorrentes, organize vencimentos e mantenha seus gastos à vista.</p>
                    <div className="mt-8 hidden max-w-sm border-y border-white/10 py-4 md:block">
                        <p className="text-sm font-medium text-emerald-200">Controle de assinaturas</p>
                        <p className="mt-1 text-sm text-zinc-400">Uma visão clara dos seus compromissos mensais.</p>
                    </div>
                </div>
                <div className="ledger-panel p-5 sm:p-9">{isLogin ? <LoginForm /> : <RegisterForm />}</div>
            </div>
            {children}
        </div>
    );
}
