<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class ReverseReviewedImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        abort_unless($this->isJson(), 415);
        $input = $this->json()->all();
        if (array_keys($input) !== ['confirm'] || $input['confirm'] !== true || $this->allFiles() !== []) {
            throw ValidationException::withMessages(['confirm' => 'Confirme explicitamente a reversão do lote.']);
        }
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return ['confirm' => ['required', 'boolean']];
    }
}
