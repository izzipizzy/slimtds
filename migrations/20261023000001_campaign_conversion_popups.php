<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CampaignConversionPopups extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE core.campaigns ADD COLUMN conversion_popups boolean NOT NULL DEFAULT false');
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE core.campaigns DROP COLUMN conversion_popups');
    }
}
