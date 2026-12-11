<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Admin\Repository\Flow;
use App\Admin\Repository\FlowRepository;
use App\Mcp\ReportFilters;

final class UpdateFlowOffersTool implements WriteToolInterface
{
    /**
     * Schemas that need nothing but the picked offer's URL. The others (HTML
     * page, text, JSON, HTTP code, formula) carry their own content in the
     * flow's schema_config, which only the admin form edits. Curl proxy (12)
     * is left out on purpose: it fetches a URL server-side and returns the
     * body to the visitor, which a delegated key must not be able to aim.
     */
    public const SCHEMAS = [
        1  => 'HTTP 301',
        2  => 'HTTP 302',
        3  => 'HTTP 303',
        4  => 'HTTP 307',
        5  => 'HTTP 308',
        6  => 'meta refresh',
        7  => 'double meta refresh',
        8  => 'iframe',
        13 => 'no action',
        16 => 'JS redirect',
    ];
    private const MAX_OFFERS = 50;

    public function __construct(
        private readonly ReportFilters $filters,
        private readonly FlowRepository $flows,
        private readonly WriteSupport $support,
    ) {}

    public function name(): string
    {
        return 'update_flow_offers';
    }

    public function description(): string
    {
        return 'Replace the offers a flow rotates, and optionally how it sends the visitor there (schema_id). '
            . 'The list given becomes the whole rotation; filters, position and the rest of the flow stay. '
            . 'Weights are relative (the admin shows them as percent, so a sum of 100 reads best). '
            . 'Call get_campaign for flow ids and list_offers for offer ids. Returns the flow as saved.';
    }

    public function idempotent(): bool
    {
        return true;
    }

    public function inputSchema(): array
    {
        $schemas = [];
        foreach (self::SCHEMAS as $k => $v) {
            $schemas[] = "{$k} = {$v}";
        }
        return Schema::object([
            'campaign'  => ['type' => 'string', 'description' => 'Campaign slug, alias or UUID.'],
            'flow'      => ['type' => 'string', 'description' => 'Flow id, or its exact name when unique within the campaign.'],
            'offers'    => [
                'type'     => 'array',
                'minItems' => 1,
                'maxItems' => self::MAX_OFFERS,
                'items'    => Schema::object([
                    'offer'  => ['type' => 'string', 'description' => 'Offer id, or its exact name when unique.'],
                    'weight' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                ], ['offer', 'weight']),
            ],
            'schema_id' => ['type' => 'integer', 'enum' => array_keys(self::SCHEMAS), 'description' => 'Omit to keep the current one. ' . implode('; ', $schemas) . '.'],
        ], ['campaign', 'flow', 'offers']);
    }

    public function call(array $args): array
    {
        foreach (['campaign', 'flow'] as $k) {
            if (!is_string($args[$k] ?? null) || $args[$k] === '') {
                throw new ToolError("\"{$k}\" is required.");
            }
        }
        $campaignId = $this->filters->campaignId($args['campaign']);
        // Resolve, then lock and re-read, so filters, status and the rest are
        // written back as they stand, not as they stood before a concurrent edit.
        $flow = $this->flows->lockForUpdate($this->flow($campaignId, $args['flow'])->id);
        if ($flow === null) {
            throw new ToolError('The flow disappeared. Call get_campaign again.');
        }

        $list = $args['offers'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > self::MAX_OFFERS) {
            throw new ToolError('"offers" must be a list of 1-' . self::MAX_OFFERS . ' {offer, weight} items.');
        }
        $targets = [];
        $warnings = [];
        $sum = 0;
        foreach ($list as $item) {
            $ref = is_array($item) ? ($item['offer'] ?? null) : null;
            $weight = is_array($item) ? ($item['weight'] ?? null) : null;
            if (!is_string($ref) || $ref === '' || !is_int($weight) || $weight < 0 || $weight > 100) {
                throw new ToolError('Every item of "offers" needs "offer" (id or name) and an integer "weight" 0-100.');
            }
            $offer = $this->support->offer($ref);
            if (isset($targets[$offer->id])) {
                throw new ToolError("Offer \"{$offer->name}\" is listed twice; give it one combined weight.");
            }
            if (!$offer->isActive) {
                $warnings[] = "Offer \"{$offer->name}\" is inactive and gets no traffic until activated (update_offer is_active=true).";
            }
            $targets[$offer->id] = ['offer_id' => $offer->id, 'weight' => $weight];
            $sum += $weight;
        }
        if ($sum === 0) {
            throw new ToolError('At least one offer needs a weight above 0.');
        }

        $schemaId = $flow->schemaId;
        if (array_key_exists('schema_id', $args) && $args['schema_id'] !== null) {
            if (!is_int($args['schema_id']) || !isset(self::SCHEMAS[$args['schema_id']])) {
                throw new ToolError('"schema_id" must be one of ' . implode(', ', array_keys(self::SCHEMAS)) . '. Curl proxy and schemas with their own content are set in the admin.');
            }
            $schemaId = $args['schema_id'];
        }
        // The schema the flow ends up with, not only the one passed, must be
        // on the list: leaving schema_id out on a curl-proxy flow would
        // otherwise aim its server-side fetch at whatever offers are given.
        if (!isset(self::SCHEMAS[$schemaId])) {
            throw new ToolError("This flow uses schema {$schemaId}, which only the admin changes. Pass a schema_id from the list to switch it, or edit the flow in the admin.");
        }
        if ($sum !== 100) {
            $warnings[] = "Weights sum to {$sum}, not 100. Rotation is proportional either way; the admin will flag it.";
        }

        $saved = $this->flows->update($flow->id, [
            'name'          => $flow->name,
            'filters'       => $flow->filters,
            'target_type'   => 'offers',
            'target_offers' => array_values($targets),
            'schema_id'     => $schemaId,
            'schema_config' => $flow->schemaConfig,
            'weight'        => $flow->weight,
            'is_active'     => $flow->isActive,
            'sticky_offer'  => $flow->stickyOffer === null ? 'inherit' : ($flow->stickyOffer ? 'sticky' : 'rotate'),
        ]);
        if ($saved === null) {
            throw new ToolError('The flow disappeared. Call get_campaign again.');
        }
        $out = [
            'flow_id'   => $saved->id,
            'name'      => $saved->name,
            'campaign_id' => $saved->campaignId,
            'is_active' => $saved->isActive,
            'schema'    => self::SCHEMAS[$saved->schemaId] ?? "schema {$saved->schemaId}",
            'schema_id' => $saved->schemaId,
            'offers'    => array_map(fn (array $t): array => [
                'offer_id' => (string)$t['offer_id'],
                'name'     => $this->support->offer((string)$t['offer_id'])->name,
                'weight'   => (int)$t['weight'],
            ], $saved->targetOffers),
        ];
        if ($warnings !== []) {
            $out['warnings'] = $warnings;
        }
        return $out;
    }

    private function flow(string $campaignId, string $ref): Flow
    {
        $matches = array_values(array_filter(
            $this->flows->forCampaign($campaignId),
            static fn (Flow $f): bool => preg_match(WriteSupport::UUID, $ref) === 1 ? strcasecmp($f->id, $ref) === 0 : $f->name === $ref,
        ));
        if (count($matches) > 1) {
            throw new ToolError(count($matches) . " flows in this campaign are named \"{$ref}\". Pass the flow id (get_campaign shows it).");
        }
        if ($matches === []) {
            throw new ToolError("No flow \"{$ref}\" in this campaign. Call get_campaign for its flows and their ids.");
        }
        return $matches[0];
    }
}
