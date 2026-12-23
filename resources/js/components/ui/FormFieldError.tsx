type FormFieldErrorProps = { id?: string; message?: string; className?: string };

export default function FormFieldError({ id, message, className = 'mt-2 text-sm text-rose-200' }: FormFieldErrorProps) {
    if (!message) return null;

    return <p id={id} className={className} role="alert">{message}</p>;
}
