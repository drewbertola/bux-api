<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the v1 create/update requests. POST and PUT need the full set of
 * required fields; PATCH may send any subset, so every rule becomes "sometimes".
 */
abstract class ResourceRequest extends FormRequest
{
    /** @return array<string, mixed> The rules for a full create or replace. */
    abstract protected function fullRules(): array;

    /** @return array<string, string> */
    protected function fieldMessages(): array
    {
        return [];
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = $this->fullRules();

        if (! $this->isMethod('PATCH')) {
            return $rules;
        }

        return array_map(
            fn ($rule) => array_merge(['sometimes'], is_array($rule) ? $rule : explode('|', $rule)),
            $rules,
        );
    }

    public function messages(): array
    {
        return $this->fieldMessages();
    }
}
