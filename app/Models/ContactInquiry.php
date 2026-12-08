<?php

namespace App\Models;

use App\Enums\HiringRole;
use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $company
 * @property InquiryType $type
 * @property string|null $hiring_role
 * @property string|null $engagement_model
 * @property string $subject
 * @property string $message
 * @property InquiryStatus $status
 * @property string|null $ip_hash
 * @property CarbonImmutable|null $replied_at
 * @property string|null $admin_notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'company', 'type', 'hiring_role', 'engagement_model', 'subject', 'message'])]
class ContactInquiry extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InquiryType::class,
            'status' => InquiryStatus::class,
            'replied_at' => 'immutable_datetime',
        ];
    }

    public function hiringRoleLabel(): ?string
    {
        if (! filled($this->hiring_role)) {
            return null;
        }

        return HiringRole::tryFrom((string) $this->hiring_role)?->label() ?? (string) $this->hiring_role;
    }

    public function engagementModelLabel(): ?string
    {
        return HiringRole::engagementLabel($this->engagement_model);
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->where('status', InquiryStatus::New->value);
    }
}
