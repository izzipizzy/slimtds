<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Admin\Form\OfferForm;
use App\Admin\Repository\OfferRepository;

final class CreateOfferTool implements WriteToolInterface
{
    public function __construct(
        private readonly OfferForm $form,
        private readonly OfferRepository $offers,
    ) {}

    public function name(): string
    {
        return 'create_offer';
    }

    public function description(): string
    {
        return 'Create an offer. Offers are global: put it into a campaign\'s rotation afterwards with update_flow_offers. '
            . 'Returns the offer with its id.';
    }

    public function idempotent(): bool
    {
        return false;
    }

    public function inputSchema(): array
    {
        return OfferArgs::properties(true);
    }

    public function call(array $args): array
    {
        $name = WriteSupport::optionalString($args, 'name');
        $url = WriteSupport::optionalString($args, 'url');
        if ($name === null || $name === '' || $url === null || $url === '') {
            throw new ToolError('"name" and "url" are required.');
        }
        $data = OfferArgs::formData($args, [
            'name'          => $name,
            'url'           => $url,
            'payout'        => null,
            'currency'      => 'USD',
            'is_active'     => true,
            'postback_urls' => [],
        ]);
        WriteSupport::requireHttp($url, 'url');
        foreach (WriteSupport::postbackUrls($args) ?? [] as $pb) {
            WriteSupport::requireHttp($pb, 'postback_urls');
        }
        $errors = $this->form->validate($data);
        if ($errors !== []) {
            WriteSupport::reject($errors);
        }
        $data['postback_urls'] = $this->form->extractPostbackUrls($data);
        return WriteSupport::describeOffer($this->offers->create($data), 0);
    }
}
