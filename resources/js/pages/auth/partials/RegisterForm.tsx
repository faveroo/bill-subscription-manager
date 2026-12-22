import { useForm, Link } from "@inertiajs/react";


export default function RegisterForm() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: ''
    });


    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post('/register');
    }

    return () => {
            window.clearTimeout(timeoutId);
        };
    }, [hasErrors, errorKey, clearErrors]);

    return (
        <form onSubmit={handleSubmit} className="flex flex-col gap-4 w-full">
            <h2 className="text-3xl font-bold text-white mb-2 text-center md:text-left">Criar conta</h2>
            
            <input
                type="text"
                value={data.name}
                onChange={e => setData('name', e.target.value)}
                autoComplete="name"
                aria-label="Nome"
                placeholder="Nome"
                className={`bg-zinc-800 text-white rounded-md px-4 py-3 focus:outline-none focus:ring-2 focus:ring-stone-500 transition-colors ${errors.name ? 'ring-2 ring-red-500' : ''}`}
            />
            <input
                type="email"
                value={data.email}
                onChange={e => setData('email', e.target.value)}
                autoComplete="email"
                aria-label="E-mail"
                placeholder="E-mail"
                className={`bg-zinc-800 text-white rounded-md px-4 py-3 focus:outline-none focus:ring-2 focus:ring-stone-500 transition-colors ${errors.email ? 'ring-2 ring-red-500' : ''}`}
            />

            <input
                type="password"
                value={data.password}
                onChange={e => setData('password', e.target.value)}
                autoComplete="new-password"
                aria-label="Senha"
                placeholder="Senha"
                className={`bg-zinc-800 text-white rounded-md px-4 py-3 focus:outline-none focus:ring-2 focus:ring-stone-500 transition-colors ${errors.password ? 'ring-2 ring-red-500' : ''}`}
            />

            <input
                type="password"
                value={data.password_confirmation}
                onChange={e => setData('password_confirmation', e.target.value)}
                autoComplete="new-password"
                aria-label="Confirmar senha"
                placeholder="Confirmar senha"
                className={`bg-zinc-800 text-white rounded-md px-4 py-3 focus:outline-none focus:ring-2 focus:ring-stone-500 transition-colors ${errors.password_confirmation ? 'ring-2 ring-red-500' : ''}`}
            />

            <button
                type="submit"
                disabled={processing}
                className="ledger-primary w-full mt-2 disabled:opacity-50 disabled:cursor-not-allowed"
            >
                Cadastrar
            </button>

            <div className="mt-2">
                {Object.values(errors).length > 0 && (
                    <div role="alert" className="text-rose-200 text-sm mt-1 space-y-1">
                        {Object.values(errors).map((error, index) => (
                            <p key={index}>{error}</p>
                        ))}
                    </div>
                )}
            </div>

            <div className="mt-4 text-center">
                <Link href="/" className="text-sm text-zinc-400 hover:text-white transition-colors">
                    Já possui conta? Faça login
                </Link>
            </div>
        </form>
    );
}
