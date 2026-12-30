<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\HandoverLog;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HandoverLog>
 */
class HandoverLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fromPosition = Position::factory();
        $toPosition = Position::factory();

        return [
            'asset_id' => Asset::factory()->state(fn () => ['position_id' => $fromPosition]),
            'from_user_id' => User::factory()->state(fn () => ['position_id' => $fromPosition]),
            'to_user_id' => User::factory()->state(fn () => ['position_id' => $toPosition]),
            'from_position_id' => $fromPosition,
            'to_position_id' => $toPosition,
            'handover_mode' => HandoverLog::MODE_REMOTE,
            'proof_type' => HandoverLog::PROOF_DIGITAL_SIGNATURE,
            'recipient_name' => null,
            'recipient_department' => null,
            'recipient_position' => null,
            'recipient_email' => null,
            'initiated_by' => User::factory()->state(fn () => ['position_id' => $fromPosition]),
            'initiated_at' => fake()->dateTimeBetween('-5 days', '-1 day'),
            'verified_at' => null,
            'verified_by' => null,
            'returned_at' => null,
            'returned_by' => null,
            'return_condition' => null,
            'return_notes' => null,
            'verification_token_hash' => fake()->sha256(),
            'ip_address' => fake()->ipv4(),
            'verified_ip_address' => null,
            'signature_png' => null,
            'notes' => fake()->optional()->sentence(),
        ];
    }

    public function direct(string $proofType = HandoverLog::PROOF_NONE): static
    {
        return $this->state(fn (array $attributes): array => [
            'handover_mode' => HandoverLog::MODE_DIRECT,
            'proof_type' => $proofType,
            'verified_at' => now(),
            'verified_by' => $attributes['initiated_by'] ?? User::factory(),
            'verification_token_hash' => null,
        ]);
    }

    public function manualRecipient(
        string $name = 'Prof. Maria Santos',
        ?string $department = 'College of Engineering',
        ?string $position = 'Faculty Member',
        ?string $email = null,
    ): static {
        return $this->state(fn (): array => [
            'to_user_id' => null,
            'to_position_id' => null,
            'recipient_name' => $name,
            'recipient_department' => $department,
            'recipient_position' => $position,
            'recipient_email' => $email,
        ]);
    }

    public function returned(string $condition = HandoverLog::RETURN_CONDITION_GOOD, ?string $notes = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'verified_at' => $attributes['verified_at'] ?? now()->subDay(),
            'returned_at' => now(),
            'returned_by' => $attributes['initiated_by'] ?? User::factory(),
            'return_condition' => $condition,
            'return_notes' => $notes,
        ]);
    }
}
