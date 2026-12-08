<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiConversation;

/**
 * Human-centered conversational voice, emotional tone detector, and strict
 * speaker-perspective normalizer for bilingual (English / Bengali / Banglish)
 * AI Brain replies and clickable customer suggestion chips.
 *
 * Perspective invariants:
 *  - Bot replies speak FROM assistant (`আমি` / `I`) TO customer (`আপনি / আপনার` / `you / your`).
 *  - Clickable `suggested_actions` are sent BY the customer as their next message,
 *    so they MUST speak in first-person customer voice (`আমি / আমার` / `I / my`),
 *    NEVER commanding the customer with `আপনার / আপনি / করুন / দেখুন / বলুন`.
 */
final readonly class AiBrainHumanVoice
{
    public const string MOOD_STRESSED = 'stressed';

    public const string MOOD_UNSURE = 'unsure';

    public const string MOOD_BUDGET_CONSCIOUS = 'budget_conscious';

    public const string MOOD_EXCITED = 'excited';

    public const string MOOD_GRATEFUL = 'grateful';

    public const string MOOD_CALM = 'calm';

    /**
     * Detect the customer's emotional tone from their latest message so both
     * the live LLM and autonomous engine respond with genuine empathy.
     *
     * @param  array<string, mixed>  $intake
     */
    public function detectCustomerMood(string $message, array $intake = []): string
    {
        $clean = trim($message);

        if (preg_match(
            '/(urgent|asap|emergency|broken|crashing|hacked|panic|stuck|failed|problem|issue|frustrated|slow\s+site|error|bug|টেনশন|জরুরি|দ্রুত|সমস্যা|ভেঙে|হ্যাক|কাজ\s+করছে\s+না|আটকে|বিরক্ত|খুব\s+স্লো|ফেইল|somossa|joruri)/iu',
            $clean,
        ) === 1) {
            return self::MOOD_STRESSED;
        }

        if (preg_match(
            '/(tight\s+budget|low\s+budget|limited\s+budget|affordable|lean\s+mvp|cost\s+too\s+high|expensive|cheaper|startup\s+budget|কম\s+বাজেট|কম\s+খরচ|সাধ্যের\s+মধ্যে|খরচ\s+কমাতে|বাজেট\s+কম|kom\s+budget|kom\s+khoroch)/iu',
            $clean,
        ) === 1) {
            return self::MOOD_BUDGET_CONSCIOUS;
        }

        if (preg_match(
            '/(not\s+sure|confused|don\'?t\s+know|no\s+idea|help\s+me\s+(choose|decide|figure)|what\s+(kind\s+of\s+)?project|which\s+project|guide\s+me|বুঝতে\s+পারছি\s+না|কনফিউজ|আইডিয়া\s+নাই|আইডিয়া\s+নাই|কোন\s+প্রজেক্ট|কি\s+প্রজেক্ট|কী\s+প্রজেক্ট|গাইড|bujhte\s+parchi\s+na|ki\s+project)/iu',
            $clean,
        ) === 1) {
            return self::MOOD_UNSURE;
        }

        if (preg_match(
            '/(thank|thanks|awesome|amazing|love\s+it|great\s+job|helpful|appreciate|ধন্যবাদ|অসাধারণ|দারুণ\s+হয়েছে|ভালো\s+লাগলো|খুশি|dhonnobad)/iu',
            $clean,
        ) === 1) {
            return self::MOOD_GRATEFUL;
        }

        if (
            preg_match(
                '/(excited|dream|launch|scale|grow\s+my\s+business|new\s+startup|big\s+vision|want\s+to\s+build|স্বপ্ন|বড়\s+করতে\s+চাই|শুরু\s+করতে\s+চাই|লঞ্চ\s+করবো|দারুণ\s+আইডিয়া|নতুন\s+বিজনেস)/iu',
                $clean,
            ) === 1
            || filled($intake['project_category'] ?? null)
        ) {
            return self::MOOD_EXCITED;
        }

        return self::MOOD_CALM;
    }

    /**
     * Extract a warm, clean first name for natural human address.
     */
    public function firstName(AiConversation $conversation): string
    {
        $raw = trim((string) ($conversation->visitor_name ?? ''));
        if ($raw === '') {
            return '';
        }

        $first = trim(explode(' ', $raw)[0]);

        return mb_strlen($first) >= 2 ? $first : '';
    }

    /**
     * Human-readable guidance note describing the detected mood for the live LLM prompt.
     */
    public function moodGuidanceForPrompt(string $mood): string
    {
        return match ($mood) {
            self::MOOD_STRESSED => 'Customer sounds urgent, stuck, or worried — lead with calm, genuine reassurance first ("I completely understand how stressful this is, let’s sort it out calmly"), then give clear immediate help.',
            self::MOOD_BUDGET_CONSCIOUS => 'Customer is mindful of budget — be respectful, encouraging, and zero-pressure; proactively highlight how an MVP-first phase gets them live comfortably within reach.',
            self::MOOD_UNSURE => 'Customer is exploring or unsure where to start — be warm, reassuring, and pressure-free ("No worries at all — most founders start right here"), gently simplify into clear choices.',
            self::MOOD_GRATEFUL => 'Customer expressed appreciation — respond with sincere warmth and keep the momentum helpful and natural.',
            self::MOOD_EXCITED => 'Customer is energized about building or growing — match their warmth authentically, validate what is exciting about their idea, and guide them smoothly like a trusted partner.',
            default => 'Customer is calm and conversational — respond warmly like an attentive senior partner sitting across the table.',
        };
    }

    /**
     * Craft a natural, empathetic opening line reacting to the customer's mood,
     * name, and company before continuing the reply.
     */
    public function empathyLead(AiConversation $conversation, string $mood, string $locale): string
    {
        $name = $this->firstName($conversation);
        $company = trim((string) ($conversation->visitor_company ?? ''));
        $nameBn = $name !== '' ? " {$name}" : '';
        $nameEn = $name !== '' ? ", {$name}" : '';

        if ($locale === AiConversation::LOCALE_BN) {
            return match ($mood) {
                self::MOOD_STRESSED => "একদম নিশ্চিন্ত থাকুন{$nameBn} — এমন সময়ে একটু টেনশন হওয়াটাই স্বাভাবিক, কিন্তু আমি পাশে আছি এবং বিষয়টা দ্রুত গুছিয়ে সমাধান করে দিচ্ছি।",
                self::MOOD_BUDGET_CONSCIOUS => "আপনার বাজেট আর বাস্তবতাটা আমি মন থেকেই বুঝি{$nameBn} — শুরুতেই বেশি খরচের কোনো চাপ নেই, চলুন বুদ্ধিমানের মতো ধাপে ধাপে প্ল্যান করি।",
                self::MOOD_UNSURE => "একদম চিন্তা করবেন না{$nameBn}! শুরুতে একটু কনফিউশন থাকাটাই খুব স্বাভাবিক — চলুন দুজনে মিলে গল্পের মতো করে আপনার জন্য সবচেয়ে সেরা পথটা খুঁজে বের করি।",
                self::MOOD_GRATEFUL => "অনেক ধন্যবাদ{$nameBn}, শুনে সত্যিই খুব ভালো লাগলো! আপনার কাজটা সুন্দরভাবে এগিয়ে নিতে আমি সবসময় আছি।",
                self::MOOD_EXCITED => $company !== ''
                    ? "বাহ{$nameBn}, দারুণ উদ্যোগ! **{$company}**-এর জন্য এমন একটা কাজ শুরু করতে যাচ্ছেন শুনে সত্যিই ভালো লাগছে।"
                    : "বাহ{$nameBn}, দারুণ একটা আইডিয়া নিয়ে এগোচ্ছেন শুনে সত্যিই ভালো লাগছে!",
                default => $name !== ''
                    ? "ধন্যবাদ {$name}, আপনার কথাটা খুব স্পষ্টভাবে বুঝতে পেরেছি।"
                    : 'ধন্যবাদ, আপনার কথাটা খুব স্পষ্টভাবে বুঝতে পেরেছি।',
            };
        }

        if ($locale === AiConversation::LOCALE_BANGLISH) {
            return match ($mood) {
                self::MOOD_STRESSED => "Ekdom chinta korben na{$nameBn} — erokom obosthay tension howa khub shabhabik, ami pashe achi ar shomoshsha-ta druto dekhe dicchi.",
                self::MOOD_BUDGET_CONSCIOUS => "Apnar budget-er bishoyta ami bhalobhabei bujhi{$nameBn} — shurutei boro khorocher kono chap nei, amra smart MVP phase kore shuru korte pari.",
                self::MOOD_UNSURE => "Kono tension nei{$nameBn}! Shurute ektu confusion thaka khub normal — cholun ekshathe shohoj bhabe apnar jonno shobcheye bhalo path-ta ber kori.",
                self::MOOD_GRATEFUL => "Onek dhonnobad{$nameBn}, shune khub bhalo laglo! Ami shobshomoy pashe achi.",
                self::MOOD_EXCITED => $company !== ''
                    ? "Darun initiative{$nameBn}! **{$company}**-er jonno eta shuru korchen shune shotti-i bhalo lagche."
                    : "Darun idea{$nameBn}, eta niye egochen shune shotti-i bhalo lagche!",
                default => $name !== ''
                    ? "Dhonnobad {$name}, apnar kothata bhalobhabe bujhte perechi."
                    : 'Dhonnobad, apnar kothata bhalobhabe bujhte perechi.',
            };
        }

        return match ($mood) {
            self::MOOD_STRESSED => "Take a breath{$nameEn} — I completely understand how stressful it feels when things get stuck or urgent, and I’m right here to help sort this out calmly.",
            self::MOOD_BUDGET_CONSCIOUS => "I completely respect wanting to stay smart with budget{$nameEn} — there’s zero pressure to overbuild on day one, and we can shape a clean MVP that fits comfortably.",
            self::MOOD_UNSURE => "No worries at all{$nameEn} — almost every great product starts with that exact question! Let’s talk it through step by step with zero pressure.",
            self::MOOD_GRATEFUL => "Thank you so much{$nameEn} — I’m genuinely glad that helped! Let’s keep the momentum going.",
            self::MOOD_EXCITED => $company !== ''
                ? "I love the direction you’re taking for **{$company}**{$nameEn} — this has real potential!"
                : "I love the energy behind this idea{$nameEn} — let’s shape it into something you’ll be proud to launch!",
            default => $name !== ''
                ? "Thanks for sharing that, {$name} — I hear you clearly."
                : 'Thanks for sharing that — I hear you clearly.',
        };
    }

    /**
     * Guarantee every clickable `suggested_actions` chip is phrased strictly in
     * the CUSTOMER'S voice (`আমি / আমার` / `I / my`), never in the bot's voice
     * addressing the customer (`আপনার / আপনি / করুন / দেখুন / বলুন`).
     *
     * @param  list<string>  $actions
     * @return list<string>
     */
    public function enforceCustomerVoiceSuggestions(array $actions, string $locale = AiConversation::LOCALE_EN): array
    {
        $normalized = [];

        foreach ($actions as $raw) {
            $clean = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
            if ($clean === '') {
                continue;
            }

            $fixed = $this->normalizeSingleCustomerAction($clean, $locale);
            $fixed = mb_substr(trim($fixed), 0, 88);

            if ($fixed !== '' && ! in_array($fixed, $normalized, true)) {
                $normalized[] = $fixed;
            }

            if (count($normalized) >= 4) {
                break;
            }
        }

        return $normalized;
    }

    private function normalizeSingleCustomerAction(string $text, string $locale): string
    {
        $hasBengali = preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1;

        if ($hasBengali || $locale === AiConversation::LOCALE_BN) {
            // Exact common bot-imperative phrases → natural 1st-person customer voice
            $exactMap = [
                'টেলিগ্রামে শামীমের সাথে লাইভ কথা বলুন' => 'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই',
                'টেলিগ্রামে শামীমের সাথে কথা বলুন' => 'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই',
                'টেলিগ্রামে কথা বলুন' => 'আমি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই',
                'মার্কেটপ্লেস প্যাকেজ দেখুন' => 'আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই',
                'নতুন করে আরেকটি প্রজেক্ট প্ল্যান করুন' => 'আমি আরেকটি নতুন প্রজেক্ট প্ল্যান করতে চাই',
                'হ্যাঁ, আমার প্রজেক্ট প্ল্যান করুন' => 'হ্যাঁ, চলুন আমার প্রজেক্টটা প্ল্যান করি',
            ];

            if (isset($exactMap[$text])) {
                return $exactMap[$text];
            }

            $out = $text;

            // Flip accidental 2nd-person pronouns ("আপনার" / "আপনি" / "আপনাকে") into 1st-person customer voice
            // unless explicitly referring to Shamim/the assistant (e.g., "আপনি কি সাহায্য করবেন?").
            $asksAssistantQuestion = str_ends_with($out, '?') || str_contains($out, 'আপনি কি');
            if (! $asksAssistantQuestion) {
                $out = preg_replace('/(^|\s)আপনার(?=\s|$|[,\.।\-])/u', '$1আমার', $out) ?? $out;
                $out = preg_replace('/(^|\s)আপনি(?=\s|$|[,\.।\-])/u', '$1আমি', $out) ?? $out;
                $out = preg_replace('/(^|\s)আপনাকে(?=\s|$|[,\.।\-])/u', '$1আমাকে', $out) ?? $out;
            }

            // Convert accidental bot-command endings ("... দেখুন", "... শেয়ার করুন", "... বলুন") into customer intent
            // without touching polite customer requests like "গাইড করুন" or "বাজেট বলুন" / "প্রাইস বলুন".
            $out = preg_replace('/\bশেয়ার\s+করুন$/u', 'শেয়ার করতে চাই', $out) ?? $out;
            $out = preg_replace('/\bশেয়ার\s+করুন$/u', 'শেয়ার করতে চাই', $out) ?? $out;
            $out = preg_replace('/\bপ্যাকেজ(?:গুলো)?\s+দেখুন$/u', 'প্যাকেজগুলো দেখতে চাই', $out) ?? $out;
            $out = preg_replace('/\bকথা\s+বলুন$/u', 'কথা বলতে চাই', $out) ?? $out;
            $out = preg_replace('/\bশুরু\s+করুন$/u', 'শুরু করতে চাই', $out) ?? $out;
            $out = preg_replace('/\bসাবমিট\s+করুন$/u', 'সাবমিট করতে চাই', $out) ?? $out;
            $out = preg_replace('/\bআপলোড\s+করুন$/u', 'আপলোড করতে চাই', $out) ?? $out;

            return $out;
        }

        // English perspective normalization for accidental bot-voice chips
        $out = $text;
        $out = preg_replace('/^Tell me about your\b/i', 'I want to share my', $out) ?? $out;
        $out = preg_replace('/^Share your\b/i', 'I’d like to share my', $out) ?? $out;
        $out = preg_replace('/^Describe your\b/i', 'Let me describe my', $out) ?? $out;
        $out = preg_replace('/^Upload your\b/i', 'I’d like to upload my', $out) ?? $out;
        $out = preg_replace('/^Check your\b/i', 'Please check my', $out) ?? $out;
        $out = preg_replace('/^Plan your\b/i', 'Help me plan my', $out) ?? $out;
        $out = preg_replace('/^What is your\b/i', 'Let me share my', $out) ?? $out;

        return $out;
    }
}
