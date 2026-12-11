<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Mcp\Tool\ToolInterface;
use App\Mcp\Tool\WriteToolInterface;

final class ToolRegistry
{
    /** @var array<string,ToolInterface> */
    private array $tools = [];

    public function __construct(ToolInterface ...$tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * The tools the given key may call, and only those.
     * @return list<array<string,mixed>>
     */
    public function describe(?McpAccess $access = null): array
    {
        $access ??= McpAccess::readKey();
        $out = [];
        foreach ($this->tools as $t) {
            if (!$access->allows($t)) {
                continue;
            }
            $out[] = [
                'name'        => $t->name(),
                'description' => $t->description(),
                'inputSchema' => $t->inputSchema(),
                'annotations' => $t instanceof WriteToolInterface
                    ? ['readOnlyHint' => false, 'destructiveHint' => $t->idempotent(), 'idempotentHint' => $t->idempotent(), 'openWorldHint' => false]
                    : ['readOnlyHint' => true, 'openWorldHint' => false],
            ];
        }
        return $out;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    /** @return list<string> */
    public function writeNames(): array
    {
        return array_values(array_map(
            static fn (ToolInterface $t): string => $t->name(),
            array_filter($this->tools, static fn (ToolInterface $t): bool => $t instanceof WriteToolInterface),
        ));
    }
}
