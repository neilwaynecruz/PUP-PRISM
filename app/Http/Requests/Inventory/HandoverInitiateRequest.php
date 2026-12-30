<?php

namespace App\Http\Requests\Inventory;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\HandoverLog;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HandoverInitiateRequest extends FormRequest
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
        $isDirect = $this->input('handover_mode') === HandoverLog::MODE_DIRECT;
        $isManual = $this->input('recipient_type') === 'manual';

        return [
            'asset_tag_code' => ['required', 'string', 'max:64', 'exists:assets,tag_code'],
            'handover_mode' => ['required', 'string', Rule::in([HandoverLog::MODE_DIRECT, HandoverLog::MODE_REMOTE])],
            'recipient_type' => ['required', 'string', Rule::in(['account', 'manual'])],
            'to_user_id' => [
                Rule::requiredIf(! $isDirect || ! $isManual),
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'recipient_name' => [
                Rule::requiredIf($isDirect && $isManual),
                'nullable',
                'string',
                'max:255',
            ],
            'recipient_department' => ['nullable', 'string', 'max:255'],
            'recipient_position' => ['nullable', 'string', 'max:255'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'proof_type' => [
                'required',
                'string',
                Rule::in([
                    HandoverLog::PROOF_DIGITAL_SIGNATURE,
                    HandoverLog::PROOF_PAPER_FORM,
                    HandoverLog::PROOF_NONE,
                ]),
            ],
            'signature_png' => [
                Rule::requiredIf($isDirect && $this->input('proof_type') === HandoverLog::PROOF_DIGITAL_SIGNATURE),
                'nullable',
                'string',
            ],
            'send_receipt_email' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'asset_tag_code.exists' => __('No asset matches this asset tag. Check the label or search by asset name.'),
            'to_user_id.required' => __('Choose who will receive this asset.'),
            'recipient_name.required' => __('Enter the full name of the person receiving this asset.'),
            'recipient_email.email' => __('Enter a valid email address for the recipient, or leave the email field blank.'),
            'signature_png.required' => __('Please ask the recipient to sign in the signature box, or choose another proof option.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $mode = $this->filled('handover_mode')
            ? trim((string) $this->input('handover_mode'))
            : HandoverLog::MODE_REMOTE;

        $recipientType = $this->filled('recipient_type')
            ? trim((string) $this->input('recipient_type'))
            : 'account';

        $proofType = $this->filled('proof_type')
            ? trim((string) $this->input('proof_type'))
            : ($mode === HandoverLog::MODE_DIRECT ? HandoverLog::PROOF_NONE : HandoverLog::PROOF_DIGITAL_SIGNATURE);

        $merge = [
            'handover_mode' => $mode,
            'recipient_type' => $recipientType,
            'proof_type' => $proofType,
        ];

        if ($this->filled('asset_tag_code')) {
            $merge['asset_tag_code'] = trim((string) $this->input('asset_tag_code'));
        }

        foreach (['recipient_name', 'recipient_department', 'recipient_position', 'recipient_email'] as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));
                $merge[$field] = $value !== '' ? $value : null;
            }
        }

        if ($recipientType === 'manual') {
            $merge['to_user_id'] = null;
        }

        $this->merge($merge);
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $isDirect = $this->input('handover_mode') === HandoverLog::MODE_DIRECT;
                $isManual = $this->input('recipient_type') === 'manual';

                if (! $isDirect && $isManual) {
                    $validator->errors()->add(
                        'recipient_type',
                        __('Email approval requires an existing PRISM account. Switch to Direct Handover to enter a name manually.'),
                    );

                    return;
                }

                if ($isManual || $validator->errors()->has('to_user_id') || ! $this->filled('to_user_id')) {
                    return;
                }

                $recipient = User::query()
                    ->with('position:id,is_active')
                    ->select(['id', 'position_id', 'is_active'])
                    ->find($this->integer('to_user_id'));

                if ($recipient === null) {
                    return;
                }

                if (! $recipient->is_active) {
                    $validator->errors()->add('to_user_id', __('This recipient\'s account is inactive.'));

                    return;
                }

                if (! $isDirect && $recipient->position_id === null) {
                    $validator->errors()->add('to_user_id', __('This recipient needs an assigned position.'));

                    return;
                }

                if ($recipient->position !== null && ! $recipient->position->is_active) {
                    $validator->errors()->add('to_user_id', __('The recipient\'s position is inactive. Update their position before handing over assets.'));

                    return;
                }

                if ($validator->errors()->has('asset_tag_code') || $recipient->position_id === null) {
                    return;
                }

                $asset = Asset::query()
                    ->where('tag_code', (string) $this->input('asset_tag_code'))
                    ->first(['position_id', 'status']);

                if ($asset === null) {
                    return;
                }

                $samePosition = $asset->position_id !== null && (int) $asset->position_id === (int) $recipient->position_id;

                if ($samePosition && (! $isDirect || $asset->status === AssetStatus::CheckedOut)) {
                    $validator->errors()->add('to_user_id', __('This asset is already assigned to the recipient\'s position.'));
                }
            },
        ];
    }
}
