<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Repository\AdminRepository;
use App\Mcp\ApiKeyService;
use App\Mcp\ToolRegistry;
use App\Mcp\WriteKeyService;
use App\Shared\Auth\AuthEventLogger;
use App\Shared\Http\ClientIp;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class McpSettingsController
{
    public function __construct(
        private readonly ApiKeyService $keys,
        private readonly AdminRepository $admins,
        private readonly AuthEventLogger $audit,
        private readonly WriteKeyService $writeKeys,
        private readonly ToolRegistry $tools,
    ) {}

    public function generate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        // The plaintext exists here and in the next page render, nowhere
        // else — and only for five minutes. Sessions are persisted in
        // Postgres for up to 14 days, so a park that never gets rendered
        // (crash, closed tab) must not leave the key sitting in the database
        // for the whole session lifetime.
        $_SESSION['mcp_new_key'] = ['key' => $this->keys->generate(), 'exp' => time() + 300];
        $this->log(AuthEventLogger::EVENT_MCP_KEY_GENERATED, $request);
        return $this->back($response);
    }

    public function revoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $prefix = $this->keys->status()['prefix'];
        $this->keys->revoke();
        unset($_SESSION['mcp_new_key']);
        $this->log(AuthEventLogger::EVENT_MCP_KEY_REVOKED, $request, $prefix);
        flash_push('success', 'MCP key revoked');
        return $this->back($response);
    }

    public function options(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $this->keys->setFullIp(is_array($body) && isset($body['mcp_full_ip']));
        flash_push('success', 'Settings saved');
        return $this->back($response);
    }

    /**
     * A new write key with the tools ticked on the form, and nothing else:
     * unknown names are dropped, and a key that would allow no write tool at
     * all is refused, since the read key already covers that case.
     */
    public function createWriteKey(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
        $picked = is_array($body['tools'] ?? null) ? array_values(array_filter($body['tools'], 'is_string')) : [];
        $tools = array_values(array_intersect($this->tools->names(), $picked));
        if ($name === '' || mb_strlen($name) > 80) {
            // Shown inside the form by SettingsController, where the view can translate it.
            $_SESSION['mcp_write_error'] = 'settings.mcp.write_name_required';
            return $this->back($response);
        }
        if (array_intersect($tools, $this->tools->writeNames()) === []) {
            $_SESSION['mcp_write_error'] = 'settings.mcp.write_tools_required';
            return $this->back($response);
        }
        $created = $this->writeKeys->generate($name, $tools);
        $_SESSION['mcp_new_write_key'] = ['key' => $created['key'], 'name' => $name, 'exp' => time() + 300];
        $this->audit->log(
            AuthEventLogger::EVENT_MCP_WRITE_KEY_GENERATED,
            $this->currentAdminLogin(),
            ClientIp::from($request) ?: null,
            $request->getHeaderLine('User-Agent') ?: null,
            ['name' => $name, 'prefix' => substr($created['key'], 0, 9), 'tools' => $tools],
        );
        return $this->back($response);
    }

    public function revokeWriteKey(ServerRequestInterface $request, ResponseInterface $response, string $id): ResponseInterface
    {
        $gone = $this->writeKeys->revoke($id);
        if ($gone !== null) {
            $this->audit->log(
                AuthEventLogger::EVENT_MCP_WRITE_KEY_REVOKED,
                $this->currentAdminLogin(),
                ClientIp::from($request) ?: null,
                $request->getHeaderLine('User-Agent') ?: null,
                $gone,
            );
            flash_push('success', 'MCP write key revoked');
        }
        return $this->back($response);
    }

    private function log(string $event, ServerRequestInterface $request, ?string $prefix = null): void
    {
        $this->audit->log(
            $event,
            $this->currentAdminLogin(),
            ClientIp::from($request) ?: null,
            $request->getHeaderLine('User-Agent') ?: null,
            ['prefix' => $prefix ?? $this->keys->status()['prefix']],
        );
    }

    /**
     * Only $_SESSION['admin_id'] is set on login (see LoginController /
     * PasswordController) — the login string itself lives in core.admins, so
     * the audit trail has to look it up rather than reading it from session.
     */
    private function currentAdminLogin(): ?string
    {
        if (!isset($_SESSION['admin_id']) || !is_int($_SESSION['admin_id'])) {
            return null;
        }
        return $this->admins->findById($_SESSION['admin_id'])?->login;
    }

    private function back(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('Location', '/admin/settings#mcp')->withStatus(302);
    }
}
