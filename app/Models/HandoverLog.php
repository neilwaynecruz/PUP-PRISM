<?php

namespace App\Models;

use App\Services\DashboardStatsCache;
use Database\Factories\HandoverLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $handover_mode
 * @property string $proof_type
 * @property string|null $recipient_name
 * @property string|null $recipient_department
 * @property string|null $recipient_position
 * @property string|null $recipient_email
 * @property string|null $cancellation_reason
 * @property string|null $return_condition
 * @property string|null $return_notes
 */
#[Fillable([
    'asset_id',
    'from_user_id',
    'to_user_id',
    'from_position_id',
    'to_position_id',
    'handover_mode',
    'proof_type',
    'recipient_name',
    'recipient_department',
    'recipient_position',
    'recipient_email',
    'notes',
])]
#[Hidden(['verification_token_hash', 'signature_png'])]
class HandoverLog extends Model
{
    /** @use HasFactory<HandoverLogFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => app(DashboardStatsCache::class)->invalidate());
        static::deleted(fn () => app(DashboardStatsCache::class)->invalidate());
    }

    public const MODE_DIRECT = 'direct';

    public const MODE_REMOTE = 'remote';

    public const PROOF_DIGITAL_SIGNATURE = 'digital_signature';

    public const PROOF_PAPER_FORM = 'paper_form';

    public const PROOF_NONE = 'none';

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_CANCELLED = 'cancelled';

    public const RETURN_CONDITION_GOOD = 'good';

    public const RETURN_CONDITION_UNUSABLE = 'unusable';

    /**
     * Handovers still waiting for the recipient to verify. Cancelled handovers no longer block the asset.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('verified_at')->whereNull('cancelled_at');
    }

    /**
     * Handovers that have been completed and are currently with the recipient (not yet returned).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('verified_at')
            ->whereNull('cancelled_at')
            ->whereNull('returned_at');
    }

    public function isPending(): bool
    {
        return $this->verified_at === null && $this->cancelled_at === null;
    }

    public function isActive(): bool
    {
        return $this->verified_at !== null
            && $this->cancelled_at === null
            && $this->returned_at === null;
    }

    public function isReturned(): bool
    {
        return $this->returned_at !== null;
    }

    public function isManualRecipient(): bool
    {
        return $this->to_user_id === null;
    }

    public function status(): string
    {
        return match (true) {
            $this->returned_at !== null => self::STATUS_RETURNED,
            $this->verified_at !== null => self::STATUS_VERIFIED,
            $this->cancelled_at !== null => self::STATUS_CANCELLED,
            default => self::STATUS_PENDING,
        };
    }

    public function proofLabel(): string
    {
        return match ($this->proof_type) {
            self::PROOF_DIGITAL_SIGNATURE => 'Digital Signature',
            self::PROOF_PAPER_FORM => 'Signed Paper Form (PAR)',
            self::PROOF_NONE => 'Quick Record (No Signature)',
            default => 'Digital Signature',
        };
    }

    public function returnConditionLabel(): ?string
    {
        return match ($this->return_condition) {
            self::RETURN_CONDITION_GOOD => 'Available (Good Condition)',
            self::RETURN_CONDITION_UNUSABLE => 'Unusable (Needs Repair)',
            default => null,
        };
    }

    public function recipientDisplayName(): string
    {
        if (filled($this->recipient_name)) {
            return (string) $this->recipient_name;
        }

        if ($this->relationLoaded('toUser') && $this->toUser !== null) {
            return $this->toUser->name;
        }

        if ($this->to_user_id !== null) {
            return (string) ($this->toUser()->value('name') ?? '—');
        }

        return '—';
    }

    public function recipientDisplayEmail(): ?string
    {
        if (filled($this->recipient_email)) {
            return (string) $this->recipient_email;
        }

        if ($this->relationLoaded('toUser') && $this->toUser !== null) {
            return $this->toUser->email;
        }

        return null;
    }

    public function recipientDisplayDepartment(): ?string
    {
        if (filled($this->recipient_department)) {
            return (string) $this->recipient_department;
        }

        if ($this->relationLoaded('toPosition') && $this->toPosition !== null && $this->toPosition->relationLoaded('department')) {
            return $this->toPosition->department?->name;
        }

        return null;
    }

    public function recipientDisplayPosition(): ?string
    {
        if (filled($this->recipient_position)) {
            return (string) $this->recipient_position;
        }

        if ($this->relationLoaded('toPosition') && $this->toPosition !== null) {
            return $this->toPosition->title;
        }

        return null;
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function fromPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'from_position_id');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function toPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'to_position_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'initiated_at' => 'datetime',
            'verified_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'returned_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }
}
