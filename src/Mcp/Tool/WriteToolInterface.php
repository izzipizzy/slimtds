<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

/**
 * A tool that changes data. Only a write key whose allowlist names it can see
 * or call it; the instance's read key never can. It runs in a writable
 * transaction instead of the read-only guard, and every successful call is
 * written to core.mcp_write_log.
 */
interface WriteToolInterface extends ToolInterface
{
    /** Calling it twice with the same arguments leaves the same state (an update, not a create). */
    public function idempotent(): bool;
}
