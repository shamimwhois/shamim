<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CustomerReview;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds realistic, domain-authentic verified client satisfaction reviews
 * demonstrating architecture engagements, custom SaaS builds, security audits,
 * marketplace packages, and live consultation support.
 *
 * Strictly idempotent: skips seeding if any customer reviews already exist.
 */
class CustomerReviewSeeder extends Seeder
{
    public function run(): void
    {
        if (CustomerReview::query()->exists()) {
            return;
        }

        $featuredProduct = Product::query()->published()->orderByDesc('is_featured')->first();

        $rows = [
            [
                'reviewer_name' => 'Daniel Lindqvist',
                'reviewer_email' => 'daniel.lindqvist@nordicpay.example',
                'reviewer_role' => 'VP of Engineering',
                'reviewer_company' => 'NordicPay Systems',
                'reviewer_location' => 'Stockholm, Sweden',
                'service_category' => 'architecture',
                'project_title' => 'Multi-Gateway Billing & Ledger Core (Laravel 13)',
                'outcome_highlight' => 'p99 latency cut 68% · Zero downtime cutover',
                'rating' => 5,
                'quality_rating' => 5,
                'communication_rating' => 5,
                'timeliness_rating' => 5,
                'would_recommend' => true,
                'headline' => 'Rare principal-level discipline from schema design through production cutover',
                'body' => 'Shamim redesigned our payment webhook ledger and queue topology under strict zero-downtime constraints. Every PR arrived with PHPStan Level 7 passing, idempotency tests, and crystal-clear runbooks. Our engineering team still uses the architecture patterns he left behind.',
                'source' => CustomerReview::SOURCE_INVITE,
                'status' => CustomerReview::STATUS_APPROVED,
                'is_verified' => true,
                'is_featured' => true,
                'helpful_count' => 19,
                'admin_reply' => 'Thank you Daniel — migrating live settlement queues with zero dropped webhooks was a great team effort with your engineers.',
                'days_ago' => 11,
            ],
            [
                'reviewer_name' => 'Farhana Rahman',
                'reviewer_email' => 'farhana@dhakacommerce.example',
                'reviewer_role' => 'Founder & CEO',
                'reviewer_company' => 'BazaarFlow Commerce',
                'reviewer_location' => 'Dhaka, Bangladesh',
                'service_category' => 'custom_build',
                'project_title' => 'Multi-Vendor SaaS with bKash, Nagad & SSLCommerz',
                'outcome_highlight' => 'Shipped 2 weeks early · 99.98% checkout success',
                'rating' => 5,
                'quality_rating' => 5,
                'communication_rating' => 5,
                'timeliness_rating' => 5,
                'would_recommend' => true,
                'headline' => 'Production-ready local & international payments with zero simulation shortcuts',
                'body' => 'We needed Stripe alongside real SSLCommerz, bKash, and Nagad flows plus automated invoicing and seller payouts. Shamim delivered a clean Laravel + React codebase with verifiable webhook signatures, reconciliation dashboards, and direct Telegram ops alerts.',
                'source' => CustomerReview::SOURCE_INVITE,
                'status' => CustomerReview::STATUS_APPROVED,
                'is_verified' => true,
                'is_featured' => true,
                'helpful_count' => 14,
                'admin_reply' => 'Appreciated, Farhana! Wishing BazaarFlow massive growth this quarter.',
                'days_ago' => 23,
            ],
            [
                'reviewer_name' => 'Marcus Vance',
                'reviewer_email' => 'mvance@veritascloud.example',
                'reviewer_role' => 'Chief Technology Officer',
                'reviewer_company' => 'Veritas Cloud Security',
                'reviewer_location' => 'London, UK',
                'service_category' => 'security_audit',
                'project_title' => 'OWASP Top 10 & API Authorization Hardening Audit',
                'outcome_highlight' => '11 critical/high findings patched in 5 days',
                'rating' => 5,
                'quality_rating' => 5,
                'communication_rating' => 5,
                'timeliness_rating' => 5,
                'would_recommend' => true,
                'headline' => 'Found real tenant-isolation and upload edge cases our previous pen-test missed',
                'body' => 'Unlike checkbox auditors who hand over a generic PDF, Shamim reproduced every IDOR, SSRF, and file-upload vector with automated Pest regression tests and fixed them cleanly in our repository. Worth every dollar.',
                'source' => CustomerReview::SOURCE_INVITE,
                'status' => CustomerReview::STATUS_APPROVED,
                'is_verified' => true,
                'is_featured' => true,
                'helpful_count' => 22,
                'admin_reply' => null,
                'days_ago' => 34,
            ],
            [
                'reviewer_name' => 'Elena Rostova',
                'reviewer_email' => 'elena@pulseops.example',
                'reviewer_role' => 'Head of Product',
                'reviewer_company' => 'PulseOps Analytics',
                'reviewer_location' => 'Berlin, Germany',
                'service_category' => 'marketplace_package',
                'product_id' => $featuredProduct?->id,
                'project_title' => $featuredProduct !== null ? $featuredProduct->name : 'Production Laravel Architecture Kit',
                'outcome_highlight' => 'Saved ~6 weeks of boilerplate & RBAC setup',
                'rating' => 5,
                'quality_rating' => 5,
                'communication_rating' => 5,
                'timeliness_rating' => 4,
                'would_recommend' => true,
                'headline' => 'Cleanest Laravel + React TypeScript foundation we have licensed',
                'body' => 'Strict TypeScript, semantic Dark/Light theme tokens, real RBAC enforcement, and clean Pest suites out of the box. Installation took under twenty minutes and our team moved straight into core business features.',
                'source' => CustomerReview::SOURCE_ORDER,
                'status' => CustomerReview::STATUS_APPROVED,
                'is_verified' => true,
                'is_featured' => true,
                'helpful_count' => 11,
                'admin_reply' => 'Glad the kit accelerated your launch, Elena! Reach out anytime via the support hub if your team wants custom module extensions.',
                'days_ago' => 46,
            ],
            [
                'reviewer_name' => 'Tariq Al-Mansoor',
                'reviewer_email' => 'tariq@gulflogistics.example',
                'reviewer_role' => 'Director of Digital Platforms',
                'reviewer_company' => 'GulfRoute Logistics',
                'reviewer_location' => 'Dubai, UAE',
                'service_category' => 'consultation',
                'project_title' => 'AI Support Automation & Telegram Operations Bridge',
                'outcome_highlight' => '64% Tier-1 tickets resolved automatically',
                'rating' => 5,
                'quality_rating' => 5,
                'communication_rating' => 5,
                'timeliness_rating' => 5,
                'would_recommend' => true,
                'headline' => 'Transparent scope estimation and pragmatic AI architecture with zero hype',
                'body' => 'Started right through his AI project planner, attached our RFP PDF, received a clear USD estimate and architecture roadmap, then moved straight into implementation. Two-way Telegram escalation kept our ops team in full control.',
                'source' => CustomerReview::SOURCE_AI_CHAT,
                'status' => CustomerReview::STATUS_APPROVED,
                'is_verified' => true,
                'is_featured' => true,
                'helpful_count' => 9,
                'admin_reply' => null,
                'days_ago' => 58,
            ],
            [
                'reviewer_name' => 'Sofia Chen',
                'reviewer_email' => 'sofia@brightledger.example',
                'reviewer_role' => 'Staff Engineer',
                'reviewer_company' => 'BrightLedger AI',
                'reviewer_location' => 'Toronto, Canada',
                'service_category' => 'support',
                'project_title' => 'PHP 8.5 & Laravel 13 Upgrade Advisory',
                'outcome_highlight' => 'Full upgrade completed in 1 sprint',
                'rating' => 4,
                'quality_rating' => 5,
                'communication_rating' => 5,
                'timeliness_rating' => 4,
                'would_recommend' => true,
                'headline' => 'Fast, deeply technical guidance that unblocked our Laravel upgrade',
                'body' => 'Clear breakdown of deprecated middleware, queue worker memory leaks, and strict Larastan rules. Minor scheduling shift on our second review session, but the technical depth and written checklist were outstanding.',
                'source' => CustomerReview::SOURCE_WEB,
                'status' => CustomerReview::STATUS_APPROVED,
                'is_verified' => true,
                'is_featured' => true,
                'helpful_count' => 7,
                'admin_reply' => null,
                'days_ago' => 72,
            ],
        ];

        foreach ($rows as $row) {
            $daysAgo = $row['days_ago'];
            $publishedAt = now()->subDays($daysAgo);

            $review = new CustomerReview([
                'reviewer_name' => $row['reviewer_name'],
                'reviewer_email' => $row['reviewer_email'],
                'reviewer_role' => $row['reviewer_role'],
                'reviewer_company' => $row['reviewer_company'],
                'reviewer_location' => $row['reviewer_location'],
                'service_category' => $row['service_category'],
                'project_title' => $row['project_title'],
                'outcome_highlight' => $row['outcome_highlight'],
                'rating' => $row['rating'],
                'quality_rating' => $row['quality_rating'],
                'communication_rating' => $row['communication_rating'],
                'timeliness_rating' => $row['timeliness_rating'],
                'would_recommend' => $row['would_recommend'],
                'headline' => $row['headline'],
                'body' => $row['body'],
            ]);

            $review->public_id = (string) Str::ulid();
            $review->product_id = $row['product_id'] ?? null;
            $review->source = $row['source'];
            $review->status = $row['status'];
            $review->is_verified = $row['is_verified'];
            $review->is_featured = $row['is_featured'];
            $review->helpful_count = $row['helpful_count'];
            $review->admin_reply = $row['admin_reply'];
            $review->admin_replied_at = $row['admin_reply'] !== null ? $publishedAt->copy()->addHours(6) : null;
            $review->published_at = $publishedAt;
            $review->created_at = $publishedAt;
            $review->updated_at = $publishedAt;
            $review->save();
        }
    }
}
