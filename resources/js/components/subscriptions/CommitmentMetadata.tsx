import FormFieldError from '@/components/ui/FormFieldError';

export type CommitmentKind = 'fixed' | 'variable' | 'installment' | 'contract';
export const commitmentLabels: Record<CommitmentKind, string> = {
    fixed: 'Recorrente (valor fixo)',
    variable: 'Recorrente (valor variável)',
    installment: 'Parcelado',
    contract: 'Contrato',
};
export const deadlineFields = [
    ['trial_ends_on', 'Fim do teste grátis'],
    ['renewal_review_on', 'Revisar renovação em'],
    ['cancellation_deadline_on', 'Prazo de cancelamento'],
] as const;
export type Metadata = {
    commitment_kind: CommitmentKind;
    installment_count: string;
    trial_ends_on: string;
    renewal_review_on: string;
    cancellation_deadline_on: string;
};
export const defaultMetadata: Metadata = { commitment_kind: 'fixed', installment_count: '', trial_ends_on: '', renewal_review_on: '', cancellation_deadline_on: '' };
export const fieldClass = 'h-11 w-full rounded-lg bg-zinc-800 px-3 text-white ring-1 ring-white/10';

export default function CommitmentMetadata({ prefix, value, errors, onChange }: { prefix: string; value: Metadata; errors: Partial<Record<keyof Metadata, string>>; onChange: (values: Partial<Metadata>) => void }) {
    function errorFor(key: keyof Metadata) {
        return <FormFieldError id={`${prefix}-error-${key}`} message={errors[key]} />;
    }
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div className="sm:col-span-2">
                <label htmlFor={`${prefix}-commitment_kind`} className="mb-2 block text-sm font-medium">Tipo de compromisso</label>
                <select id={`${prefix}-commitment_kind`} className={fieldClass} value={value.commitment_kind} aria-invalid={!!errors.commitment_kind} aria-describedby={errors.commitment_kind ? `${prefix}-error-commitment_kind` : undefined} onChange={(event) => {
                    const kind = event.target.value as CommitmentKind;
                    onChange({ commitment_kind: kind, ...(kind === 'installment' ? {} : { installment_count: '' }) });
                }}>
                    {Object.entries(commitmentLabels).map(([kind, label]) => <option key={kind} value={kind}>{label}</option>)}
                </select>{errorFor('commitment_kind')}{value.commitment_kind !== 'installment' && errorFor('installment_count')}
                <p className="mt-2 text-xs text-zinc-400">Valores variáveis são estimativas até você registrar o valor realmente pago.</p>
            </div>
            {value.commitment_kind === 'installment' && <div className="sm:col-span-2">
                <label htmlFor={`${prefix}-installment_count`} className="mb-2 block text-sm font-medium">Quantidade total de parcelas</label>
                <input id={`${prefix}-installment_count`} className={fieldClass} required type="number" min="1" max="600" step="1" value={value.installment_count} onChange={(event) => onChange({ installment_count: event.target.value })} aria-invalid={!!errors.installment_count} aria-describedby={errors.installment_count ? `${prefix}-error-installment_count` : undefined} />
                {errorFor('installment_count')}
                <p className="mt-1 text-xs text-zinc-400">Quantidade não pode mudar depois de cobranças geradas.</p>
            </div>}
            <div className="sm:col-span-2 mt-2">
                <h3 className="text-sm font-semibold">Prazos para decisão (opcionais)</h3>
                <p className="mt-1 text-xs leading-relaxed text-zinc-400">Use as datas que você verificou no serviço ou contrato. Lembretes não cancelam, renovam nem confirmam nada automaticamente.</p>
            </div>
            {deadlineFields.map(([key, label]) => <div key={key}>
                <label htmlFor={`${prefix}-${key}`} className="mb-2 block text-sm font-medium">{label}</label>
                <input type="date" id={`${prefix}-${key}`} className={fieldClass} value={value[key]} onChange={(event) => onChange({ [key]: event.target.value })} aria-invalid={!!errors[key]} aria-describedby={errors[key] ? `${prefix}-error-${key}` : undefined} />{errorFor(key)}
            </div>)}
        </div>
    );
}
