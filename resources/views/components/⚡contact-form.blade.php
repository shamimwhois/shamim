<?php

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\ContactInquiry;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $company = '';

    public string $type = 'hiring';

    public string $subject = '';

    public string $message = '';

    public string $website = '';

    public bool $submitted = false;

    public function mount(): void
    {
        if (auth()->check()) {
            $this->name = (string) auth()->user()->name;
            $this->email = (string) auth()->user()->email;
        }
    }

    public function applyTemplate(string $preset): void
    {
        match ($preset) {
            'senior_laravel' => [
                $this->type = InquiryType::Hiring->value,
                $this->subject = 'Senior Laravel Developer role — ',
            ],
            'staff_backend' => [
                $this->type = InquiryType::Hiring->value,
                $this->subject = 'Staff / Lead Backend Engineer opportunity — ',
            ],
            'architecture_audit' => [
                $this->type = InquiryType::Consulting->value,
                $this->subject = 'Laravel architecture & performance review — ',
            ],
            default => [
                $this->type = InquiryType::Hiring->value,
                $this->subject = 'Intro call — Senior Laravel Engineer',
            ],
        };
    }

    public function submit(): void
    {
        if ($this->website !== '') {
            $this->submitted = true;

            return;
        }

        $rateKey = 'contact-inquiry:'.hash('sha256', (string) request()->ip());

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->addError('message', __('Too many inquiries sent recently. Please try again in :seconds seconds.', ['seconds' => $seconds]));

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:160'],
            'type' => ['required', Rule::enum(InquiryType::class)],
            'subject' => ['required', 'string', 'min:4', 'max:200'],
            'message' => ['required', 'string', 'min:15', 'max:4000'],
        ]);

        RateLimiter::hit($rateKey, 600);

        $inquiry = new ContactInquiry;
        $inquiry->forceFill([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'company' => isset($validated['company']) && trim($validated['company']) !== '' ? trim($validated['company']) : null,
            'type' => InquiryType::from($validated['type']),
            'subject' => trim($validated['subject']),
            'message' => trim($validated['message']),
            'status' => InquiryStatus::New,
            'ip_hash' => hash('sha256', (string) request()->ip()),
        ])->save();

        $this->reset(['subject', 'message', 'company']);
        $this->submitted = true;
    }
}; ?>

<div class="card-surface p-6 sm:p-8">
    @php
        $settings = app(SiteSettings::class);
    @endphp

    @if ($submitted)
        <div class="flex items-start gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-md border border-signal-300 bg-signal-50 text-signal-700 dark:border-signal-700 dark:bg-signal-950/60 dark:text-signal-400">
                <flux:icon name="check" class="size-4" />
            </span>
            <div>
                <h3 class="text-base font-semibold text-ink-900 dark:text-ink-50">{{ __('Inquiry received') }}</h3>
                <p class="mt-1 text-sm text-ink-600 dark:text-ink-400">
                    {{ __('Your note is in the inbox. Expected response time:') }} {{ $settings->responseSla() }}.
                </p>
                <button
                    type="button"
                    wire:click="$set('submitted', false)"
                    class="mt-3 font-mono text-2xs uppercase tracking-widest text-signal-700 hover:underline dark:text-signal-400"
                >
                    {{ __('Send another message') }}
                </button>
            </div>
        </div>
    @else
        <div class="mb-5 flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 pb-4 dark:border-ink-800">
            <div>
                <h3 class="text-base font-semibold text-ink-900 dark:text-ink-50">{{ __('Send a direct inquiry') }}</h3>
                <p class="mt-0.5 text-xs text-ink-500 dark:text-ink-400">
                    {{ $settings->availabilityStatus()->badgeLabel() }} &middot; {{ __('Response:') }} {{ $settings->responseSla() }}
                </p>
            </div>
            <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">{{ $settings->timezone() }}</span>
        </div>

        {{-- Quick-fill pills for recruiters & engineering managers --}}
        <div class="mb-5">
            <p class="font-mono text-[10px] uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Quick-fill topic') }}</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                @foreach ([
                    'senior_laravel' => 'Senior Laravel Role',
                    'staff_backend' => 'Staff / Lead Backend',
                    'architecture_audit' => 'Architecture Review',
                    'intro_call' => 'Schedule Intro Call',
                ] as $presetKey => $presetLabel)
                    <button
                        type="button"
                        wire:click="applyTemplate('{{ $presetKey }}')"
                        class="focus-ring rounded border border-ink-200 bg-ink-50 px-2.5 py-1 font-mono text-2xs text-ink-700 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-300 dark:hover:border-signal-400 dark:hover:text-signal-400"
                    >
                        {{ __($presetLabel) }}
                    </button>
                @endforeach
            </div>
        </div>

        <form wire:submit="submit" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="inq-name" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Your name') }}</label>
                    <input id="inq-name" type="text" wire:model="name" required class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50" />
                    @error('name') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="inq-email" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Work email') }}</label>
                    <input id="inq-email" type="email" wire:model="email" required class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50" />
                    @error('email') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="inq-company" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Company / Team (optional)') }}</label>
                    <input id="inq-company" type="text" wire:model="company" class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50" />
                </div>

                <div>
                    <label for="inq-type" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Engagement type') }}</label>
                    <select id="inq-type" wire:model="type" class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50">
                        @foreach (InquiryType::cases() as $case)
                            <option value="{{ $case->value }}">{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="inq-subject" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Subject') }}</label>
                <input id="inq-subject" type="text" wire:model="subject" required placeholder="{{ __('e.g. Staff Backend Engineer role at Acme') }}" class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50" />
                @error('subject') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="inq-message" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Details') }}</label>
                <textarea id="inq-message" rows="4" wire:model="message" required placeholder="{{ __('Share role scope, system challenge, timeline, or links…') }}" class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50"></textarea>
                @error('message') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            {{-- Honeypot --}}
            <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                <input type="text" wire:model="website" tabindex="-1" autocomplete="off" />
            </div>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md bg-signal-600 px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
            >
                <span wire:loading.remove wire:target="submit">{{ __('Send inquiry') }}</span>
                <span wire:loading wire:target="submit">{{ __('Sending…') }}</span>
            </button>
        </form>
    @endif
</div>
