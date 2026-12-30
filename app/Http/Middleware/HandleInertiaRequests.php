<?php

namespace App\Http\Middleware;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Department;
use App\Models\InventoryAlert;
use App\Models\InventoryCountSession;
use App\Models\Location;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\PreventClientCaching;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Handle the incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($this->shouldPreventClientCaching($request, $response)) {
            PreventClientCaching::apply($response);
        }

        return $response;
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'demoMode' => ! app()->isProduction() && (bool) config('app.demo_mode', false),
            'auth' => [
                'user' => $user,
                'roles' => $user?->getRoleNames() ?? [],
                'permissions' => $this->sharePermissions($user),
            ],
            'session' => [
                'lifetimeMinutes' => (int) config('session.lifetime', 120),
                'warningMinutes' => max(1, min(5, ((int) config('session.lifetime', 120)) - 1)),
                'keepAliveUrl' => route('session.keep-alive', absolute: false),
                'statusUrl' => route('session.status', absolute: false),
                'loginUrl' => route('login', absolute: false),
            ],
            'notifications' => $user instanceof User
                ? fn (): array => $this->shareNotifications($user)
                : [
                    'unreadCount' => 0,
                    'items' => [],
                ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function sharePermissions(?User $user): array
    {
        if (! $user instanceof User) {
            return [
                'viewProducts' => false,
                'createProducts' => false,
                'viewAssets' => false,
                'viewCounts' => false,
                'viewHandover' => false,
                'viewBookings' => false,
                'viewRequisitions' => false,
                'viewReceiving' => false,
                'viewSuppliers' => false,
                'createSuppliers' => false,
                'viewPurchaseOrders' => false,
                'createPurchaseOrders' => false,
                'viewMovements' => false,
                'viewAuditLogs' => false,
                'viewUsers' => false,
                'viewForecasting' => false,
                'viewAlerts' => false,
                'viewOperationsHealth' => false,
                'viewMasterData' => false,
                'viewLocations' => false,
            ];
        }

        return [
            'viewProducts' => $user->can('viewAny', Product::class),
            'createProducts' => $user->can('create', Product::class),
            'viewAssets' => $user->can('viewAny', Asset::class),
            'viewCounts' => $user->can('viewAny', InventoryCountSession::class),
            'viewHandover' => $user->hasAnyRole(['Admin', 'Property Custodian']),
            'viewBookings' => $user->can('viewAny', Booking::class),
            'viewRequisitions' => $user->can('viewAny', Requisition::class),
            'viewReceiving' => $user->hasAnyRole(['Admin', 'Supply Head']),
            'viewSuppliers' => $user->can('viewAny', Supplier::class),
            'createSuppliers' => $user->can('create', Supplier::class),
            'viewPurchaseOrders' => $user->can('viewAny', PurchaseOrder::class),
            'createPurchaseOrders' => $user->can('create', PurchaseOrder::class),
            'viewMovements' => $user->can('viewAny', StockMovement::class),
            'viewAuditLogs' => $user->can('viewAny', AuditLog::class),
            'viewUsers' => $user->can('viewAny', User::class),
            'viewForecasting' => $user->hasAnyRole(['Admin', 'Supply Head']),
            'viewAlerts' => $user->can('viewAny', InventoryAlert::class),
            'viewOperationsHealth' => $user->hasRole('Admin'),
            'viewMasterData' => $user->can('viewAny', Department::class),
            'viewLocations' => $user->can('viewAny', Location::class),
        ];
    }

    private function shouldPreventClientCaching(Request $request, Response $response): bool
    {
        if (! $response->isSuccessful() && $response->getStatusCode() !== Response::HTTP_UNAUTHORIZED) {
            return false;
        }

        if ($request->user() instanceof User) {
            return true;
        }

        return $request->routeIs('login', 'session.status', 'home');
    }

    public static function notificationCacheKey(int $userId): string
    {
        return "user:{$userId}:notifications:header";
    }

    public static function forgetNotificationCache(int $userId): void
    {
        Cache::forget(self::notificationCacheKey($userId));
    }

    /**
     * @return array{unreadCount: int, items: array<int, array<string, mixed>>}
     */
    private function shareNotifications(User $user): array
    {
        return Cache::remember(
            self::notificationCacheKey((int) $user->id),
            60,
            static function () use ($user): array {
                $items = $user->notifications()
                    ->latest()
                    ->limit(8)
                    ->get(['id', 'type', 'data', 'created_at', 'read_at'])
                    ->map(fn (DatabaseNotification $notification): array => [
                        'id' => $notification->id,
                        'type' => (string) ($notification->data['type'] ?? $notification->type),
                        'category' => (string) ($notification->data['category'] ?? 'system'),
                        'severity' => (string) ($notification->data['severity'] ?? 'info'),
                        'title' => (string) ($notification->data['title'] ?? __('Notification')),
                        'message' => (string) ($notification->data['message'] ?? ''),
                        'url' => $notification->data['url'] ?? null,
                        'createdAt' => $notification->created_at?->toIso8601String(),
                        'readAt' => $notification->read_at?->toIso8601String(),
                        'data' => $notification->data,
                    ])
                    ->values()
                    ->all();

                return [
                    'unreadCount' => $user->unreadNotifications()->count(),
                    'items' => $items,
                ];
            },
        );
    }
}
