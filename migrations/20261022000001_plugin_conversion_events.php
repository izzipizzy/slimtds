<?php

declare(strict_types=1);
use Phinx\Migration\AbstractMigration;
final class PluginConversionEvents extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("CREATE TABLE core.plugin_conversion_events (id bigserial PRIMARY KEY, event_id uuid NOT NULL UNIQUE, visit_id uuid NOT NULL, show_id uuid NOT NULL, event text NOT NULL CHECK(event IN ('impression','click','close')), set_id text NOT NULL, composition_id text NOT NULL, layout_id text NOT NULL, offer_id text NOT NULL DEFAULT '', art_id text NOT NULL DEFAULT '', position smallint NOT NULL DEFAULT 0, language varchar(20) NOT NULL, country varchar(2) NOT NULL DEFAULT '', currency varchar(3) NOT NULL, created_at timestamptz NOT NULL DEFAULT now(), UNIQUE(show_id,event,offer_id,position)); CREATE INDEX plugin_conversion_events_date ON core.plugin_conversion_events(created_at); CREATE INDEX plugin_conversion_events_set ON core.plugin_conversion_events(set_id,created_at)");
    }
    public function down(): void {$this->execute('DROP TABLE core.plugin_conversion_events');}
}
