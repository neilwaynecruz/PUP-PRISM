<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InventoryRealtimeMessage implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $tries = 3;

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $modules
     * @param  array<string, mixed>  $context
     * @param  list<int>  $userIds
     */
    public function __construct(
        public string $entity,
        public string $action,
        public string $title,
        public string $message,
        public array $roles,
        public array $modules,
        public ?string $url = null,
        public array $context = [],
        public array $userIds = [],
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $roles = array_map(
            static fn (string $role): string => ucwords(str_replace('-', ' ', $role)),
            $this->roles,
        );

        $roleRecipients = $roles === [] ? [] : User::query()
            ->role($roles)
            ->where('is_active', true)
            ->whereNotNull('email_verified_at')
            ->pluck('id')
            ->all();

        return array_map(
            static fn (int $id): PrivateChannel => new PrivateChannel("App.Models.User.{$id}"),
            array_values(array_unique([...$roleRecipients, ...$this->userIds])),
        );
    }

    public function broadcastAs(): string
    {
        return 'inventory.updated';
    }

    public function broadcastWhen(): bool
    {
        return ! in_array(config('broadcasting.default'), [null, 'null', 'log'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['modules' => $this->modules];
    }
}
