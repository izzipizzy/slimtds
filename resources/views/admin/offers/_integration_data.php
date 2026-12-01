<?php
$tracking = $offer?->tracking ?? [];
$profile = (string)old('tracking_profile', $tracking['profile'] ?? 'manual');
$params = \App\Shared\Tracking\OfferTracking::parameters($tracking);
$oldTracking = $GLOBALS['__old_bag__'] ?? [];
$names = $oldTracking['tracking_names'] ?? array_keys($params);
$sources = $oldTracking['tracking_sources'] ?? array_values($params);
$rows = [];
foreach (is_array($names) ? $names : [] as $i => $name) $rows[] = ['name' => $name, 'source' => $sources[$i] ?? ''];
$postbacks = [];
foreach (['affilka', 'affiliate_control', 'keitaro', 'custom'] as $key) $postbacks[$key] = \App\Shared\Tracking\PostbackTemplates::forProfile($key, '__CALLBACK_BASE__', $offer?->postbackToken ?? 'SAVE_OFFER_FIRST');
$integrationOptions = [
    'profile' => $profile, 'rows' => $rows, 'url' => (string)old('url', $offer?->url ?? ''),
    'defaults' => \App\Shared\Tracking\OfferTracking::defaults(), 'postbacks' => $postbacks,
    'callbackBase' => rtrim((string)($_ENV['APP_URL'] ?? 'http://localhost'), '/'),
    'samples' => ['click_id' => '019a0000-0000-7000-8000-000000000001', 'lander_host' => 'site.example.com', 'lander_domain' => 'site.example', 'lander_button' => '1win', 'campaign_slug' => 'seo01', 'utm_source' => 'seo', 'utm_campaign' => 'autumn', 'utm_medium' => 'organic', 'utm_content' => 'hero', 'utm_term' => 'brand', 'country' => 'ru', 'device' => 'mobile', 'browser' => 'Chrome', 'os' => 'Android', 'visitor_uuid' => '019a0000-0000-7000-8000-000000000002'],
];
?>
