<?php

namespace App\Ai\Tools;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\AiConversation;
use App\Models\ContactInquiry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CaptureProjectBriefTool implements Tool
{
    public function __construct(
        private readonly ?AiConversation $conversation = null,
    ) {}

    public function description(): Stringable|string
    {
        return 'Record or update a prospective client or recruiter project brief (name, email, company, project type, budget, timeline, scope summary) directly inside the CRM inquiries database.';
    }

    public function handle(Request $request): Stringable|string
    {
        $conv = $this->conversation;
        $name = trim((string) ($request['name'] ?? ($conv !== null ? ($conv->visitor_name ?? '') : '')));
        $email = strtolower(trim((string) ($request['email'] ?? ($conv !== null ? ($conv->visitor_email ?? '') : ''))));
        $company = trim((string) ($request['company'] ?? ($conv !== null ? ($conv->visitor_company ?? '') : '')));
        $projectType = trim((string) ($request['project_type'] ?? 'consulting'));
        $budget = trim((string) ($request['budget_range'] ?? ''));
        $timeline = trim((string) ($request['timeline'] ?? ''));
        $summary = trim((string) ($request['scope_summary'] ?? ''));

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $summary === '') {
            return (string) json_encode([
                'saved' => false,
                'error' => 'Please collect visitor name, valid email address, and a brief project scope summary before saving.',
            ]);
        }

        $allowedTypes = ['hiring', 'consulting', 'support', 'general'];
        $mappedType = in_array($projectType, $allowedTypes, true) ? $projectType : 'consulting';
        $inquiryType = InquiryType::normalize($mappedType);

        $details = array_filter([
            $budget !== '' ? "Budget: {$budget}" : null,
            $timeline !== '' ? "Timeline: {$timeline}" : null,
            $summary,
        ]);

        $inquiry = $conv?->inquiry;

        if ($inquiry === null) {
            $inquiry = new ContactInquiry;
            $inquiry->forceFill([
                'name' => mb_substr($name, 0, 120),
                'email' => mb_substr($email, 0, 160),
                'company' => $company !== '' ? mb_substr($company, 0, 140) : null,
                'type' => $inquiryType,
                'subject' => 'AI Concierge Brief — '.mb_substr($name, 0, 80),
                'message' => mb_substr(implode("\n", $details), 0, 4000),
                'status' => InquiryStatus::New,
            ])->save();
        } else {
            $inquiry->forceFill([
                'name' => mb_substr($name, 0, 120),
                'email' => mb_substr($email, 0, 160),
                'company' => $company !== '' ? mb_substr($company, 0, 140) : $inquiry->company,
                'type' => $inquiryType,
                'message' => mb_substr(implode("\n", $details), 0, 4000),
            ])->save();
        }

        if ($this->conversation !== null) {
            $this->conversation->forceFill([
                'visitor_name' => mb_substr($name, 0, 120),
                'visitor_email' => mb_substr($email, 0, 160),
                'visitor_company' => $company !== '' ? mb_substr($company, 0, 140) : $this->conversation->visitor_company,
                'project_type' => $mappedType,
                'budget_range' => $budget !== '' ? mb_substr($budget, 0, 80) : $this->conversation->budget_range,
                'timeline' => $timeline !== '' ? mb_substr($timeline, 0, 80) : $this->conversation->timeline,
                'contact_inquiry_id' => $inquiry->id,
            ])->save();
        }

        return (string) json_encode([
            'saved' => true,
            'inquiry_id' => $inquiry->id,
            'message' => 'Project brief recorded in CRM.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required()->description('Client or recruiter full name.'),
            'email' => $schema->string()->required()->description('Valid contact email address.'),
            'company' => $schema->string()->description('Optional company or organization name.'),
            'project_type' => $schema->string()->enum(['hiring', 'consulting', 'support', 'general'])->description('Category of engagement.'),
            'budget_range' => $schema->string()->description('Optional budget range or compensation band.'),
            'timeline' => $schema->string()->description('Optional target launch or start date.'),
            'scope_summary' => $schema->string()->required()->description('Concise summary of project goals, architecture needs, or role details.'),
        ];
    }
}
