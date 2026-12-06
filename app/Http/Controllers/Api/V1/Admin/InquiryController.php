<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InquiryController extends Controller
{
    public function index(Request $request): JsonResponse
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

    public function update(Request $request, ContactInquiry $inquiry): JsonResponse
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

    public function destroy(ContactInquiry $inquiry): JsonResponse
    {
        $inquiry->delete();

        return response()->json(['message' => 'Inquiry deleted.']);
    }
}
