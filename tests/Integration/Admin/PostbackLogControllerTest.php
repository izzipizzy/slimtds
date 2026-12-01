<?php

declare(strict_types=1);

use App\Admin\Controller\PostbackLogController;
use App\Admin\Repository\PostbackRequestRepository;
use App\Shared\Asset\Manifest;
use App\Shared\Db\Connection;
use App\Shared\I18n\I18n;
use App\Shared\I18n\TranslatorFactory;
use App\Shared\Postback\RequestLog;
use App\Shared\View\View;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $_SESSION = [];
    $this->db = new Connection(pdo());
    $this->db->execute('DELETE FROM core.postback_requests');
    $this->controller = new PostbackLogController(new PostbackRequestRepository($this->db));
    $root = dirname(__DIR__, 3);
    $this->view = new View($root . '/resources/views', new Manifest($root . '/public/assets/manifest.json'), new I18n((new TranslatorFactory($root . '/resources/translations'))->create()));
});

test('details mask secrets by default, reveal originals explicitly and escape hostile headers', function (): void {
    $request = (new ServerRequestFactory())->createServerRequest('POST', 'https://example/postback?token=unique-secret')->withHeader('Content-Type', 'application/json')->withHeader('Authorization', 'Bearer unique-secret')->withHeader('X-Test', '<script>alert(1)</script>');
    $body = "{\"token\":\"unique-secret\",\"event\":\"deposit\"}\n";
    $id = (new RequestLog($this->db))->begin($request, $body, strlen($body), hash('sha256', $body));
    $response = $this->controller->show($request, new Response(), $this->view, $id);
    $html = (string)$response->getBody();
    expect($html)->not->toContain('unique-secret')->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;alert(1)')->toContain('deposit');
    expect($response->getHeaderLine('Cache-Control'))->toBe('no-store');
    $raw = (string)$this->controller->show($request->withQueryParams(['reveal' => '1']), new Response(), $this->view, $id)->getBody();
    expect($raw)->toContain('unique-secret');
    expect($this->controller->show($request, new Response(), $this->view, 'invalid')->getStatusCode())->toBe(404);
});
