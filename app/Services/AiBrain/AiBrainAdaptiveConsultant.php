<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiConversation;

/**
 * Project-type-adaptive consultative question planner.
 *
 * Determines the SINGLE most helpful, natural, human-level follow-up question
 * and curated suggestions based on the client's chosen project category,
 * collected requirements, uploaded documents, and custom specifics status.
 */
final readonly class AiBrainAdaptiveConsultant
{
    /**
     * Determine the next best consultative question & smart suggestions for the current turn.
     *
     * @param  array<string, mixed>  $intake
     * @return array{
     *     next_slot: string,
     *     question_en: string,
     *     question_bn: string,
     *     suggestion_tip_en: string,
     *     suggestion_tip_bn: string,
     *     quick_replies: list<string>
     * }
     */
    public function nextQuestion(AiConversation $conversation, array $intake, string $locale): array
    {
        $category = is_string($intake['project_category'] ?? null) && $intake['project_category'] !== ''
            ? $intake['project_category']
            : null;
        /** @var list<string> $features */
        $features = is_array($intake['features'] ?? null) ? array_values($intake['features']) : [];
        $hasScope = $features !== [] || (filled($intake['business_goal'] ?? null) && mb_strlen((string) $intake['business_goal']) >= 28);
        $hasPlatform = filled($intake['platform'] ?? null);
        $hasSpecifics = filled($intake['custom_specifics'] ?? null) || filled($intake['document_summary'] ?? null) || ! empty($intake['specifics_confirmed']);
        $hasTimelineOrBudget = filled($conversation->timeline)
            || filled($conversation->budget_range)
            || filled($intake['timeline'] ?? null)
            || filled($intake['budget_range'] ?? null);
        $hasContact = filled($conversation->visitor_name)
            && filled($conversation->visitor_email)
            && filter_var((string) $conversation->visitor_email, FILTER_VALIDATE_EMAIL) !== false;

        $isBn = $locale === AiConversation::LOCALE_BN;

        if ($category === null) {
            return [
                'next_slot' => 'project_category',
                'question_en' => 'What kind of product or business problem are you looking to solve (e.g., E-Commerce storefront, Multi-Tenant SaaS, internal ERP/CRM, Mobile API, or AI automation)?',
                'question_bn' => 'আপনার ব্যবসা বা আইডিয়ার মূল লক্ষ্য কী — অনলাইন শপ/ই-কমার্স, SaaS সফটওয়্যার, অফিস ERP/CRM, মোবাইল অ্যাপ API, নাকি AI অটোমেশন?',
                'suggestion_tip_en' => 'Share even a rough 1-line idea — I will suggest the right architecture and walk you through one question at a time.',
                'suggestion_tip_bn' => 'এক লাইনে আইডিয়া বললেই আমি সঠিক আর্কিটেকচার সাজেস্ট করে একটার পর একটা প্রশ্ন করে সম্পূর্ণ প্ল্যান ও প্রাইস বের করে দেব।',
                'quick_replies' => $isBn
                    ? ['ই-কমার্স ও পেমেন্ট ওয়েবসাইট', 'মাল্টি-টেন্যান্ট SaaS অ্যাপ', 'বিজনেস ERP / ইনভেন্টরি', 'AI চ্যাটবট ও অটোমেশন']
                    : ['E-Commerce + Payments', 'Multi-Tenant SaaS Platform', 'Business ERP / Inventory', 'AI Support & Automation'],
            ];
        }

        if (! $hasScope) {
            return $this->categoryScopeQuestion($category, $isBn);
        }

        if (! $hasPlatform) {
            return [
                'next_slot' => 'platform',
                'question_en' => 'How will your customers and team use it — a responsive Web App (Laravel + React), Web + Mobile App REST API, or Backend API only? And roughly how many users do you expect at launch?',
                'question_bn' => 'ইউজাররা এটি কীভাবে ব্যবহার করবেন — ওয়েব অ্যাপ (Laravel + React), ওয়েব + মোবাইল অ্যাপ API, নাকি শুধু ব্যাকএন্ড API? আর শুরুতে আনুমানিক কতজন ইউজার আশা করছেন?',
                'suggestion_tip_en' => 'Starting with Laravel 13 API + React 19 SPA lets you launch fast on web and plug in Flutter/React Native mobile apps later with zero backend rewrite.',
                'suggestion_tip_bn' => 'Laravel 13 API + React 19 দিয়ে শুরু করলে ওয়েবে দ্রুত লঞ্চ করা যায় এবং পরে কোনো ব্যাকএন্ড রিরাইট ছাড়াই Flutter/React Native মোবাইল অ্যাপ যুক্ত করা যায়।',
                'quick_replies' => $isBn
                    ? ['ওয়েব অ্যাপ (Laravel + React)', 'ওয়েব + মোবাইল অ্যাপ API', 'শুধু ব্যাকএন্ড API ও অ্যাডমিন']
                    : ['Full-Stack Web App (Laravel + React)', 'Web App + Mobile REST API', 'Backend API & Admin Panel Only'],
            ];
        }

        if (! $hasSpecifics) {
            return [
                'next_slot' => 'custom_specifics',
                'question_en' => 'Before I lock in your tailored price breakdown, do you have any specific custom workflows, third-party integrations, design references, or a requirements PDF/DOCX you would like to attach using the paperclip button?',
                'question_bn' => 'আপনার প্রজেক্টের চূড়ান্ত প্রাইস ও রোডম্যাপ বের করার আগে জানতে চাই — আপনার কি কোনো স্পেসিফিক কাস্টম নিয়ম, থার্ড-পার্টি ইন্টিগ্রেশন, রেফারেন্স সাইট বা কোনো রিকোয়ারমেন্ট ডকুমেন্ট (PDF/DOCX) আছে? চাইলে নিচের পেপারক্লিপ বাটন দিয়ে ফাইল আপলোড করতে পারেন!',
                'suggestion_tip_en' => 'Uploading an RFP, feature sheet, or screenshot lets me refine your architecture and cost estimate automatically.',
                'suggestion_tip_bn' => 'আপনার কোনো স্পেসিফিকেশন বা ডকুমেন্ট আপলোড করলে আমি সাথে সাথে সেটি পড়ে আরও নিখুঁত প্রাইস ও আর্কিটেকচার তৈরি করে দেব।',
                'quick_replies' => $isBn
                    ? ['না, এগুলোই মূল রিকোয়ারমেন্ট — প্রাইস বলুন', 'কাস্টম অ্যাডমিন রিপোর্ট ও রোল পারমিশন লাগবে', 'আমার ডকুমেন্ট আপলোড করবো']
                    : ['No extra specifics — show my price estimate', 'Need custom RBAC roles & PDF reports', 'I will upload a requirements doc now'],
            ];
        }

        if (! $hasTimelineOrBudget) {
            return [
                'next_slot' => 'timeline_and_budget',
                'question_en' => 'What target launch window are you aiming for (e.g., 4–6 weeks, 2–3 months, or urgent), and does the estimated range above fit your comfort zone?',
                'question_bn' => 'আপনি কত দিনের মধ্যে প্রজেক্টটি লঞ্চ করতে চান (যেমন ৪–৬ সপ্তাহ, ২ মাস, নাকি জরুরি) এবং উপরের আনুমানিক প্রাইস রেঞ্জটি কি আপনার বাজেটের সাথে সামঞ্জস্যপূর্ণ?',
                'suggestion_tip_en' => 'We can also phase the build into an MVP first so you launch earlier on a leaner initial budget.',
                'suggestion_tip_bn' => 'চাইলে আমরা প্রথমে MVP ফেজ করে কম বাজেটে দ্রুত লঞ্চ করতে পারি, তারপর ধাপে ধাপে অ্যাডভান্সড ফিচার যোগ করব।',
                'quick_replies' => $isBn
                    ? ['৪–৬ সপ্তাহ · বাজেট ঠিক আছে', 'MVP ফেজ করে কম বাজেটে শুরু করতে চাই', 'জরুরি (২–৩ সপ্তাহ) · দ্রুত লঞ্চ']
                    : ['4–6 weeks · Estimate fits well', 'Let’s phase an MVP for leaner budget', 'Urgent launch (2–3 weeks)'],
            ];
        }

        if (! $hasContact) {
            return [
                'next_slot' => 'client_contact',
                'question_en' => 'Everything is mapped out! Share your name and email (plus optional company or WhatsApp) so I can save your full Architecture Blueprint & Itemized Quote directly for Shamim to review.',
                'question_bn' => 'সব তথ্য চমৎকারভাবে সাজানো হয়ে গেছে! আপনার নাম ও ইমেইল (চাইলে কোম্পানি বা হোয়াটসঅ্যাপ) দিলে আমি এখনই আপনার সম্পূর্ণ আর্কিটেকচার ব্লুপ্রিন্ট ও প্রাইস এস্টিমেট শামীমের CRM-এ সেভ করে দেব।',
                'suggestion_tip_en' => 'You can also click Telegram Handoff below at any moment to speak directly with Shamim.',
                'suggestion_tip_bn' => 'চাইলে নিচের Telegram Handoff বাটনে ক্লিক করে সরাসরি শামীমের সাথেও লাইভ কথা বলতে পারবেন।',
                'quick_replies' => $isBn
                    ? ['আমার নাম রহিম, rahim@company.com', 'সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলবো']
                    : ['My name is Alex Morgan, alex@company.com', 'Connect directly with Shamim on Telegram'],
            ];
        }

        return [
            'next_slot' => 'proposal_ready',
            'question_en' => 'Your full blueprint, itemized pricing, and CRM brief are ready! Would you like to adjust any module, upload an additional specification file, or connect live with Shamim on Telegram?',
            'question_bn' => 'আপনার সম্পূর্ণ প্রজেক্ট ব্লুপ্রিন্ট, প্রাইস ব্রেকডাউন এবং CRM ব্রিফ রেডি! আপনি কি কোনো মডিউল পরিবর্তন করতে চান, আরও ডকুমেন্ট আপলোড করবেন, নাকি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলবেন?',
            'suggestion_tip_en' => 'Any additional document or requirement change updates your estimate immediately.',
            'suggestion_tip_bn' => 'যেকোনো নতুন ফিচার বা ডকুমেন্ট যোগ করলে সাথে সাথেই প্রাইস ও ব্লুপ্রিন্ট আপডেট হবে।',
            'quick_replies' => $isBn
                ? ['টেলিগ্রামে শামীমের সাথে লাইভ কথা বলুন', 'নতুন করে আরেকটি প্রজেক্ট প্ল্যান করুন']
                : ['Connect live with Shamim on Telegram', 'Adjust features & recalculate price'],
        ];
    }

    /**
     * Category-specific consultative requirements question (human-grade domain probing).
     *
     * @return array{
     *     next_slot: string,
     *     question_en: string,
     *     question_bn: string,
     *     suggestion_tip_en: string,
     *     suggestion_tip_bn: string,
     *     quick_replies: list<string>
     * }
     */
    private function categoryScopeQuestion(string $category, bool $isBn): array
    {
        return match ($category) {
            'ecommerce' => [
                'next_slot' => 'requirements_scope',
                'question_en' => 'Will this be a single-brand online store or a multi-vendor marketplace? And which payment gateways matter most — local Bangladesh (bKash, Nagad, SSLCommerz), global (Stripe/PayPal), or both?',
                'question_bn' => 'এটি কি আপনার নিজস্ব ব্র্যান্ডের সিঙ্গেল অনলাইন শপ হবে, নাকি মাল্টি-ভেন্ডর মার্কেটপ্লেস? আর পেমেন্ট হিসেবে bKash/Nagad/SSLCommerz, Stripe, নাকি উভয়ই লাগবে?',
                'suggestion_tip_en' => 'I recommend idempotent order ledgers + automated PDF invoices from day one so stock never oversells during flash sales.',
                'suggestion_tip_bn' => 'শুরু থেকেই রো-লকড ইনভেন্টরি ও অটো পিডিএফ ইনভয়েস রাখলে ফ্ল্যাশ সেলেও কখনো ওভারসেল বা ডাবল-চার্জ হয় না।',
                'quick_replies' => $isBn
                    ? ['সিঙ্গেল শপ + bKash/Nagad/SSLCommerz + ইনভেন্টরি', 'মাল্টি-ভেন্ডর মার্কেটপ্লেস + Stripe + bKash', 'ডিজিটাল প্রোডাক্ট + অটো লাইসেন্স ডেলিভারি']
                    : ['Single store + bKash/SSLCommerz + Inventory', 'Multi-vendor marketplace + Stripe & bKash', 'Digital products + Automated licenses & invoices'],
            ],
            'saas' => [
                'next_slot' => 'requirements_scope',
                'question_en' => 'Will customers join as isolated B2B organizations/teams (multi-tenant workspaces + roles) or individual accounts? And how will you monetize — tiered subscriptions, usage metering, or one-time plans?',
                'question_bn' => 'আপনার SaaS-এ কি আলাদা আলাদা কোম্পানি/টিম ওয়ার্কস্পেস (মাল্টি-টেন্যান্ট + রোল পারমিশন) থাকবে নাকি সিঙ্গেল ইউজার? আর বিলিং কি মাসিক সাবস্ক্রিপশন হবে?',
                'suggestion_tip_en' => 'Designing clean tenant boundaries and RBAC policies in Week 1 prevents costly Year-2 rewrites.',
                'suggestion_tip_bn' => 'প্রথম সপ্তাহেই মাল্টি-টেন্যান্ট আইসোলেশন ও রোল পারমিশন (RBAC) সাজিয়ে নিলে পরে স্কেল করতে কোনো রিরাইট লাগে না।',
                'quick_replies' => $isBn
                    ? ['মাল্টি-টেন্যান্ট টিম ওয়ার্কস্পেস + সাবস্ক্রিপশন + RBAC', 'অ্যানালিটিক্স ড্যাশবোর্ড + API + টিম ইনভাইট', 'সাবস্ক্রিপশন + Stripe/SSLCommerz বিলিং']
                    : ['Multi-tenant workspaces + Subscriptions + RBAC', 'Analytics dashboard + Audit logs + API keys', 'Team billing with Stripe & local gateways'],
            ],
            'erp_portal' => [
                'next_slot' => 'requirements_scope',
                'question_en' => 'Which core operational modules do you want digitized first — Inventory & Stock Ledger, POS & Billing, CRM & Client Tracking, HRM/Staff Roles, or Multi-Branch Accounting?',
                'question_bn' => 'কোন ডিপার্টমেন্ট বা মডিউলগুলো প্রথমে অটোমেট করতে চান — ইনভেন্টরি ও স্টক, POS ও বিলিং, ক্লায়েন্ট CRM, স্টাফ/রোল ম্যানেজমেন্ট, নাকি মাল্টি-ব্রাঞ্চ অ্যাকাউন্টিং?',
                'suggestion_tip_en' => 'Double-entry ledgers with immutable audit logs keep financial reconciliation 100% transparent.',
                'suggestion_tip_bn' => 'অডিট লগসহ স্টক ও অ্যাকাউন্টিং লেজার রাখলে প্রতিটি হিসাব ১০০% স্বচ্ছ থাকে।',
                'quick_replies' => $isBn
                    ? ['ইনভেন্টরি + POS + পিডিএফ ইনভয়েস', 'ক্লায়েন্ট CRM + স্টাফ রোল (RBAC) + রিপোর্ট', 'মাল্টি-ব্রাঞ্চ ERP + অ্যাকাউন্টিং লেজার']
                    : ['Inventory + POS + PDF Invoicing', 'Client CRM + Staff RBAC + Financial Reports', 'Multi-branch ERP + Accounting Ledger'],
            ],
            'ai_automation' => [
                'next_slot' => 'requirements_scope',
                'question_en' => 'Where should the AI agent live (Website chat widget, Telegram, WhatsApp, or internal dashboard), and what should it automate — 24/7 customer support, sales/project intake, or private document/DB RAG?',
                'question_bn' => 'AI বটটি কোথায় চলবে (ওয়েবসাইট চ্যাট, টেলিগ্রাম, হোয়াটসঅ্যাপ নাকি ইন্টারনাল প্যানেল) এবং এটি মূলত কী অটোমেট করবে — ২৪/৭ কাস্টমার সাপোর্ট, সেলস/প্রজেক্ট ইনটেক, নাকি নিজস্ব ডকুমেন্ট RAG?',
                'suggestion_tip_en' => 'Combining grounded live database tools + prompt-injection guardrails + human Telegram handoff gives 24/7 autonomy without hallucination risk.',
                'suggestion_tip_bn' => 'লাইভ ডাটাবেস গ্রাউন্ডিং, সিকিউরিটি গার্ডরেইল ও হিউম্যান টেলিগ্রাম হ্যান্ডঅফ একসাথে রাখলে ভুল তথ্য দেওয়ার ঝুঁকি থাকে না।',
                'quick_replies' => $isBn
                    ? ['ওয়েব চ্যাট + ২৪/৭ কাস্টমার সাপোর্ট + টেলিগ্রাম হ্যান্ডঅফ', 'অটো ক্লায়েন্ট ইনটেক + প্রাইস এস্টিমেটর + CRM', 'নিজস্ব PDF/ডাটাবেস RAG নলেজ অ্যাসিস্ট্যান্ট']
                    : ['Web widget + 24/7 Support + Telegram handoff', 'Automated Client Intake + Quote Estimator + CRM', 'Private Docs / DB Knowledge Assistant (RAG)'],
            ],
            'rescue_audit' => [
                'next_slot' => 'requirements_scope',
                'question_en' => 'What is the biggest bottleneck in your current codebase — slow database/API queries, security vulnerabilities/hacking concerns, broken payments/queues, or an outdated Laravel/PHP version?',
                'question_bn' => 'আপনার বর্তমান প্রজেক্টে সবচেয়ে বড় সমস্যা কোনটি — স্লো ডাটাবেস/API, সিকিউরিটি বা হ্যাকিং ঝুঁকি, পেমেন্ট/কিউ বাগ, নাকি পুরোনো Laravel/PHP ভার্সন আপগ্রেড?',
                'suggestion_tip_en' => 'We start with SQL EXPLAIN profiling and an OWASP security audit so every fix targets measurable latency or risk reduction.',
                'suggestion_tip_bn' => 'আমরা প্রথমেই SQL EXPLAIN প্রোফাইলিং ও OWASP সিকিউরিটি অডিট করি যাতে প্রতিটি ফিক্সের পরিমাপযোগ্য ফলাফল পাওয়া যায়।',
                'quick_replies' => $isBn
                    ? ['স্লো ডাটাবেস ও API স্পিড অপটিমাইজেশন', 'সিকিউরিটি অডিট ও বাগ/হ্যাকিং ফিক্স', 'Laravel 13 + PHP 8.5 আপগ্রেড']
                    : ['Slow SQL & API latency optimization', 'OWASP security audit & vulnerability fixes', 'Zero-downtime Laravel 13 + PHP 8.5 upgrade'],
            ],
            default => [
                'next_slot' => 'requirements_scope',
                'question_en' => 'What are the 2–3 must-have capabilities for version 1 (for example: role-based admin dashboard, payments/billing, REST API, automated notifications, or SEO CMS)?',
                'question_bn' => 'প্রথম ভার্সনে কোন ২–৩টি ফিচার সবচেয়ে জরুরি (যেমন: রোল-ভিত্তিক অ্যাডমিন প্যানেল, পেমেন্ট, মোবাইল REST API, নোটিফিকেশন বা SEO CMS)?',
                'suggestion_tip_en' => 'Focusing v1 on the highest-ROI workflows gets you live faster and keeps budget lean.',
                'suggestion_tip_bn' => 'প্রথম ধাপে মূল হাই-ইমপ্যাক্ট ফিচারগুলো রাখলে দ্রুত ও কম বাজেটে লঞ্চ করা সহজ হয়।',
                'quick_replies' => $isBn
                    ? ['ইউজার অথ + অ্যাডমিন ড্যাশবোর্ড + রিপোর্ট', 'পেমেন্ট গেটওয়ে + ইনভয়েস + টেলিগ্রাম অ্যালার্ট', 'REST API + মোবাইল অ্যাপ ইন্টিগ্রেশন']
                    : ['Auth/RBAC + Admin Dashboard + Analytics', 'Payments + Automated PDF Invoices', 'Versioned REST API + Mobile Integration'],
            ],
        };
    }
}
