<?php

namespace App\Mcp;

use App\Ai\Tools\CaptureProjectBriefTool;
use App\Ai\Tools\SearchEngineeringArticlesTool;
use App\Ai\Tools\SearchMarketplacePackagesTool;
use App\Ai\Tools\SearchPortfolioKnowledgeTool;
use App\Enums\AccountPermission;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ContactInquiry;
use App\Models\Order;
use App\Models\User;
use App\Services\CustomerReviewService;
use App\Services\PortfolioContentService;
use App\Services\SiteSettings;
use Laravel\Ai\Tools\Request as ToolRequest;

/**
 * Spec-compliant Model Context Protocol (MCP) JSON-RPC 2.0 Server.
 *
 * Exposes the exact same Laravel AI SDK tools over both HTTP (`POST /api/v1/mcp`)
 * and local stdio (`php artisan mcp:serve`). Public tools are read-only or lead
 * capture; governance tools strictly enforce Sanctum authentication & live RBAC.
 */
class McpServer
{
    public const string PROTOCOL_VERSION = '2025-03-26';

    public function __construct(
        private readonly PortfolioContentService $portfolio,
        private readonly SiteSettings $settings,
    ) {}

    /**
     * Handle a single JSON-RPC 2.0 request object.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handle(array $payload, ?User $user = null): array
    {
        $id = $payload['id'] ?? null;
        $method = isset($payload['method']) && is_string($payload['method']) ? $payload['method'] : '';
        /** @var array<string, mixed> $params */
        $params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : [];

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => [
                    'tools' => ['listChanged' => false],
                    'resources' => ['subscribe' => false, 'listChanged' => false],
                ],
                'serverInfo' => [
                    'name' => 'devfolio-mcp',
                    'version' => '3.9.0',
                    'brand' => $this->settings->brandName(),
                ],
            ]),
            'ping', 'notifications/initialized' => $this->result($id, ['ok' => true]),
            'tools/list' => $this->result($id, ['tools' => $this->listTools($user)]),
            'tools/call' => $this->callTool($id, $params, $user),
            'resources/list' => $this->result($id, ['resources' => $this->listResources()]),
            'resources/read' => $this->readResource($id, $params),
            default => $this->error($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTools(?User $user = null): array
    {
        $tools = [
            [
                'name' => 'portfolio_profile',
                'scope' => 'public',
                'description' => 'Get 15+ year Principal Laravel Architect profile, Why Hire Me ROI pillars, 30/60/90 impact blueprint, case studies, career timeline, capabilities, and FAQs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'section' => [
                            'type' => 'string',
                            'enum' => ['all', 'why_hire', 'projects', 'experience', 'capabilities', 'faq', 'ecosystem'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'search_packages',
                'scope' => 'public',
                'description' => 'Search published Laravel packages and architecture kits in the digital marketplace.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                    ],
                ],
            ],
            [
                'name' => 'search_articles',
                'scope' => 'public',
                'description' => 'Search published technical engineering articles on Laravel, PHP 8.5, SQL, queues, and security.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                    ],
                ],
            ],
            [
                'name' => 'client_reviews',
                'scope' => 'public',
                'description' => 'Read aggregate client satisfaction (CSAT) score, recommend rate, star distribution, and featured verified client reviews.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
                    ],
                ],
            ],
            [
                'name' => 'submit_project_inquiry',
                'scope' => 'public',
                'description' => 'Capture a structured hiring or consulting project brief into the CRM inquiries table.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['name', 'email', 'scope_summary'],
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                        'company' => ['type' => 'string'],
                        'project_type' => ['type' => 'string', 'enum' => ['hiring', 'consulting', 'support', 'general']],
                        'budget_range' => ['type' => 'string'],
                        'timeline' => ['type' => 'string'],
                        'scope_summary' => ['type' => 'string'],
                    ],
                ],
            ],
        ];

        if ($user !== null && $user->hasPermission(AccountPermission::ManageInquiries)) {
            $tools[] = [
                'name' => 'list_inquiries',
                'scope' => 'admin',
                'description' => 'List recent hiring & consulting inquiries from the CRM (requires inquiry:manage).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['new', 'read', 'replied', 'archived']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                    ],
                ],
            ];
            $tools[] = [
                'name' => 'list_ai_conversations',
                'scope' => 'admin',
                'description' => 'Inspect recent AI Concierge & Telegram human-handoff support conversations (requires inquiry:manage).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                    ],
                ],
            ];
            $tools[] = [
                'name' => 'reply_conversation',
                'scope' => 'admin',
                'description' => 'Post an official human engineer reply into a customer AI/Telegram conversation (requires inquiry:manage).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['public_id', 'body'],
                    'properties' => [
                        'public_id' => ['type' => 'string'],
                        'body' => ['type' => 'string'],
                    ],
                ],
            ];
        }

        if ($user !== null && $user->hasPermission(AccountPermission::ViewAnySales)) {
            $tools[] = [
                'name' => 'orders_summary',
                'scope' => 'admin',
                'description' => 'Retrieve aggregated commerce order & revenue telemetry (requires sale:view-any).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ];
        }

        return $tools;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function callTool(mixed $id, array $params, ?User $user): array
    {
        $name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
        /** @var array<string, mixed> $args */
        $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : [];
        $toolReq = new ToolRequest($args);

        $output = match ($name) {
            'portfolio_profile' => (string) (new SearchPortfolioKnowledgeTool($this->portfolio))->handle($toolReq),
            'search_packages' => (string) (new SearchMarketplacePackagesTool)->handle($toolReq),
            'search_articles' => (string) (new SearchEngineeringArticlesTool)->handle($toolReq),
            'client_reviews' => $this->execClientReviews($args),
            'submit_project_inquiry' => (string) (new CaptureProjectBriefTool)->handle($toolReq),
            'list_inquiries' => $this->execListInquiries($args, $user),
            'list_ai_conversations' => $this->execListConversations($args, $user),
            'reply_conversation' => $this->execReplyConversation($args, $user),
            'orders_summary' => $this->execOrdersSummary($user),
            default => null,
        };

        if ($output === null) {
            return $this->error($id, -32602, "Unknown or unauthorized tool: {$name}");
        }

        return $this->result($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $output,
                ],
            ],
        ]);
    }

    /**
     * @return list<array<string, string>>
     */
    private function listResources(): array
    {
        return [
            [
                'uri' => 'devfolio://portfolio/profile',
                'name' => 'Principal Architect Profile & Capabilities',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'devfolio://portfolio/projects',
                'name' => 'Production Case Studies',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'devfolio://portfolio/reviews',
                'name' => 'Verified Client Satisfaction & Reviews',
                'mimeType' => 'application/json',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function readResource(mixed $id, array $params): array
    {
        $uri = isset($params['uri']) && is_string($params['uri']) ? $params['uri'] : '';

        $data = match ($uri) {
            'devfolio://portfolio/profile' => [
                'author' => $this->portfolio->authorPayload(),
                'capabilities' => $this->portfolio->formattedCapabilities(),
            ],
            'devfolio://portfolio/projects' => [
                'projects' => $this->portfolio->formattedProjects(),
            ],
            'devfolio://portfolio/reviews' => [
                'summary' => app(CustomerReviewService::class)->summary(),
                'featured_reviews' => app(CustomerReviewService::class)->featuredReviews(8),
            ],
            default => null,
        };

        if ($data === null) {
            return $this->error($id, -32602, "Resource not found: {$uri}");
        }

        return $this->result($id, [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'application/json',
                    'text' => (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function execClientReviews(array $args): string
    {
        $limit = max(1, min(12, (int) ($args['limit'] ?? 6)));
        $service = app(CustomerReviewService::class);

        return (string) json_encode([
            'summary' => $service->summary(),
            'reviews' => $service->featuredReviews($limit),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function execListInquiries(array $args, ?User $user): ?string
    {
        if ($user === null || ! $user->hasPermission(AccountPermission::ManageInquiries)) {
            return null;
        }

        $status = isset($args['status']) && is_string($args['status']) ? $args['status'] : '';
        $limit = max(1, min(25, (int) ($args['limit'] ?? 10)));

        $rows = ContactInquiry::query()
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()
            ->limit($limit)
            ->get(['id', 'name', 'email', 'company', 'type', 'subject', 'status', 'created_at']);

        return (string) json_encode(['inquiries' => $rows->toArray()]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function execListConversations(array $args, ?User $user): ?string
    {
        if ($user === null || ! $user->hasPermission(AccountPermission::ManageInquiries)) {
            return null;
        }

        $status = isset($args['status']) && is_string($args['status']) ? $args['status'] : '';
        $limit = max(1, min(25, (int) ($args['limit'] ?? 10)));

        $rows = AiConversation::query()
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('last_message_at')
            ->limit($limit)
            ->get(['public_id', 'visitor_name', 'visitor_email', 'project_type', 'status', 'handoff_reason', 'last_message_at']);

        return (string) json_encode(['conversations' => $rows->toArray()]);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function execReplyConversation(array $args, ?User $user): ?string
    {
        if ($user === null || ! $user->hasPermission(AccountPermission::ManageInquiries)) {
            return null;
        }

        $publicId = trim((string) ($args['public_id'] ?? ''));
        $body = trim((string) ($args['body'] ?? ''));
        if ($publicId === '' || $body === '') {
            return (string) json_encode(['ok' => false, 'error' => 'public_id and body are required.']);
        }

        $conversation = AiConversation::query()->where('public_id', $publicId)->first();
        if ($conversation === null) {
            return (string) json_encode(['ok' => false, 'error' => 'Conversation not found.']);
        }

        $msg = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_ADMIN,
            'sender_name' => $user->name,
            'body' => mb_substr($body, 0, 4000),
        ]);

        $conversation->forceFill([
            'status' => AiConversation::STATUS_HUMAN_HANDOFF,
            'last_message_at' => now(),
        ])->save();

        return (string) json_encode(['ok' => true, 'message_id' => $msg->id, 'conversation' => $conversation->shortRef()]);
    }

    private function execOrdersSummary(?User $user): ?string
    {
        if ($user === null || ! $user->hasPermission(AccountPermission::ViewAnySales)) {
            return null;
        }

        $summary = Order::query()->selectRaw(
            "COUNT(*) as total_orders,
             SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_orders,
             SUM(CASE WHEN status = 'paid' THEN total_cents ELSE 0 END) as paid_revenue_cents",
        )->first();

        return (string) json_encode([
            'total_orders' => (int) ($summary->total_orders ?? 0),
            'paid_orders' => (int) ($summary->paid_orders ?? 0),
            'paid_revenue_cents' => (int) ($summary->paid_revenue_cents ?? 0),
        ]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function result(mixed $id, array $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(mixed $id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
    }
}
