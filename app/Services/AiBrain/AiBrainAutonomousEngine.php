<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Enums\HiringRole;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Order;
use App\Models\PaymentGateway;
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
        private AiBrainHumanVoice $voice,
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
        $mood = $this->voice->detectCustomerMood($cleanBody, $intake);

        // Allow restarting a fresh project intake cleanly on request (preserve already-collected customer info)
        if ($intents['wants_reset_intake']) {
            $preserved = [];
            if ($conversation->clientPhone() !== null) {
                $preserved['client_phone'] = $conversation->clientPhone();
            }
            if ($conversation->hasCustomerInfo()) {
                $preserved['customer_info_collected'] = true;
            }
            $intake = $preserved;
            $conversation->forceFill([
                'mode' => AiConversation::MODE_DISCOVERY,
                'intake_stage' => AiConversation::STAGE_PROJECT_DISCOVERY,
                'intake_data' => $preserved,
                'lead_score' => $conversation->hasCustomerInfo() ? 30 : 10,
                'locale' => $locale,
            ])->save();

            return $this->replyProjectDiscovery($conversation, $visitorMessage, $locale, ['UpdateProjectIntakeTool'], $mood);
        }

        // 1. Explicit human / Telegram handoff request
        if ($intents['wants_human_handoff']) {
            return $this->replyHumanHandoff($conversation, $visitorMessage, $cleanBody, $locale, $mood);
        }

        // 2. Active Project Discovery or Intake Pipeline
        $inProjectFlow = in_array($conversation->mode, [AiConversation::MODE_DISCOVERY, AiConversation::MODE_INTAKE], true)
            && ! in_array($conversation->intake_stage, [AiConversation::STAGE_IDLE, AiConversation::STAGE_PROPOSAL_READY], true);

        $entersProjectFlow = $intents['asks_what_project']
            || $intents['wants_project_build']
            || ($inProjectFlow && ! $intents['wants_packages'] && ! $intents['wants_articles'] && ! ($intents['support_topic'] === 'orders_licenses'));

        if ($entersProjectFlow) {
            return $this->advanceProjectIntake($conversation, $visitorMessage, $intake, $intents, $locale, $mood);
        }

        // 3. Marketplace Packages Support
        if ($intents['wants_packages']) {
            return $this->replyMarketplacePackages($conversation, $visitorMessage, $locale, $mood);
        }

        // 4. Engineering Articles Support
        if ($intents['wants_articles']) {
            return $this->replyEngineeringArticles($conversation, $visitorMessage, $locale, $mood);
        }

        // 5. Customer / Client Support (Orders, Licenses, Payments, Technical, Process)
        if ($intents['wants_support']) {
            return $this->replyCustomerSupport($conversation, $visitorMessage, $intents['support_topic'], $intents['mentions_order_number'], $locale, $mood);
        }

        // 6. Hiring / Experience / Multi-Role Evaluation
        if ($intents['wants_hiring']) {
            return $this->replyHiringOverview($conversation, $visitorMessage, $locale, $mood, $intake);
        }

        // 7. Default Smart Concierge Welcome / Capability Router
        return $this->replyGeneralAssistant($conversation, $visitorMessage, $locale, $mood);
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
        string $mood,
    ): array {
        $tools = ['UpdateProjectIntakeTool'];
        $empathy = $this->voice->empathyLead($conversation, $mood, $locale);
        $firstName = $this->voice->firstName($conversation);
        $nameBn = $firstName !== '' ? " {$firstName}" : '';
        $nameEn = $firstName !== '' ? ", {$firstName}" : '';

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

            return $this->replyProjectDiscovery($conversation, $visitorMessage, $locale, $tools, $mood);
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
        $hasContact = $conversation->hasCustomerInfo();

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
                $body = "{$empathy}\n\n"
                    ."**{$title}** দারুণ একটা সিদ্ধান্ত! আমি কোনো তাড়াহুড়ো ছাড়াই একটার পর একটা সহজ প্রশ্ন করে আপনার রিকোয়ারমেন্ট আর স্বচ্ছ প্রাইস ব্রেকডাউনটা গুছিয়ে দিচ্ছি।\n\n"
                    ."এই ধরনের প্রজেক্টে সাধারণত যে কোর মডিউলগুলো সবচেয়ে বেশি কাজে লাগে:\n{$modulesPreview}\n\n"
                    ."ছোট্ট একটা পরামর্শ: {$adaptiveStep['suggestion_tip_bn']}\n\n"
                    ."**ধাপ ২/৫ — রিকোয়ারমেন্ট:** {$adaptiveStep['question_bn']}";
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "{$empathy}\n\n"
                    ."**{$title}** shotti-i khub bhalo choice! Ami kono tarahuro charai ekter por ekta shohoj question kore apnar requirements ar transparent price breakdown ready kore dicchi.\n\n"
                    ."Core modules je-gulo shobcheye beshi kaje lage:\n{$modulesPreview}\n\n"
                    ."**Step 2/5 — Requirements:** {$adaptiveStep['question_en']}";
            } else {
                $body = "{$empathy}\n\n"
                    ."A **{$title}** is a genuinely strong choice! Let’s walk through this calmly — one thoughtful question at a time — while I build your itemized estimate along the way.\n\n"
                    ."Core modules we typically architect:\n{$modulesPreview}\n\n"
                    ."Quick tip: {$adaptiveStep['suggestion_tip_en']}\n\n"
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
                $body = "খুব সুন্দরভাবে বুঝে নিয়েছি{$nameBn}! আপনার মূল চাহিদাগুলো নোট করে রাখলাম: **{$capturedList}**।\n\n"
                    ."**ধাপ ৩/৫ — প্ল্যাটফর্ম ও স্কেল:** {$adaptiveStep['question_bn']}";
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Khub shundorbhabe bujhe niyechi{$nameBn}! Apnar core requirements note kore rakhlam: **{$capturedList}**.\n\n"
                    ."**Step 3/5 — Platform & Scale:** {$adaptiveStep['question_en']}";
            } else {
                $body = "Love how clear that is{$nameEn} — I’ve captured your core requirements (**{$capturedList}**).\n\n"
                    ."**Step 3/5 — Platform & Scale:** {$adaptiveStep['question_en']}";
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
                $body = "দারুণ{$nameBn}! প্ল্যাটফর্মটা লক করে দিলাম: **{$intake['platform']}**।\n\n"
                    ."আপনার শেয়ার করা ফিচারগুলোর ওপর ভিত্তি করে একটা স্বচ্ছ আনুমানিক হিসাব তৈরি করেছি:{$lineSummary}\n"
                    ."আনুমানিক বাজেট ও সময়সীমা: {$priceSnippet}\n\n"
                    .'**ধাপ ৪/৫ — সময়সীমা ও বাজেট:** একদম খোলামেলা বলুন, আপনি কত দিনের মধ্যে এটি লাইভ দেখতে চান এবং উপরের রেঞ্জটি কি আপনার জন্য স্বস্তিদায়ক? বাজেট একটু টাইট হলে বলবেন — আমরা স্মার্ট MVP দিয়ে কম খরচে শুরু করতে পারি। কোনো ডকুমেন্ট (PDF/DOCX) থাকলে পেপারক্লিপ বাটনে দিয়ে দিতে পারেন!';
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Darun{$nameBn}! Platform lock kore dilam: **{$intake['platform']}**.\n\n"
                    ."Apnar requirements onujayi ekta transparent estimate ready korechi:{$lineSummary}\n"
                    ."Estimated range & timeline: {$priceSnippet}\n\n"
                    .'**Step 4/5 — Timeline & Budget:** Ekdom kholamela bolun — apni koto diner moddhe live dekhte chan ar ei range-ta ki comfortable? Budget tight hole smart MVP phase kore shuru kora jabe. Kono PDF/DOCX doc thakle paperclip button-e dite paren!';
            } else {
                $body = "Awesome{$nameEn} — platform locked in as **{$intake['platform']}**.\n\n"
                    ."Based on everything you’ve shared so far, here’s a transparent estimate:{$lineSummary}\n"
                    ."Estimated investment & timeline: {$priceSnippet}\n\n"
                    .'**Step 4/5 — Timeline, Budget & Specifics:** Be completely candid — when would you love to launch, and does this range feel comfortable? If you’d prefer a leaner MVP phase first, just say the word! You can also attach a PDF/DOCX brief via the paperclip button.';
            }

            return $this->persistReply(
                $conversation,
                $visitorMessage,
                $body,
                $tools,
                $this->catalog->timelineBudgetQuickActions($locale),
            );
        }

        // Step 5: Contact Details (only reached if visitor skipped upfront onboarding via raw API)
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
                $body = "আমরা একদম শেষ ধাপে চলে এসেছি! আপনার প্রজেক্টের স্কোপ, সময়সীমা (**{$timelineText}**) এবং বাজেট (**{$budgetText}**) খুব সুন্দরভাবে গুছিয়ে নিয়েছি।\n\n"
                    .'**ধাপ ৫/৫ — আপনার যোগাযোগের তথ্য:** আপনার **নাম** এবং **ইমেইল** (চাইলে কোম্পানি বা হোয়াটসঅ্যাপ নম্বর) দিলেই আমি সাথে সাথে সম্পূর্ণ **Project Blueprint & Estimate** তৈরি করে শামীমের কাছে পাঠিয়ে দেব।';
            } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
                $body = "Amra ekdom shesh dhape chole eshechi! Apnar project scope, timeline (**{$timelineText}**) ar budget (**{$budgetText}**) shundorbhabe ready.\n\n"
                    .'**Step 5/5 — Contact Details:** Apnar **Name** ar **Email** (chaile Company ba WhatsApp number) dilei ami sathe sathe complete **Project Blueprint & Estimate** ready kore Shamim-er CRM-e pathiye debo.';
            } else {
                $body = "We’re right at the finish line! Your scope, timeline (**{$timelineText}**), and budget (**{$budgetText}**) look great.\n\n"
                    .'**Step 5/5 — Your Contact Details:** Share your **full name** and **email** (plus optional company or WhatsApp/phone) so I can compile your full **Project Blueprint & Estimate** and send it straight to Shamim.';
            }

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['আমি এখনই আমার নাম ও ইমেইল দিচ্ছি', 'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই']
                : ['I’ll share my name and email right now', 'I’d like to speak directly with Shamim on Telegram'];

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
            $body = "মন থেকে ধন্যবাদ, **{$conversation->visitor_name}**! আপনার সাথে কথা বলে খুব ভালো লাগলো — আপনার **সম্পূর্ণ প্রজেক্ট ব্রিফ ও আর্কিটেকচার প্ল্যান** তৈরি করে শামীমের CRM-এ সেভ করে দিয়েছি (**Ref: {$briefRef}**)।\n\n"
                ."• প্রজেক্ট: {$compiled['project_title']}\n"
                ."• প্ল্যাটফর্ম: {$compiled['platform']}\n"
                .'• প্রস্তাবিত স্ট্যাক: '.implode(', ', array_slice($stack, 0, 6))."\n"
                ."• সময়সীমা: {$compiled['estimated_timeline']} · আনুমানিক রেঞ্জ: {$compiled['estimated_range']}\n\n"
                ."ডেলিভারি রোডম্যাপ:\n{$phaseLines}\n\n"
                ."{$profile->name} নিজে ({$profile->response_sla}) আপনার ইমেইল ({$conversation->visitor_email})-এ যোগাযোগ করবেন। আর এখনই সরাসরি কথা বলতে চাইলে নিচের টেলিগ্রাম অপশনে ক্লিক করতে পারেন!";
            $suggested = [
                'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই',
                'আমি আরেকটি নতুন প্রজেক্ট প্ল্যান করতে চাই',
                'আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই',
            ];
        } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
            $body = "Onek dhonnobad, **{$conversation->visitor_name}**! Apnar shathe kotha bole khub bhalo laglo — apnar **Automated Project Brief & Architecture Plan** ready hoye Shamim-er CRM-e save hoye geche (**Ref: {$briefRef}**).\n\n"
                ."• Project: {$compiled['project_title']}\n"
                ."• Platform: {$compiled['platform']}\n"
                .'• Recommended Stack: '.implode(', ', array_slice($stack, 0, 6))."\n"
                ."• Timeline: {$compiled['estimated_timeline']} · Indicative Range: {$compiled['estimated_range']}\n\n"
                ."Delivery Roadmap:\n{$phaseLines}\n\n"
                ."{$profile->name} ({$profile->response_sla}) apnar email ({$conversation->visitor_email})-e personally follow up korben. Chaile ekhon-i live Telegram-e kotha shuru korte paren!";
            $suggested = [
                'Ami direct Telegram-e Shamim-er sathe kotha bolte chai',
                'Ami arekta notun project plan korte chai',
                'Ami marketplace packages dekhte chai',
            ];
        } else {
            $body = "Thank you so much, **{$conversation->visitor_name}**! It’s been a pleasure shaping this with you — your **Project Blueprint & Brief** is compiled and saved straight to Shamim’s CRM (**Ref: {$briefRef}**).\n\n"
                ."• Project: {$compiled['project_title']}\n"
                ."• Platform: {$compiled['platform']}\n"
                .'• Recommended Stack: '.implode(', ', array_slice($stack, 0, 6))."\n"
                ."• Timeline: {$compiled['estimated_timeline']} · Indicative Range: {$compiled['estimated_range']}\n\n"
                ."Delivery Roadmap:\n{$phaseLines}\n\n"
                ."{$profile->name} will personally review your brief and follow up at {$conversation->visitor_email} ({$profile->response_sla}). Or if you’re excited to talk right now, feel free to jump onto live Telegram chat!";
            $suggested = [
                'I’d like to speak with Shamim live on Telegram',
                'I want to plan another project brief',
                'I’d like to browse marketplace packages',
            ];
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
        string $mood = AiBrainHumanVoice::MOOD_UNSURE,
    ): array {
        $empathy = $this->voice->empathyLead($conversation, $mood, $locale);

        if ($locale === AiConversation::LOCALE_BN) {
            $body = "{$empathy}\n\n"
                ."আমরা যে ধরনের প্রজেক্টগুলোতে সাধারণত ফাউন্ডার ও ব্যবসায়ীদের সবচেয়ে বেশি সাহায্য করি:\n"
                ."• **ই-কমার্স ও পেমেন্ট ওয়েবসাইট** — অনলাইন শপ, মাল্টি-ভেন্ডর, bKash/Nagad/SSLCommerz/Stripe ও অটো ইনভয়েস\n"
                ."• **মাল্টি-টেন্যান্ট SaaS অ্যাপ** — সাবস্ক্রিপশন সফটওয়্যার, টিম ওয়ার্কস্পেস ও রোল পারমিশন (RBAC)\n"
                ."• **বিজনেস ERP / CRM পোর্টাল** — ইনভেন্টরি, POS, স্কুল/হাসপাতাল বা অফিস ম্যানেজমেন্ট\n"
                ."• **AI এজেন্ট ও অটোমেশন** — ২৪/৭ কাস্টমার সাপোর্ট, ক্লায়েন্ট ইনটেক ও টেলিগ্রাম বট\n"
                ."• **REST API / মোবাইল ব্যাকএন্ড** অথবা **পুরোনো প্রজেক্ট স্পিড ও সিকিউরিটি আপগ্রেড**\n\n"
                .'**ধাপ ১/৫ — প্রজেক্ট বাছাই:** মন খুলে বলুন, আপনার ব্যবসা বা আইডিয়াটা ঠিক কী নিয়ে — অথবা নিচের যেকোনো একটায় ট্যাপ করুন, বাকিটা আমিই গুছিয়ে নেব!';
        } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
            $body = "{$empathy}\n\n"
                ."Amra je flagship project-gulo build kori:\n"
                ."• **E-Commerce & Payment Storefront** — Online shop, multi-vendor, bKash/Nagad/SSLCommerz/Stripe & invoices\n"
                ."• **Multi-Tenant SaaS App** — Subscription software, workspaces, RBAC & analytics\n"
                ."• **Business ERP / CRM Portal** — Inventory, POS, accounting, agency/clinic/school management\n"
                ."• **AI Agent & Support Automation** — 24/7 customer support bot, project intake & Telegram handoff\n"
                ."• **REST API / Mobile Backend** or **Legacy Laravel Speed & Security Rescue**\n\n"
                .'**Step 1/5 — Discovery:** Mon khule bolun, apnar business ba idea-ta ki niye — ba nicher ekta option pick korun!';
        } else {
            $body = "{$empathy}\n\n"
                ."Here are the core systems Shamim builds end-to-end:\n"
                ."• **E-Commerce & Payments** — Online stores, multi-vendor marketplaces, Stripe/SSLCommerz/bKash/Nagad & invoices\n"
                ."• **Multi-Tenant SaaS App** — Subscription software, workspaces, live RBAC & dashboards\n"
                ."• **Business ERP / CRM Portal** — Inventory, accounting ledgers, booking or internal operations\n"
                ."• **AI Agent & Automation** — 24/7 customer support, automated client intake, RAG & Telegram bots\n"
                ."• **REST API / Mobile Backend** or **Legacy Laravel Speed & Security Rescue**\n\n"
                .'**Step 1/5 — Project Discovery:** Tell me a little about what you’re hoping to build — or tap whichever feels closest below and we’ll shape it together!';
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
        string $mood = AiBrainHumanVoice::MOOD_CALM,
    ): array {
        $conversation->forceFill([
            'mode' => AiConversation::MODE_SUPPORT,
            'support_topic' => $topic ?? 'general_support',
            'locale' => $locale,
        ])->save();

        $tools = ['LookupCustomerSupportTool'];
        $profile = $this->portfolio->profile();
        $empathy = $this->voice->empathyLead($conversation, $mood === AiBrainHumanVoice::MOOD_CALM ? AiBrainHumanVoice::MOOD_STRESSED : $mood, $locale);

        if ($topic === 'orders_licenses') {
            $orderDetails = $this->lookupAuthenticatedUserOrder($conversation, $orderNumber);

            if ($orderDetails !== null) {
                $body = $locale === AiConversation::LOCALE_BN
                    ? "{$empathy}\n\nআপনার অ্যাকাউন্টের লাইভ অর্ডার তথ্য খুঁজে পেয়েছি:\n{$orderDetails}\n\nআপনার লাইসেন্স কী এবং ডাউনলোড লিংক **Workspace → My Orders & Licenses** (`/dashboard/orders`) থেকে সবসময় পাবেন। এর বাইরে আর কোনো সাহায্য লাগলে নির্দ্বিধায় আমাকে জানান!"
                    : "{$empathy}\n\nHere is the live status from your account:\n{$orderDetails}\n\nYour licenses, invoices, and artifact downloads are always ready under **Workspace → My Orders & Licenses** (`/dashboard/orders`). Let me know if anything else still looks off — I’m happy to help!";
            } else {
                $body = $locale === AiConversation::LOCALE_BN
                    ? "{$empathy}\n\nঅর্ডার, ইনভয়েস ও লাইসেন্স সাপোর্ট:\n• **লগইন করা অ্যাকাউন্টে:** `/dashboard/orders` পেজে আপনার প্রতিটি পেইড অর্ডারের **License Key**, **PDF Invoice** এবং **Download** বাটন পাবেন।\n• **Manual Verification (ব্যাংক/বিকাশ রেফারেন্স):** অ্যাডমিন ভেরিফাই করলেই অর্ডারটি সাথে সাথে `Paid` হয়ে লাইসেন্স অ্যাক্টিভ হয়ে যায়।\n• আপনার প্রাইভেসি ও নিরাপত্তার জন্য আমি শুধু লগইন করা অ্যাকাউন্টের নিজস্ব অর্ডারই দেখি। কোনো নির্দিষ্ট অর্ডারে সমস্যা থাকলে অর্ডার নম্বরসহ জানান অথবা সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলুন!"
                    : "{$empathy}\n\nOrders, Invoices & Licenses Support:\n• **Instant Access:** Sign in and open `/dashboard/orders` to view live order status, download PDF invoices, copy license keys, and download package artifacts.\n• **Manual Payment Verification:** Orders paid via manual bank/MFS transfer unlock automatically as soon as verification completes.\n• For your privacy & security, I only look up orders tied to a signed-in account. If a specific order is stuck, tell me and I can bring Shamim in directly on Telegram.";
            }

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['আমি পেমেন্ট গেটওয়ে সম্পর্কে জানতে চাই', 'আমি নতুন একটা প্রজেক্ট প্ল্যান করতে চাই', 'আমি সরাসরি টেলিগ্রামে সাপোর্ট চাই']
                : ['I have a question about payment methods', 'I want to start a new project brief', 'I’d like live Telegram support'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        if ($topic === 'payments_checkout') {
            $gateways = PaymentGateway::query()
                ->where('is_enabled', true)
                ->orderBy('sort_order')
                ->get(['display_name', 'mode', 'supported_currencies']);

            $gatewayList = $gateways->isEmpty()
                ? 'Stripe, Binance Pay, Crypto Multi-Chain, SSLCommerz, bKash, Nagad, and Manual Bank/MFS Verification (configurable live in Admin)'
                : $gateways->map(static fn (PaymentGateway $g): string => sprintf(
                    '• %s (%s · %s)',
                    $g->display_name,
                    strtoupper($g->mode),
                    implode('/', $g->supported_currencies ?: ['USD']),
                ))->implode("\n");

            $body = $locale === AiConversation::LOCALE_BN
                ? "{$empathy}\n\nসক্রিয় পেমেন্ট গেটওয়েসমূহ:\n{$gatewayList}\n\n• প্রতিটি পেমেন্ট ক্রিপ্টোগ্রাফিক ওয়েবহুক ভেরিফিকেশনের মাধ্যমে প্রসেস হয় — তাই ডাবল-চার্জ হওয়ার কোনো ভয় নেই।\n• কোনো পেমেন্ট পেন্ডিং বা ফেইল হলে `/dashboard/orders` থেকে নিশ্চিন্তে পুনরায় চেষ্টা করতে পারেন অথবা ট্রানজেকশন রেফারেন্স দিয়ে সরাসরি আমার সাথে কথা বলুন।"
                : "{$empathy}\n\nActive payment gateways:\n{$gatewayList}\n\n• Every payment is verified cryptographically (HMAC/RSA) with idempotent settlement so you are never double-charged.\n• If a payment stays pending or fails, you can retry cleanly from `/dashboard/orders` or share your reference with me for immediate live reconciliation.";

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['আমার অর্ডার ও লাইসেন্স নিয়ে সাহায্য দরকার', 'আমি নতুন একটা প্রজেক্ট প্ল্যান করতে চাই', 'আমি টেলিগ্রামে সরাসরি সাপোর্ট চাই']
                : ['I need help checking my orders & licenses', 'I want to plan a custom project', 'I’d like live Telegram support'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        if ($topic === 'pricing_process') {
            $budgetLead = $this->voice->empathyLead($conversation, $mood, $locale);
            $body = $locale === AiConversation::LOCALE_BN
                ? "{$budgetLead}\n\nআমাদের কাজের ধরন ও বাজেট প্রসেসটা খুব সহজ আর স্বচ্ছ:\n১. **বিনামূল্যে ডিসকভারি (এখানেই):** আপনার আইডিয়া, ফিচার ও প্ল্যাটফর্ম শুনে আমি সাথে সাথেই ব্লুপ্রিন্ট ও আনুমানিক বাজেট বের করে দেব।\n২. **স্বচ্ছ রোডম্যাপ ও সাপ্তাহিক ডেমো:** ধাপে ধাপে ডেলিভারি — যাতে প্রতিটি পর্যায়ে আপনি কাজ চোখে দেখে এগোতে পারেন।\n৩. **রেসপন্স SLA:** {$profile->response_sla} ({$profile->timezone})।\n\nচলুন কি এখনই আপনার প্রজেক্টের জন্য আনুমানিক বাজেট ও প্ল্যানটা দেখে নিই?"
                : "{$budgetLead}\n\nHere’s how we keep pricing and delivery completely transparent:\n1. **Free Instant Scoping (Right Here):** Tell me what you want to build and I’ll map requirements, architecture, and an itemized USD/BDT range on the spot.\n2. **Clear Milestones & Weekly Demos:** Fixed-scope or sprint delivery with automated tests and security hardening baked in.\n3. **Response SLA:** {$profile->response_sla} ({$profile->timezone}).\n\nWould you like me to map out an estimate for your project right now?";

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['হ্যাঁ, চলুন আমার প্রজেক্টটা প্ল্যান করি', 'আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই', 'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই']
                : ['Yes, let’s plan my project together', 'I’d like to browse marketplace packages', 'I’d like to speak with Shamim on Telegram'];

            return $this->persistReply($conversation, $visitorMessage, $body, $tools, $suggested);
        }

        // General / Technical Support triage
        $body = $locale === AiConversation::LOCALE_BN
            ? "{$empathy}\n\nআমি ২৪/৭ আপনার পাশে আছি! নিচের যেকোনো বিষয়ে এখনই সাহায্য করতে পারি:\n• **নতুন প্রজেক্ট প্ল্যান ও রিকোয়ারমেন্ট ইনটেক** (কোন প্রজেক্ট ভালো হবে, ফিচার, টাইমলাইন, বাজেট)\n• **অর্ডার, ইনভয়েস, লাইসেন্স কী ও ডাউনলোড সাপোর্ট**\n• **পেমেন্ট গেটওয়ে (Stripe, Binance, Crypto, SSLCommerz, bKash, Nagad) ও টেকনিক্যাল সমাধান**\n• **সরাসরি শামীমের সাথে লাইভ টেলিগ্রাম সাপোর্ট**\n\nআপনার ঠিক কোথায় সমস্যা হচ্ছে, মন খুলে বলুন!"
            : "{$empathy}\n\nI’m here 24/7 to look after you! I can immediately help with:\n• **Custom Project Discovery & Scoping** (choosing the right build, features, stack & transparent estimate)\n• **Orders, Invoices, License Keys & Package Downloads**\n• **Payment Gateways (Stripe, Binance, Crypto, SSLCommerz, bKash, Nagad) & Troubleshooting**\n• **Direct Escalation to {$profile->name} on Telegram** anytime you want a live human engineer\n\nTell me what’s going on and we’ll tackle it together!";

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা নতুন প্রজেক্ট লাগবে', 'আমার অর্ডার ও লাইসেন্স নিয়ে সাহায্য দরকার', 'আমার পেমেন্ট নিয়ে সমস্যা হচ্ছে']
            : ['I want help planning a new project', 'I need help with my order or license', 'I’m having a payment or checkout issue'];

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
        string $mood = AiBrainHumanVoice::MOOD_CALM,
    ): array {
        $profile = $this->portfolio->profile();
        $firstName = $this->voice->firstName($conversation);
        $nameBn = $firstName !== '' ? " {$firstName}" : '';
        $nameEn = $firstName !== '' ? ", {$firstName}" : '';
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
                ? 'নিচের কার্ডে আপনার অনুমতি দিলেই আমাদের এই পুরো কথোপকথন ও প্রজেক্ট ব্রিফ সরাসরি শামীমের টেলিগ্রামে চলে যাবে, আর তিনি এখান থেকেই লাইভ রিপ্লাই দেবেন — আপনাকে নতুন করে কিছুই বোঝাতে হবে না!'
                : 'নিচের ফর্মে আপনার তথ্য কনফার্ম করলে আপনার বার্তাটি সর্বোচ্চ অগ্রাধিকার দিয়ে শামীমের কাছে পৌঁছে যাবে এবং তিনি খুব দ্রুত রিপ্লাই দেবেন।';
            $body = "অবশ্যই{$nameBn}! মাঝে মাঝে সরাসরি মানুষের সাথে কথা বললেই সবচেয়ে বেশি স্বস্তি লাগে। আমি এখনই আপনাকে **{$profile->name}** ({$profile->role})-এর সাথে যুক্ত করে দিচ্ছি। {$channelNote}";
            $suggested = ['আগে আমার প্রজেক্টের রিকোয়ারমেন্ট গুছিয়ে নিতে চাই', 'আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই'];
        } else {
            $channelNote = $tgReady
                ? 'Once you tap approve on the card below, your brief and our conversation go straight to Shamim on Telegram so he can reply live right here — no repeating yourself!'
                : 'Confirm your details below and I’ll log a priority brief directly for Shamim so he responds personally right away.';
            $body = "Of course{$nameEn} — sometimes talking directly with a real engineer is the fastest way forward! I’d be glad to connect you straight with **{$profile->name}** ({$profile->role}, {$profile->years_of_experience}+ years). {$channelNote}";
            $suggested = ['I want to finish scoping my project first', 'I’d like to browse marketplace packages'];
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
        string $mood = AiBrainHumanVoice::MOOD_CALM,
    ): array {
        $firstName = $this->voice->firstName($conversation);
        $nameBn = $firstName !== '' ? " {$firstName}" : '';
        $nameEn = $firstName !== '' ? ", {$firstName}" : '';
        $products = Product::query()->published()->cardColumns()->orderByDesc('is_featured')->limit(4)->get();
        $lines = [
            $locale === AiConversation::LOCALE_BN
                ? "অবশ্যই{$nameBn}! মার্কেটপ্লেসে আমাদের প্রোডাকশন-রেডি প্যাকেজগুলো দেখে নিন — এগুলো আপনার কয়েক সপ্তাহের ডেভেলপমেন্ট সময় বাঁচিয়ে দেবে:"
                : "Glad you asked{$nameEn}! Here are our production-ready marketplace packages designed to save you weeks of engineering:",
        ];

        if ($products->isEmpty()) {
            $lines[] = $locale === AiConversation::LOCALE_BN
                ? '• বর্তমানে নতুন প্যাকেজ রিলিজ চলমান আছে — চাইলে আমরা একসাথে আপনার জন্য কাস্টম সলিউশন প্ল্যান করতে পারি!'
                : '• New kits are being rolled out right now — and we can happily scope a tailored build for your needs anytime!';
        } else {
            foreach ($products as $p) {
                $lines[] = "• {$p->name} ({$p->formattedPrice()}, v{$p->version}) — {$p->tagline} (/marketplace/{$p->slug})";
            }
        }

        $lines[] = $locale === AiConversation::LOCALE_BN
            ? 'এর মধ্যে কোনোটা আপনার প্রজেক্টের সাথে মিলে যাচ্ছে, নাকি একদম কাস্টম কিছু বানাতে চান?'
            : 'Do any of these fit what you’re building, or would you like me to scope a custom solution for you?';

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা কাস্টম প্রজেক্ট লাগবে', 'আমার অর্ডার ও লাইসেন্স নিয়ে প্রশ্ন আছে', 'আমি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই']
            : ['I want to plan a custom project', 'I have a question about orders & licenses', 'I’d like to speak with Shamim on Telegram'];

        return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchMarketplacePackagesTool'], $suggested);
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyEngineeringArticles(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
        string $mood = AiBrainHumanVoice::MOOD_CALM,
    ): array {
        $posts = Post::query()->published()->cardColumns()->recent()->limit(3)->get();
        $lines = [
            $locale === AiConversation::LOCALE_BN
                ? 'সাম্প্রতিক টেকনিক্যাল আর্কিটেকচার লেখাগুলো আপনার কাজে লাগতে পারে:'
                : 'Here are some recent deep-dive architecture articles you might enjoy:',
        ];

        foreach ($posts as $post) {
            $lines[] = "• {$post->title} ({$post->reading_time} min read) — /blog/{$post->slug}";
        }

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমার একটা প্রজেক্ট প্ল্যান করতে চাই', 'আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই', 'আমার কাস্টমার সাপোর্ট দরকার']
            : ['I want to plan a new project', 'I’d like to browse marketplace packages', 'I need customer support'];

        return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchEngineeringArticlesTool'], $suggested);
    }

    /**
     * @param  array<string, mixed>  $intake
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyHiringOverview(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
        string $mood = AiBrainHumanVoice::MOOD_CALM,
        array $intake = [],
    ): array {
        $conversation->forceFill([
            'mode' => AiConversation::MODE_HIRING,
            'locale' => $locale,
        ])->save();

        $profile = $this->portfolio->profile();
        $firstName = $this->voice->firstName($conversation);
        $nameBn = $firstName !== '' ? " {$firstName}" : '';
        $nameEn = $firstName !== '' ? ", {$firstName}" : '';
        $selectedRole = is_string($intake['hiring_role'] ?? null)
            ? HiringRole::tryFrom($intake['hiring_role'])
            : null;

        if ($selectedRole !== null) {
            $skillsList = implode(', ', $selectedRole->skills());
            $lines = $locale === AiConversation::LOCALE_BN
                ? [
                    "দারুণ খবর{$nameBn}! আপনি **{$profile->name}**-কে **{$selectedRole->labelBn()} ({$selectedRole->label()})** রোলে ফুল-টাইম, পার্ট-টাইম, কন্ট্রাক্ট বা অ্যাডভাইজরি হিসেবে হায়ার করতে পারবেন।",
                    "• ফোকাস ও দক্ষতা: {$selectedRole->summary()}",
                    "• মূল টেক স্ট্যাক: {$skillsList}",
                    "• অ্যাভেইলেবিলিটি: {$profile->work_preference} · {$profile->timezone} · রিপ্লাই {$profile->response_sla}",
                    'আপনার টিম, কাজের ধরন বা ইন্টারভিউ টাইমটা জানালে আমি এখনই শামীমের কাছে পাঠিয়ে দেব — অথবা নিচের `/#hire-me` ফর্ম থেকে সরাসরি রোল সিলেক্ট করে পাঠাতে পারেন!',
                ]
                : [
                    "Great news{$nameEn}! You can hire **{$profile->name}** as a **{$selectedRole->label()}** (Full-Time, Part-Time, Contract, or Advisory).",
                    "• Focus: {$selectedRole->summary()}",
                    "• Core Stack: {$skillsList}",
                    "• Availability: {$profile->work_preference} · {$profile->timezone} · replies {$profile->response_sla}",
                    'Tell me a bit about your team, timeline, or interview process right here — or select this role directly in `/#hire-me`!',
                ];

            $suggested = $locale === AiConversation::LOCALE_BN
                ? ['আমি ফুল-টাইম রোলের জন্য কথা বলতে চাই', 'আমি কন্ট্রাক্ট / প্রজেক্ট ভিত্তিতে হায়ার করতে চাই', 'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই']
                : ['I want to discuss a Full-Time role', 'I want to hire on Contract / Freelance basis', 'I’d like to speak with Shamim live on Telegram'];

            return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchPortfolioKnowledgeTool'], $suggested);
        }

        $roleLines = array_map(
            static fn (HiringRole $r): string => $locale === AiConversation::LOCALE_BN
                ? "• **{$r->labelBn()} ({$r->label()})** — ".implode(', ', array_slice($r->skills(), 0, 4))
                : "• **{$r->label()}** — ".implode(', ', array_slice($r->skills(), 0, 4)),
            HiringRole::cases(),
        );

        $lines = $locale === AiConversation::LOCALE_BN
            ? [
                "আগ্রহ দেখানোর জন্য অনেক ধন্যবাদ{$nameBn}! আপনি **{$profile->name}** ({$profile->years_of_experience}+ বছরের অভিজ্ঞতা)-কে আপনার টিমের প্রয়োজন অনুযায়ী নিচের যেকোনো রোলে ফুল-টাইম, পার্ট-টাইম, কন্ট্রাক্ট বা অ্যাডভাইজরি হিসেবে হায়ার করতে পারবেন:",
                ...$roleLines,
                "অ্যাভেইলেবিলিটি: {$profile->work_preference} · {$profile->timezone} · রিপ্লাই {$profile->response_sla}।",
                'আপনার টিমের জন্য ঠিক কোন রোলটা লাগবে বলুন, অথবা `/#hire-me` সেকশন থেকে সরাসরি রোল সিলেক্ট করে ইনকোয়ারি পাঠান!',
            ]
            : [
                "Really appreciate you reaching out{$nameEn}! You can hire **{$profile->name}** ({$profile->years_of_experience}+ years of experience) flexibly across any of these 6 roles (Full-Time, Part-Time, Contract, or Advisory):",
                ...$roleLines,
                "Availability: {$profile->work_preference} · {$profile->timezone} · replies {$profile->response_sla}.",
                'Which role are you hiring for right now? Tell me here or pick your role directly at `/#hire-me`!',
            ];

        $suggested = $locale === AiConversation::LOCALE_BN
            ? ['আমি ব্যাকএন্ড বা সিনিয়র ডেভেলপার হিসেবে হায়ার করতে চাই', 'আমি ফ্রন্টএন্ড বা মিড-লেভেল ডেভেলপার হিসেবে হায়ার করতে চাই', 'আমার সিস্টেম ডিজাইন ও আর্কিটেকচার সাপোর্ট দরকার']
            : ['I want to hire for a Backend or Senior role', 'I want to hire for a Frontend or Mid-Level role', 'I need System Design & Architecture help'];

        return $this->persistReply($conversation, $visitorMessage, implode("\n", $lines), ['SearchPortfolioKnowledgeTool'], $suggested);
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function replyGeneralAssistant(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $locale,
        string $mood = AiBrainHumanVoice::MOOD_CALM,
    ): array {
        $profile = $this->portfolio->profile();
        $empathy = $this->voice->empathyLead($conversation, $mood, $locale);

        if ($locale === AiConversation::LOCALE_BN) {
            $body = "{$empathy}\n\n"
                ."আমি **{$profile->name}**-এর **AI Brain & Client Partner** — নিচের যেকোনো বিষয়ে আমি আপনাকে মন দিয়ে সাহায্য করতে পারি:\n"
                ."১. **প্রজেক্ট ডিসকভারি ও প্ল্যানিং** — আপনার ব্যবসার জন্য কোন প্রজেক্টটা সবচেয়ে ভালো হবে তা ঠিক করা, ধাপে ধাপে রিকোয়ারমেন্ট গোছানো ও স্বচ্ছ বাজেট-রোডম্যাপ তৈরি\n"
                ."২. **২৪/৭ কাস্টমার ও ক্লায়েন্ট সাপোর্ট** — অর্ডার, লাইসেন্স, পেমেন্ট গেটওয়ে ও টেকনিক্যাল সমাধান\n"
                ."৩. **প্যাকেজ, হায়ারিং ও লাইভ টেলিগ্রাম** — রেডিমেড প্যাকেজ, অভিজ্ঞতা ও সরাসরি শামীমের সাথে কথা\n\n"
                .'নিচের যেকোনো একটায় ট্যাপ করুন অথবা একদম নিজের ভাষায় লিখুন — আমি শুনছি!';
            $suggested = [
                'আমার ব্যবসার জন্য কোন প্রজেক্টটা ভালো হবে, একটু গাইড করবেন?',
                'আমার একটা নতুন প্রজেক্ট বানাতে হবে',
                'আমার অর্ডার বা কাস্টমার সাপোর্ট দরকার',
            ];
        } elseif ($locale === AiConversation::LOCALE_BANGLISH) {
            $body = "{$empathy}\n\n"
                ."Ami **{$profile->name}**-er **AI Brain & Client Partner** — nicher jekono bishoye ami apnake help korte pari:\n"
                ."1. **Project Discovery & Planning** — Kon project-ta apnar jonno shobcheye bhalo hobe recommend kora, step-by-step requirements & estimate ready kora\n"
                ."2. **24/7 Customer & Client Support** — Orders, licenses, payment gateways & troubleshooting\n"
                ."3. **Packages, Hiring & Live Telegram** — Ready kits & direct live chat with Shamim\n\n"
                .'Nicher ekta option pick korun ba nijer bhashay likhun — ami shunchi!';
            $suggested = [
                'Amar business er jonno ki project lagbe? Ektu guide korben?',
                'Amar ekta notun project banate hobe',
                'Amar order ba customer support dorkar',
            ];
        } else {
            $body = "{$empathy}\n\n"
                ."I’m the **AI Brain & Client Partner** for **{$profile->name}** ({$profile->role}, {$profile->years_of_experience}+ years). Here’s how I can help you right now:\n"
                ."1. **Project Discovery & Guided Planning** — Share what you’re dreaming of building (or ask what fits best) and we’ll shape the requirements, stack & estimate together.\n"
                ."2. **24/7 Customer & Client Support** — Orders, licenses, payment gateways, packages, and technical help.\n"
                ."3. **Direct Live Human Support** — Two-way Telegram chat with Shamim whenever you’d like.\n\n"
                .'What’s on your mind today?';
            $suggested = [
                'I’m not sure what project I need — can you guide me?',
                'I want to plan a custom project & get an estimate',
                'I need customer or order support',
            ];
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
            'suggested_actions' => $this->voice->enforceCustomerVoiceSuggestions($suggestedActions, $conversation->locale),
            'telegram_forwarded' => false,
        ];
    }
}
