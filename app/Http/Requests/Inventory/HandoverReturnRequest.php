<?php

namespace App\Http\Requests\Inventory;

use App\Models\HandoverLog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandoverReturnRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['Admin', 'Property Custodian']) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'return_condition' => [
                'required',
                'string',
                Rule::in([
                    HandoverLog::RETURN_CONDITION_GOOD,
                    HandoverLog::RETURN_CONDITION_UNUSABLE,
                ]),
            ],
            'return_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'return_condition.in' => __('Choose whether the returned item is in good condition or needs repair.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $condition = $this->filled('return_condition')
            ? trim((string) $this->input('return_condition'))
            : HandoverLog::RETURN_CONDITION_GOOD;

        $notes = $this->has('return_notes')
            ? trim((string) $this->input('return_notes'))
            : null;

        $this->merge([
            'return_condition' => $condition,
            'return_notes' => $notes !== '' ? $notes : null,
        ]);
    }
}
