<?php

declare(strict_types=1);

namespace App\Admin\Repository;

use App\Shared\Db\Connection;

final class PostbackRequestRepository
{
    public function __construct(private readonly Connection $db) {}

    /** @param array<string,string> $filters
     * @return array{items:list<array<string,mixed>>,total:int} */
    public function page(int $page, array $filters): array
    {
        $conditions = []; $params = [];
        if (($filters['q'] ?? '') !== '') {
            $conditions[] = '(click_id ILIKE :q OR request_id ILIKE :q OR source_ip ILIKE :q OR peer_ip ILIKE :q)';
            $params['q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
        }
        if (($filters['outcome'] ?? '') !== '') { $conditions[] = 'outcome = :outcome'; $params['outcome'] = $filters['outcome']; }
        if (($filters['conversion_id'] ?? '') !== '') { $conditions[] = 'conversion_id::text = :conversion'; $params['conversion'] = $filters['conversion_id']; }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $total = (int)$this->db->fetchScalar("SELECT count(*) FROM core.postback_requests {$where}", $params);
        $items = $this->db->fetchAll("SELECT id, received_at, method, source_ip, peer_ip, response_status, duration_ms, outcome, click_id, event_type, request_id, conversion_id FROM core.postback_requests {$where} ORDER BY received_at DESC, id DESC LIMIT 50 OFFSET :offset", $params + ['offset' => ($page - 1) * 50]);
        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null */
    public function find(string $id): ?array
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) return null;
        return $this->db->fetchOne("SELECT p.*, encode(request_body, 'base64') AS request_base64, encode(response_body, 'base64') AS response_base64, o.name AS offer_name, c.name AS campaign_name FROM core.postback_requests p LEFT JOIN core.offers o ON o.id = p.offer_id LEFT JOIN core.campaigns c ON c.id = p.campaign_id WHERE p.id = :id", ['id' => $id]);
    }
}
