<?php

declare(strict_types=1);

namespace App\Enums;

enum HiringRole: string
{
    case JuniorDeveloper = 'junior_developer';
    case MidLevelDeveloper = 'mid_level_developer';
    case SeniorDeveloper = 'senior_developer';
    case BackendDeveloper = 'backend_developer';
    case FrontendDeveloper = 'frontend_developer';
    case SystemDesign = 'system_design';

    public function label(): string
    {
        return match ($this) {
            self::JuniorDeveloper => 'Junior Developer',
            self::MidLevelDeveloper => 'Mid-Level Developer',
            self::SeniorDeveloper => 'Senior Developer',
            self::BackendDeveloper => 'Backend Engineer',
            self::FrontendDeveloper => 'Frontend Engineer',
            self::SystemDesign => 'System Design & Architecture',
        };
    }

    public function labelBn(): string
    {
        return match ($this) {
            self::JuniorDeveloper => 'জুনিয়র ডেভেলপার',
            self::MidLevelDeveloper => 'মিড-লেভেল ডেভেলপার',
            self::SeniorDeveloper => 'সিনিয়র ডেভেলপার',
            self::BackendDeveloper => 'ব্যাকএন্ড ডেভেলপার',
            self::FrontendDeveloper => 'ফ্রন্টএন্ড ডেভেলপার',
            self::SystemDesign => 'সিস্টেম ডিজাইন ও আর্কিটেকচার',
        };
    }

    public function track(): string
    {
        return match ($this) {
            self::JuniorDeveloper, self::MidLevelDeveloper, self::SeniorDeveloper => 'Level Track',
            self::BackendDeveloper, self::FrontendDeveloper, self::SystemDesign => 'Specialization',
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::JuniorDeveloper => 'Clean feature implementation, bug resolution, automated Pest/Jest tests, and disciplined agile team collaboration.',
            self::MidLevelDeveloper => 'Independent full-stack module delivery, REST API development, interactive UI flows, and database optimization.',
            self::SeniorDeveloper => 'End-to-end production ownership, code reviews, security hardening, performance tuning, and engineering mentorship.',
            self::BackendDeveloper => 'Laravel 13, PHP 8.5, MySQL/PostgreSQL, Sanctum auth, multi-gateway payments, queues, webhooks & high-throughput APIs.',
            self::FrontendDeveloper => 'React 19, TypeScript, Tailwind CSS v4, responsive design systems, dark/light theming, accessibility & Core Web Vitals.',
            self::SystemDesign => 'High-scale system architecture, ERD & composite indexing, zero-downtime migrations, OWASP security & AI/MCP agent systems.',
        };
    }

    /**
     * @return list<string>
     */
    public function skills(): array
    {
        return match ($this) {
            self::JuniorDeveloper => ['Laravel', 'PHP 8.5', 'React', 'Git / CI', 'Pest Tests'],
            self::MidLevelDeveloper => ['Laravel 13', 'REST APIs', 'React + TS', 'MySQL', 'Redis'],
            self::SeniorDeveloper => ['Architecture', 'Code Review', 'Security', 'Performance', 'Mentoring'],
            self::BackendDeveloper => ['Laravel 13', 'PHP 8.5', 'PostgreSQL/MySQL', 'Queues & Redis', 'Payments'],
            self::FrontendDeveloper => ['React 19', 'TypeScript', 'Tailwind v4', 'Design Systems', 'WCAG AA'],
            self::SystemDesign => ['Distributed APIs', 'DB Modeling', 'Zero-Downtime', 'OWASP', 'AI / MCP'],
        };
    }

    public function defaultSubject(): string
    {
        return "Hiring Inquiry — {$this->label()}";
    }

    /**
     * Full structured catalog consumed by Web SPA, Native Android App & AI Brain.
     *
     * @return list<array{
     *     value: string,
     *     label: string,
     *     label_bn: string,
     *     track: string,
     *     summary: string,
     *     skills: list<string>,
     *     default_subject: string
     * }>
     */
    public static function catalog(): array
    {
        return array_map(
            static fn (self $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
                'label_bn' => $role->labelBn(),
                'track' => $role->track(),
                'summary' => $role->summary(),
                'skills' => $role->skills(),
                'default_subject' => $role->defaultSubject(),
            ],
            self::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string, label_bn: string}>
     */
    public static function engagementModels(): array
    {
        return [
            ['value' => 'full_time', 'label' => 'Full-Time Role', 'label_bn' => 'ফুল-টাইম'],
            ['value' => 'part_time', 'label' => 'Part-Time / Retainer', 'label_bn' => 'পার্ট-টাইম'],
            ['value' => 'contract', 'label' => 'Contract / Freelance', 'label_bn' => 'কন্ট্রাক্ট / প্রজেক্ট'],
            ['value' => 'advisory', 'label' => 'Architecture Advisory / Audit', 'label_bn' => 'সিস্টেম ডিজাইন / অ্যাডভাইজরি'],
        ];
    }

    public static function engagementLabel(?string $model): ?string
    {
        return match ($model) {
            'full_time' => 'Full-Time Role',
            'part_time' => 'Part-Time / Retainer',
            'contract' => 'Contract / Freelance',
            'advisory' => 'Architecture Advisory / Audit',
            default => null,
        };
    }

    public static function detectFromText(string $text): ?self
    {
        $lower = mb_strtolower(trim($text));

        if (preg_match('/(system\s*design|system\s*architect|architecture\s+advisory|সিস্টেম\s*ডিজাইন|আর্কিটেকচার)/iu', $lower) === 1) {
            return self::SystemDesign;
        }
        if (preg_match('/(junior\s*(dev|developer|engineer)?|জুনিয়র|জুনিয়র)/iu', $lower) === 1) {
            return self::JuniorDeveloper;
        }
        if (preg_match('/(mid[\s-]?level\s*(dev|developer|engineer)?|মিড[\s-]?লেভেল)/iu', $lower) === 1) {
            return self::MidLevelDeveloper;
        }
        if (preg_match('/(senior\s*(dev|developer|engineer)?|staff\s+engineer|principal\s+engineer|সিনিয়র|সিনিয়র)/iu', $lower) === 1) {
            return self::SeniorDeveloper;
        }
        if (preg_match('/(back[\s-]?end\s*(dev|developer|engineer)?|ব্যাকএন্ড|ব্যাক[\s-]?এন্ড)/iu', $lower) === 1) {
            return self::BackendDeveloper;
        }
        if (preg_match('/(front[\s-]?end\s*(dev|developer|engineer)?|ফ্রন্টএন্ড|ফ্রন্ট[\s-]?এন্ড)/iu', $lower) === 1) {
            return self::FrontendDeveloper;
        }

        return null;
    }
}
