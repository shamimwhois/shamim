<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mcp\McpServer;
use App\Models\User;
use App\Services\AutomationSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HTTP JSON-RPC 2.0 transport for the DevFolio Model Context Protocol (MCP) server.
 */
class McpController extends Controller
{
    public function __invoke(
        Request $request,
        McpServer $server,
        AutomationSettings $automation,
    ): JsonResponse {
        /** @var User|null $user */
        $user = $request->user('sanctum') ?? $request->user();

        if ($user !== null && $user->isSuspended()) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $request->input('id'),
                'error' => ['code' => -32003, 'message' => 'This account has been suspended.'],
            ], 403);
        }

        if ($user === null && ! $automation->mcpPublicEnabled()) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $request->input('id'),
                'error' => ['code' => -32001, 'message' => 'Public MCP access is disabled. Authenticate with a Sanctum Bearer token.'],
            ], 403);
        }

        /** @var array<string, mixed> $payload */
        $payload = $request->validate([
            'jsonrpc' => ['required', 'string', 'in:2.0'],
            'id' => ['nullable'],
            'method' => ['required', 'string', 'max:80'],
            'params' => ['nullable', 'array'],
        ]);

        return response()->json($server->handle($payload, $user));
    }
}
