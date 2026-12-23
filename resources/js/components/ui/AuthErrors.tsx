export default function AuthErrors({ errors }: { errors: string[] }) {
    return (
        <div className="mt-2">
            {errors.length > 0 && (
                <div role="alert" className="text-rose-200 text-sm mt-1 space-y-1">
                    {errors.map((error, index) => <p key={index}>{error}</p>)}
                </div>
            )}
        </div>
    );
}
