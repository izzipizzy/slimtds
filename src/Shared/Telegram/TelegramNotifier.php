<?php

declare(strict_types=1);

namespace App\Shared\Telegram;

/**
 * Fire-and-forget Telegram Bot API notifier.
 * Never throws — failures are silently logged via error_log().
 *
 * TELEGRAM_CHAT_ID may hold several chats separated by commas, semicolons or
 * whitespace: every message goes to each of them. One unreachable chat (the
 * recipient never pressed Start, a mistyped id) does not stop the others.
 */
final class TelegramNotifier
{
    /** @var list<string> */
    private readonly array $chatIds;

    /** @var \Closure(string, array<string, string>): array<string, string|false> */
    private readonly \Closure $transport;

    /**
     * @param (\Closure(string, array<string, string>): array<string, string|false>)|null $transport
     *        POSTs every JSON payload (keyed by chat id) to the URL and returns
     *        the response bodies under the same keys, false for a failed
     *        request. Defaults to parallel cURL; replaceable so tests stay offline.
     */
    public function __construct(
        private readonly ?string $token,
        ?string $chatId,
        ?\Closure $transport = null,
    ) {
        $this->chatIds = self::parseChatIds($chatId);
        $this->transport = $transport ?? self::curlPostAll(...);
    }

    public function isConfigured(): bool
    {
        return $this->token !== null
            && $this->token !== ''
            && $this->chatIds !== [];
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return $this->chatIds;
    }

    /**
     * Send a message to every configured chat.
     * Returns true only when all of them accepted it (never throws).
     */
    public function send(string $text, ?string $parseMode = 'HTML'): bool
    {
        $results = $this->sendEach($text, $parseMode);
        return $results !== [] && !in_array(false, $results, true);
    }

    /**
     * Send a message to every configured chat and report each delivery.
     *
     * @return array<string, bool> chat id => accepted by Telegram
     */
    public function sendEach(string $text, ?string $parseMode = 'HTML'): array
    {
        if (!$this->isConfigured()) {
            return [];
        }

        $url = sprintf(
            'https://api.telegram.org/bot%s/sendMessage',
            rawurlencode((string)$this->token),
        );

        $payloads = [];
        foreach ($this->chatIds as $chatId) {
            $payloads[$chatId] = json_encode([
                'chat_id'    => $chatId,
                'text'       => $text,
                'parse_mode' => $parseMode,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        // One round of requests for all chats: callers sit inside a visitor
        // redirect or a partner postback, so recipients must not add up.
        $bodies = ($this->transport)($url, $payloads);

        $results = [];
        foreach ($this->chatIds as $chatId) {
            $body = $bodies[$chatId] ?? false;
            if ($body === false) {
                $results[$chatId] = false;
                continue;
            }

            $decoded = json_decode($body, true);
            if (!is_array($decoded) || empty($decoded['ok'])) {
                error_log(sprintf('TelegramNotifier: API error for chat %s: %s', $chatId, $body));
                $results[$chatId] = false;
                continue;
            }

            $results[$chatId] = true;
        }

        return $results;
    }

    /**
     * @return list<string>
     */
    private static function parseChatIds(?string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', (string)$raw, -1, PREG_SPLIT_NO_EMPTY);
        return $parts === false ? [] : array_values(array_unique($parts));
    }

    /**
     * @param array<string, string> $payloads chat id => JSON body
     * @return array<string, string|false> chat id => response body, false on a transport error
     */
    private static function curlPostAll(string $url, array $payloads): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $bodies = [];

        foreach ($payloads as $chatId => $payload) {
            $ch = curl_init($url);
            if ($ch === false) {
                error_log('TelegramNotifier: curl_init failed');
                $bodies[$chatId] = false;
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$chatId] = $ch;
        }

        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0 && curl_multi_select($multi, 1.0) === -1) {
                usleep(10_000);
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($handles as $chatId => $ch) {
            $errno = curl_errno($ch);
            $body  = curl_multi_getcontent($ch);
            if ($errno !== 0 || !is_string($body)) {
                error_log(sprintf('TelegramNotifier: cURL error %d for chat %s', $errno, $chatId));
                $bodies[$chatId] = false;
            } else {
                $bodies[$chatId] = $body;
            }
            curl_multi_remove_handle($multi, $ch);
        }
        curl_multi_close($multi);

        return $bodies;
    }
}
