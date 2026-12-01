<?php

declare(strict_types=1);

// The library ships publicly: no captured sites, partner links or source notes.
it('contains neutral sample data only', function () {
    $root = dirname(__DIR__, 2) . '/resources/offer-studio/';
    $library = json_decode((string)file_get_contents($root . 'library.json'), true, 32, JSON_THROW_ON_ERROR);
    $allowed = ['id', 'title', 'scope', 'scopeKey', 'match', 'amount', 'extra', 'category', 'currency', 'numericAmount', 'numericValue', 'valueType', 'freeSpins', 'instantRound', 'terms', 'previewAmounts', 'verifiedAmounts'];
    foreach ($library['offers'] as $offer) {
        expect(array_diff(array_keys($offer), $allowed))->toBe([])
            ->and($offer['id'])->toMatch('/^offer-\d+$/');
    }
    expect(json_encode($library['offers'], JSON_UNESCAPED_SLASHES))->not->toContain('://');
    foreach ($library['art'] as $art) expect(array_keys($art))->toBe(['file', 'name', 'kind']);
    $files = array_map(fn ($path) => 'assets/' . basename($path), glob($root . 'assets/*') ?: []);
    expect($files)->toEqualCanonicalizing(array_column($library['art'], 'file'));
    foreach ($files as $file) {
        expect($file)->toMatch('~^assets/[a-z0-9-]+\.(?:png|webp|svg|jpg)$~')
            ->and((string)file_get_contents($root . $file))->not->toMatch('~https?://(?!www\.w3\.org/)|<script|xmpmeta~');
    }
    foreach (['templates.json', 'references.json'] as $file) expect((string)file_get_contents($root . $file))->not->toMatch('~://|sourceHost~');
});
