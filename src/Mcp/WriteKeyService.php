<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Shared\Db\Connection;

/**
 * MCP write keys: several per instance, each named and limited to an explicit
 * allowlist of tools. Kept apart from the read key (ApiKeyService) on purpose:
 * that key and every client already holding it stay read-only no matter what
 * is created here. Like the read key, only the SHA-256 is stored.
 */
final class WriteKeyService
{
    public const PREFIX = 'stdw_';
    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    private const SECRET_LENGTH = 40;
    private const VISIBLE_PREFIX = 9;

    public function __construct(private readonly Connection $db) {}

    public function any(): bool
    {
        return (bool)$this->db->fetchScalar('SELECT EXISTS (SELECT 1 FROM core.mcp_write_keys)');
    }

    /**
     * @param list<string> $allowedTools names of tools the key may call
     * @return array{id:string, key:string} the plaintext key exists only in this return value
     */
    public function generate(string $name, array $allowedTools): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('name must be 1-80 characters');
        }
        $secret = '';
        for ($i = 0; $i < self::SECRET_LENGTH; $i++) {
            $secret .= self::ALPHABET[random_int(0, 61)];
        }
        $key = self::PREFIX . $secret;
        $id = (string)$this->db->fetchScalar(
            <<<'SQL'
                INSERT INTO core.mcp_write_keys (name, key_hash, prefix, allowed_tools)
                VALUES (:name, :hash, :prefix, :tools::jsonb)
                RETURNING id
            SQL,
            [
                'name'   => $name,
                'hash'   => hash('sha256', $key),
                'prefix' => substr($key, 0, self::VISIBLE_PREFIX),
                'tools'  => json_encode(array_values(array_unique($allowedTools)), JSON_THROW_ON_ERROR),
            ],
        );
        return ['id' => $id, 'key' => $key];
    }

    /** The access the key grants, or null when it is not a live write key. */
    public function verify(string $presented): ?McpAccess
    {
        if (!str_starts_with($presented, self::PREFIX)) {
            return null;
        }
        $row = $this->db->fetchOne(
            'SELECT id, name, allowed_tools FROM core.mcp_write_keys WHERE key_hash = :h',
            ['h' => hash('sha256', $presented)],
        );
        if ($row === null) {
            return null;
        }
        $tools = json_decode((string)$row['allowed_tools'], true);
        $tools = is_array($tools) ? array_values(array_filter($tools, 'is_string')) : [];
        return McpAccess::writeKey((string)$row['id'], (string)$row['name'], $tools);
    }

    public function touch(string $id): void
    {
        $this->db->execute(
            "UPDATE core.mcp_write_keys SET last_used_at = now()
             WHERE id = :id AND (last_used_at IS NULL OR last_used_at < now() - interval '1 minute')",
            ['id' => $id],
        );
    }

    /** @return array{name:string, prefix:string}|null what was revoked, for the audit trail */
    public function revoke(string $id): ?array
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) !== 1) {
            return null;
        }
        $row = $this->db->fetchOne('DELETE FROM core.mcp_write_keys WHERE id = :id RETURNING name, prefix', ['id' => $id]);
        return $row === null ? null : ['name' => (string)$row['name'], 'prefix' => (string)$row['prefix']];
    }

    /** @return list<array{id:string, name:string, prefix:string, allowed_tools:list<string>, created_at:string, last_used_at:?string}> */
    public function all(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, name, prefix, allowed_tools, created_at, last_used_at FROM core.mcp_write_keys ORDER BY created_at',
        );
        return array_map(static function (array $r): array {
            $tools = json_decode((string)$r['allowed_tools'], true);
            return [
                'id'            => (string)$r['id'],
                'name'          => (string)$r['name'],
                'prefix'        => (string)$r['prefix'],
                'allowed_tools' => is_array($tools) ? array_values(array_filter($tools, 'is_string')) : [],
                'created_at'    => (string)$r['created_at'],
                'last_used_at'  => $r['last_used_at'] === null ? null : (string)$r['last_used_at'],
            ];
        }, $rows);
    }

    /**
     * @param array<string,mixed> $arguments
     * @param array<string,mixed> $result
     */
    public function log(McpAccess $access, string $tool, array $arguments, array $result): void
    {
        $this->db->execute(
            <<<'SQL'
                INSERT INTO core.mcp_write_log (key_id, key_name, tool, arguments, result)
                VALUES (:kid, :kname, :tool, :args::jsonb, :result::jsonb)
            SQL,
            [
                'kid'    => $access->keyId,
                'kname'  => $access->keyName,
                'tool'   => $tool,
                'args'   => json_encode($arguments === [] ? new \stdClass() : $arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'result' => json_encode($result === [] ? new \stdClass() : $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ],
        );
    }

    /** @return list<array{key_name:string, tool:string, arguments:string, created_at:string}> */
    public function recentLog(int $limit = 20): array
    {
        return array_map(static fn (array $r): array => [
            'key_name'   => (string)$r['key_name'],
            'tool'       => (string)$r['tool'],
            'arguments'  => (string)$r['arguments'],
            'created_at' => (string)$r['created_at'],
        ], $this->db->fetchAll(
            'SELECT key_name, tool, arguments::text AS arguments, created_at FROM core.mcp_write_log ORDER BY id DESC LIMIT :n',
            ['n' => $limit],
        ));
    }
}
