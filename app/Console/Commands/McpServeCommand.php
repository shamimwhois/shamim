<?php

namespace App\Console\Commands;

use App\Mcp\McpServer;
use Illuminate\Console\Command;

/**
 * Local stdio Model Context Protocol (MCP) server for CLI/IDE AI clients.
 */
class McpServeCommand extends Command
{
    protected $signature = 'mcp:serve';

    protected $description = 'Run the DevFolio Model Context Protocol (MCP) JSON-RPC 2.0 server over stdio';

    public function handle(McpServer $server): int
    {
        $stdin = fopen('php://stdin', 'r');
        if ($stdin === false) {
            $this->error('Unable to open STDIN.');

            return self::FAILURE;
        }

        while (($line = fgets($stdin)) !== false) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $decoded = json_decode($trimmed, true);
            if (! is_array($decoded)) {
                fwrite(STDOUT, json_encode([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => ['code' => -32700, 'message' => 'Parse error'],
                ])."\n");

                continue;
            }

            $response = $server->handle($decoded);
            fwrite(STDOUT, json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            fflush(STDOUT);
        }

        fclose($stdin);

        return self::SUCCESS;
    }
}
