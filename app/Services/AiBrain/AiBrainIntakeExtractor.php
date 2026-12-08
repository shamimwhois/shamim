<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Enums\HiringRole;
use App\Models\AiConversation;

/**
 * Progressive, bilingual (English, Bengali, Banglish) intent and slot extractor.
 *
 * Extracts structured project requirements, contact details, support topics,
 * and lead readiness signals from every visitor message without overwriting
 * previously confirmed fields unless refined.
 */
final readonly class AiBrainIntakeExtractor
{
    /**
     * @param  array<string, mixed>  $existing
     * @return array{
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
     * }
     */
    public function extract(string $message, array $existing, AiConversation $conversation): array
    {
        $clean = trim($message);
        $lower = mb_strtolower($clean);
        $intake = $existing;
        $visitorUpdates = [];

        // 1. Detect intents
        $asksWhatProject = (bool) preg_match(
            '/(what\s+(kind\s+of\s+)?project|which\s+project|what\s+do\s+i\s+need|recommend\s+(a\s+)?project|help\s+me\s+(choose|decide|plan)|not\s+sure\s+what\s+to\s+build|ki\s+project\s+(lagbe|banabo|dorkar|korbo)|কোন\s+প্রজেক্ট|কি\s+প্রজেক্ট|কী\s+প্রজেক্ট|কি\s+ধরনের\s+প্রজেক্ট|কিভাবে\s+শুরু\s+করব|প্রজেক্ট\s+সাজেস্ট)/iu',
            $clean,
        );

        $wantsProjectBuild = $asksWhatProject || (bool) preg_match(
            '/(build\s+(a|an|my|our)|create\s+(a|an|my)|develop\s+(a|an)|need\s+(a|an)\s+(website|web\s*app|app|saas|ecommerce|e-commerce|portal|erp|crm|api|bot|system|platform|project)|want\s+to\s+(build|start|make)\s+(a|an|my)?\s*(project|website|app|system|saas|store)|start\s+(a\s+)?new\s+project|plan\s+(my|a)\s+project|project\s+requirement|custom\s+project|প্রজেক্ট\s+(লাগবে|বানাতে|বানাবো|দরকার|করতে|নিতে)|ওয়েবসাইট\s+(বানাতে|বানাবো|লাগবে|দরকার)|ওয়েবসাইট\s+(বানাতে|বানাবো|লাগবে|দরকার)|অ্যাপ\s+(বানাতে|লাগবে)|সফটওয়্যার\s+(বানাতে|লাগবে)|সফটওয়্যার\s+(বানাতে|লাগবে)|project\s+lagbe|website\s+ban|app\s+ban|software\s+lagbe|banate\s+chai|banabo)/iu',
            $clean,
        );

        $wantsHumanHandoff = (bool) preg_match(
            '/(talk\s+to\s+(a\s+)?(human|person|shamim|engineer)|speak\s+(with|to)\s+(a\s+)?(human|shamim)|connect\s+(me\s+)?(to|with)\s+(shamim|human|telegram)|live\s+human|human\s+support|request\s+human|escalate\s+to\s+telegram|telegram\s+(support|handoff|chat)|direct\s+call|sign\s+(an\s+)?nda|মানুষের\s+সাথে|শামীম(ের| ভাইয়ের)?\s+সাথে\s+কথা|টেলিগ্রামে\s+কথা|সরাসরি\s+কথা|লাইভ\s+সাপোর্ট|shamim\s+er\s+sathe\s+kotha|telegram\s+e\s+kotha|direct\s+kotha)/iu',
            $clean,
        );

        $mentionsOrderNumber = null;
        if (preg_match('/\b(ORD-[A-Z0-9-]{4,24}|INV-[A-Z0-9-]{4,24})\b/i', $clean, $ordMatch) === 1) {
            $mentionsOrderNumber = strtoupper($ordMatch[1]);
        }

        $supportTopic = $this->detectSupportTopic($clean, $lower, $mentionsOrderNumber, $conversation);

        $wantsSupport = $supportTopic !== null || (bool) preg_match(
            '/\b(customer\s+support|client\s+support|support|help\s+desk|refund|license\s+key|download\s+issue|invoice|order\s+status|payment\s+(failed|issue|problem|pending)|cannot\s+login|error|troubleshoot)\b|সাপোর্ট|অর্ডার|পেমেন্ট\s+সমস্যা|লাইসেন্স|ডাউনলোড|রিফান্ড|সমস্যা|হেল্প|support\s+lagbe|somossa/iu',
            $clean,
        );

        $wantsPackages = (bool) preg_match(
            '/\b(package|packages|marketplace|storefront|product|products|starter\s+kit|buy\s+kit)\b|প্যাকেজ|মার্কেটপ্লেস|প্রোডাক্ট/iu',
            $clean,
        );

        $wantsArticles = (bool) preg_match(
            '/\b(blog|article|articles|post|posts|writing|tutorial|sql\s+guide|queue\s+guide)\b|ব্লগ|আর্টিকেল|লেখা/iu',
            $clean,
        );

        $detectedHiringRole = HiringRole::detectFromText($clean);
        $wantsHiring = $detectedHiringRole !== null || (bool) preg_match(
            '/\b(hire\s+shamim|hiring|full[\s-]?time|staff\s+engineer|principal\s+role|resume|cv|interview|availability|years\s+of\s+experience|experience|portfolio)\b|সিভি|রিজিউম|অভিজ্ঞতা|হায়ার|হায়ার/iu',
            $clean,
        );
        if ($detectedHiringRole !== null) {
            $intake['hiring_role'] = $detectedHiringRole->value;
        }

        $wantsResetIntake = (bool) preg_match(
            '/\b(start\s+over|reset\s+project|new\s+project\s+brief|restart\s+intake)\b|নতুন\s+করে\s+শুরু/iu',
            $clean,
        );

        $confirmsBrief = (bool) preg_match(
            '/\b(confirm|looks\s+good|submit\s+brief|approve\s+brief|save\s+brief|yes\s+proceed|go\s+ahead)\b|কনফার্ম|সাবমিট\s+করুন|ঠিক\s+আছে|হ্যাঁ/iu',
            $clean,
        );

        // 2. Extract Project Category (skip if this turn is clearly a customer support or role-hiring query outside active intake)
        $isPureSupportQuery = $supportTopic !== null
            && ! $wantsProjectBuild
            && ! in_array($conversation->intake_stage, [
                AiConversation::STAGE_PROJECT_DISCOVERY,
                AiConversation::STAGE_REQUIREMENTS_SCOPE,
            ], true);

        $isPureHiringQuery = $wantsHiring
            && ! $wantsProjectBuild
            && ! in_array($conversation->intake_stage, [
                AiConversation::STAGE_PROJECT_DISCOVERY,
                AiConversation::STAGE_REQUIREMENTS_SCOPE,
            ], true);

        $detectedCategory = ($isPureSupportQuery || $isPureHiringQuery) ? null : $this->detectProjectCategory($lower);
        if ($detectedCategory !== null) {
            $intake['project_category'] = $detectedCategory;
            $wantsProjectBuild = true;
        }

        // 3. Extract Features & Integrations
        $detectedFeatures = $this->detectFeatures($clean, $lower);
        if ($detectedFeatures !== []) {
            /** @var list<string> $existingFeatures */
            $existingFeatures = is_array($intake['features'] ?? null) ? array_values($intake['features']) : [];
            $intake['features'] = array_values(array_unique(array_merge($existingFeatures, $detectedFeatures)));
        }

        $detectedIntegrations = $this->detectIntegrations($lower);
        if ($detectedIntegrations !== []) {
            /** @var list<string> $existingIntegrations */
            $existingIntegrations = is_array($intake['integrations'] ?? null) ? array_values($intake['integrations']) : [];
            $intake['integrations'] = array_values(array_unique(array_merge($existingIntegrations, $detectedIntegrations)));
        }

        // 4. Extract Platform Preference (allow "website" when message also supplies features, timeline, budget, or is already on platform stage)
        $hasRichProjectSignals = $detectedFeatures !== []
            || $detectedIntegrations !== []
            || $this->detectTimeline($clean, $lower) !== null
            || $this->detectBudget($clean, $lower) !== null
            || $conversation->intake_stage === AiConversation::STAGE_PLATFORM_AND_SCALE;

        $detectedPlatform = $this->detectPlatform($lower, $hasRichProjectSignals);
        if ($detectedPlatform !== null) {
            $intake['platform'] = $detectedPlatform;
        }

        // 5. Extract Timeline & Budget
        $detectedTimeline = $this->detectTimeline($clean, $lower);
        if ($detectedTimeline !== null) {
            $intake['timeline'] = $detectedTimeline;
            $visitorUpdates['timeline'] = $detectedTimeline;
        }

        $detectedBudget = $this->detectBudget($clean, $lower);
        if ($detectedBudget !== null) {
            $intake['budget_range'] = $detectedBudget;
            $visitorUpdates['budget_range'] = $detectedBudget;
        }

        // 5b. Detect custom specifics confirmation or special workflow mentions
        if (preg_match('/\b(no\s+extra\s+specifics|that\'?s\s+all|nothing\s+extra|no\s+specific|standard\s+is\s+fine|show\s+(my\s+)?price|estimate\s+now)\b|না,?\s*এগুলোই|আর\s+কিছু\s+নাই|(আনুমানিক\s+)?প্রাইস\s+(বলুন|জানান)/iu', $clean) === 1) {
            $intake['specifics_confirmed'] = true;
        } elseif (
            preg_match('/\b(custom\s+workflow|compliance|gdpr|hipaa|sso|erp\s+sync|courier|steadfast|pathao|redx|multi[\s-]?currency|custom\s+report|specific\s+requirement|reference\s+site|figma|wireframe)\b|কাস্টম|স্পেসিফিক|কুরিয়ার|রেফারেন্স/iu', $clean) === 1
        ) {
            $existingSpec = trim((string) ($intake['custom_specifics'] ?? ''));
            $intake['custom_specifics'] = mb_substr($existingSpec !== '' ? $existingSpec.' | '.$clean : $clean, 0, 800);
            $intake['specifics_confirmed'] = true;
        }

        // 5c. Detect expected scale hints
        if (preg_match('/(\d[\d,.]*\s*[kKmM]?\s*(?:users?|customers?|orders?|vendors?|req|requests?|traffic)|\b(?:enterprise|high[\s-]?traffic|startup\s+mvp|small\s+team|million)\b)/iu', $clean, $scaleMatch) === 1) {
            $intake['expected_scale'] = mb_substr(trim($scaleMatch[1]), 0, 80);
        }

        // 6. Extract Contact Information (Email, Phone/WhatsApp, Name, Company)
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $clean, $emailMatch) === 1) {
            $email = strtolower(trim($emailMatch[0]));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $visitorUpdates['visitor_email'] = mb_substr($email, 0, 160);
                $intake['client_email'] = $visitorUpdates['visitor_email'];
            }
        }

        if (preg_match('/(?:\+?\d[\d\s\-()]{8,17}\d)/', $clean, $phoneMatch) === 1) {
            $digits = preg_replace('/\D+/', '', $phoneMatch[0]) ?? '';
            if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                $intake['client_phone'] = trim($phoneMatch[0]);
            }
        }

        // Never overwrite a verified signed-in member's name from freeform chat heuristics
        if ($conversation->user_id === null) {
            $detectedName = $this->detectName($clean, $conversation->intake_stage);
            if ($detectedName !== null) {
                $visitorUpdates['visitor_name'] = mb_substr($detectedName, 0, 120);
                $intake['client_name'] = $visitorUpdates['visitor_name'];
            }
        }

        if (preg_match('/(?:company|organization|business|agency|কোম্পানি)\s*(?:is|name|:|-)\s*([A-Za-z0-9\p{Bengali}\s.&\-]{2,60})/iu', $clean, $compMatch) === 1) {
            $company = trim($compMatch[1], " .,;\t\n\r");
            if ($company !== '') {
                $visitorUpdates['visitor_company'] = mb_substr($company, 0, 140);
                $intake['client_company'] = $visitorUpdates['visitor_company'];
            }
        }

        // 7. Capture Freeform Business Goal when in discovery/requirements stage or rich message
        $isContactOnlyTurn = isset($visitorUpdates['visitor_email'])
            && mb_strlen(preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '', $clean) ?? '') < 25;

        if (
            ! $isContactOnlyTurn
            && ! $asksWhatProject
            && ! $wantsResetIntake
            && mb_strlen($clean) >= 14
            && in_array($conversation->intake_stage, [
                AiConversation::STAGE_PROJECT_DISCOVERY,
                AiConversation::STAGE_REQUIREMENTS_SCOPE,
                AiConversation::STAGE_IDLE,
            ], true)
            && ($wantsProjectBuild || $conversation->mode === AiConversation::MODE_INTAKE || $conversation->mode === AiConversation::MODE_DISCOVERY)
        ) {
            $existingGoal = trim((string) ($intake['business_goal'] ?? ''));
            if ($existingGoal === '') {
                $intake['business_goal'] = mb_substr($clean, 0, 600);
            } elseif ($conversation->intake_stage === AiConversation::STAGE_REQUIREMENTS_SCOPE && ! str_contains($existingGoal, $clean)) {
                $intake['business_goal'] = mb_substr($existingGoal.' | '.$clean, 0, 900);
            }
        }

        // Ensure project_type aligns cleanly
        if ($wantsProjectBuild || filled($intake['project_category'] ?? null)) {
            $visitorUpdates['project_type'] = 'consulting';
        } elseif ($wantsHiring) {
            $visitorUpdates['project_type'] = 'hiring';
        } elseif ($wantsSupport) {
            $visitorUpdates['project_type'] = 'support';
        }

        $leadScore = $this->calculateLeadScore($intake, $conversation, $visitorUpdates);

        return [
            'intake' => $intake,
            'visitor_updates' => $visitorUpdates,
            'intents' => [
                'asks_what_project' => $asksWhatProject,
                'wants_project_build' => $wantsProjectBuild,
                'wants_support' => $wantsSupport,
                'wants_packages' => $wantsPackages,
                'wants_articles' => $wantsArticles,
                'wants_hiring' => $wantsHiring,
                'wants_human_handoff' => $wantsHumanHandoff,
                'wants_reset_intake' => $wantsResetIntake,
                'confirms_brief' => $confirmsBrief,
                'mentions_order_number' => $mentionsOrderNumber,
                'support_topic' => $supportTopic,
            ],
            'lead_score' => $leadScore,
        ];
    }

    private function detectProjectCategory(string $lower): ?string
    {
        $patterns = [
            'ecommerce' => '/\b(e[\s-]?commerce|online\s+shop|online\s+store|multi[\s-]?vendor|storefront|checkout|shopping\s+cart|woo|shopify)\b|ই[\s-]?কমার্স|অনলাইন\s+শপ|দোকান|মাল্টি[\s-]?ভেন্ডর/u',
            'saas' => '/\b(saas|multi[\s-]?tenant|subscription\s+platform|subscription\s+app|b2b\s+platform|cloud\s+app|web\s+app)\b|সাস|মাল্টি[\s-]?টেন্যান্ট|সাবস্ক্রিপশন/u',
            'erp_portal' => '/\b(erp|crm|pos|inventory|hrm|school|hospital|clinic|hotel|booking|accounting|management\s+system|operations\s+portal)\b|ইআরপি|সিআরএম|ইনভেন্টরি|ম্যানেজমেন্ট|হাসপাতাল|স্কুল|হিসাব|পোর্টাল/u',
            'ai_automation' => '/\b(ai\s+agent|ai\s+brain|chatbot|chat\s+bot|automation|rag|llm|mcp|telegram\s+bot|whatsapp\s+bot|customer\s+support\s+bot)\b|চ্যাটবট|অটোমেশন|এআই|বট/u',
            'api_backend' => '/\b(rest\s+api|graphql|mobile\s+(app\s+)?backend|flutter\s+backend|backend\s+api|microservice|payment\s+api|webhook\s+service)\b|মোবাইল\s+অ্যাপ\s+ব্যাকএন্ড|এপিআই|ব্যাকএন্ড/u',
            'rescue_audit' => '/\b(audit|legacy|rescue|upgrade\s+laravel|speed\s+up|slow\s+query|optimize|refactor|fix\s+bug|security\s+audit|penetration)\b|অডিট|অপটিমাইজ|স্লো|আপগ্রেড|বাগ\s+ফিক্স|সিকিউরিটি/u',
            'portfolio_cms' => '/\b(company\s+website|corporate\s+site|business\s+website|landing\s+page|cms|blog\s+platform|portfolio\s+site|agency\s+website)\b|কোম্পানি\s+ওয়েবসাইট|কোম্পানি\s+ওয়েবসাইট|পোর্টফোলিও|ব্লগ|সিএমএস/u',
        ];

        foreach ($patterns as $category => $regex) {
            if (preg_match($regex, $lower) === 1) {
                return $category;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function detectFeatures(string $clean, string $lower): array
    {
        $map = [
            'Role-Based Auth & Permissions (RBAC)' => '/\b(auth|login|rbac|role|permission|2fa|mfa|passkey|sso|oauth)\b|অথ|রোল|পারমিশন/u',
            'Admin Dashboard & Analytics' => '/\b(admin\s+panel|admin\s+dashboard|dashboard|analytics|report|reporting)\b|অ্যাডমিন|ড্যাশবোর্ড|রিপোর্ট/u',
            'Multi-Gateway Payments (Stripe/SSLCommerz/bKash/Nagad)' => '/\b(payment|stripe|sslcommerz|bkash|nagad|paypal|checkout|billing)\b|পেমেন্ট|বিকাশ|নগদ/u',
            'Multi-Vendor / Marketplace' => '/\b(multi[\s-]?vendor|seller\s+portal|commission|marketplace)\b|মাল্টি[\s-]?ভেন্ডর|সেলার/u',
            'Multi-Tenant Workspaces' => '/\b(multi[\s-]?tenant|tenant|workspace|organization|team\s+invite)\b|মাল্টি[\s-]?টেন্যান্ট|ওয়ার্কস্পেস/u',
            'Inventory & Order Management' => '/\b(inventory|stock|pos|order\s+management|shipping|warehouse)\b|ইনভেন্টরি|স্টক|অর্ডার/u',
            'Automated PDF Invoices & Receipts' => '/\b(invoice|receipt|pdf|export|csv|excel)\b|ইনভয়েস|ইনভয়েস|বিল/u',
            'AI Chat / Support Automation' => '/\b(ai\s+chat|chatbot|ai\s+support|rag|llm|auto\s+reply|intake)\b|চ্যাটবট|অটো\s+সাপোর্ট|অটোমেশন/u',
            'Telegram / WhatsApp Notifications' => '/\b(telegram|whatsapp|sms|push\s+notification|email\s+alert)\b|টেলিগ্রাম|হোয়াটসঅ্যাপ|নোটিফিকেশন/u',
            'Mobile App REST API' => '/\b(mobile\s+api|flutter|react\s+native|rest\s+api|ios|android|webhook)\b|মোবাইল\s+অ্যাপ|এপিআই/u',
            'SEO, Blog & Content CMS' => '/\b(seo|cms|blog|sitemap|multilingual|bangla|bilingual)\b|এসইও|ব্লগ|বাংলা/u',
            'Security & Performance Hardening' => '/\b(security|owasp|speed|performance|cache|redis|queue|horizon|upgrade)\b|সিকিউরিটি|স্পিড|অপটিমাইজ/u',
        ];

        $found = [];
        foreach ($map as $label => $regex) {
            if (preg_match($regex, $lower) === 1 || preg_match($regex, $clean) === 1) {
                $found[] = $label;
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function detectIntegrations(string $lower): array
    {
        $map = [
            'Stripe' => '/\bstripe\b/',
            'SSLCommerz' => '/\bsslcommerz\b/',
            'bKash' => '/\bbkash\b|বিকাশ/u',
            'Nagad' => '/\bnagad\b|নগদ/u',
            'PayPal' => '/\bpaypal\b/',
            'Telegram Bot API' => '/\btelegram\b|টেলিগ্রাম/u',
            'WhatsApp API' => '/\bwhatsapp\b|হোয়াটসঅ্যাপ/u',
            'Google Gemini / OpenAI' => '/\b(gemini|openai|gpt|claude|ollama|llm)\b/',
            'Redis / Horizon Queues' => '/\b(redis|horizon|queue)\b/',
        ];

        $found = [];
        foreach ($map as $name => $regex) {
            if (preg_match($regex, $lower) === 1) {
                $found[] = $name;
            }
        }

        return $found;
    }

    private function detectPlatform(string $lower, bool $allowGenericWeb = false): ?string
    {
        $hasWeb = (bool) preg_match('/\b(web\s*app|laravel|react|vue|spa|next\.?js|blade|livewire|full[\s-]?stack)\b|ওয়েব\s+অ্যাপ|ওয়েব\s+অ্যাপ/u', $lower)
            || ($allowGenericWeb && (bool) preg_match('/\b(website|web\s+platform|web\s+portal|web\s+only|online\s+store)\b|ওয়েবসাইট|ওয়েবসাইট/u', $lower));
        $hasMobile = (bool) preg_match('/\b(mobile\s+app|flutter|react\s+native|ios|android)\b|মোবাইল\s+অ্যাপ/u', $lower);
        $hasApiOnly = (bool) preg_match('/\b(api\s+only|backend\s+only|headless\s+api|rest\s+api)\b|শুধু\s+ব্যাকএন্ড|শুধু\s+এপিআই/u', $lower);

        if ($hasWeb && $hasMobile) {
            return 'Full-Stack Web App (Laravel + React) + Mobile REST API';
        }
        if ($hasApiOnly) {
            return 'Backend REST API & Admin Operations Panel';
        }
        if ($hasMobile) {
            return 'Mobile App Backend API (Laravel 13 + Sanctum) + Admin Portal';
        }
        if ($hasWeb) {
            return 'Full-Stack Web Application (Laravel 13 + React 19 TypeScript)';
        }

        return null;
    }

    private function detectTimeline(string $clean, string $lower): ?string
    {
        if (preg_match('/(\d+\s*[-–to]+\s*\d+\s*(?:days?|weeks?|months?)|(?:\d+|১|২|৩|৪|৫|৬)\s*(?:days?|weeks?|months?|সপ্তাহ|মাস|দিন|shoptaho|mash))/iu', $clean, $m) === 1) {
            return mb_substr(trim($m[1]), 0, 80);
        }

        if (preg_match('/\b(asap|urgent|immediately|this\s+month|right\s+away)\b|জরুরি|দ্রুত|তাড়াতাড়ি/iu', $lower) === 1) {
            return 'Urgent / ASAP (2–4 weeks)';
        }

        if (preg_match('/\b(flexible|no\s+rush|not\s+urgent|guide\s+me|recommend\s+timeline)\b|ফ্লেক্সিবল|সময়\s+আছে/iu', $lower) === 1) {
            return 'Flexible / Guided by scope';
        }

        return null;
    }

    private function detectBudget(string $clean, string $lower): ?string
    {
        if (preg_match('/((?:\$|€|£|৳|usd|bdt)\s*\d[\d,.]*(?:\s*[kKlL])?(?:\s*[-–to]+\s*(?:\$|€|£|৳|usd|bdt)?\s*\d[\d,.]*(?:\s*[kKlL])?)?|\d[\d,.]*\s*(?:k\s*usd|usd|bdt|taka|lakh|lac|হাজার|লাখ)(?:\s*[-–to]+\s*\d[\d,.]*\s*(?:k|usd|bdt|taka|lakh|lac|হাজার|লাখ)?)?)/iu', $clean, $m) === 1) {
            return mb_substr(trim($m[1]), 0, 80);
        }

        if (preg_match('/\b(recommend\s+budget|not\s+sure\s+about\s+budget|mid[\s-]?range|enterprise\s+budget|startup\s+budget|flexible\s+budget|negotiable)\b|আলোচনা\s+সাপেক্ষে|বাজেট\s+গাইড|বাজেট\s+বলুন/iu', $lower) === 1) {
            return 'Guided / Open to tailored estimate';
        }

        return null;
    }

    private function detectName(string $clean, string $stage): ?string
    {
        $pattern = $stage === AiConversation::STAGE_CLIENT_CONTACT
            ? '/(?:my\s+name\s+is|i\s+am|i\'m|name\s*[:\-]|আমার\s+নাম|আমি)\s+([A-Za-z\p{Bengali}][A-Za-z\p{Bengali}\s.\'-]{1,40})/iu'
            : '/(?:my\s+name\s+is|name\s*[:\-]|আমার\s+নাম)\s+([A-Za-z\p{Bengali}][A-Za-z\p{Bengali}\s.\'-]{1,40})/iu';

        if (preg_match($pattern, $clean, $m) === 1) {
            $candidate = trim(preg_split('/[,;\n]|(?:\s+(?:and|email|mail|from|at|company|phone|whatsapp|আমার|ইমেইল)\b)/iu', $m[1])[0] ?? '');
            $blocked = '/^(?:looking|want|need|interested|here|trying|hiring|building|planning|a|an|the|not|just|আপনাকে|আপনার|একজন|একটি|একটা|সরাসরি|মার্কেটপ্লেস|প্রজেক্ট|হায়ার|হায়ার)\b/iu';
            if (
                mb_strlen($candidate) >= 2
                && mb_strlen($candidate) <= 50
                && ! str_contains($candidate, '@')
                && preg_match($blocked, $candidate) !== 1
            ) {
                return $candidate;
            }
        }

        // On the explicit contact stage, parse "Md. Rahim, rahim@company.com" cleanly.
        if ($stage === AiConversation::STAGE_CLIENT_CONTACT) {
            $beforeEmail = trim((string) preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}.*/i', '', $clean));
            $beforeEmail = trim($beforeEmail, " ,;:-/\t\n\r");
            if (
                $beforeEmail !== ''
                && mb_strlen($beforeEmail) >= 2
                && mb_strlen($beforeEmail) <= 45
                && preg_match('/^[A-Za-z\p{Bengali}\s.\'-]+$/u', $beforeEmail) === 1
                && str_word_count($beforeEmail) <= 4
            ) {
                return $beforeEmail;
            }
        }

        return null;
    }

    private function detectSupportTopic(string $clean, string $lower, ?string $orderNumber, AiConversation $conversation): ?string
    {
        $inActiveIntake = in_array($conversation->intake_stage, [
            AiConversation::STAGE_PROJECT_DISCOVERY,
            AiConversation::STAGE_REQUIREMENTS_SCOPE,
            AiConversation::STAGE_PLATFORM_AND_SCALE,
            AiConversation::STAGE_TIMELINE_AND_BUDGET,
            AiConversation::STAGE_CLIENT_CONTACT,
        ], true);

        if ($orderNumber !== null) {
            return 'orders_licenses';
        }

        if (preg_match('/\b(order\s+status|my\s+order|my\s+invoice|license\s+key|download\s+link|download\s+package|entitlement|track\s+order)\b|আমার\s+অর্ডার|অর্ডার\s+স্ট্যাটাস|লাইসেন্স\s+কী|ডাউনলোড\s+সমস্যা/iu', $clean) === 1) {
            return 'orders_licenses';
        }

        // Outside active project scoping, general order/invoice/license queries route to order support
        if (! $inActiveIntake && preg_match('/\b(invoice|license|download|order)\b|অর্ডার|ইনভয়েস|ইনভয়েস|লাইসেন্স|ডাউনলোড/iu', $clean) === 1) {
            if (preg_match('/\b(build|create|develop|want\s+to\s+make|need\s+a|project)\b|বানাতে|বানাবো|প্রজেক্ট/iu', $lower) !== 1) {
                return 'orders_licenses';
            }
        }

        if (! $inActiveIntake && preg_match('/\b(payment\s+(failed|issue|problem|methods?|gateways?|options?|pending)|bkash|nagad|sslcommerz|stripe|refund|manual\s+payment|verify\s+payment)\b|পেমেন্ট\s+সমস্যা|পেমেন্ট\s+মেথড|রিফান্ড/iu', $lower) === 1) {
            if (preg_match('/\b(build|create|develop|want\s+to\s+make|need\s+a|project)\b|বানাতে|বানাবো|লাগবে|প্রজেক্ট/iu', $lower) !== 1) {
                return 'payments_checkout';
            }
        }

        if (! $inActiveIntake && preg_match('/\b(technical\s+support|bug|broken|not\s+working|500\s+error|403|404|troubleshoot|help\s+me\s+fix)\b|সমস্যা|কাজ\s+করছে\s+না/iu', $lower) === 1) {
            return 'technical_support';
        }

        if (! $inActiveIntake && preg_match('/\b(how\s+does\s+it\s+work|process|pricing|cost|rate|how\s+much|delivery\s+time|sla|timezone)\b|কত\s+খরচ|প্রসেস|কিভাবে\s+কাজ/iu', $lower) === 1) {
            return 'pricing_process';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $intake
     * @param  array<string, string>  $visitorUpdates
     */
    private function calculateLeadScore(array $intake, AiConversation $conversation, array $visitorUpdates): int
    {
        $score = 10;

        if (filled($intake['project_category'] ?? null)) {
            $score += 20;
        }
        if (filled($intake['business_goal'] ?? null)) {
            $score += 15;
        }
        if (is_array($intake['features'] ?? null) && count($intake['features']) > 0) {
            $score += 15;
        }
        if (filled($intake['platform'] ?? null)) {
            $score += 10;
        }
        if (filled($visitorUpdates['timeline'] ?? $conversation->timeline ?? $intake['timeline'] ?? null)) {
            $score += 10;
        }
        if (filled($visitorUpdates['budget_range'] ?? $conversation->budget_range ?? $intake['budget_range'] ?? null)) {
            $score += 10;
        }

        $email = $visitorUpdates['visitor_email'] ?? $conversation->visitor_email;
        $name = $visitorUpdates['visitor_name'] ?? $conversation->visitor_name;
        if (filled($name) && filled($email) && filter_var((string) $email, FILTER_VALIDATE_EMAIL) !== false) {
            $score += 10;
        }

        return min(100, $score);
    }
}
