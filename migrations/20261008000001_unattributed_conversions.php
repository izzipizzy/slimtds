<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class UnattributedConversions extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE core.conversions ALTER COLUMN campaign_id DROP NOT NULL, ADD COLUMN attribution_reason text, ADD COLUMN unattributed_key text');
        $this->execute('CREATE UNIQUE INDEX idx_conversions_unattributed_key ON core.conversions (unattributed_key) WHERE unattributed_key IS NOT NULL');
    }

    public function down(): void
    {
        $this->execute("DO $$ BEGIN IF EXISTS (SELECT 1 FROM core.conversions WHERE campaign_id IS NULL) THEN RAISE EXCEPTION 'Cannot remove unattributed conversions while unassigned events exist'; END IF; END $$");
        $this->execute('DROP INDEX core.idx_conversions_unattributed_key; ALTER TABLE core.conversions DROP COLUMN attribution_reason, DROP COLUMN unattributed_key, ALTER COLUMN campaign_id SET NOT NULL');
    }
}
