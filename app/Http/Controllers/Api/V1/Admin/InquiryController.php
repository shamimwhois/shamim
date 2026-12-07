<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ApiPresenter;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InquiryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('type', ''));
        $search = trim((string) $request->query('q', ''));

        $query = ContactInquiry::query()->latest();

        if ($status !== '' && InquiryStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($type !== '' && InquiryType::tryFrom($type) !== null) {
            $query->where('type', $type);
        }

        if ($search !== '') {
            SqlLike::whereContains($query, ['name', 'email', 'company', 'subject', 'message'], $search);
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

    public function update(Request $request, ContactInquiry $inquiry, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{status: string, admin_notes?: string|null} $validated */
        $validated = $request->validate([
            'status' => ['required', Rule::enum(InquiryStatus::class)],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldStatus = $inquiry->status->value;
        $newStatus = InquiryStatus::from($validated['status']);
        $inquiry->status = $newStatus;
        if (array_key_exists('admin_notes', $validated)) {
            $inquiry->admin_notes = $validated['admin_notes'] !== null ? trim((string) $validated['admin_notes']) ?: null : null;
        }
        if ($newStatus === InquiryStatus::Replied && $inquiry->replied_at === null) {
            $inquiry->replied_at = now()->toImmutable();
        }
        $inquiry->save();

        $audit->record($actor, 'inquiry.updated', 'ContactInquiry', $inquiry->id, ['status' => $oldStatus], ['status' => $newStatus->value], $request);

        return response()->json([
            'message' => 'Inquiry updated.',
            'inquiry' => ApiPresenter::inquiry($inquiry),
        ]);
    }

    public function destroy(Request $request, ContactInquiry $inquiry, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $inquiry->id;
        $inquiry->delete();
        $audit->record($actor, 'inquiry.deleted', 'ContactInquiry', $id, null, null, $request);

        return response()->json(['message' => 'Inquiry deleted.']);
    }
}
