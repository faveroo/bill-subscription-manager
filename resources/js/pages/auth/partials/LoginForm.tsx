import { useForm, Link } from "@inertiajs/react";
import AuthInput from "@/components/ui/AuthInput";
import AuthErrors from "@/components/ui/AuthErrors";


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


    return (
        <form onSubmit={handleSubmit} className="flex flex-col gap-4 w-full">
            <h2 className="text-3xl font-bold text-white mb-2 text-center md:text-left">Acessar conta</h2>

            <AuthInput
                type="email"
                value={data.email}
                onChange={e => setData('email', e.target.value)}
                autoComplete="email"
                aria-label="E-mail"
                placeholder="E-mail"
                error={errors.email}
            />

            <AuthInput
                type="password"
                value={data.password}
                onChange={e => setData('password', e.target.value)}
                autoComplete="current-password"
                aria-label="Senha"
                placeholder="Senha"
                error={errors.password}
            />

            <button
                type="submit"
                disabled={processing}
                className="ledger-primary w-full mt-2"
            >
                Entrar
            </button>

            <AuthErrors errors={Object.values(errors).filter((error): error is string => typeof error === 'string')} />



            <div className="text-center">
                <Link href="/register" className="text-sm text-zinc-400 hover:text-white transition-colors">
                    Não possui conta? Cadastre-se
                </Link>
            </div>
        </form>
    );
}
