<?php

use App\Enums\AccountRole;
use App\Models\User;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin account management.
 */
new #[Layout('layouts::admin.dashboard')] #[Title('Users')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'role', except: 'all')]
    public string $roleFilter = 'all';

    public function boot(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Users',
            'description' => 'Manage platform accounts and roles.',
            'noindex' => true,
        ]);
    }

    public function updatedSearch(): void
    {
        $this->resetValidation();
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetValidation();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->roleFilter = 'all';
        $this->resetValidation();
        $this->resetPage();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->roleFilter !== 'all';
    }

    /**
     * Counts per role, for the filter chip labels.
     *
     * @return array<int, array{role: AccountRole, count: int}>
     */
    #[Computed]
    public function roleCounts(): array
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
     * The filtered, paginated account list.
     *
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function accounts(): LengthAwarePaginator
    {
        $term = trim($this->search);

        return User::query()
            ->when($term !== '', fn ($query) => \App\Support\SqlLike::whereContains($query, ['name', 'email'], $term))
            ->when(
                $this->roleFilter !== 'all' && AccountRole::tryFrom($this->roleFilter) !== null,
                fn ($query) => $query->where('role', $this->roleFilter),
            )
            ->orderByRaw("case role when 'admin' then 0 when 'seller' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }

    /**
     * The roles the signed-in admin is allowed to hand out.
     *
     * @return array<int, array{value: string, label: string}>
     */
    #[Computed]
    public function assignableRoles(): array
    {
        return AccountRole::assignableBy(auth()->user()->accountRole());
    }

    /**
     * Change an account's role atomically with audit logging.
     */
    public function updateRole(int $userId, string $role): void
    {
        Gate::authorize('updateRole', User::class);
        $this->resetValidation('role');

        $newRole = AccountRole::tryFrom($role);
        $allowed = collect($this->assignableRoles)->pluck('value')->all();

        if ($newRole === null || ! in_array($role, $allowed, true)) {
            $this->addError('role', __('You cannot assign that role.'));

            return;
        }

        $actor = auth()->user();

        $updated = DB::transaction(function () use ($userId, $newRole, $actor): ?User {
            $target = User::query()->lockForUpdate()->findOrFail($userId);

            if ($target->accountRole()->isAtLeast($actor->accountRole())) {
                return null;
            }

            $previousRole = $target->accountRole()->value;

            $target->forceFill(['role' => $newRole])->save();

            Log::info('Admin changed account role.', [
                'actor_id' => $actor->id,
                'target_user_id' => $target->id,
                'from_role' => $previousRole,
                'to_role' => $newRole->value,
            ]);

            return $target;
        });

        if ($updated === null) {
            $this->addError('role', __('You cannot change the role of this account.'));

            return;
        }

        unset($this->accounts, $this->roleCounts);

        Flux::toast(
            text: __(':name is now a :role.', [
                'name' => $updated->name,
                'role' => $newRole->label(),
            ]),
            variant: 'success',
        );
    }

    /**
     * Delete a lower-privileged account via UserPolicy::delete.
     */
    public function deleteUser(int $userId): void
    {
        $target = User::query()->findOrFail($userId);

        Gate::authorize('delete', $target);
        $this->resetValidation('role');

        $actor = auth()->user();
        $name = $target->name;

        DB::transaction(function () use ($target, $actor): void {
            Log::info('Admin deleted account.', [
                'actor_id' => $actor->id,
                'deleted_user_id' => $target->id,
                'deleted_role' => $target->accountRole()->value,
            ]);

            $target->delete();
        });

        unset($this->accounts, $this->roleCounts);

        Flux::toast(
            text: __('Removed :name.', ['name' => $name]),
            variant: 'success',
        );
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Administration"
        title="Users"
        description="Every registered account, and the role that governs what it can reach."
        :breadcrumbs="[['label' => __('Administration')], ['label' => __('Users')]]"
    />

    <x-app.ui.body>
        {{-- ============================================================= --
         | Filters
         --}}
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="w-full lg:max-w-xs">
                <label for="user-search" class="sr-only">{{ __('Search') }}</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sui-muted" aria-hidden="true">
                        <flux:icon name="magnifying-glass" class="size-4" />
                    </span>

                    <input
                        id="user-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Search name or email…') }}"
                        autocomplete="off"
                        class="sui-control w-full pl-9"
                    />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter by role">
                <button
                    type="button"
                    wire:click="$set('roleFilter', 'all')"
                    @class(['sui-focus sui-tab', 'sui-tab-active' => $roleFilter === 'all'])
                >
                    {{ __('All') }} <span class="opacity-70 tabular-nums">{{ collect($this->roleCounts)->sum('count') }}</span>
                </button>

                @foreach ($this->roleCounts as $row)
                    <button
                        type="button"
                        wire:click="$set('roleFilter', '{{ $row['role']->value }}')"
                        @class(['sui-focus sui-tab', 'sui-tab-active' => $roleFilter === $row['role']->value])
                    >
                        {{ $row['role']->label() }} <span class="opacity-70 tabular-nums">{{ $row['count'] }}</span>
                    </button>
                @endforeach

                @if ($this->hasFilters)
                    <button
                        type="button"
                        wire:click="clearFilters"
                        class="sui-focus sui-action !px-2.5 !py-1.5 !text-xs"
                    >
                        {{ __('Clear') }}
                    </button>
                @endif
            </div>
        </div>

        @error('role')
            <div role="alert" class="rounded-md border border-sui-danger/30 bg-sui-danger-soft px-4 py-3 text-sm text-sui-danger">
                {{ $message }}
            </div>
        @enderror

        {{-- ============================================================= --
         | Account table
         --}}
        @if ($this->accounts->isEmpty())
            <x-app.ui.empty-state
                icon="users"
                title="No accounts match those filters"
                description="Try a different search term, or clear the role filter."
            >
                @if ($this->hasFilters)
                    <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                @endif
            </x-app.ui.empty-state>
        @else
            <div class="sui-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="border-b border-sui-hairline bg-sui-well">
                            <tr>
                                <th scope="col" class="px-5 py-3 sui-table-head">
                                    {{ __('Account') }}
                                </th>
                                <th scope="col" class="hidden px-5 py-3 sui-table-head sm:table-cell">
                                    {{ __('Joined') }}
                                </th>
                                <th scope="col" class="px-5 py-3 text-right sui-table-head">
                                    {{ __('Role') }}
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-sui-hairline">
                            @foreach ($this->accounts as $account)
                                @php
                                    $isSelf = $account->is(auth()->user());
                                    $canEdit = ! $isSelf
                                        && ! $account->accountRole()->isAtLeast(auth()->user()->accountRole());
                                @endphp

                                <tr wire:key="account-{{ $account->id }}" class="transition duration-150 ease-soft hover:bg-sui-hover">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <div aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-md border border-sui-hairline bg-sui-well text-xs font-semibold text-sui-muted">
                                                {{ Str::of($account->name)->substr(0, 1)->upper() }}
                                            </div>

                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-medium text-sui-ink">
                                                    {{ $account->name }}
                                                    @if ($isSelf)
                                                        <span class="ml-1 text-2xs text-sui-muted">({{ __('you') }})</span>
                                                    @endif
                                                </p>
                                                <p class="truncate text-2xs text-sui-muted">
                                                    {{ $account->email }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="hidden px-5 py-3.5 text-2xs text-sui-muted sm:table-cell">
                                        {{ $account->created_at?->format('M j, Y') ?? '—' }}
                                    </td>

                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center justify-end gap-2" x-data="{ confirming: false }">
                                            @if ($canEdit)
                                                <select
                                                    wire:change="updateRole({{ $account->id }}, $event.target.value)"
                                                    class="sui-control w-auto !py-1.5 text-xs"
                                                    aria-label="{{ __('Role for :name', ['name' => $account->name]) }}"
                                                >
                                                    @foreach ($this->assignableRoles as $option)
                                                        <option
                                                            value="{{ $option['value'] }}"
                                                            @selected($account->accountRole()->value === $option['value'])
                                                        >
                                                            {{ $option['label'] }}
                                                        </option>
                                                    @endforeach
                                                </select>

                                                <template x-if="! confirming">
                                                    <flux:button
                                                        variant="ghost"
                                                        size="xs"
                                                        x-on:click="confirming = true"
                                                        icon="trash"
                                                        class="!text-sui-muted hover:!text-sui-danger"
                                                        aria-label="{{ __('Delete :name', ['name' => $account->name]) }}"
                                                    />
                                                </template>

                                                <template x-if="confirming">
                                                    <div class="flex items-center gap-1">
                                                        <flux:button
                                                            variant="danger"
                                                            size="xs"
                                                            wire:click="deleteUser({{ $account->id }})"
                                                            wire:loading.attr="disabled"
                                                        >
                                                            {{ __('Delete') }}
                                                        </flux:button>
                                                        <flux:button variant="ghost" size="xs" x-on:click="confirming = false">
                                                            {{ __('Cancel') }}
                                                        </flux:button>
                                                    </div>
                                                </template>
                                            @else
                                                <flux:badge :color="$account->accountRole()->badgeColor()" size="sm">
                                                    {{ $account->accountRole()->label() }}
                                                </flux:badge>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <x-app.ui.pagination :paginator="$this->accounts" />
        @endif
    </x-app.ui.body>
</div>
