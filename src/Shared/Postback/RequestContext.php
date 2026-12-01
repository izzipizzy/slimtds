<?php

declare(strict_types=1);

namespace App\Shared\Postback;

/** Per-request attribution; never shared between FrankenPHP worker requests. */
final class RequestContext
{
    public ?string $requestLogId = null;
    public ?string $conversionId = null;
    public ?string $offerId = null;
    public ?string $campaignId = null;
    public ?string $clickId = null;
    public ?string $event = null;
    public ?string $requestId = null;
    public string $outcome = 'accepted';
}
