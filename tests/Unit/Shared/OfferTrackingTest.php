<?php

declare(strict_types=1);

use App\Engine\Context;
use App\Engine\MacroExpander;
use App\Shared\Tracking\OfferTracking;
use App\Admin\Form\OfferForm;
use App\Shared\Tracking\PostbackTemplates;

test('offer tracking preserves signed query bytes, repeated keys and fragments', function (): void {
    $ctx = new Context('1.1.1.1', 'test', 'seo01', time());
    $ctx->clickId = 'click-123';
    $ctx->landerHost = 'site.example.com';
    $ctx->landerButton = 'a&b=#c';
    $tracking = ['profile' => 'affiliate_control', 'params' => ['extid' => 'click_id', 's1' => 'lander_host', 's2' => 'lander_button']];
    $url = (new MacroExpander())->expandOffer('https://partner.example/?signature=A%2fb+%3D&tag=a&tag=b&s1=explicit#buy', $tracking, $ctx);
    expect($url)->toBe('https://partner.example/?signature=A%2fb+%3D&tag=a&tag=b&s1=explicit&extid=click-123&s2=a%26b%3D%23c#buy');
});

test('tracking templates never change manual offer URLs or duplicate explicit macros', function (): void {
    $ctx = new Context('1.1.1.1', 'test', 'seo01', time());
    $ctx->clickId = 'abc';
    $macros = new MacroExpander();
    expect($macros->expandOffer('https://partner.example/?extid={click_id}', [], $ctx))->toBe('https://partner.example/?extid=abc');
    expect($macros->expandOffer('https://partner.example/?extid={click_id}', ['profile' => 'affiliate_control', 'params' => ['extid' => 'click_id']], $ctx))->toBe('https://partner.example/?extid=abc');
});

test('tracking validates duplicate names, required click and conflicting literal click values', function (): void {
    $form = new OfferForm();
    $data = ['name' => 'Offer', 'url' => 'https://example.com/?extid=wrong', 'currency' => 'USD', 'tracking_profile' => 'affiliate_control', 'tracking_names' => ['extid', 's1'], 'tracking_sources' => ['click_id', 'lander_host']];
    expect($form->validate($data))->toHaveKey('tracking');
    $data['url'] = 'https://example.com/?extid={click_id}';
    expect($form->validate($data))->toBe([]);
    $data['tracking_names'] = ['extid', 'extid'];
    expect($form->validate($data))->toHaveKey('tracking');
    $data['tracking_names'] = ['s1', 's2'];
    $data['tracking_sources'] = ['lander_host', 'lander_button'];
    expect($form->validate($data))->toHaveKey('tracking');
});

test('encoded existing keys are not duplicated and unavailable context is empty', function (): void {
    $ctx = new Context('1.1.1.1', 'test', 'seo01', time());
    $tracking = ['profile' => 'custom', 'params' => ['sub1' => 'lander_host', 'sub2' => 'lander_button']];
    expect((new MacroExpander())->expandOffer('https://example.com/?sub%31=keep#x', $tracking, $ctx))->toBe('https://example.com/?sub%31=keep&sub2=#x');
});

test('Affilka accepts program-specific names and returns click macros without assuming financial fields', function (): void {
    $form = new OfferForm();
    $data = ['name' => 'Affilka', 'url' => 'https://partner.example/?affiliate=123', 'currency' => 'USD', 'tracking_profile' => 'affilka', 'tracking_names' => ['custom_click', 'web_id', 'button'], 'tracking_sources' => ['click_id', 'lander_host', 'lander_button']];
    expect($form->validate($data))->toBe([]);
    $ctx = new Context('1.1.1.1', 'test', 'seo01', time());
    $ctx->clickId = 'click-123';
    $ctx->landerHost = 'site.example.com';
    $ctx->landerButton = 'hero';
    expect((new MacroExpander())->expandOffer($data['url'], $form->extractTracking($data), $ctx))
        ->toBe('https://partner.example/?affiliate=123&custom_click=click-123&web_id=site.example.com&button=hero');
    $postbacks = PostbackTemplates::forProfile('affilka', 'https://tds.example', 'demo');
    expect(array_column($postbacks, 'event'))->toBe(['registration', 'first_deposit', 'deposit']);
    expect($postbacks[0]['url'])->toContain('subid=${click_id}')->not->toContain('request_id=');
    expect($postbacks[1]['url'])->toContain('payout=0')->not->toContain('amount=');
    expect($postbacks[2]['url'])->toContain('request_id=${EVENT_ID_MACRO}');
});
