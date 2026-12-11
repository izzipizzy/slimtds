<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Admin\Form\OfferForm;
use App\Admin\Repository\OfferRepository;

final class UpdateOfferTool implements WriteToolInterface
{
    private const CURL_PROXY = 12;
    private const FIELDS = ['name', 'url', 'payout', 'currency', 'is_active', 'postback_urls'];

    public function __construct(
        private readonly OfferForm $form,
        private readonly OfferRepository $offers,
        private readonly WriteSupport $support,
    ) {}

    public function name(): string
    {
        return 'update_offer';
    }

    public function description(): string
    {
        return 'Change an offer. Only the fields passed change; the rest, including its tracking setup and postback token, '
            . 'stay as they are. The offer is global, so the change reaches every flow that rotates it. Returns the offer as saved.';
    }

    public function idempotent(): bool
    {
        return true;
    }

    public function inputSchema(): array
    {
        return OfferArgs::properties(false);
    }

    public function call(array $args): array
    {
        if (!is_string($args['offer'] ?? null) || $args['offer'] === '') {
            throw new ToolError('"offer" is required.');
        }
        if (array_intersect(self::FIELDS, array_keys($args)) === []) {
            throw new ToolError('Nothing to change: pass at least one of ' . implode(', ', self::FIELDS) . '.');
        }
        // Lock first, then read: a concurrent update to the same offer waits
        // for this one, so the fields this call does not touch are written
        // back as they really are, not as an earlier read saw them.
        $offer = $this->offers->lockForUpdate($this->support->offer($args['offer'])->id);
        if ($offer === null) {
            throw new ToolError('The offer disappeared. Call list_offers again.');
        }
        $data = OfferArgs::formData($args, [
            'name'          => $offer->name,
            'url'           => $offer->url,
            'payout'        => $offer->payoutDefault,
            'currency'      => $offer->currency,
            'is_active'     => $offer->isActive,
            'postback_urls' => $offer->postbackUrls,
        ]);
        if (array_key_exists('url', $args)) {
            WriteSupport::requireHttp((string)$data['url'], 'url');
            // A curl-proxy flow fetches the offer URL server-side and hands
            // the body to the visitor; pointing that at an internal address
            // is a decision for the admin, not for a delegated key.
            if ($data['url'] !== $offer->url && in_array(self::CURL_PROXY, $this->offers->flowSchemaIds($offer->id), true)) {
                throw new ToolError('A curl-proxy flow rotates this offer, so its URL can only be changed in the admin.');
            }
        }
        foreach (WriteSupport::postbackUrls($args) ?? [] as $pb) {
            WriteSupport::requireHttp($pb, 'postback_urls');
        }
        // Validate against the tracking setup the offer keeps, exactly as the
        // admin form does when it resubmits it, so a new URL cannot shadow
        // the parameter that carries the click id. Tracking itself is not
        // saved from here and stays as stored.
        $profile = is_string($offer->tracking['profile'] ?? null) ? $offer->tracking['profile'] : 'manual';
        $params = is_array($offer->tracking['params'] ?? null) ? $offer->tracking['params'] : [];
        if ($profile !== 'manual') {
            $data['tracking_profile'] = $profile;
            $data['tracking_names'] = array_map('strval', array_keys($params));
            $data['tracking_sources'] = array_values($params);
        }
        $errors = $this->form->validate($data);
        if ($errors !== []) {
            WriteSupport::reject($errors);
        }
        $data['postback_urls'] = $this->form->extractPostbackUrls($data);
        $saved = $this->offers->update($offer->id, $data);
        if ($saved === null) {
            throw new ToolError('The offer disappeared. Call list_offers again.');
        }
        return WriteSupport::describeOffer($saved, $this->offers->flowReferenceCount($saved->id));
    }
}
