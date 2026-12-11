<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * MCP write access. The instance's read key stays where it is (core.settings,
 * mcp_key_*) and stays read-only; write access is a separate kind of key,
 * several of them, each with its own allowlist of tools. Every successful
 * write call leaves a row in core.mcp_write_log.
 */
final class McpWriteKeys extends AbstractMigration
{
    private const BEFORE = "'login_success','login_fail','password_change','logout','rate_limited','mcp_key_generated','mcp_key_revoked'";

    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE core.mcp_write_keys (
                id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                name          text NOT NULL CHECK (length(name) BETWEEN 1 AND 80),
                key_hash      text NOT NULL UNIQUE,
                prefix        text NOT NULL,
                allowed_tools jsonb NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(allowed_tools) = 'array'),
                created_at    timestamptz NOT NULL DEFAULT now(),
                last_used_at  timestamptz
            )
        SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE core.mcp_write_log (
                id         bigserial PRIMARY KEY,
                key_id     uuid,
                key_name   text NOT NULL,
                tool       text NOT NULL,
                arguments  jsonb NOT NULL DEFAULT '{}'::jsonb,
                result     jsonb NOT NULL DEFAULT '{}'::jsonb,
                created_at timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        $this->execute('CREATE INDEX idx_mcp_write_log_created ON core.mcp_write_log (created_at DESC)');

        $this->execute('ALTER TABLE core.auth_events DROP CONSTRAINT IF EXISTS auth_events_event_type_check');
        $this->execute(
            'ALTER TABLE core.auth_events ADD CONSTRAINT auth_events_event_type_check CHECK (event_type IN ('
            . self::BEFORE . ",'mcp_write_key_generated','mcp_write_key_revoked'))"
        );
    }

    public function down(): void
    {
        $this->execute("DELETE FROM core.auth_events WHERE event_type IN ('mcp_write_key_generated','mcp_write_key_revoked')");
        $this->execute('ALTER TABLE core.auth_events DROP CONSTRAINT IF EXISTS auth_events_event_type_check');
        $this->execute(
            'ALTER TABLE core.auth_events ADD CONSTRAINT auth_events_event_type_check CHECK (event_type IN (' . self::BEFORE . '))'
        );
        $this->execute('DROP TABLE core.mcp_write_log');
        $this->execute('DROP TABLE core.mcp_write_keys');
    }
}
