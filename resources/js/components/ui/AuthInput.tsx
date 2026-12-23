import type { ComponentPropsWithoutRef } from 'react';

type AuthInputProps = ComponentPropsWithoutRef<'input'> & { error?: string };

export default function AuthInput({ error, ...props }: AuthInputProps) {
    return <input {...props} aria-invalid={!!error} className={`bg-zinc-800 text-white rounded-md px-4 py-3 focus:outline-none focus:ring-2 focus:ring-stone-500 transition-colors ${error ? 'ring-2 ring-red-500' : ''}`} />;
}
