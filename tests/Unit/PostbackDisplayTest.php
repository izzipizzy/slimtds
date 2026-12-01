<?php

declare(strict_types=1);

use App\Shared\Postback\Display;

test('display masks headers, nested JSON and encoded query secrets while raw values remain available', function (): void {
    expect(Display::values(['Authorization' => ['Bearer xyz'], 'Cookie' => ['sid=123'], 'X-Test' => ['one'], 'nested' => ['api_key' => 'abc']]))
        ->toBe(['Authorization' => '[hidden]', 'Cookie' => '[hidden]', 'X-Test' => ['one'], 'nested' => ['api_key' => '[hidden]']]);
    expect(Display::query('https://example/postback?%74oken=abc&subid=123'))->toBe('https://example/postback?%74oken=[hidden]&subid=123');
    $body = '{"token":"secret","click":"abc"}';
    expect(Display::body($body, 'application/json', false))->not->toContain('secret')->toContain('abc');
    expect(Display::body($body, 'application/json', true))->toBe($body);
    expect(Display::body("\0\xff", 'application/octet-stream', false))->not->toContain('AP8=');
    expect(Display::body("\0\xff", 'application/octet-stream', true))->toBe("[base64]\nAP8=");
});
