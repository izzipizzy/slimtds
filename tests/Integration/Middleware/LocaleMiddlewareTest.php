<?php

declare(strict_types=1);

use App\Admin\Middleware\LocaleMiddleware;
use App\Admin\Repository\AdminRepository;
use App\Shared\Db\Connection;
use App\Shared\I18n\I18n;
use App\Shared\I18n\TranslatorFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

test('explicit language choices take precedence over browser language', function (?string $account, ?string $cookie, string $browser, string $expected): void {
    $pdo = new PDO($_ENV['DB_DSN'], $_ENV['DB_USER'], $_ENV['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->beginTransaction();
    $_SESSION = [];
    try {
        if ($account !== null) {
            $stmt = $pdo->prepare('INSERT INTO core.admins (login, password_hash, ui_lang) VALUES (:login, :hash, :lang) RETURNING id');
            $stmt->execute(['login' => 'locale-' . bin2hex(random_bytes(6)), 'hash' => 'test-only-unused-hash', 'lang' => $account]);
            $_SESSION['admin_id'] = (int)$stmt->fetchColumn();
        }
        $root = dirname(__DIR__, 3);
        $i18n = new I18n((new TranslatorFactory($root . '/resources/translations'))->create());
        $middleware = new LocaleMiddleware(new AdminRepository(new Connection($pdo)), $i18n);
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/admin/offers/new')
            ->withHeader('Accept-Language', $browser)
            ->withCookieParams($cookie !== null ? ['ui_lang' => $cookie] : []);
        $next = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withHeader('Resolved-Language', $request->getAttribute('lang'));
            }
        };
        $response = $middleware->process($request, $next);
        expect($response->getHeaderLine('Resolved-Language'))->toBe($expected);
        expect($i18n->locale())->toBe($expected);
    } finally {
        $pdo->rollBack();
        $_SESSION = [];
    }
})->with([
    'RU cookie in English browser' => [null, 'ru', 'en-US,en;q=0.9', 'ru'],
    'RU account in English browser' => ['ru', null, 'en-US', 'ru'],
    'cookie overrides account' => ['en', 'ru', 'en-US', 'ru'],
    'English choice' => ['ru', 'en', 'ru-RU', 'en'],
    'English account' => ['en', null, 'ru-RU', 'en'],
    'invalid cookie falls back to browser' => [null, 'fr', 'en-US', 'en'],
    'anonymous default' => [null, null, '', 'ru'],
]);
