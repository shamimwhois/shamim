<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Commerce\CancelOrder;
use App\Actions\Commerce\FulfillOrder;
use App\Actions\Commerce\RefundOrder;
use App\Enums\AccountRole;
use App\Enums\AvailabilityStatus;
use App\Enums\InquiryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SiteSettings;
use App\Support\ApiPresenter;
use App\Support\Money;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function overview(PaymentGatewayManager $gateways, SiteSettings $settings): JsonResponse
    {
        $usersByRole = User::query()
            ->toBase()
            ->selectRaw('role, count(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();

        /** @var object{total_orders: int|string|null, paid_revenue_cents: int|string|null, pending_orders: int|string|null}|null $orderStats */
        $orderStats = Order::query()
            ->toBase()
            ->selectRaw('count(*) as total_orders')
            ->selectRaw('sum(case when status = ? then total_cents else 0 end) as paid_revenue_cents', [OrderStatus::Paid->value])
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as pending_orders', [OrderStatus::Pending->value, OrderStatus::Processing->value])
            ->first();

        $paidRevenueCents = (int) ($orderStats->paid_revenue_cents ?? 0);
        $currency = $settings->defaultCurrency();

        $gatewayModels = PaymentGateway::query()->orderBy('sort_order')->get();
        $enabledReadyGateways = $gatewayModels->filter(fn (PaymentGateway $g): bool => $g->is_enabled && $gateways->isReady($g))->count();

        return response()->json([
            'metrics' => [
                'total_users' => array_sum($usersByRole),
                'users_by_role' => $usersByRole,
                'total_posts' => Post::query()->count(),
                'published_posts' => Post::query()->published()->count(),
                'total_products' => Product::query()->count(),
                'total_orders' => (int) ($orderStats->total_orders ?? 0),
                'pending_orders' => (int) ($orderStats->pending_orders ?? 0),
                'paid_revenue_cents' => $paidRevenueCents,
                'formatted_revenue' => Money::format($paidRevenueCents, $currency),
                'unread_inquiries' => ContactInquiry::query()->unread()->count(),
                'enabled_gateways' => $enabledReadyGateways,
                'total_gateways' => $gatewayModels->count(),
                'cv_downloads' => $settings->cvDownloadsCount(),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ],
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));

        $query = User::query()
            ->orderByRaw("case role when 'admin' then 0 when 'seller' then 1 else 2 end")
            ->latest();

        if ($search !== '') {
            SqlLike::whereContains($query, ['name', 'email'], $search);
        }

        if ($role !== '' && AccountRole::tryFrom($role) !== null) {
            $query->where('role', $role);
        }

        $paginator = $query->paginate(20);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (User $u): array => ApiPresenter::user($u))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function updateUserRole(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{role: string} $validated */
        $validated = $request->validate([
            'role' => ['required', Rule::enum(AccountRole::class)],
        ]);

        $newRole = AccountRole::from($validated['role']);

        if ($user->id === $actor->id && $newRole !== AccountRole::Admin) {
            throw ValidationException::withMessages([
                'role' => ['You cannot demote your own administrator account.'],
            ]);
        }

        if ($user->isAdmin() && $newRole !== AccountRole::Admin && User::query()->where('role', AccountRole::Admin->value)->count() <= 1) {
            throw ValidationException::withMessages([
                'role' => ['Cannot demote the last remaining administrator.'],
            ]);
        }

        $user->role = $newRole;
        $user->save();

        return response()->json([
            'message' => "Updated {$user->name} to {$newRole->label()}.",
            'user' => ApiPresenter::user($user),
        ]);
    }

    public function destroyUser(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($user->id === $actor->id) {
            return response()->json(['message' => 'You cannot delete your own account from User Management.'], 422);
        }

        if ($user->isAdmin() && User::query()->where('role', AccountRole::Admin->value)->count() <= 1) {
            return response()->json(['message' => 'Cannot delete the last administrator account.'], 422);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }

    public function orders(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $query = Order::query()
            ->with(['buyer', 'items', 'payments', 'entitlements.product'])
            ->latest();

        if ($status !== '' && OrderStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            SqlLike::whereContains($query, ['order_number', 'invoice_number', 'billing_name', 'billing_email'], $search);
        }

        $paginator = $query->paginate(20);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (Order $o): array => ApiPresenter::order($o))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function verifyManualOrder(Request $request, Order $order, FulfillOrder $fulfillOrder): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($order->isPaid()) {
            return response()->json(['message' => 'Order is already paid.'], 422);
        }

        $payment = $order->payments()
            ->where('gateway_driver', 'manual')
            ->where('status', PaymentStatus::PendingReview->value)
            ->latest()
            ->first();

        if (! $payment instanceof Payment) {
            return response()->json(['message' => 'No manual bank/MFS transfer awaiting verification for this order.'], 422);
        }

        $fulfilled = $fulfillOrder->handle($order, $payment, $actor->id);
        $fulfilled->load(['buyer', 'items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Manual transfer verified and licenses fulfilled.',
            'order' => ApiPresenter::order($fulfilled),
        ]);
    }

    public function refundOrder(Request $request, Order $order, RefundOrder $refundOrder): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $updated = $refundOrder->handle($order, $actor, $validated['reason'] ?? 'Refund processed by administrator');
        $updated->load(['buyer', 'items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Order refunded and licenses revoked.',
            'order' => ApiPresenter::order($updated),
        ]);
    }

    public function cancelOrder(Request $request, Order $order, CancelOrder $cancelOrder): JsonResponse
    {
        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $updated = $cancelOrder->handle($order, $validated['reason'] ?? 'Cancelled by administrator');
        $updated->load(['buyer', 'items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Order cancelled.',
            'order' => ApiPresenter::order($updated),
        ]);
    }

    public function payments(PaymentGatewayManager $manager): JsonResponse
    {
        $gateways = PaymentGateway::query()
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get()
            ->map(fn (PaymentGateway $g): array => ApiPresenter::paymentGatewayAdmin($g, $manager))
            ->values()
            ->all();

        return response()->json(['gateways' => $gateways]);
    }

    public function updatePaymentGateway(Request $request, string $driver, PaymentGatewayManager $manager): JsonResponse
    {
        $gateway = PaymentGateway::query()->where('driver', $driver)->first();

        if (! $gateway instanceof PaymentGateway || ! $manager->hasDriver($driver)) {
            return response()->json(['message' => 'Payment gateway not found.'], 404);
        }

        /** @var array{display_name?: string, description?: string|null, is_enabled: bool, mode: string, supported_currencies?: list<string>, public_config?: array<string, mixed>, secret_config?: array<string, string|null>} $validated */
        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:400'],
            'is_enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(['live', 'sandbox'])],
            'supported_currencies' => ['sometimes', 'array', 'min:1'],
            'supported_currencies.*' => ['string', 'size:3'],
            'public_config' => ['sometimes', 'array'],
            'secret_config' => ['sometimes', 'array'],
        ]);

        if (isset($validated['display_name'])) {
            $gateway->display_name = trim($validated['display_name']);
        }
        if (array_key_exists('description', $validated)) {
            $gateway->description = $validated['description'];
        }
        $gateway->mode = $validated['mode'];

        if (isset($validated['supported_currencies'])) {
            $gateway->supported_currencies = array_map('strtoupper', $validated['supported_currencies']);
        }

        if (isset($validated['public_config'])) {
            $currentPublic = $gateway->public_config ?? [];
            foreach ($validated['public_config'] as $k => $v) {
                $currentPublic[$k] = is_string($v) ? trim($v) : $v;
            }
            $gateway->public_config = $currentPublic;
        }

        if (isset($validated['secret_config'])) {
            $currentSecrets = $gateway->secret_config ?? [];
            foreach ($validated['secret_config'] as $k => $v) {
                if (is_string($v) && trim($v) !== '') {
                    $currentSecrets[$k] = trim($v);
                }
            }
            $gateway->secret_config = $currentSecrets;
        }

        $errors = $manager->readinessErrors($gateway);

        if ($validated['is_enabled'] && $errors !== []) {
            throw ValidationException::withMessages([
                'is_enabled' => $errors,
            ]);
        }

        $gateway->is_enabled = $validated['is_enabled'];
        if ($errors === []) {
            $gateway->last_verified_at = now()->toImmutable();
        }
        $gateway->save();

        return response()->json([
            'message' => "{$gateway->display_name} configuration saved.",
            'gateway' => ApiPresenter::paymentGatewayAdmin($gateway, $manager),
        ]);
    }

    public function inquiries(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));

        $query = ContactInquiry::query()->latest();

        if ($status !== '' && InquiryStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate(20);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (ContactInquiry $i): array => ApiPresenter::inquiry($i))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function updateInquiry(Request $request, ContactInquiry $inquiry): JsonResponse
    {
        /** @var array{status: string, admin_notes?: string|null} $validated */
        $validated = $request->validate([
            'status' => ['required', Rule::enum(InquiryStatus::class)],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $newStatus = InquiryStatus::from($validated['status']);
        $inquiry->status = $newStatus;
        $inquiry->admin_notes = $validated['admin_notes'] ?? $inquiry->admin_notes;
        if ($newStatus === InquiryStatus::Replied && $inquiry->replied_at === null) {
            $inquiry->replied_at = now()->toImmutable();
        }
        $inquiry->save();

        return response()->json([
            'message' => 'Inquiry updated.',
            'inquiry' => ApiPresenter::inquiry($inquiry),
        ]);
    }

    public function destroyInquiry(ContactInquiry $inquiry): JsonResponse
    {
        $inquiry->delete();

        return response()->json(['message' => 'Inquiry deleted.']);
    }

    public function settings(SiteSettings $settings): JsonResponse
    {
        $billing = $settings->invoiceBillingProfile();

        return response()->json([
            'settings' => [
                'brand_name' => $settings->brandName(),
                'brand_mark' => $settings->brandMark(),
                'availability_status' => $settings->availabilityStatus()->value,
                'availability_text' => $settings->availabilityText(),
                'work_preference' => $settings->workPreference(),
                'timezone' => $settings->timezone(),
                'response_sla' => $settings->responseSla(),
                'cv_mode' => $settings->cvMode(),
                'cv_external_url' => $settings->cvExternalUrl(),
                'cv_file_name' => $settings->cvFileName(),
                'has_uploaded_cv' => $settings->hasUploadedCv(),
                'cv_downloads_count' => $settings->cvDownloadsCount(),
                'cv_action' => $settings->cvAction(),
                'currency' => $settings->defaultCurrency(),
                'tax_rate_bps' => $settings->taxRateBps(),
                'business_name' => $billing['business_name'],
                'billing_email' => $billing['email'],
                'business_address' => $billing['address'],
                'tax_id' => $billing['tax_id'],
                'invoice_footer' => $billing['footer_note'],
            ],
        ]);
    }

    public function updateSettings(Request $request, SiteSettings $settings): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'brand_name' => ['required', 'string', 'min:2', 'max:120'],
            'brand_mark' => ['required', 'string', 'min:2', 'max:40'],
            'availability_status' => ['required', Rule::enum(AvailabilityStatus::class)],
            'availability_text' => ['required', 'string', 'min:3', 'max:160'],
            'work_preference' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'max:80'],
            'response_sla' => ['required', 'string', 'max:100'],
            'cv_mode' => ['required', Rule::in(['uploaded', 'external', 'resume', 'hidden'])],
            'cv_external_url' => ['nullable', 'url:http,https', 'max:500'],
            'currency' => ['required', Rule::in(['USD', 'BDT', 'EUR', 'GBP'])],
            'tax_rate_bps' => ['required', 'integer', 'min:0', 'max:5000'],
            'business_name' => ['required', 'string', 'max:160'],
            'billing_email' => ['required', 'email:rfc', 'max:255'],
            'business_address' => ['nullable', 'string', 'max:300'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['cv_mode'] === 'external' && empty($validated['cv_external_url'])) {
            throw ValidationException::withMessages([
                'cv_external_url' => ['Provide an external HTTPS link when CV mode is set to External URL.'],
            ]);
        }

        if ($validated['cv_mode'] === 'uploaded' && ! $settings->hasUploadedCv()) {
            throw ValidationException::withMessages([
                'cv_mode' => ['Upload a PDF CV first before activating Uploaded PDF mode.'],
            ]);
        }

        $settings->setMany([
            'brand.name' => (string) $validated['brand_name'],
            'brand.short_name' => (string) $validated['brand_mark'],
            'portfolio.availability_status' => (string) $validated['availability_status'],
            'portfolio.availability_text' => (string) $validated['availability_text'],
            'portfolio.work_preference' => (string) $validated['work_preference'],
            'portfolio.timezone' => (string) $validated['timezone'],
            'portfolio.response_sla' => (string) $validated['response_sla'],
        ], 'portfolio', $actor->id);

        $settings->setMany([
            'cv.mode' => (string) $validated['cv_mode'],
            'cv.external_url' => is_string($validated['cv_external_url'] ?? null) ? $validated['cv_external_url'] : null,
        ], 'cv', $actor->id);

        $settings->setMany([
            'commerce.currency' => strtoupper((string) $validated['currency']),
            'commerce.tax_rate_bps' => (string) ((int) $validated['tax_rate_bps']),
            'commerce.business_name' => (string) $validated['business_name'],
            'commerce.billing_email' => (string) $validated['billing_email'],
            'commerce.business_address' => is_string($validated['business_address'] ?? null) ? $validated['business_address'] : '',
            'commerce.tax_id' => is_string($validated['tax_id'] ?? null) ? $validated['tax_id'] : '',
            'commerce.invoice_footer' => is_string($validated['invoice_footer'] ?? null) ? $validated['invoice_footer'] : '',
        ], 'commerce', $actor->id);

        return response()->json([
            'message' => 'Platform and portfolio settings saved.',
            'cv_action' => $settings->cvAction(),
        ]);
    }

    public function uploadCv(Request $request, SiteSettings $settings): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $request->validate([
            'cv_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $file = $request->file('cv_pdf');

        if (! $file instanceof UploadedFile) {
            return response()->json(['message' => 'No PDF file uploaded.'], 422);
        }

        $header = @file_get_contents($file->getRealPath(), false, null, 0, 5);
        if (! is_string($header) || $header !== '%PDF-') {
            throw ValidationException::withMessages([
                'cv_pdf' => ['The uploaded file must be a genuine PDF document (%PDF- header required).'],
            ]);
        }

        $oldPath = $settings->cvFilePath();
        if ($oldPath !== null && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $storedPath = $file->store('cv', 'local');

        if (! is_string($storedPath)) {
            return response()->json(['message' => 'Failed to store uploaded PDF.'], 500);
        }

        $settings->setMany([
            'cv.file_path' => $storedPath,
            'cv.file_name' => $file->getClientOriginalName(),
            'cv.mode' => 'uploaded',
        ], 'cv', $actor->id);

        return response()->json([
            'message' => 'CV PDF uploaded and set as active download.',
            'cv_file_name' => $settings->cvFileName(),
            'cv_action' => $settings->cvAction(),
        ], 201);
    }

    public function deleteCv(Request $request, SiteSettings $settings): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldPath = $settings->cvFilePath();
        if ($oldPath !== null && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $settings->setMany([
            'cv.file_path' => null,
            'cv.mode' => 'resume',
        ], 'cv', $actor->id);

        return response()->json([
            'message' => 'Uploaded CV removed; reverted to web Resume mode.',
            'cv_action' => $settings->cvAction(),
        ]);
    }
}
