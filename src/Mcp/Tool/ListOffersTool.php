<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Admin\Repository\OfferRepository;

final class ListOffersTool implements ToolInterface
{
    private const MAX = 500;

    public function __construct(private readonly OfferRepository $offers) {}

    public function name(): string
    {
        return 'list_offers';
    }

    public function description(): string
    {
        return 'All offers, newest first: id, name, URL, default payout, active flag, postback URLs and how many flows '
            . 'rotate each one. Offers are global; get_campaign shows which of them a campaign\'s flows use.';
    }

    public function inputSchema(): array
    {
        return Schema::object([
            'search' => ['type' => 'string', 'description' => 'Substring of the name or URL, case-insensitive.'],
        ]);
    }

    public function call(array $args): array
    {
        $q = WriteSupport::optionalString($args, 'search');
        $rows = $this->offers->pageAll(1, self::MAX, $q === '' ? null : $q);
        return [
            'offers'    => array_map(static fn (array $r): array => WriteSupport::describeOffer($r['offer'], $r['flow_refs']), $rows),
            'truncated' => count($rows) === self::MAX,
        ];
    }
}
