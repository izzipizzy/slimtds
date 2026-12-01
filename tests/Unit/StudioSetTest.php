<?php

declare(strict_types=1);

use App\Plugin\Rotation;
use App\Plugin\StudioSet;

function lockedOfferId(): string
{
    foreach (Rotation::catalog()['offers'] as $offer) {
        if (($offer['valueType'] ?? 'money') === 'money' && !isset($offer['verifiedAmounts']['USD'])) return $offer['id'];
    }
    throw new RuntimeException('Library has no offer without a verified USD amount');
}

it('starts from the built-in PopUp look and the verified offer pool', function () {
    $defaults = StudioSet::defaults();
    expect($defaults['layouts'])->toBe(['split', 'choice', 'chest'])
        ->and($defaults['offers'])->toBe(array_keys(StudioSet::usableOffers()))
        ->and(StudioSet::validate($defaults))->toBe($defaults);
});

it('only allows offers that can be shown without invented money', function () {
    foreach (StudioSet::usableOffers() as $offer) {
        expect(in_array($offer['valueType'], ['spins', 'percentage'], true) || isset($offer['verifiedAmounts']['USD']))->toBeTrue();
    }
    $set = StudioSet::defaults();
    $set['offers'][] = lockedOfferId();
    expect(fn () => StudioSet::validate($set))->toThrow(InvalidArgumentException::class);
});

it('rejects empty, unknown, duplicate and out-of-range selections', function (array $patch) {
    expect(fn () => StudioSet::validate(array_replace(StudioSet::defaults(), $patch)))->toThrow(InvalidArgumentException::class);
})->with([
    'no designs' => [['layouts' => []]],
    'unknown design' => [['layouts' => ['split', 'nope']]],
    'one offer' => [['offers' => ['offer-11']]],
    'duplicate offer' => [['offers' => ['offer-11', 'offer-11']]],
    'no images' => [['art' => []]],
    'path-like image' => [['art' => ['../source-1']]],
    'count above offers' => [['offers' => ['offer-11', 'offer-19'], 'count' => 3]],
    'count four' => [['count' => 4]],
    'backdrop too dark' => [['backdrop' => ['opacity' => 99, 'blur' => 6]]],
    'not a list' => [['art' => ['a' => 'source-1']]],
]);

it('builds a runtime set that clicks through the site CTA and keeps PopUp timing', function () {
    $set = StudioSet::validate(['layouts' => ['split', 'sticky'], 'offers' => ['offer-11', 'offer-19'], 'art' => ['source-1'], 'count' => 2,
        'backdrop' => ['opacity' => 70, 'blur' => 10]]);
    $rotation = StudioSet::rotation($set, 5, false);
    $runtime = $rotation['sets'][0];
    expect($rotation['behaviorRequired'])->toBeFalse()
        ->and($runtime['id'])->toBe(StudioSet::SET_ID)
        ->and($runtime['mode'])->toBe('auto')
        ->and($runtime['destinationPolicy'])->toBe('site')
        ->and($runtime['delay'])->toBe(5)
        ->and($runtime['formats'])->toBe(['popup', 'sticky'])
        ->and($runtime['backdrop'])->toBe(['enabled' => true, 'blockClicks' => true, 'opacity' => 70, 'blur' => 10])
        ->and($runtime['amounts'])->toHaveKey('offer-11')
        ->and($runtime['amounts'])->not->toHaveKey('offer-19')
        ->and($runtime)->not->toHaveKey('destinations');
});
