<?php

declare(strict_types=1);

use App\Shared\Telegram\TelegramNotifier;

/**
 * Builds a notifier whose HTTP layer is replaced by a recorder.
 * $refused — chat ids Telegram answers "not ok" for.
 *
 * @param list<string> $refused
 * @return array{0: TelegramNotifier, 1: ArrayObject<int, array{url: string, payload: array<string, mixed>}>}
 */
function recordingNotifier(?string $token, ?string $chatId, array $refused = []): array
{
    $calls = new ArrayObject();
    $transport = static function (string $url, array $payloads) use ($calls, $refused): array {
        $bodies = [];
        foreach ($payloads as $chatId => $payload) {
            $decoded = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
            $calls->append(['url' => $url, 'payload' => $decoded]);
            $bodies[$chatId] = in_array((string)$decoded['chat_id'], $refused, true)
                ? '{"ok":false,"error_code":403,"description":"Forbidden: bot was blocked by the user"}'
                : '{"ok":true}';
        }
        return $bodies;
    };
    return [new TelegramNotifier($token, $chatId, $transport), $calls];
}

test('a single chat id still gets exactly one message', function (): void {
    [$tg, $calls] = recordingNotifier('123:abc', '100000001');

    expect($tg->send('hello'))->toBeTrue();
    expect($calls)->toHaveCount(1);
    expect($calls[0]['payload'])->toBe(['chat_id' => '100000001', 'text' => 'hello', 'parse_mode' => 'HTML']);
    expect($calls[0]['url'])->toBe('https://api.telegram.org/bot123%3Aabc/sendMessage');
});

test('every chat in a comma separated list gets the message', function (): void {
    [$tg, $calls] = recordingNotifier('123:abc', '100000001,100000002,-1001234567890');

    expect($tg->send('conversion'))->toBeTrue();
    expect(array_map(static fn (array $c): string => $c['payload']['chat_id'], $calls->getArrayCopy()))
        ->toBe(['100000001', '100000002', '-1001234567890']);
    expect(array_unique(array_map(static fn (array $c): string => $c['payload']['text'], $calls->getArrayCopy())))
        ->toBe(['conversion']);
});

test('spaces, semicolons, new lines and repeated ids are tolerated', function (): void {
    [$tg, $calls] = recordingNotifier('123:abc', " 100000001 ;100000002,\n100000001 , ");

    expect($tg->recipients())->toBe(['100000001', '100000002']);
    $tg->send('once each');
    expect($calls)->toHaveCount(2);
});

test('one unreachable chat does not stop delivery to the others', function (): void {
    [$tg, $calls] = recordingNotifier('123:abc', '111,222,333', refused: ['222']);

    expect($tg->sendEach('digest'))->toBe(['111' => true, '222' => false, '333' => true]);
    expect($calls)->toHaveCount(3);
});

test('send reports failure when any chat was refused', function (): void {
    [$tg] = recordingNotifier('123:abc', '111,222', refused: ['222']);

    expect($tg->send('digest'))->toBeFalse();
});

test('a transport failure for one chat counts as not delivered for that chat only', function (): void {
    $transport = static fn (string $url, array $payloads): array => ['111' => false, '222' => '{"ok":true}'];
    $tg = new TelegramNotifier('123:abc', '111,222', $transport);

    expect($tg->sendEach('x'))->toBe(['111' => false, '222' => true]);
});

test('all chats go out in a single round, not one request after another', function (): void {
    $rounds = [];
    $transport = static function (string $url, array $payloads) use (&$rounds): array {
        $rounds[] = array_map('strval', array_keys($payloads));
        return array_map(static fn (): string => '{"ok":true}', $payloads);
    };
    $tg = new TelegramNotifier('123:abc', '111,222,333', $transport);

    $tg->send('x');
    expect($rounds)->toBe([['111', '222', '333']]);
});

test('a chat the transport did not answer for is reported as not delivered', function (): void {
    $transport = static fn (string $url, array $payloads): array => ['111' => '{"ok":true}'];
    $tg = new TelegramNotifier('123:abc', '111,222', $transport);

    expect($tg->sendEach('x'))->toBe(['111' => true, '222' => false]);
});

test('without a chat id nothing is sent', function (?string $chatId): void {
    [$tg, $calls] = recordingNotifier('123:abc', $chatId);

    expect($tg->isConfigured())->toBeFalse();
    expect($tg->recipients())->toBe([]);
    expect($tg->send('x'))->toBeFalse();
    expect($tg->sendEach('x'))->toBe([]);
    expect($calls)->toHaveCount(0);
})->with([null, '', '   ', ' , ; ']);

test('without a token nothing is sent', function (?string $token): void {
    [$tg, $calls] = recordingNotifier($token, '111,222');

    expect($tg->isConfigured())->toBeFalse();
    expect($tg->send('x'))->toBeFalse();
    expect($calls)->toHaveCount(0);
})->with([null, '']);
