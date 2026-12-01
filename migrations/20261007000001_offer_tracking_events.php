<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class OfferTrackingEvents extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("ALTER TABLE core.offers ADD COLUMN tracking jsonb NOT NULL DEFAULT '{}'::jsonb");
        $this->execute(<<<'SQL'
            ALTER TABLE core.conversions
                ADD COLUMN event_type text NOT NULL DEFAULT 'conversion',
                ADD COLUMN event_key text NOT NULL DEFAULT '',
                ADD COLUMN request_id text,
                ADD COLUMN player_id text,
                ADD COLUMN amount numeric(18,4),
                ADD COLUMN amount_currency text NOT NULL DEFAULT 'USD',
                DROP CONSTRAINT conversions_click_id_key,
                ADD CONSTRAINT conversions_click_event_key UNIQUE (click_id, event_key)
        SQL);
        $this->execute('CREATE INDEX idx_conversions_event ON core.conversions (event_type, created_at DESC)');
    }

    public function down(): void
    {
        // Refuse to discard multiple events when rolling back to one conversion per click.
        $this->execute(<<<'SQL'
            DO $$ BEGIN
                IF EXISTS (SELECT 1 FROM core.conversions WHERE click_id IS NOT NULL GROUP BY click_id HAVING count(*) > 1) THEN
                    RAISE EXCEPTION 'Cannot roll back while clicks have multiple conversion events';
                END IF;
            END $$
        SQL);
        $this->execute(<<<'SQL'
            ALTER TABLE core.conversions DROP CONSTRAINT conversions_click_event_key,
                ADD CONSTRAINT conversions_click_id_key UNIQUE (click_id),
                DROP COLUMN event_type, DROP COLUMN event_key, DROP COLUMN request_id,
                DROP COLUMN player_id, DROP COLUMN amount, DROP COLUMN amount_currency
        SQL);
        $this->execute('ALTER TABLE core.offers DROP COLUMN tracking');
    }
}
