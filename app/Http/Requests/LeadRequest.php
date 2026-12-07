<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

abstract class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        // O acesso é controlado pelo middleware api.key
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['name', 'email', 'phone', 'company', 'source', 'status', 'notes'] as $field) {
            if (is_string($value = $this->input($field))) {
                $value = Text::clean($value, $field === 'notes');
                $clean[$field] = $value === '' ? null : $value;
            }
        }

        $this->merge($clean);
    }

    /**
     * E-mail único sem diferenciar maiúsculas, desconsiderando leads removidos.
     */
    protected function uniqueEmail(?Lead $current = null): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($current) {
            $email = mb_strtolower($value);

            if ($current && mb_strtolower($current->email) === $email) {
                return;
            }

            if (Lead::whereRaw('lower(email) = ?', [$email])->exists()) {
                $fail(__('validation.unique', ['attribute' => $attribute]));
            }
        };
    }
}
