<?php

use App\Enums\AccountPermission;
use App\Enums\InquiryStatus;
use App\Models\ContactInquiry;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin.dashboard')] #[Title('Hiring & Contact Inbox')] class extends Component
{
    use WithPagination;

    #[Url(except: 'new')]
    public string $status = 'new';

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::AccessAdminPanel), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Hiring & Contact Inbox',
            'noindex' => true,
        ]);
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, ContactInquiry>
     */
    #[Computed]
    public function inquiries(): LengthAwarePaginator
    {
        return ContactInquiry::query()
            ->when($this->status !== 'all', fn (Builder $q) => $q->where('status', $this->status))
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return array{new: int, replied: int, archived: int}
     */
    #[Computed]
    public function counts(): array
    {
        $grouped = ContactInquiry::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'new' => (int) ($grouped[InquiryStatus::New->value] ?? 0),
            'replied' => (int) ($grouped[InquiryStatus::Replied->value] ?? 0),
            'archived' => (int) ($grouped[InquiryStatus::Archived->value] ?? 0),
        ];
    }

    public function markReplied(int $id): void
    {
        $inquiry = ContactInquiry::query()->findOrFail($id);
        $inquiry->forceFill([
            'status' => InquiryStatus::Replied,
            'replied_at' => now(),
        ])->save();

        unset($this->inquiries, $this->counts);
        Flux::toast(variant: 'success', text: __('Inquiry marked as replied.'));
    }

    public function archive(int $id): void
    {
        $inquiry = ContactInquiry::query()->findOrFail($id);
        $inquiry->forceFill(['status' => InquiryStatus::Archived])->save();

        unset($this->inquiries, $this->counts);
        Flux::toast(variant: 'success', text: __('Inquiry archived.'));
    }

    public function deleteInquiry(int $id): void
    {
        ContactInquiry::query()->whereKey($id)->delete();
        unset($this->inquiries, $this->counts);
        Flux::toast(variant: 'success', text: __('Inquiry deleted.'));
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Admin Console"
        title="Hiring & Contact Inbox"
        description="Structured recruiter outreach, architecture consulting leads, and general inquiries."
        :breadcrumbs="[['label' => 'Admin Console', 'href' => route('admin.dashboard')], ['label' => 'Inbox']]"
    />

    <x-app.ui.body>
        <div class="flex flex-wrap gap-2">
            @foreach ([
                'new' => __('New').' ('.$this->counts['new'].')',
                'replied' => __('Replied').' ('.$this->counts['replied'].')',
                'archived' => __('Archived').' ('.$this->counts['archived'].')',
                'all' => __('All'),
            ] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('status', '{{ $key }}')"
                    @class([
                        'sui-focus rounded-md px-3.5 py-1.5 text-xs font-medium',
                        'bg-sui-accent text-sui-ink-on-accent' => $status === $key,
                        'border border-sui-hairline bg-sui-surface text-sui-body' => $status !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <x-app.ui.section :padded="false">
            @if ($this->inquiries->isEmpty())
                <div class="p-8">
                    <x-app.ui.empty-state icon="inbox" title="Inbox clear" description="No inquiries in this view." />
                </div>
            @else
                <div class="divide-y divide-sui-hairline">
                    @foreach ($this->inquiries as $inq)
                        <article wire:key="inq-{{ $inq->id }}" class="p-5">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="text-sm font-semibold text-sui-ink">{{ $inq->subject }}</h2>
                                        <span class="sui-chip-neutral">{{ $inq->type->label() }}</span>
                                        <span @class([
                                            'sui-chip-warning' => $inq->status === InquiryStatus::New,
                                            'sui-chip-success' => $inq->status === InquiryStatus::Replied,
                                            'sui-chip-neutral' => $inq->status === InquiryStatus::Archived,
                                        ])>
                                            {{ $inq->status->label() }}
                                        </span>
                                    </div>
                                    <p class="mt-1 font-mono text-2xs text-sui-muted">
                                        {{ $inq->name }} &lt;{{ $inq->email }}&gt;
                                        @if ($inq->company)
                                            &middot; {{ $inq->company }}
                                        @endif
                                        &middot; {{ $inq->created_at?->diffForHumans() }}
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <a
                                        href="mailto:{{ $inq->email }}?subject={{ rawurlencode('Re: '.$inq->subject) }}"
                                        class="rounded-md border border-sui-hairline px-3 py-1 text-xs font-medium text-sui-ink"
                                    >
                                        {{ __('Email reply') }}
                                    </a>
                                    @if ($inq->status !== InquiryStatus::Replied)
                                        <button type="button" wire:click="markReplied({{ $inq->id }})" class="rounded-md bg-sui-accent px-3 py-1 text-xs font-semibold text-sui-ink-on-accent">
                                            {{ __('Mark replied') }}
                                        </button>
                                    @endif
                                    @if ($inq->status !== InquiryStatus::Archived)
                                        <button type="button" wire:click="archive({{ $inq->id }})" class="rounded-md border border-sui-hairline px-2.5 py-1 text-xs text-sui-muted">
                                            {{ __('Archive') }}
                                        </button>
                                    @endif
                                    <button type="button" wire:click="deleteInquiry({{ $inq->id }})" class="text-xs text-red-500 hover:underline">
                                        {{ __('Delete') }}
                                    </button>
                                </div>
                            </div>

                            <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-sui-body">
                                {{ $inq->message }}
                            </p>
                        </article>
                    @endforeach
                </div>

                <div class="px-5 pb-5">
                    <x-app.ui.pagination :paginator="$this->inquiries" label="Inquiries pagination" />
                </div>
            @endif
        </x-app.ui.section>
    </x-app.ui.body>
</div>
