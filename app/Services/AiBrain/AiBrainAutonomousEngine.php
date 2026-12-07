<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\PortfolioHighlight;
use App\Models\Post;
use App\Models\Product;
use App\Services\AutomationSettings;
use App\Services\PortfolioContentService;

/**
 * Autonomous, bilingual (English / Bengali / Banglish) AI Brain engine.
 *
 * Guides clients completely automatically through:
 *  1. Project Discovery ("কি প্রজেক্ট লাগবে?" / "What project do I need?")
 *  2. Structured Requirement Gathering (Goal & Features → Platform → Timeline & Budget → Contact)
 *  3. Automated Architecture Blueprint, Estimate & CRM Brief Submission
 *  4. 24/7 Customer & Client Support (Orders, Licenses, Payment Gateways, Packages, Articles, Hiring & Triage)
 *  5. Seamless Explicit-Consent Telegram Human Handoff whenever requested
 */
final readonly class AiBrainAutonomousEngine
{
    public function __construct(
        private PortfolioContentService $portfolio,
        private AutomationSettings $automation,
        private AiBrainCatalog $catalog,
        private AiBrainBriefCompiler $compiler,
        private AiBrainPricingEngine $pricing,
        private AiBrainAdaptiveConsultant $consultant,
    ) {}

    /**
     * Execute an autonomous turn and persist the AI Brain's response message.
     *
     * @param  array{
     *     intake: array<string, mixed>,
     *     visitor_updates: array<string, string>,
     *     intents: array{
     *         asks_what_project: bool,
     *         wants_project_build: bool,
     *         wants_support: bool,
     *         wants_packages: bool,
     *         wants_articles: bool,
     *         wants_hiring: bool,
     *         wants_human_handoff: bool,
     *         wants_reset_intake: bool,
     *         confirms_brief: bool,
     *         mentions_order_number: string|null,
     *         support_topic: string|null
     *     },
     *     lead_score: int
     * }  $extracted
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    public function respond(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $cleanBody,
        array $extracted,
        string $locale,
    ): array {
        $intents = $extracted['intents'];
        $intake = $extracted['intake'];

        // Allow restarting a fresh project intake cleanly on request
        if ($intents['wants_reset_intake']) {
            $intake = [];
            $conversation->forceFill([
                'mode' => AiConversation::MODE_DISCOVERY,
                'intake_stage' => AiConversation::STAGE_PROJECT_DISCOVERY,
                'intake_data' => [],
                'lead_score' => 10,
                'locale' => $locale,
            ])->save();

            return $this->replyProjectDiscovery($conversation, $visitorMessage, $locale, ['UpdateProjectIntakeTool']);
        }

        // 1. Explicit human / Telegram handoff request
        if ($intents['wants_human_handoff']) {
            return $this->replyHumanHandoff($conversation, $visitorMessage, $cleanBody, $locale);
        }

        // 2. Active Project Discovery or Intake Pipeline
        $inProjectFlow = in_array($conversation->mode, [AiConversation::MODE_DISCOVERY, AiConversation::MODE_INTAKE], true)
            && ! in_array($conversation->intake_stage, [AiConversation::STAGE_IDLE, AiConversation::STAGE_PROPOSAL_READY], true);

        $entersProjectFlow = $intents['asks_what_project']
            || $intents['wants_project_build']
            || ($inProjectFlow && ! $intents['wants_packages'] && ! $intents['wants_articles'] && ! ($intents['support_topic'] === 'orders_licenses'));

        if ($entersProjectFlow) {
            return $this->advanceProjectIntake($conversation, $visitorMessage, $intake, $intents, $locale);
        }

        // 3. Marketplace Packages Support
        if ($intents['wants_packages']) {
            return $this->replyMarketplacePackages($conversation, $visitorMessage, $locale);
        }

        // 4. Engineering Articles Support
        if ($intents['wants_articles']) {
            return $this->replyEngineeringArticles($conversation, $visitorMessage, $locale);
        }

        // 5. Customer / Client Support (Orders, Licenses, Payments, Technical, Process)
        if ($intents['wants_support']) {
            return $this->replyCustomerSupport($conversation, $visitorMessage, $intents['support_topic'], $intents['mentions_order_number'], $locale);
        }

        // 6. Hiring / Experience / Portfolio Evaluation
        if ($intents['wants_hiring']) {
            return $this->replyHiringOverview($conversation, $visitorMessage, $locale);
        }

        // 7. Default Smart Concierge Welcome / Capability Router
        return $this->replyGeneralAssistant($conversation, $visitorMessage, $locale);
    }

    /**
     * @param  array<string, mixed>  $intake
     * @param  array<string, mixed>  $intents
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function advanceProjectIntake(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        array $intake,
        array $intents,
        string $locale,
    ): array {
        $tools = ['UpdateProjectIntakeTool'];

        $category = is_string($intake['project_category'] ?? null) && $intake['project_category'] !== ''
            ? $intake['project_category']
            : null;

        // Step 1: Client hasn't chosen a project category yet ("কি প্রজেক্ট লাগবে?" / discovery)
        if ($category === null) {
            $conversation->forceFill([
                'mode' => AiConversation::MODE_DISCOVERY,
                'intake_stage' => AiConversation::STAGE_PROJECT_DISCOVERY,
                'locale' => $locale,
            ])->save();

            return $this->replyProjectDiscovery($conversation, $visitorMessage, $locale, $tools);
        }

        $blueprint = $this->catalog->blueprint($category);
        $title = $locale === AiConversation::LOCALE_BN ? $blueprint['title_bn'] : $blueprint['title_en'];
        $intake['project_title'] = filled($intake['project_title'] ?? null) ? (string) $intake['project_title'] : $title;

        /** @var list<string> $features */
        $features = is_array($intake['features'] ?? null) ? array_values($intake['features']) : [];
        $hasScope = $features !== [] || (filled($intake['business_goal'] ?? null) && mb_strlen((string) $intake['business_goal']) >= 28);
        $hasPlatform = filled($intake['platform'] ?? null);
        $hasTimelineOrBudget = filled($conversation->timeline)
            || filled($conversation->budget_range)
            || filled($intake['timeline'] ?? null)
            || filled($intake['budget_range'] ?? null);
        $hasContact = filled($conversation->visitor_name)
            && filled($conversation->visitor_email)
            && filter_var((string) $conversation->visitor_email, FILTER_VALIDATE_EMAIL) !== false;

        $pricingEstimate = $this->pricing->estimate($intake);
        $adaptiveStep = $this->consultant->nextQuestion($conversation, $intake, $locale);
        $priceSnippet = $pricingEstimate['ready']
            ? "**{$pricingEstimate['formatted_usd']}** ({$pricingEstimate['formatted_bdt']}) · Est. **{$pricingEstimate['formatted_timeline']}**"
            : "**{$blueprint['indicative_budget']}** · **{$blueprint['typical_timeline']}**";

        // Step 2: Project-Type-Adaptive Requirements & Features Elicitation
        if (! $hasScope) {
            $conversation->forceFill([
                'mode' => AiConversation::MODE_INTAKE,
                'intake_stage' => AiConversation::STAGE_REQUIREMENTS_SCOPE,
                'intake_data' => $intake,
                'locale' => $locale,
            ])->save();

            $modulesPreview = implode("\n", array_map(static fn (string $m): string => "• {$m}", array_slice($blueprint['core_modules'], 0, 4)));

            if ($locale === AiConversation::LOCALE_BN) {
                $body = "দারুণ পছন্দ! **{$title}** এর জন্য আমি একটার পর একটা প্রশ্ন করে আপনার সম্পূর্ণ রিকোয়ারমেন্ট ও প্রাইস ব্রেকডাউন তৈরি করে দিচ্ছি।\n\n"
                    ."এই আর্কিটেকচারে সাধারণত যে মডিউলগুলো থাকে:\n{$modulesPreview}\n\n"
                    ."💡 পরামর্শ: {$adaptiveStep['suggestion_tip_bn']}\n\n"
                    ."**ধাপ ২/৫ — রিকোয়ারমেন্ট:** {$adaptiveStep['question_bn']}";
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Darun choice! **{$title}** er jonno ami ekter por ekta question kore apnar complete requirements ar price breakdown ready kore dicchi.\n\n"
                    ."Core modules:\n{$modulesPreview}\n\n"
                    ."**Step 2/5 — Requirements:** {$adaptiveStep['question_en']}";
            } else {
                $body = "Great choice — a **{$title}** is a strong fit. I'll guide you one question at a time and calculate an itemized price as we go.\n\n"
                    ."Core modules we typically architect:\n{$modulesPreview}\n\n"
                    ."Tip: {$adaptiveStep['suggestion_tip_en']}\n\n"
                    ."**Step 2/5 — Tailored Requirements:** {$adaptiveStep['question_en']}";
            }

            return $this->persistReply(
                $conversation,
                $visitorMessage,
                $body,
                $tools,
                $adaptiveStep['quick_replies'],
            );
        }

        // Step 3: Platform & Scale
        if (! $hasPlatform) {
            $conversation->forceFill([
                'mode' => AiConversation::MODE_INTAKE,
                'intake_stage' => AiConversation::STAGE_PLATFORM_AND_SCALE,
                'intake_data' => $intake,
                'locale' => $locale,
            ])->save();

            $capturedList = $features !== [] ? implode(', ', array_slice($features, 0, 4)) : (string) ($intake['business_goal'] ?? $title);

            if ($locale === AiConversation::LOCALE_BN) {
                $body = "রিকোয়ারমেন্ট নোট করেছি: **{$capturedList}**।\n\n"
                    .'**ধাপ ৩/৫ — প্ল্যাটফর্ম ও স্কেল:** আপনি কোন প্ল্যাটফর্মে প্রজেক্টটি চান? (যেমন: ওয়েব অ্যাপ Laravel + React, ওয়েব + মোবাইল অ্যাপ API, নাকি শুধু ব্যাকএন্ড API) এবং আনুমানিক কতজন ইউজার ব্যবহার করবেন?';
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Requirements note korechi: **{$capturedList}**.\n\n"
                    .'**Step 3/5 — Platform & Scale:** Apni kon platform-e project chan (Web App Laravel + React, Web + Mobile App API, naki shudhu Backend API)? Ar expected user scale kemon hobe?';
            } else {
                $body = "Got it — captured your core requirements (**{$capturedList}**).\n\n"
                    .'**Step 3/5 — Platform & Scale:** Which delivery platform fits best (Full-Stack Web App, Web + Mobile REST API, or Backend API only), and are there any specific tech or user-scale targets?';
            }

            return $this->persistReply(
                $conversation,
                $visitorMessage,
                $body,
                $tools,
                $this->catalog->platformQuickActions($locale),
            );
        }

        // Step 4: Timeline & Dynamic Requirement-Based Pricing
        if (! $hasTimelineOrBudget) {
            $conversation->forceFill([
                'mode' => AiConversation::MODE_INTAKE,
                'intake_stage' => AiConversation::STAGE_TIMELINE_AND_BUDGET,
                'intake_data' => $intake,
                'locale' => $locale,
            ])->save();

            $lineSummary = '';
            if ($pricingEstimate['ready'] && $pricingEstimate['line_items'] !== []) {
                $lineSummary = "\n".implode("\n", array_map(
                    static fn (array $item): string => '• '.$item['label'].' (~$'.number_format($item['usd']).')',
                    array_slice($pricingEstimate['line_items'], 0, 5),
                ))."\n";
            }

            if ($locale === AiConversation::LOCALE_BN) {
                $body = "চমৎকার! প্ল্যাটফর্ম সেট করেছি: **{$intake['platform']}**।\n\n"
                    ."আপনার রিকোয়ারমেন্ট অনুযায়ী ডায়নামিক প্রাইস ব্রেকডাউন:{$lineSummary}\n"
                    ."আনুমানিক রেঞ্জ ও সময়সীমা: {$priceSnippet}\n\n"
                    .'**ধাপ ৪/৫ — সময়সীমা, বাজেট ও স্পেসিফিক ডকুমেন্ট:** আপনি কত দিনের মধ্যে লঞ্চ করতে চান এবং এই প্রাইস রেঞ্জটি কি আপনার বাজেটের সাথে সামঞ্জস্যপূর্ণ? কোনো স্পেসিফিক ডকুমেন্ট (PDF/DOCX) থাকলে পেপারক্লিপ বাটনে ক্লিক করে আপলোড করতে পারেন!';
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Chomotkar! Platform set korechi: **{$intake['platform']}**.\n\n"
                    ."Apnar requirements onujayi calculated estimate:{$lineSummary}\n"
                    ."Estimated range & timeline: {$priceSnippet}\n\n"
                    .'**Step 4/5 — Timeline & Budget:** Apni koto diner moddhe launch korte chan ar budget range koto? Kono spec document (PDF/DOCX) thakle paperclip button diye upload korte paren!';
            } else {
                $body = "Platform locked in: **{$intake['platform']}**.\n\n"
                    ."Based on your requirements so far, here is your dynamic estimate:{$lineSummary}\n"
                    ."Estimated investment & timeline: {$priceSnippet}\n\n"
                    .'**Step 4/5 — Timeline, Budget & Specifics:** What target launch timeline are you aiming for, and do you have any custom specs or a PDF/DOCX brief to attach using the paperclip button?';
            }

            return $this->persistReply(
                $conversation,
                $visitorMessage,
                $body,
                $tools,
                $this->catalog->timelineBudgetQuickActions($locale),
            );
        }

        // Step 5: Contact Details
        if (! $hasContact) {
            $compiledPreview = $this->compiler->compileBlueprint($intake, $locale);
            $conversation->forceFill([
                'mode' => AiConversation::MODE_INTAKE,
                'intake_stage' => AiConversation::STAGE_CLIENT_CONTACT,
                'intake_data' => $compiledPreview,
                'locale' => $locale,
            ])->save();

            $timelineText = (string) ($conversation->timeline ?? $compiledPreview['timeline'] ?? $blueprint['typical_timeline']);
            $budgetText = (string) ($conversation->budget_range ?? $compiledPreview['budget_range'] ?? $blueprint['indicative_budget']);

            if ($locale === AiConversation::LOCALE_BN) {
                $body = "প্রায় হয়ে গেছে! আপনার প্রজেক্ট স্কোপ, সময়সীমা (**{$timelineText}**) এবং বাজেট (**{$budgetText}**) রেডি হয়ে গেছে।\n\n"
                    .'**ধাপ ৫/৫ — আপনার যোগাযোগের তথ্য:** আপনার **নাম** এবং **ইমেইল** (এবং চাইলে কোম্পানি বা হোয়াটসঅ্যাপ নম্বর) দিন — আমি সাথে সাথেই আপনার সম্পূর্ণ **Project Blueprint & Estimate** জেনারেট করে শামীমের CRM-এ অটোমেটিক সাবমিট করে দেব।';
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Prai hoye geche! Apnar project scope, timeline (**{$timelineText}**) ar budget (**{$budgetText}**) ready.\n\n"
                    .'**Step 5/5 — Contact Details:** Apnar **Name** ar **Email** (chaile Company ba WhatsApp number) din — ami sathe sathe apnar complete **Project Blueprint & Estimate** generate kore Shamim-er CRM-e auto-submit kore debo.';
            } else {
                $body = "Almost done! I have your scope, timeline (**{$timelineText}**), and budget (**{$budgetText}**) ready.\n\n"
                    .'**Step 5/5 — Client Details:** Share your **full name** and **work email** (plus optional company or WhatsApp/phone) so I can generate your complete **Project Blueprint & Estimate** and log your brief automatically in Shamim’s CRM.';
            }

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['আমার নাম রহিম, rahim@company.com', 'সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলবো']
                : ['My name is Alex Rivera, alex@company.com', 'Connect directly with Shamim on Telegram'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        // Step 6: Compile Full Blueprint, Persist CRM Brief Automatically & Present Proposal
        $compiled = $this->compiler->compileBlueprint($intake, $locale);
        $inquiry = $this->compiler->syncToCrm($conversation, $compiled);
        $tools[] = 'GenerateProjectProposalTool';
        if ($inquiry !== null) {
            $tools[] = 'CaptureProjectBriefTool';
        }

        $conversation->forceFill([
            'mode' => AiConversation::MODE_INTAKE,
            'intake_stage' => AiConversation::STAGE_PROPOSAL_READY,
            'lead_score' => max(90, (int) $conversation->lead_score),
            'locale' => $locale,
        ])->save();

        /** @var list<string> $stack */
        $stack = is_array($compiled['recommended_stack'] ?? null) ? $compiled['recommended_stack'] : $blueprint['default_stack'];
        /** @var list<array{phase: string, duration: string, deliverable: string}> $phases */
        $phases = is_array($compiled['estimated_phases'] ?? null) ? $compiled['estimated_phases'] : $blueprint['phases'];
        $phaseLines = implode("\n", array_map(
            static fn (array $p): string => "• {$p['phase']} ({$p['duration']}): {$p['deliverable']}",
            $phases,
        ));
        $briefRef = $inquiry !== null ? "BRIEF-#{$inquiry->id} / {$conversation->shortRef()}" : $conversation->shortRef();
        $profile = $this->portfolio->profile();

        if ($locale === AiConversation::LOCALE_BN) {
            $body = "ধন্যবাদ, {$conversation->visitor_name}! আপনার **অটোমেটেড প্রজেক্ট ব্রিফ এবং আর্কিটেকচার প্ল্যান** তৈরি হয়ে CRM-এ সেভ হয়ে গেছে (**Ref: {$briefRef}**)।\n\n"
                ."• প্রজেক্ট: {$compiled['project_title']}\n"
                ."• প্ল্যাটফর্ম: {$compiled['platform']}\n"
                .'• প্রস্তাবিত স্ট্যাক: '.implode(', ', array_slice($stack, 0, 6))."\n"
                ."• সময়সীমা: {$compiled['estimated_timeline']} · আনুমানিক রেঞ্জ: {$compiled['estimated_range']}\n\n"
                ."ডেলিভারি রোডম্যাপ:\n{$phaseLines}\n\n"
                ."{$profile->name} ({$profile->response_sla}) আপনার ইমেইল ({$conversation->visitor_email})-এ বিস্তারিত ফলো-আপ করবেন। চাইলে নিচ থেকে এখনই লাইভ টেলিগ্রামে কথা শুরু করতে পারেন!";
            $suggested = ['টেলিগ্রামে শামীমের সাথে লাইভ কথা বলুন', 'নতুন করে আরেকটি প্রজেক্ট প্ল্যান করুন', 'মার্কেটপ্লেস প্যাকেজ দেখুন'];
        } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
            $body = "Dhonnobad, {$conversation->visitor_name}! Apnar **Automated Project Brief & Architecture Plan** ready hoye CRM-e save hoye geche (**Ref: {$briefRef}**).\n\n"
                ."• Project: {$compiled['project_title']}\n"
                ."• Platform: {$compiled['platform']}\n"
                .'• Recommended Stack: '.implode(', ', array_slice($stack, 0, 6))."\n"
                ."• Timeline: {$compiled['estimated_timeline']} · Indicative Range: {$compiled['estimated_range']}\n\n"
                ."Delivery Roadmap:\n{$phaseLines}\n\n"
                ."{$profile->name} ({$profile->response_sla}) apnar email ({$conversation->visitor_email})-e reply korben. Chaile ekhon-i live Telegram-e kotha shuru korte paren!";
            $suggested = ['Connect with Shamim on Telegram', 'Start a new project brief', 'Browse marketplace packages'];
        } else {
            $body = "Thank you, {$conversation->visitor_name}! Your **Automated Project Blueprint & Brief** has been compiled and saved to Shamim’s CRM (**Ref: {$briefRef}**).\n\n"
                ."• Project: {$compiled['project_title']}\n"
                ."• Platform: {$compiled['platform']}\n"
                .'• Recommended Stack: '.implode(', ', array_slice($stack, 0, 6))."\n"
                ."• Timeline: {$compiled['estimated_timeline']} · Indicative Range: {$compiled['estimated_range']}\n\n"
                ."Delivery Roadmap:\n{$phaseLines}\n\n"
                ."{$profile->name} will review your scope and follow up at {$conversation->visitor_email} ({$profile->response_sla}). You can also open live Telegram chat right now if you want an immediate kickoff!";
            $suggested = ['Connect directly with Shamim on Telegram', 'Start a new project brief', 'Show marketplace packages'];
        }

        return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
    }

    /**
     * @param  list<string>  $tools
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyProjectDiscovery(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
        array $tools,
    ): array {
        if ($locale === AiConversation::LOCALE_BN) {
            $body = "অবশ্যই! আমি আপনার ব্যবসার ধরন অনুযায়ী সঠিক প্রজেক্ট বাছাই থেকে শুরু করে সম্পূর্ণ রিকোয়ারমেন্ট, আর্কিটেকচার ও বাজেট প্ল্যান অটোমেটিক তৈরি করে দেব।\n\n"
                ."আমরা সাধারণত যে প্রজেক্টগুলো তৈরি করি:\n"
                ."• **ই-কমার্স ও পেমেন্ট ওয়েবসাইট** — অনলাইন শপ, মাল্টি-ভেন্ডর, bKash/Nagad/SSLCommerz/Stripe ও ইনভয়েস\n"
                ."• **মাল্টি-টেন্যান্ট SaaS অ্যাপ** — সাবস্ক্রিপশন সফটওয়্যার, টিম ওয়ার্কস্পেস ও রোল পারমিশন (RBAC)\n"
                ."• **বিজনেস ERP / CRM পোর্টাল** — ইনভেন্টরি, POS, স্কুল/হাসপাতাল বা অফিস ম্যানেজমেন্ট\n"
                ."• **AI এজেন্ট ও অটোমেশন** — ২৪/৭ অটো কাস্টমার সাপোর্ট, ক্লায়েন্ট ইনটেক ও টেলিগ্রাম বট\n"
                ."• **REST API / মোবাইল ব্যাকএন্ড** অথবা **পুরোনো প্রজেক্ট স্পিড ও সিকিউরিটি আপগ্রেড**\n\n"
                .'**ধাপ ১/৫ — প্রজেক্ট বাছাই:** আপনার ব্যবসা বা আইডিয়াটা কী নিয়ে, অথবা নিচের কোন ধরনের প্রজেক্ট আপনার দরকার?';
        } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
            $body = "Obosshoi! Ami apnar business onujayi thik kon project lagbe sheta ber kore complete requirements, tech stack, timeline ar estimate step-by-step ready kore debo.\n\n"
                ."Amra je flagship project-gulo build kori:\n"
                ."• **E-Commerce & Payment Storefront** — Online shop, multi-vendor, bKash/Nagad/SSLCommerz/Stripe & invoices\n"
                ."• **Multi-Tenant SaaS App** — Subscription software, workspaces, RBAC & analytics\n"
                ."• **Business ERP / CRM Portal** — Inventory, POS, accounting, agency/clinic/school management\n"
                ."• **AI Agent & Support Automation** — 24/7 customer support bot, project intake & Telegram handoff\n"
                ."• **REST API / Mobile Backend** or **Legacy Laravel Speed & Security Rescue**\n\n"
                .'**Step 1/5 — Discovery:** Apnar business ba idea ki niye, ba nicher kon category-r project apnar dorkar?';
        } else {
            $body = "I'd love to help you figure out the exact project architecture you need — and guide you automatically from idea to a complete requirements brief and estimate.\n\n"
                ."Here are the core systems Shamim builds end-to-end:\n"
                ."• **E-Commerce & Payments** — Online stores, multi-vendor marketplaces, Stripe/SSLCommerz/bKash/Nagad & invoices\n"
                ."• **Multi-Tenant SaaS App** — Subscription software, workspaces, live RBAC & dashboards\n"
                ."• **Business ERP / CRM Portal** — Inventory, accounting ledgers, booking or internal operations\n"
                ."• **AI Agent & Automation** — 24/7 customer support, automated client intake, RAG & Telegram bots\n"
                ."• **REST API / Mobile Backend** or **Legacy Laravel Speed & Security Rescue**\n\n"
                .'**Step 1/5 — Project Discovery:** Tell me a bit about your business goal, or pick the project type below to start!';
        }

        return $this->persistReply(
            $conversation,
            $visitorMessage,
            $body,
            $tools,
            $this->catalog->discoveryQuickActions($locale),
        );
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyCustomerSupport(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        ?string $topic,
        ?string $orderNumber,
        string $locale,
    ): array {
        $conversation->forceFill([
            'mode' => AiConversation::MODE_SUPPORT,
            'support_topic' => $topic ?? 'general_support',
            'locale' => $locale,
        ])->save();

        $tools = ['LookupCustomerSupportTool'];
        $profile = $this->portfolio->profile();

        if ($topic === 'orders_licenses') {
            $orderDetails = $this->lookupAuthenticatedUserOrder($conversation, $orderNumber);

            if ($orderDetails !== null) {
                $body = $locale === AiConversation::LOCALE_BN
                    ? "আপনার অ্যাকাউন্টের অর্ডার তথ্য পাওয়া গেছে:\n{$orderDetails}\n\nআপনার লাইসেন্স কী এবং ডাউনলোড লিংক **Workspace → My Orders & Licenses** (`/dashboard/orders`) থেকে সবসময় অ্যাক্সেস করতে পারবেন। আরও কোনো সহায়তা লাগলে জানান!"
                    : "Here is the live status from your account:\n{$orderDetails}\n\nYour licenses, invoices, and artifact downloads are always available under **Workspace → My Orders & Licenses** (`/dashboard/orders`). Let me know if you need help with a specific license or invoice!";
            } else {
                $body = $locale === AiConversation::LOCALE_BN
                    ? "অর্ডার, ইনভয়েস ও লাইসেন্স সাপোর্ট:\n• **লগইন করা ইউজার:** `/dashboard/orders` পেজে আপনার প্রতিটি পেইড অর্ডারের **License Key**, **PDF Invoice** এবং **Download** বাটন পাবেন।\n• **Manual Verification (ব্যাংক/বিকাশ রেফারেন্স):** অ্যাডমিন ভেরিফাই করলেই অর্ডারটি সাথে সাথে `Paid` হয়ে লাইসেন্স অ্যাক্টিভ হয়ে যায়।\n• নিরাপত্তা ও প্রাইভেসির জন্য আমি শুধু লগইন করা অ্যাকাউন্টের নিজস্ব অর্ডারই দেখতে পারি। কোনো নির্দিষ্ট অর্ডারে সমস্যা থাকলে অর্ডার নম্বরসহ সাপোর্ট বা টেলিগ্রামে কানেক্ট করতে পারেন!"
                    : "Orders, Invoices & Licenses Support:\n• **Instant Access:** Sign in and open `/dashboard/orders` to view live order status, download PDF invoices, copy license keys, and download package artifacts.\n• **Manual Payment Verification:** Orders paid via manual bank/MFS transfer unlock automatically as soon as verification completes.\n• For privacy & security, I only look up orders belonging to a signed-in account. Need direct help with a specific order? Ask me to connect you with Shamim on Telegram.";
            }

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['পেমেন্ট গেটওয়ে সম্পর্কে জানতে চাই', 'নতুন প্রজেক্ট প্ল্যান করতে চাই', 'টেলিগ্রামে সাপোর্ট চাই']
                : ['Payment methods & refund info', 'Start a new project brief', 'Request live Telegram support'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        if ($topic === 'payments_checkout') {
            $gateways = PaymentGateway::query()
                ->where('is_enabled', true)
                ->orderBy('sort_order')
                ->get(['display_name', 'mode', 'supported_currencies']);

            $gatewayList = $gateways->isEmpty()
                ? 'Stripe, SSLCommerz, bKash, Nagad, and Manual Bank/MFS Verification (configurable live in Admin)'
                : $gateways->map(static fn (PaymentGateway $g): string => sprintf(
                    '• %s (%s · %s)',
                    $g->display_name,
                    strtoupper($g->mode),
                    implode('/', $g->supported_currencies ?: ['USD']),
                ))->implode("\n");

            $body = $locale === AiConversation::LOCALE_BN
                ? "পেমেন্ট ও চেকআউট সাপোর্ট:\nসক্রিয় পেমেন্ট গেটওয়েসমূহ:\n{$gatewayList}\n\n• প্রতিটি পেমেন্ট ক্রিপ্টোগ্রাফিক ওয়েবহুক ভেরিফিকেশনের মাধ্যমে প্রসেস হয় — কোনো ডাবল-চার্জ হয় না।\n• পেমেন্ট পেন্ডিং বা ফেইল হলে `/dashboard/orders` থেকে পুনরায় চেষ্টা করুন অথবা ট্রানজেকশন রেফারেন্স দিয়ে সরাসরি সাপোর্ট নিন।"
                : "Payments & Checkout Support:\nActive payment gateways:\n{$gatewayList}\n\n• All transactions use cryptographic out-of-band verification (HMAC/RSA) and idempotent settlement so you are never double-charged.\n• If a payment stays pending or failed, retry cleanly from `/dashboard/orders` or share your reference via live support for manual reconciliation.";

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['অর্ডার ও লাইসেন্স সাপোর্ট', 'নতুন প্রজেক্ট প্ল্যান করতে চাই', 'টেলিগ্রামে সাপোর্ট চাই']
                : ['Check my orders & licenses', 'Plan a custom project', 'Request live Telegram support'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        if ($topic === 'pricing_process') {
            $body = $locale === AiConversation::LOCALE_BN
                ? "প্রজেক্ট প্রসেস ও বাজেট গাইড:\n১. **অটোমেটেড ডিসকভারি (এখানেই):** আমি আপনার রিকোয়ারমেন্ট, ফিচার ও প্ল্যাটফর্ম শুনে সাথে সাথে ব্লুপ্রিন্ট ও আনুমানিক রেঞ্জ তৈরি করে দেব।\n২. **আর্কিটেকচার ও রোডম্যাপ:** স্বচ্ছ ফেজ-ভিত্তিক ডেলিভারি (সাপ্তাহিক ডেমো, PHPStan/Pest টেস্ট এবং সিকিউরিটি চেকসহ)।\n৩. **রেসপন্স SLA:** {$profile->response_sla} ({$profile->timezone})।\n\nএখনই কি আপনার প্রজেক্টের জন্য আনুমানিক বাজেট ও রোডম্যাপ বের করে দেব?"
                : "How Engagement & Pricing Works:\n1. **Automated Scoping (Right Here):** Tell me what you want to build and I'll gather requirements, recommend the architecture stack, and generate an indicative phased estimate.\n2. **Transparent Milestones:** Fixed-scope or sprint retainers with weekly production demos, strict static analysis, automated tests, and security hardening.\n3. **Response SLA:** {$profile->response_sla} ({$profile->timezone}).\n\nWant me to scope your project requirements now for an instant estimate?";

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['হ্যাঁ, আমার প্রজেক্ট প্ল্যান করুন', 'মার্কেটপ্লেস প্যাকেজ দেখুন', 'টেলিগ্রামে শামীমের সাথে কথা বলুন']
                : ['Yes, plan my project now', 'Show marketplace packages', 'Connect with Shamim on Telegram'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        // General / Technical Support triage
        $body = $locale === AiConversation::LOCALE_BN
            ? "আমি ২৪/৭ অটোমেটেড কাস্টমার ও ক্লায়েন্ট সাপোর্টের জন্য প্রস্তুত! আমি আপনাকে নিচের সব বিষয়ে তাৎক্ষণিক সহায়তা দিতে পারি:\n• **নতুন প্রজেক্ট প্ল্যান ও রিকোয়ারমেন্ট ইনটেক** (কি প্রজেক্ট লাগবে, ফিচার, টাইমলাইন, বাজেট)\n• **অর্ডার, ইনভয়েস, লাইসেন্স কী ও ডাউনলোড সাপোর্ট**\n• **পেমেন্ট গেটওয়ে (Stripe, SSLCommerz, bKash, Nagad) ও টেকনিক্যাল ট্রাবলশুটিং**\n• **সরাসরি শামীমের সাথে লাইভ টেলিগ্রাম সাপোর্ট**\n\nআপনার ঠিক কোন বিষয়ে সাহায্য দরকার বিস্তারিত বলুন!"
            : "I provide 24/7 automated client & customer support across the platform! I can immediately help with:\n• **Custom Project Discovery & Scoping** (what project you need, requirements, stack, timeline & estimate)\n• **Orders, Invoices, License Keys & Package Downloads**\n• **Payment Gateways (Stripe, SSLCommerz, bKash, Nagad) & Technical Troubleshooting**\n• **Direct Escalation to {$profile->name} on Telegram** when live human intervention is needed\n\nTell me what issue you're facing or pick a quick topic below!";

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা প্রজেক্ট লাগবে', 'অর্ডার ও লাইসেন্স সাপোর্ট', 'পেমেন্ট সমস্যা সমাধান', 'টেলিগ্রামে সরাসরি কথা বলবো']
            : ['Help me plan a new project', 'Order & license support', 'Payment & checkout help', 'Connect with Shamim on Telegram'];

        return $this->persistReply($conversation, $visitorMessage, $body, $tools, array_slice($suggested, 0, 3));
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyHumanHandoff(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $cleanBody,
        string $locale,
    ): array {
        $profile = $this->portfolio->profile();
        $conversation->forceFill([
            'mode' => AiConversation::MODE_HANDOFF,
            'status' => AiConversation::STATUS_AWAITING_PERMISSION,
            'handoff_reason' => mb_strimwidth($cleanBody, 0, 300, '…'),
            'handoff_requested_at' => now(),
            'locale' => $locale,
        ])->save();

        $tgReady = $this->automation->isTelegramReady();

        if ($locale === AiConversation::LOCALE_BN) {
            $channelNote = $tgReady
                ? 'নিচের কনসেন্ট কার্ডে আপনার অনুমতি দিলেই এই চ্যাট ও সংগৃহীত প্রজেক্ট ব্রিফ সরাসরি শামীমের টেলিগ্রামে চলে যাবে এবং তিনি এখান থেকেই লাইভ রিপ্লাই দেবেন।'
                : 'নিচের ফর্মে আপনার তথ্য কনফার্ম করলে আপনার প্রজেক্ট ব্রিফ অগ্রাধিকার ভিত্তিতে শামীমের CRM-এ রেকর্ড হবে এবং তিনি দ্রুত রিপ্লাই দেবেন।';
            $body = "অবশ্যই! আমি আপনাকে সরাসরি **{$profile->name}** ({$profile->role}) এর সাথে যুক্ত করে দিচ্ছি। {$channelNote}";
            $suggested = ['আগে আমার প্রজেক্ট রিকোয়ারমেন্ট তৈরি করুন', 'মার্কেটপ্লেস প্যাকেজ দেখুন'];
        } else {
            $channelNote = $tgReady
                ? 'With your permission on the card below, your requirements brief and chat summary will go straight to Shamim on Telegram so he can reply live right here.'
                : 'Confirm your details below to log a priority brief directly in the CRM (and notify Shamim immediately once Telegram Bot is connected).';
            $body = "I'd be glad to connect you directly with **{$profile->name}** ({$profile->role}, {$profile->years_of_experience}+ years experience). {$channelNote}";
            $suggested = ['Plan my project requirements first', 'Browse marketplace packages'];
        }

        return $this->persistReply(
            $conversation,
            $visitorMessage,
            $body,
            ['RequestHumanHandoffTool'],
            $suggested,
            suggestsHumanHandoff: true,
        );
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyMarketplacePackages(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
    ): array {
        $products = Product::query()->published()->cardColumns()->orderByDesc('is_featured')->limit(4)->get();
        $lines = [
            $locale === AiConversation::LOCALE_BN
                ? 'মার্কেটপ্লেসের প্রোডাকশন-রেডি প্যাকেজসমূহ:'
                : 'Here are featured production packages from the marketplace:',
        ];

        if ($products->isEmpty()) {
            $lines[] = $locale === AiConversation::LOCALE_BN
                ? '• বর্তমানে কাস্টম আর্কিটেকচার ও প্যাকেজ রিলিজ চলমান আছে — আপনি কাস্টম প্রজেক্ট স্কোপ করতে পারেন!'
                : '• Custom Laravel kits and enterprise packages are available on demand — start a project brief anytime!';
        } else {
            foreach ($products as $p) {
                $lines[] = "• {$p->name} ({$p->formattedPrice()}, v{$p->version}) — {$p->tagline} (/marketplace/{$p->slug})";
            }
        }

        $lines[] = $locale === AiConversation::LOCALE_BN
            ? 'কাস্টম ডেভেলপমেন্ট বা এন্টারপ্রাইজ লাইসেন্সের জন্য বলুন "আমার একটা প্রজেক্ট লাগবে"!'
            : 'Need a custom build or enterprise license? Tell me what you want to build and I will scope it automatically.';

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা কাস্টম প্রজেক্ট লাগবে', 'অর্ডার ও লাইসেন্স সাপোর্ট', 'টেলিগ্রামে কথা বলুন']
            : ['Plan a custom project', 'Order & license support', 'Connect with Shamim on Telegram'];

        return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchMarketplacePackagesTool'], $suggested);
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyEngineeringArticles(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
    ): array {
        $posts = Post::query()->published()->cardColumns()->recent()->limit(3)->get();
        $lines = [
            $locale === AiConversation::LOCALE_BN
                ? 'সাম্প্রতিক টেকনিক্যাল আর্কিটেকচার আর্টিকেলসমূহ:'
                : 'Recent architecture articles you may find useful:',
        ];

        foreach ($posts as $post) {
            $lines[] = "• {$post->title} ({$post->reading_time} min read) — /blog/{$post->slug}";
        }

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা প্রজেক্ট লাগবে', 'মার্কেটপ্লেস প্যাকেজ দেখুন', 'কাস্টমার সাপোর্ট']
            : ['Plan a new project', 'Show marketplace packages', 'Customer support'];

        return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchEngineeringArticlesTool'], $suggested);
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyHiringOverview(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
    ): array {
        $conversation->forceFill([
            'mode' => AiConversation::MODE_HIRING,
            'locale' => $locale,
        ])->save();

        $profile = $this->portfolio->profile();
        $pillars = $this->portfolio->highlights(PortfolioHighlight::KIND_WHY_HIRE)->take(3);

        $lines = $locale === AiConversation::LOCALE_BN
            ? [
                "**{$profile->name}** — {$profile->role} ({$profile->years_of_experience}+ বছরের প্রোডাকশন অভিজ্ঞতা)।",
                "অ্যাভেইলেবিলিটি: {$profile->availability_text} ({$profile->work_preference} · {$profile->timezone} · রিপ্লাই {$profile->response_sla})।",
            ]
            : [
                "**{$profile->name}** is a {$profile->role} with {$profile->years_of_experience}+ years architecting Laravel 13, PHP 8.5, MySQL/PostgreSQL, real payment pipelines, AI/MCP automation, and React/TypeScript platforms.",
                "Availability: {$profile->availability_text} ({$profile->work_preference} · {$profile->timezone} · replies {$profile->response_sla}).",
            ];

        foreach ($pillars as $pillar) {
            $lines[] = "• {$pillar->title}: {$pillar->metric}";
        }

        $lines[] = $locale === AiConversation::LOCALE_BN
            ? 'রিজিউম দেখতে `/resume` ভিজিট করুন অথবা এখনই আপনার প্রজেক্টের রিকোয়ারমেন্ট শেয়ার করুন!'
            : 'View the ATS Resume at `/resume`, start an automated project brief here, or request live Telegram handoff for interview scheduling.';

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা প্রজেক্ট লাগবে', 'টেলিগ্রামে শামীমের সাথে কথা বলুন', 'মার্কেটপ্লেস প্যাকেজ দেখুন']
            : ['Start a project brief', 'Connect with Shamim on Telegram', 'Show marketplace packages'];

        return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchPortfolioKnowledgeTool'], $suggested);
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyGeneralAssistant(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
    ): array {
        $profile = $this->portfolio->profile();

        if ($locale === AiConversation::LOCALE_BN) {
            $body = "স্বাগতম! আমি **{$profile->name}**-এর অটোনোমাস **AI Brain & Client Support Assistant**।\n\n"
                ."আমি সম্পূর্ণ অটোমেটিক আপনাকে সাহায্য করতে পারি:\n"
                ."১. **প্রজেক্ট ডিসকভারি ও রিকোয়ারমেন্ট ইনটেক** — আপনার কোন প্রজেক্ট লাগবে তা ঠিক করা, স্টেপ-বাই-স্টেপ রিকোয়ারমেন্ট নেওয়া ও বাজেট-রোডম্যাপ তৈরি\n"
                ."২. **২৪/৭ কাস্টমার ও ক্লায়েন্ট সাপোর্ট** — অর্ডার, লাইসেন্স, পেমেন্ট গেটওয়ে ও টেকনিক্যাল সমাধান\n"
                ."৩. **মার্কেটপ্লেস ও হায়ারিং তথ্য** — প্যাকেজ, অভিজ্ঞতা ও লাইভ টেলিগ্রাম সাপোর্ট\n\n"
                .'নিচের যেকোনো একটি অপশন ক্লিক করুন অথবা সরাসরি লিখুন আপনি কী করতে চান!';
            $suggested = ['কি প্রজেক্ট লাগবে? আমাকে গাইড করুন', 'আমার একটা প্রজেক্ট বানাতে হবে', 'কাস্টমার ও অর্ডার সাপোর্ট'];
        } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
            $body = "Swagotom! Ami **{$profile->name}**-er autonomous **AI Brain & Client Support Assistant**.\n\n"
                ."Ami completely automatic apnake help korte pari:\n"
                ."1. **Project Discovery & Requirement Intake** — Kon project lagbe recommend kora, step-by-step requirements newa & estimate ready kora\n"
                ."2. **24/7 Customer & Client Support** — Orders, licenses, payment gateways & troubleshooting\n"
                ."3. **Portfolio, Packages & Live Telegram Handoff**\n\n"
                .'Nicher button click korun ba direct likhun apnar ki project ba support lagbe!';
            $suggested = ['Ki project lagbe? Guide me', 'Amar ekta project banate hobe', 'Customer & Order Support'];
        } else {
            $body = "Welcome! I'm the autonomous **AI Brain & Client Support Assistant** for **{$profile->name}** ({$profile->role}, {$profile->years_of_experience}+ years).\n\n"
                ."I handle the full client journey automatically:\n"
                ."1. **Project Discovery & Guided Intake** — Tell me your goal (or ask what project you need) and I'll gather requirements step-by-step, propose the architecture & estimate, and log your brief.\n"
                ."2. **24/7 Customer & Client Support** — Orders, licenses, payment gateways, packages, and technical help.\n"
                ."3. **Direct Human Escalation** — Live two-way Telegram chat with Shamim whenever you request it.\n\n"
                .'How can I help you today?';
            $suggested = ['What project do I need? Guide me', 'Start a custom project brief', 'Customer & order support'];
        }

        return $this->persistReply($conversation, $visitorMessage, $body, ['SearchPortfolioKnowledgeTool'], $suggested);
    }

    /**
     * Scoped, IDOR-safe order lookup strictly bound to `$conversation->user_id`.
     */
    private function lookupAuthenticatedUserOrder(AiConversation $conversation, ?string $orderNumber): ?string
    {
        if ($conversation->user_id === null) {
            return null;
        }

        $query = Order::query()
            ->where('user_id', $conversation->user_id)
            ->with(['entitlements'])
            ->latest();

        if ($orderNumber !== null) {
            $query->where(static function ($q) use ($orderNumber): void {
                $q->where('order_number', $orderNumber)
                    ->orWhere('invoice_number', $orderNumber);
            });
        }

        $orders = $query->limit(3)->get();
        if ($orders->isEmpty()) {
            return null;
        }

        return $orders->map(static fn (Order $order): string => sprintf(
            '• %s (%s) — %s · %d license(s) active',
            $order->order_number,
            $order->status->label(),
            $order->formattedTotal(),
            $order->entitlements->where('status', 'active')->count(),
        ))->implode("\n");
    }

    /**
     * @param  list<string>  $tools
     * @param  list<string>  $suggestedActions
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function persistReply(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $body,
        array $tools,
        array $suggestedActions,
        bool $suggestsHumanHandoff = false,
    ): array {
        $toolPayload = array_map(static fn (string $name): array => ['tool' => $name], array_values(array_unique($tools)));

        $replyMessage = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_AI,
            'sender_name' => 'AI Brain Concierge',
            'body' => $body,
            'tool_calls' => $toolPayload !== [] ? $toolPayload : null,
            'suggests_human_handoff' => $suggestsHumanHandoff,
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        return [
            'visitor_message' => $visitorMessage,
            'reply_message' => $replyMessage,
            'suggested_actions' => array_slice($suggestedActions, 0, 4),
            'telegram_forwarded' => false,
        ];
    }
}
