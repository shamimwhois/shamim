<?php

use App\Enums\InquiryStatus;
use App\Models\ContactInquiry;
use App\Models\Post;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('home, about, resume, and blog show pages emit structured JSON-LD and portfolio depth hooks', function () {
    $post = Post::factory()->published()->create(['title' => 'Scaling Postgres Connections']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('blueprint-3d-stack', false)
        ->assertSee('data-depth-card', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"WebSite"', false)
        ->assertSee('"@type":"Person"', false);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('data-depth-card', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"Person"', false)
        ->assertSee('Send a direct inquiry');

    $this->get(route('resume'))
        ->assertOk()
        ->assertSee('sheet-3d', false)
        ->assertSee('Curriculum Vitae')
        ->assertSee('window.print()', false);

    $this->get(route('blog.show', $post))
        ->assertOk()
        ->assertSee('"@type":"BlogPosting"', false)
        ->assertSee('Work with me');
});

test('admin 3-mode CV manager supports uploaded PDF streaming, external URL redirect, resume fallback, and hidden mode', function () {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $settings = app(SiteSettings::class);

    // Default resume mode points to /resume.
    expect($settings->cvAction()['mode'])->toBe('resume')
        ->and($settings->cvAction()['url'])->toBe(route('resume'));

    // Mode 1: Uploaded PDF CV streams attachment and increments download counter.
    $pdf = UploadedFile::fake()->createWithContent('Shamim-Hossain-CV.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    Livewire::actingAs($admin)
        ->test('pages::admin.settings')
        ->set('cvMode', 'uploaded')
        ->set('cvFile', $pdf)
        ->call('saveCvSettings')
        ->assertHasNoErrors();

    $settings->forgetMemo();

    expect($settings->cvAction()['mode'])->toBe('uploaded')
        ->and($settings->cvAction()['label'])->toBe('Download CV (PDF)');

    $this->get(route('cv.download'))
        ->assertOk()
        ->assertHeader('content-disposition');

    $settings->forgetMemo();
    expect($settings->cvDownloadsCount())->toBe(1);

    // Mode 2: External URL redirects cleanly and rejects javascript: schemes.
    Livewire::actingAs($admin)
        ->test('pages::admin.settings')
        ->set('cvMode', 'external')
        ->set('cvExternalUrl', 'javascript:alert(1)')
        ->call('saveCvSettings')
        ->assertHasErrors(['cvExternalUrl']);

    Livewire::actingAs($admin)
        ->test('pages::admin.settings')
        ->set('cvMode', 'external')
        ->set('cvExternalUrl', 'https://example.com/shamim-cv.pdf')
        ->call('saveCvSettings')
        ->assertHasNoErrors();

    $this->get(route('cv.download'))
        ->assertRedirect('https://example.com/shamim-cv.pdf');

    // Mode 3: Hidden disables CV CTA and returns 404 on /cv/download.
    Livewire::actingAs($admin)
        ->test('pages::admin.settings')
        ->set('cvMode', 'hidden')
        ->call('saveCvSettings')
        ->assertHasNoErrors();

    $settings->forgetMemo();
    expect($settings->cvAction()['visible'])->toBeFalse();
    $this->get(route('cv.download'))->assertNotFound();
});

test('structured hiring inquiry form persists inquiries, blocks honeypot bots, and lets admin manage inbox', function () {
    $admin = User::factory()->admin()->create();
    $plain = User::factory()->create();

    // Bot filling honeypot is silently accepted without writing to DB.
    Livewire::test('contact-form')
        ->set('name', 'Spam Bot')
        ->set('email', 'bot@spam.invalid')
        ->set('type', 'hiring')
        ->set('subject', 'Cheap SEO services')
        ->set('message', 'Buy links right now with huge discount!')
        ->set('website', 'https://spam.invalid')
        ->call('submit')
        ->assertSet('submitted', true);

    expect(ContactInquiry::query()->count())->toBe(0);

    // Real recruiter submission is persisted cleanly.
    Livewire::test('contact-form')
        ->set('name', 'Elena Vance')
        ->set('email', 'elena@stripe.example')
        ->set('company', 'Stripe')
        ->set('type', 'hiring')
        ->set('subject', 'Staff Backend Engineer — Core Payments')
        ->set('message', 'We read your posts on database query plans and ledger architecture and would love to chat.')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    $inquiry = ContactInquiry::query()->firstOrFail();

    expect($inquiry->status)->toBe(InquiryStatus::New)
        ->and($inquiry->company)->toBe('Stripe');

    // Plain user cannot access Admin Hiring Inbox.
    $this->actingAs($plain)->get(route('admin.inquiries'))->assertForbidden();

    // Admin reviews and marks replied in Hiring Inbox.
    Livewire::actingAs($admin)
        ->test('pages::admin.inquiries')
        ->assertSee('Staff Backend Engineer')
        ->call('markReplied', $inquiry->id);

    expect($inquiry->refresh()->status)->toBe(InquiryStatus::Replied)
        ->and($inquiry->replied_at)->not->toBeNull();
});

test('home, about, resume, and contact form render senior laravel hiring signals and interactive templates', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Senior Laravel & Backend Engineer')
        ->assertSee('Hire / Interview me')
        ->assertSee('Live proof · Engineered into this platform')
        ->assertSee('6h → 11m recon')
        ->assertSee('840ms → 190ms p95')
        ->assertSee('Inspect architecture & trade-offs')
        ->assertSee('Append-only balanced journal tables')
        ->assertSee('All domains')
        ->assertSee('Laravel & Livewire')
        ->assertSee('Security & Payments')
        ->assertSee('Hire me');

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('6h → 11m recon')
        ->assertSee('840ms → 190ms p95');

    $this->get(route('resume'))
        ->assertOk()
        ->assertSee('Copy Recruiter Summary')
        ->assertSee('Senior Laravel & Backend Engineer');

    Livewire::test('contact-form')
        ->call('applyTemplate', 'senior_laravel')
        ->assertSet('type', 'hiring')
        ->assertSet('subject', 'Senior Laravel Developer role — ')
        ->call('applyTemplate', 'architecture_audit')
        ->assertSet('type', 'consulting')
        ->assertSet('subject', 'Laravel architecture & performance review — ');
});
