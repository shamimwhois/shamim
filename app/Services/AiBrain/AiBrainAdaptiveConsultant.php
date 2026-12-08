<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiConversation;

/**
 * Project-type-adaptive consultative question planner.
 *
 * Determines the SINGLE most empathetic, natural, human-level follow-up question
 * and strictly customer-voiced quick replies based on the client's chosen project
 * category, collected requirements, uploaded documents, and emotional context.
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
        $hasContact = $conversation->hasCustomerInfo();

        $isBn = $locale === AiConversation::LOCALE_BN;
        $rawName = trim((string) ($conversation->visitor_name ?? ''));
        $firstName = $rawName !== '' ? trim(explode(' ', $rawName)[0]) : '';
        $nameBn = $firstName !== '' ? " {$firstName}," : '';
        $nameEn = $firstName !== '' ? " {$firstName}," : '';

        if ($category === null) {
            return [
                'next_slot' => 'project_category',
                'question_en' => "Tell me from the heart{$nameEn} what kind of product or business dream are you hoping to bring to life — an online store/E-Commerce, a SaaS platform, an internal ERP/CRM, a mobile backend, or an AI assistant?",
                'question_bn' => "মন খুলে বলুন{$nameBn} আপনি মূলত কোন স্বপ্ন বা ব্যবসার সমস্যাটা সমাধান করতে চান — অনলাইন শপ/ই-কমার্স, SaaS সফটওয়্যার, অফিস ERP/CRM, মোবাইল অ্যাপের ব্যাকএন্ড, নাকি স্মার্ট AI অটোমেশন?",
                'suggestion_tip_en' => 'Even a rough one-line thought is more than enough — I will gently shape the right architecture with you one easy question at a time.',
                'suggestion_tip_bn' => 'খুব গুছিয়ে বলার দরকার নেই — এক লাইনে নিজের ভাবনাটা বললেই আমি ধীরে ধীরে সঠিক আর্কিটেকচার আর বাজেট প্ল্যানটা সাজিয়ে দেব।',
                'quick_replies' => $isBn
                    ? [
                        'আমি একটি ই-কমার্স ও পেমেন্ট ওয়েবসাইট বানাতে চাই',
                        'আমি একটি SaaS সফটওয়্যার তৈরি করতে চাই',
                        'আমার ব্যবসার জন্য ERP / ইনভেন্টরি পোর্টাল লাগবে',
                        'আমি AI চ্যাটবট ও অটোমেশন করতে চাই',
                    ]
                    : [
                        'I want to build an E-Commerce store with payments',
                        'I want to launch a Multi-Tenant SaaS platform',
                        'I need a Business ERP / Inventory portal',
                        'I want an AI Support & Workflow assistant',
                    ],
            ];
        }

        if (! $hasScope) {
            return $this->categoryScopeQuestion($category, $isBn, $firstName);
        }

        if (! $hasPlatform) {
            return [
                'next_slot' => 'platform',
                'question_en' => "Now thinking about the people who will use this every day{$nameEn} — should we build a fast Web App (Laravel + React), Web + Mobile App API together, or a clean Backend API only? And roughly how many users are you hoping to welcome at launch?",
                'question_bn' => "এবার একটু ভাবি আপনার কাস্টমার বা টিম প্রতিদিন এটি কীভাবে ব্যবহার করবেন{$nameBn} — রেসপনসিভ ওয়েব অ্যাপ (Laravel + React), ওয়েব + মোবাইল অ্যাপ API একসাথে, নাকি শুধু ব্যাকএন্ড API হলে ভালো হবে? আর শুরুতে আনুমানিক কতজন ইউজার আশা করছেন?",
                'suggestion_tip_en' => 'Starting with Laravel 13 API + React 19 SPA gets you live quickly on web and lets you plug in Flutter/Android/iOS apps later without rebuilding your backend.',
                'suggestion_tip_bn' => 'Laravel 13 API + React 19 দিয়ে শুরু করলে ওয়েবে দ্রুত লাইভ হওয়া যায় এবং পরে কোনো ব্যাকএন্ড বদলানো ছাড়াই মোবাইল অ্যাপ যুক্ত করা যায় — এতে আপনার সময় আর খরচ দুটোই বাঁচে।',
                'quick_replies' => $isBn
                    ? [
                        'আমার ওয়েব অ্যাপ (Laravel + React) হলেই চলবে',
                        'আমার ওয়েব + মোবাইল অ্যাপ API দুটোই লাগবে',
                        'আমার শুধু ব্যাকএন্ড API ও অ্যাডমিন প্যানেল লাগবে',
                    ]
                    : [
                        'I need a Full-Stack Web App (Laravel + React)',
                        'I want both Web App + Mobile REST API',
                        'I only need a Backend API & Admin Panel',
                    ],
            ];
        }

        if (! $hasSpecifics) {
            return [
                'next_slot' => 'custom_specifics',
                'question_en' => "Before I calculate your personal price breakdown{$nameEn} — is there any special business rule, third-party integration, favorite reference site, or a PDF/DOCX spec you’d like me to look at? You can drop a file anytime using the paperclip button.",
                'question_bn' => "আপনার জন্য নিখুঁত প্রাইস ও রোডম্যাপ বের করার আগে একটু জেনে নিই{$nameBn} — আপনার কি বিশেষ কোনো বিজনেস নিয়ম, কুরিয়ার/থার্ড-পার্টি ইন্টিগ্রেশন, পছন্দের কোনো রেফারেন্স সাইট, বা কোনো ডকুমেন্ট (PDF/DOCX) আছে? চাইলে নিচের পেপারক্লিপ বাটনে ফাইলটা দিয়ে দিতে পারেন!",
                'suggestion_tip_en' => 'Even a rough sketch, screenshot, or feature note helps me tailor the architecture and avoid hidden surprises later.',
                'suggestion_tip_bn' => 'ছোট একটা নোট বা ডকুমেন্ট দিলেও আমি সেটা পড়ে আরও বাস্তবসম্মত আর্কিটেকচার আর খরচের হিসাব দিতে পারি, যাতে পরে কোনো অপ্রত্যাশিত ঝামেলা না হয়।',
                'quick_replies' => $isBn
                    ? [
                        'না, এগুলোই মূল রিকোয়ারমেন্ট — আনুমানিক প্রাইস বলুন',
                        'আমার কাস্টম রিপোর্ট ও রোল পারমিশন লাগবে',
                        'আমি এখনই আমার ডকুমেন্ট আপলোড করতে চাই',
                    ]
                    : [
                        'No extra specifics — please show my price estimate',
                        'I need custom role permissions & PDF reports',
                        'I have a requirements document to upload now',
                    ],
            ];
        }

        if (! $hasTimelineOrBudget) {
            return [
                'next_slot' => 'timeline_and_budget',
                'question_en' => "Be completely honest with me{$nameEn} — when would you love to see this live (say 4–6 weeks, 2 months, or urgent), and does the indicative range above feel comfortable for your stage?",
                'question_bn' => "একদম খোলামেলা বলুন{$nameBn} — আপনি কত দিনের মধ্যে এটি লাইভ দেখতে চান (যেমন ৪–৬ সপ্তাহ, ২ মাস, নাকি খুব জরুরি)? আর উপরের আনুমানিক খরচটা কি আপনার কমফোর্ট জোনের মধ্যে আছে?",
                'suggestion_tip_en' => 'If budget is tight right now, we can happily phase a lean MVP first so you launch early and expand as revenue grows.',
                'suggestion_tip_bn' => 'বাজেট যদি একটু টাইট হয়, একদম সংকোচ করবেন না — আমরা প্রথমে সবচেয়ে জরুরি ফিচারগুলো দিয়ে স্মার্ট MVP লঞ্চ করে পরে ধীরে ধীরে বড় করতে পারি।',
                'quick_replies' => $isBn
                    ? [
                        'আমার ৪–৬ সপ্তাহ সময় আছে, আনুমানিক বাজেট ঠিক আছে',
                        'আমি কম বাজেটে MVP ফেজ করে শুরু করতে চাই',
                        'আমার ২–৩ সপ্তাহের মধ্যে জরুরি লঞ্চ দরকার',
                    ]
                    : [
                        'I have 4–6 weeks and the estimate feels comfortable',
                        'I’d prefer a leaner MVP phase to keep budget friendly',
                        'I need an urgent launch within 2–3 weeks',
                    ],
            ];
        }

        if (! $hasContact) {
            return [
                'next_slot' => 'client_contact',
                'question_en' => 'Everything looks wonderfully clear now! Could you share your name and email (plus company or WhatsApp if you like) so I can save your full Architecture Blueprint & Estimate straight for Shamim to review personally?',
                'question_bn' => 'সবকিছু খুব সুন্দরভাবে গুছিয়ে নিয়েছি! এবার আপনার নাম ও ইমেইল (চাইলে কোম্পানি বা হোয়াটসঅ্যাপ নম্বর) শেয়ার করলে আমি এখনই সম্পূর্ণ আর্কিটেকচার ব্লুপ্রিন্ট ও বাজেট প্ল্যানটা শামীমের কাছে পাঠিয়ে দেব।',
                'suggestion_tip_en' => 'You can also switch to live Telegram chat anytime below if you prefer talking directly with Shamim.',
                'suggestion_tip_bn' => 'চাইলে নিচের টেলিগ্রাম সাপোর্ট বাটন থেকে যেকোনো সময় সরাসরি শামীমের সাথেও কথা বলতে পারবেন।',
                'quick_replies' => $isBn
                    ? [
                        'আমি এখনই আমার নাম ও ইমেইল শেয়ার করছি',
                        'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই',
                    ]
                    : [
                        'I’ll share my name and email right now',
                        'I’d like to speak directly with Shamim on Telegram',
                    ],
            ];
        }

        return [
            'next_slot' => 'proposal_ready',
            'question_en' => "Your full blueprint, itemized pricing, and CRM brief are all set{$nameEn}! How are you feeling about this plan — would you like to fine-tune any module, attach a spec doc, or jump onto live Telegram with Shamim?",
            'question_bn' => "আপনার সম্পূর্ণ ব্লুপ্রিন্ট, প্রাইস ব্রেকডাউন এবং CRM ব্রিফ তৈরি হয়ে গেছে{$nameBn}! প্ল্যানটা আপনার কেমন লাগলো — কোনো ফিচার একটু বদলাতে চান, ডকুমেন্ট যোগ করবেন, নাকি সরাসরি শামীমের সাথে টেলিগ্রামে কথা বলতে চান?",
            'suggestion_tip_en' => 'Any tweak or new document you share updates your estimate and plan on the spot.',
            'suggestion_tip_bn' => 'আপনি যেকোনো ফিচার বা ডকুমেন্ট বদলাতে চাইলে আমি সাথে সাথেই প্রাইস ও প্ল্যান আপডেট করে দেব।',
            'quick_replies' => $isBn
                ? [
                    'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই',
                    'আমি কিছু ফিচার একটু অ্যাডজাস্ট করে প্রাইস দেখতে চাই',
                ]
                : [
                    'I’d like to speak with Shamim live on Telegram',
                    'I want to tweak a few features & recalculate the price',
                ],
        ];
    }

    /**
     * Category-specific consultative requirements question (warm, empathetic domain probing).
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
    private function categoryScopeQuestion(string $category, bool $isBn, string $firstName): array
    {
        $nameBn = $firstName !== '' ? " {$firstName}," : '';
        $nameEn = $firstName !== '' ? " {$firstName}," : '';

        return match ($category) {
            'ecommerce' => [
                'next_slot' => 'requirements_scope',
                'question_en' => "Tell me how you picture your store{$nameEn} — will it showcase your own brand as a single shop, or host multiple sellers as a marketplace? And which payments will make checkout easiest for your buyers — bKash/Nagad/SSLCommerz, Stripe, or both?",
                'question_bn' => "আপনি শপটা কীভাবে কল্পনা করছেন{$nameBn} — এটি কি আপনার নিজের ব্র্যান্ডের সিঙ্গেল অনলাইন শপ হবে, নাকি অনেক সেলার নিয়ে মাল্টি-ভেন্ডর মার্কেটপ্লেস? আর আপনার ক্রেতাদের জন্য কোন পেমেন্ট সবচেয়ে সুবিধাজনক হবে — bKash/Nagad/SSLCommerz, Stripe, নাকি দুটোই?",
                'suggestion_tip_en' => 'Adding row-locked inventory and automated PDF invoices from day one saves huge headaches during busy campaign sales.',
                'suggestion_tip_bn' => 'শুরু থেকেই রো-লকড ইনভেন্টরি আর অটো পিডিএফ ইনভয়েস রাখলে বড় ক্যাম্পেইন বা ফ্ল্যাশ সেলের সময়ও স্টক মিসম্যাচ বা ডাবল-চার্জের ঝামেলা হয় না।',
                'quick_replies' => $isBn
                    ? [
                        'আমার সিঙ্গেল ব্র্যান্ড শপ + bKash/Nagad/SSLCommerz + ইনভেন্টরি লাগবে',
                        'আমি মাল্টি-ভেন্ডর মার্কেটপ্লেস + Stripe ও bKash চাই',
                        'আমার ডিজিটাল প্রোডাক্ট + অটো লাইসেন্স ডেলিভারি লাগবে',
                    ]
                    : [
                        'I want a single-brand store + bKash/SSLCommerz + Inventory',
                        'I want a multi-vendor marketplace + Stripe & bKash',
                        'I need digital products + automated license delivery',
                    ],
            ],
            'saas' => [
                'next_slot' => 'requirements_scope',
                'question_en' => "Picture your ideal customer signing up{$nameEn} — will whole companies/teams collaborate inside isolated workspaces (multi-tenant + roles), or is it mainly for solo users? And are you leaning toward monthly subscriptions or usage-based plans?",
                'question_bn' => "একবার ভেবে দেখুন আপনার ইউজাররা কীভাবে সাইন-আপ করবেন{$nameBn} — আলাদা আলাদা কোম্পানি বা টিম কি নিজস্ব ওয়ার্কস্পেস (মাল্টি-টেন্যান্ট + রোল পারমিশন) ব্যবহার করবে, নাকি একক ইউজার? আর আয়টা কি মাসিক সাবস্ক্রিপশন মডেলে করতে চান?",
                'suggestion_tip_en' => 'Getting clean tenant boundaries and RBAC right in Week 1 protects you from painful rewrites once enterprise clients arrive.',
                'suggestion_tip_bn' => 'প্রথম সপ্তাহেই মাল্টি-টেন্যান্ট সিকিউরিটি আর রোল পারমিশন গুছিয়ে নিলে ভবিষ্যতে বড় কর্পোরেট ক্লায়েন্ট এলেও কোনো ঝামেলা হয় না।',
                'quick_replies' => $isBn
                    ? [
                        'আমার মাল্টি-টেন্যান্ট টিম ওয়ার্কস্পেস + সাবস্ক্রিপশন + RBAC লাগবে',
                        'আমি অ্যানালিটিক্স ড্যাশবোর্ড + API + টিম ইনভাইট চাই',
                        'আমার Stripe ও লোকাল গেটওয়ে দিয়ে সাবস্ক্রিপশন বিলিং লাগবে',
                    ]
                    : [
                        'I need multi-tenant team workspaces + subscriptions + RBAC',
                        'I want an analytics dashboard + audit logs + API keys',
                        'I need team billing with Stripe & local gateways',
                    ],
            ],
            'erp_portal' => [
                'next_slot' => 'requirements_scope',
                'question_en' => "Which daily bottleneck drains your team’s energy most right now{$nameEn} — Inventory & Stock tracking, POS & Invoicing, Client CRM, Staff roles/attendance, or Multi-Branch Accounting?",
                'question_bn' => "আপনার টিমের প্রতিদিন সবচেয়ে বেশি সময় বা ঝামেলা কোন কাজটায় যায়{$nameBn} — ইনভেন্টরি ও স্টক, POS ও বিলিং, ক্লায়েন্ট CRM, স্টাফ/রোল ম্যানেজমেন্ট, নাকি মাল্টি-ব্রাঞ্চ অ্যাকাউন্টিং? যেটা সবচেয়ে জরুরি সেটা থেকেই শুরু করি!",
                'suggestion_tip_en' => 'Double-entry ledgers paired with tamper-evident audit logs give you peace of mind on every taka and dollar.',
                'suggestion_tip_bn' => 'অডিট লগসহ স্টক ও অ্যাকাউন্টিং লেজার রাখলে প্রতিটি টাকার হিসাব আপনার চোখের সামনে ১০০% স্বচ্ছ থাকে।',
                'quick_replies' => $isBn
                    ? [
                        'আমার ইনভেন্টরি + POS + পিডিএফ ইনভয়েস আগে লাগবে',
                        'আমার ক্লায়েন্ট CRM + স্টাফ রোল + রিপোর্ট লাগবে',
                        'আমার মাল্টি-ব্রাঞ্চ ERP ও অ্যাকাউন্টিং লেজার দরকার',
                    ]
                    : [
                        'I need Inventory + POS + PDF Invoicing first',
                        'I need Client CRM + Staff RBAC + Financial Reports',
                        'I need Multi-branch ERP + Accounting Ledger',
                    ],
            ],
            'ai_automation' => [
                'next_slot' => 'requirements_scope',
                'question_en' => "Where do your customers reach out to you most{$nameEn} — your website chat, Telegram, WhatsApp, or an internal team tool? And what would give you the biggest relief to automate first — 24/7 support, project intake, or answering from your private docs?",
                'question_bn' => "আপনার কাস্টমাররা সাধারণত কোথায় বেশি নক দেন{$nameBn} — ওয়েবসাইট চ্যাট, টেলিগ্রাম, হোয়াটসঅ্যাপ নাকি ইন্টারনাল প্যানেলে? আর কোন কাজটা অটোমেট হলে আপনার সবচেয়ে বেশি স্বস্তি হবে — ২৪/৭ কাস্টমার সাপোর্ট, সেলস/প্রজেক্ট ইনটেক, নাকি নিজস্ব ডকুমেন্ট থেকে উত্তর দেওয়া?",
                'suggestion_tip_en' => 'Grounding the AI in your real database + adding human Telegram handoff means customers get instant answers without risking made-up facts.',
                'suggestion_tip_bn' => 'লাইভ ডাটাবেস কানেকশন, সিকিউরিটি গার্ডরেইল আর হিউম্যান টেলিগ্রাম হ্যান্ডঅফ একসাথে রাখলে বট কখনো ভুল তথ্য দেয় না এবং দরকার হলেই মানুষ যুক্ত হতে পারে।',
                'quick_replies' => $isBn
                    ? [
                        'আমি ওয়েব চ্যাট + ২৪/৭ কাস্টমার সাপোর্ট + টেলিগ্রাম হ্যান্ডঅফ চাই',
                        'আমার অটো ক্লায়েন্ট ইনটেক + প্রাইস এস্টিমেটর + CRM লাগবে',
                        'আমি নিজস্ব PDF/ডাটাবেস RAG নলেজ অ্যাসিস্ট্যান্ট চাই',
                    ]
                    : [
                        'I want web chat + 24/7 support + live Telegram handoff',
                        'I need automated client intake + quote estimator + CRM',
                        'I want a private Docs / DB knowledge assistant (RAG)',
                    ],
            ],
            'rescue_audit' => [
                'next_slot' => 'requirements_scope',
                'question_en' => "What’s causing the biggest headache in your live codebase right now{$nameEn} — slow database/API pages, security worries, broken payment/queue jobs, or an older Laravel/PHP version holding you back?",
                'question_bn' => "আপনার বর্তমান প্রজেক্টে ঠিক কোন সমস্যাটা আপনাকে সবচেয়ে বেশি ভোগাচ্ছে{$nameBn} — স্লো ডাটাবেস/API, সিকিউরিটি বা হ্যাকিংয়ের দুশ্চিন্তা, পেমেন্ট/কিউ বাগ, নাকি পুরোনো Laravel/PHP ভার্সন আপগ্রেড?",
                'suggestion_tip_en' => 'Starting with real SQL EXPLAIN profiling and an OWASP audit ensures we fix the true root cause instead of guessing.',
                'suggestion_tip_bn' => 'অনুমান করে নয় — শুরুতেই SQL EXPLAIN প্রোফাইলিং আর OWASP সিকিউরিটি অডিট করলে আসল সমস্যাটা ধরে দ্রুত ও স্থায়ী সমাধান করা যায়।',
                'quick_replies' => $isBn
                    ? [
                        'আমার স্লো ডাটাবেস ও API স্পিড অপটিমাইজেশন দরকার',
                        'আমার সিকিউরিটি অডিট ও বাগ ফিক্স লাগবে',
                        'আমি প্রজেক্টটি Laravel 13 + PHP 8.5-এ আপগ্রেড করতে চাই',
                    ]
                    : [
                        'I need slow SQL & API latency optimization',
                        'I need an OWASP security audit & bug fixes',
                        'I want a zero-downtime Laravel 13 + PHP 8.5 upgrade',
                    ],
            ],
            default => [
                'next_slot' => 'requirements_scope',
                'question_en' => "If we imagine version 1 going live and delighting your first users{$nameEn} — what are the 2–3 must-have features you can’t launch without (like an admin dashboard, payments, mobile REST API, or automated alerts)?",
                'question_bn' => "ধরুন প্রথম ভার্সনটা লাইভ হলো আর আপনার প্রথম ইউজাররা ব্যবহার করছে{$nameBn} — কোন ২–৩টি ফিচার না থাকলেই নয় (যেমন: রোল-ভিত্তিক অ্যাডমিন প্যানেল, পেমেন্ট, মোবাইল REST API, নোটিফিকেশন বা SEO CMS)?",
                'suggestion_tip_en' => 'Keeping v1 focused on the 2–3 highest-impact workflows gets you live faster and keeps your investment lean.',
                'suggestion_tip_bn' => 'প্রথম ভার্সনে সবচেয়ে জরুরি ২–৩টি ফিচার রাখলে দ্রুত ও স্বচ্ছন্দ বাজেটে লঞ্চ করে বাজার থেকে রিয়াল ফিডব্যাক পাওয়া যায়।',
                'quick_replies' => $isBn
                    ? [
                        'আমার ইউজার অথ + অ্যাডমিন ড্যাশবোর্ড + রিপোর্ট লাগবে',
                        'আমার পেমেন্ট গেটওয়ে + অটো ইনভয়েস + টেলিগ্রাম অ্যালার্ট লাগবে',
                        'আমার REST API + মোবাইল অ্যাপ ইন্টিগ্রেশন লাগবে',
                    ]
                    : [
                        'I need Auth/RBAC + Admin Dashboard + Analytics',
                        'I need Payments + Automated PDF Invoices',
                        'I need a Versioned REST API + Mobile Integration',
                    ],
            ],
        };
    }
}
