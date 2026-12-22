import { useForm, Link } from "@inertiajs/react";


export default function LoginForm() {
    const { data, setData, post, processing, reset, errors } = useForm({
        email: '',
        password: '',
        error: ''
    });


    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post('/login', {
            onError: () => {
                reset('password');
            }
        });
    }

    return () => {
            window.clearTimeout(timeoutId);
        };
    }, [hasErrors, errorKey, clearErrors]);

    return (
        <form onSubmit={handleSubmit} className="flex flex-col gap-4 w-full">
            <h2 className="text-3xl font-bold text-white mb-2 text-center md:text-left">Acessar conta</h2>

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
                autoComplete="current-password"
                aria-label="Senha"
                placeholder="Senha"
                className={`bg-zinc-800 text-white rounded-md px-4 py-3 focus:outline-none focus:ring-2 focus:ring-stone-500 transition-colors ${errors.password ? 'ring-2 ring-red-500' : ''}`}
            />

            <button
                type="submit"
                disabled={processing}
                className="ledger-primary w-full mt-2"
            >
                Entrar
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



            <div className="text-center">
                <Link href="/register" className="text-sm text-zinc-400 hover:text-white transition-colors">
                    Não possui conta? Cadastre-se
                </Link>
            </div>
        </form>
    );
}
