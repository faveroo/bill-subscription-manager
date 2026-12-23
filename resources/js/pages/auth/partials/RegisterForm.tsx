import { useForm, Link } from "@inertiajs/react";
import AuthInput from "@/components/ui/AuthInput";
import AuthErrors from "@/components/ui/AuthErrors";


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


    return (
        <form onSubmit={handleSubmit} className="flex flex-col gap-4 w-full">
            <h2 className="text-3xl font-bold text-white mb-2 text-center md:text-left">Criar conta</h2>
            
            <AuthInput
                type="text"
                value={data.name}
                onChange={e => setData('name', e.target.value)}
                autoComplete="name"
                aria-label="Nome"
                placeholder="Nome"
                error={errors.name}
            />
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
                autoComplete="new-password"
                aria-label="Senha"
                placeholder="Senha"
                error={errors.password}
            />

            <AuthInput
                type="password"
                value={data.password_confirmation}
                onChange={e => setData('password_confirmation', e.target.value)}
                autoComplete="new-password"
                aria-label="Confirmar senha"
                placeholder="Confirmar senha"
                error={errors.password_confirmation}
            />

            <button
                type="submit"
                disabled={processing}
                className="ledger-primary w-full mt-2 disabled:opacity-50 disabled:cursor-not-allowed"
            >
                Cadastrar
            </button>

            <AuthErrors errors={Object.values(errors).filter((error): error is string => typeof error === 'string')} />

            <div className="mt-4 text-center">
                <Link href="/" className="text-sm text-zinc-400 hover:text-white transition-colors">
                    Já possui conta? Faça login
                </Link>
            </div>
        </form>
    );
}
