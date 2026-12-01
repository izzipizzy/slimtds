<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Repository\PostbackRequestRepository;
use App\Shared\Postback\Display;
use App\Shared\View\View;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class PostbackLogController
{
    public function __construct(private readonly PostbackRequestRepository $repo) {}

    public function index(ServerRequestInterface $request, ResponseInterface $response, View $view): ResponseInterface
    {
        $query = $request->getQueryParams();
        $filters = [];
        foreach (['q', 'outcome', 'conversion_id'] as $key) $filters[$key] = is_string($query[$key] ?? null) ? substr($query[$key], 0, 160) : '';
        $page = max(1, (int)($query['page'] ?? 1));
        $result = $this->repo->page($page, $filters);
        return $view->respond($response->withHeader('Cache-Control', 'no-store'), 'admin/conversions/postbacks', $view->withRequestContext($request) + $result + ['title' => 'Postback logs', '__layout__' => 'layouts/admin', 'filters' => $filters, 'page' => $page, 'pages' => max(1, (int)ceil($result['total'] / 50))]);
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response, View $view, string $id): ResponseInterface
    {
        $item = $this->repo->find($id);
        if ($item === null) return $response->withStatus(404);
        $reveal = ($request->getQueryParams()['reveal'] ?? '') === '1';
        $rawHeaders = json_decode((string)$item['headers'], true);
        foreach (['headers', 'response_headers', 'network'] as $key) {
            $values = json_decode((string)($item[$key] ?? '{}'), true);
            $item[$key] = json_encode($reveal ? $values : Display::values(is_array($values) ? $values : []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        $type = '';
        if (is_array($rawHeaders)) foreach ($rawHeaders as $key => $values) if (strtolower((string)$key) === 'content-type') $type = implode(', ', (array)$values);
        $item['uri'] = $reveal ? $item['uri'] : Display::query((string)$item['uri']);
        $item['request_display'] = Display::body((string)base64_decode((string)$item['request_base64']), $type, $reveal);
        $item['response_display'] = Display::body((string)base64_decode((string)($item['response_base64'] ?? '')), 'application/json', $reveal);
        return $view->respond($response->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer'), 'admin/conversions/postback', $view->withRequestContext($request) + ['title' => 'Postback', '__layout__' => 'layouts/admin', 'item' => $item, 'reveal' => $reveal]);
    }
}
