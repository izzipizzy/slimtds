<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Mcp\Tool\ToolInterface;
use App\Mcp\Tool\WriteToolInterface;

/**
 * What the key behind one request may call. The instance's read key gets
 * every read tool and never a write tool; a write key gets exactly the tools
 * on its allowlist, read or write.
 */
final readonly class McpAccess
{
    /** @param list<string>|null $allowed null = every read tool, nothing else */
    private function __construct(
        public ?string $keyId,
        public string $keyName,
        private ?array $allowed,
    ) {}

    public static function readKey(): self
    {
        return new self(null, 'read key', null);
    }

    /** @param list<string> $allowedTools */
    public static function writeKey(string $id, string $name, array $allowedTools): self
    {
        return new self($id, $name, $allowedTools);
    }

    public function allows(ToolInterface $tool): bool
    {
        if ($this->allowed === null) {
            return !$tool instanceof WriteToolInterface;
        }
        return in_array($tool->name(), $this->allowed, true);
    }
}
