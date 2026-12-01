<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class PostbackRequestLogs extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE core.postback_requests (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                received_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                completed_at timestamptz,
                method text NOT NULL,
                uri text NOT NULL,
                protocol text NOT NULL,
                headers jsonb NOT NULL,
                network jsonb NOT NULL,
                source_ip text NOT NULL,
                peer_ip text NOT NULL,
                request_body bytea NOT NULL,
                request_bytes bigint NOT NULL,
                request_sha256 text NOT NULL,
                request_truncated boolean NOT NULL DEFAULT false,
                response_status smallint,
                response_headers jsonb,
                response_body bytea,
                response_bytes bigint,
                response_truncated boolean NOT NULL DEFAULT false,
                duration_ms integer,
                outcome text NOT NULL DEFAULT 'received',
                conversion_id uuid,
                offer_id uuid,
                campaign_id uuid,
                click_id text,
                event_type text,
                request_id text
            );
            CREATE INDEX idx_postback_requests_received ON core.postback_requests (received_at DESC, id DESC);
            CREATE INDEX idx_postback_requests_conversion ON core.postback_requests (conversion_id, received_at DESC);
            CREATE INDEX idx_postback_requests_click ON core.postback_requests (click_id, received_at DESC);
            CREATE INDEX idx_postback_requests_status ON core.postback_requests (response_status, received_at DESC);
        SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE core.postback_requests');
    }
}
