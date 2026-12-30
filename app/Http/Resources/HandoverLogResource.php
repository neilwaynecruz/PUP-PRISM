<?php

namespace App\Http\Resources;

use App\Models\HandoverLog;
use Illuminate\Http\Request;

/**
 * @mixin HandoverLog
 *
 * @property HandoverLog $resource
 */
class HandoverLogResource extends InertiaJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canMarkReturned = (bool) ($this->resource->getAttribute('can_mark_returned') ?? false);

        return [
            'id' => (int) $this->id,
            'status' => $this->resource->status(),
            'handover_mode' => $this->handover_mode,
            'proof_type' => $this->proof_type,
            'proof_label' => $this->resource->proofLabel(),
            'tag_code' => $this->relationLoaded('asset') ? $this->asset?->tag_code : null,
            'asset_name' => $this->assetName(),
            'to' => $this->relationLoaded('toUser') && $this->toUser
                ? (new UserResource($this->toUser))->resolve($request)
                : null,
            'from_user' => $this->relationLoaded('fromUser') && $this->fromUser
                ? (new UserResource($this->fromUser))->resolve($request)
                : null,
            'to_user' => $this->relationLoaded('toUser') && $this->toUser
                ? (new UserResource($this->toUser))->resolve($request)
                : null,
            'is_manual_recipient' => $this->resource->isManualRecipient(),
            'recipient_name' => $this->recipient_name,
            'recipient_department' => $this->recipient_department,
            'recipient_position' => $this->recipient_position,
            'recipient_email' => $this->recipient_email,
            'recipient_display_name' => $this->resource->recipientDisplayName(),
            'recipient_display_email' => $this->resource->recipientDisplayEmail(),
            'recipient_display_position' => $this->resource->recipientDisplayPosition(),
            'recipient_display_department' => $this->resource->recipientDisplayDepartment(),
            'initiated_by' => $this->relationLoaded('initiatedBy') ? $this->initiatedBy?->name : null,
            'from_position' => $this->positionSummary('fromPosition'),
            'to_position' => $this->positionSummary('toPosition'),
            'initiated_at' => $this->initiated_at->toIso8601String(),
            'last_sent_at' => $this->last_sent_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->relationLoaded('cancelledBy') ? $this->cancelledBy?->name : null,
            'cancellation_reason' => $this->cancellation_reason,
            'returned_at' => $this->returned_at?->toIso8601String(),
            'returned_by' => $this->relationLoaded('returnedBy') ? $this->returnedBy?->name : null,
            'return_condition' => $this->return_condition,
            'return_condition_label' => $this->resource->returnConditionLabel(),
            'return_notes' => $this->return_notes,
            'is_active' => $this->resource->isActive(),
            'can_mark_returned' => $canMarkReturned,
            'notes' => $this->notes,
        ];
    }

    private function assetName(): ?string
    {
        if (! $this->relationLoaded('asset') || ! $this->asset) {
            return null;
        }

        return $this->asset->relationLoaded('product')
            ? $this->asset->product?->name
            : null;
    }

    /**
     * @return array{title: string, code: string, department: string|null}|null
     */
    private function positionSummary(string $relation): ?array
    {
        if (! $this->relationLoaded($relation) || ! $this->{$relation}) {
            return null;
        }

        return [
            'title' => $this->{$relation}->title,
            'code' => $this->{$relation}->code,
            'department' => $this->{$relation}->relationLoaded('department')
                ? $this->{$relation}->department?->name
                : null,
        ];
    }
}
