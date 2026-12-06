<?php

use App\Enums\AccountPermission;
use App\Enums\AccountRole;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\DashboardNavigation;
use App\Support\Money;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin Console home.
 */
new #[Layout('layouts::admin.dashboard')] #[Title('Admin Console')] class extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::AccessAdminPanel), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Admin Console',
            'description' => 'Platform administration, commerce, and portfolio operations.',
            'noindex' => true,
        ]);
    }

    /**
     * Account counts, broken down by role.
     *
     * @return array<int, array{role: AccountRole, count: int}>
     */
    #[Computed]
    public function accountsByRole(): array
    {
        $counts = User::query()
            ->selectRaw('role, count(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role');

        return collect(AccountRole::cases())
            ->map(fn (AccountRole $role) => [
                'role' => $role,
                'count' => (int) $counts->get($role->value, 0),
            ])
            ->all();
    }

    /**
     * Total registered accounts, derived from the role breakdown without a second query.
     */
    #[Computed]
    public function totalAccounts(): int
    {
        return (int) collect($this->accountsByRole)->sum('count');
    }

    /**
     * Published posts across the platform.
     */
    #[Computed]
    public function publishedPosts(): int
    {
        return Post::query()->published()->count();
    }

    /**
     * Comments awaiting moderation on active posts platform-wide.
     * Reuses the request-memoized DashboardNavigation count (zero duplicate SQL).
     */
    #[Computed]
    public function pendingComments(): int
    {
        return DashboardNavigation::pendingCommentCount(auth()->user());
    }

    /**
     * Commerce summary metrics in a single aggregate query.
     *
     * @return array{paid_revenue_cents: int, total_orders: int, pending_orders: int}
     */
    #[Computed]
    public function commerceMetrics(): array
    {
        $row = Order::query()
            ->selectRaw('count(*) as total_orders')
            ->selectRaw('sum(case when status = ? then total_cents else 0 end) as paid_revenue_cents', [OrderStatus::Paid->value])
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as pending_orders', [OrderStatus::Pending->value, OrderStatus::Processing->value])
            ->first();

        return [
            'paid_revenue_cents' => (int) ($row->paid_revenue_cents ?? 0),
            'total_orders' => (int) ($row->total_orders ?? 0),
            'pending_orders' => (int) ($row->pending_orders ?? 0),
        ];
    }

    #[Computed]
    public function publishedProducts(): int
    {
        return Product::query()->where('status', ProductStatus::Published)->count();
    }

    #[Computed]
    public function unreadInquiries(): int
    {
        return DashboardNavigation::unreadInquiryCount(auth()->user());
    }

    /**
     * The accounts most recently created.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function recentAccounts(): Collection
    {
        return User::query()->latest()->limit(6)->get();
    }

    /**
     * Permissions held by the signed-in admin, grouped by area.
     *
     * @return array<string, array<int, AccountPermission>>
     */
    #[Computed]
    public function permissionGroups(): array
    {
        return AccountPermission::grouped();
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Admin Console"
        title="Platform overview"
        description="Accounts, commerce revenue, hiring inquiries, and moderation health."
        :breadcrumbs="[['label' => __('Admin Console')]]"
    >
        <x-slot:actions>
            <flux:button variant="ghost" :href="route('admin.payments')" icon="credit-card" wire:navigate>
                {{ __('Payment Gateways') }}
            </flux:button>
            <flux:button variant="ghost" :href="route('admin.settings')" icon="adjustments-horizontal" wire:navigate>
                {{ __('Platform Settings') }}
            </flux:button>
            <flux:button variant="primary" :href="route('admin.users')" icon="users" wire:navigate>
                {{ __('Manage users') }}
            </flux:button>
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body>
        {{-- ============================================================= --
         | Platform metrics
         --}}
        <section aria-labelledby="metrics-heading">
            <h2 id="metrics-heading" class="sr-only">Platform metrics</h2>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-app.ui.stat
                    label="Paid revenue"
                    :value="Money::format($this->commerceMetrics['paid_revenue_cents'], app(SiteSettings::class)->defaultCurrency())"
                    icon="banknotes"
                    tone="success"
                    :hint="$this->commerceMetrics['total_orders'].' total orders · '.$this->publishedProducts.' packages'"
                    :href="route('admin.orders')"
                />

                <x-app.ui.stat
                    label="Orders pending action"
                    :value="$this->commerceMetrics['pending_orders']"
                    icon="receipt-percent"
                    :tone="$this->commerceMetrics['pending_orders'] > 0 ? 'attention' : 'primary'"
                    :hint="$this->commerceMetrics['pending_orders'] > 0 ? 'Awaiting payment or manual verify' : 'All orders settled'"
                    :href="route('admin.orders')"
                />

                <x-app.ui.stat
                    label="Hiring inbox"
                    :value="$this->unreadInquiries"
                    icon="inbox"
                    :tone="$this->unreadInquiries > 0 ? 'attention' : 'info'"
                    :hint="$this->unreadInquiries > 0 ? 'New recruiter or client messages' : 'Inbox caught up'"
                    :href="route('admin.inquiries')"
                />

                <x-app.ui.stat
                    label="Awaiting moderation"
                    :value="$this->pendingComments"
                    icon="shield-exclamation"
                    :tone="$this->pendingComments > 0 ? 'attention' : 'primary'"
                    :hint="$this->pendingComments > 0 ? 'Comments needing review' : 'Moderation queue clear'"
                    :href="route('dashboard.comments')"
                />
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <x-app.ui.stat
                    label="Accounts"
                    :value="$this->totalAccounts"
                    icon="users"
                    tone="primary"
                    hint="All roles"
                    :href="route('admin.users')"
                />

                <x-app.ui.stat
                    label="Published posts"
                    :value="$this->publishedPosts"
                    icon="globe-alt"
                    tone="success"
                    hint="Live on the public site"
                    :href="route('dashboard.posts.index')"
                />

                <x-app.ui.stat
                    label="Sellers"
                    :value="collect($this->accountsByRole)->firstWhere('role', AccountRole::Seller)['count'] ?? 0"
                    icon="building-storefront"
                    tone="info"
                    hint="With storefront access"
                    :href="route('admin.users', ['role' => 'seller'])"
                />
            </div>
        </section>

        <div class="grid gap-8 xl:grid-cols-2">
            {{-- ========================================================= --
             | Accounts by role
             --}}
            <x-app.ui.section :padded="false" aria-labelledby="roles-heading">
                <div class="border-b border-sui-hairline px-5 py-4">
                    <h2 id="roles-heading" class="text-sm font-semibold tracking-tight text-sui-ink">
                        Accounts by role
                    </h2>
                </div>

                <ul class="divide-y divide-sui-hairline">
                    @foreach ($this->accountsByRole as $row)
                        <li class="flex items-center justify-between gap-4 px-5 py-4">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-sui-ink">
                                    {{ $row['role']->label() }}
                                </p>
                                <p class="mt-0.5 text-xs leading-normal text-sui-muted">
                                    {{ $row['role']->description() }}
                                </p>
                            </div>

                            <span class="shrink-0 font-mono text-lg font-semibold tabular-nums text-sui-ink">
                                {{ number_format($row['count']) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-app.ui.section>

            {{-- ========================================================= --
             | Recently created accounts
             --}}
            <x-app.ui.section :padded="false" aria-labelledby="recent-heading">
                <div class="flex items-center justify-between gap-4 border-b border-sui-hairline px-5 py-4">
                    <h2 id="recent-heading" class="text-sm font-semibold tracking-tight text-sui-ink">
                        Recently created
                    </h2>

                    <a
                        href="{{ route('admin.users') }}"
                        wire:navigate
                        class="sui-focus sui-link text-xs"
                    >
                        All users →
                    </a>
                </div>

                <ul class="divide-y divide-sui-hairline">
                    @foreach ($this->recentAccounts as $account)
                        <li class="flex items-center gap-3.5 px-5 py-3">
                            <div aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-md border border-sui-hairline bg-sui-well text-2xs font-semibold text-sui-muted">
                                {{ Str::of($account->name)->substr(0, 1)->upper() }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-sui-ink">
                                    {{ $account->name }}
                                </p>
                                <p class="truncate text-2xs text-sui-muted">
                                    {{ $account->email }}
                                </p>
                            </div>

                            <flux:badge :color="$account->accountRole()->badgeColor()" size="sm" class="shrink-0">
                                {{ $account->accountRole()->label() }}
                            </flux:badge>
                        </li>
                    @endforeach
                </ul>
            </x-app.ui.section>
        </div>

        {{-- ============================================================= --
         | Admin permissions
         --}}
        <x-app.ui.section :padded="false" aria-labelledby="permissions-heading">
            <div class="border-b border-sui-hairline px-5 py-4">
                <h2 id="permissions-heading" class="text-sm font-semibold tracking-tight text-sui-ink">
                    Administrator capabilities
                </h2>
                <p class="mt-1 text-xs leading-normal text-sui-muted">
                    Permissions active for administrator accounts.
                </p>
            </div>

            <div class="grid gap-x-8 gap-y-6 px-5 py-5 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($this->permissionGroups as $group => $permissions)
                    <div>
                        <p class="sui-label">
                            {{ collect($permissions)->first()->groupLabel() }}
                        </p>

                        <ul class="mt-3 space-y-1.5">
                            @foreach ($permissions as $permission)
                                <li class="flex items-start gap-2 text-xs text-sui-body">
                                    <flux:icon name="check" class="mt-0.5 size-3.5 shrink-0 text-sui-success" />
                                    <span>{{ $permission->label() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-app.ui.section>
    </x-app.ui.body>
</div>
