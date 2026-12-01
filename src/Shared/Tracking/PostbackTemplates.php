<?php

declare(strict_types=1);

namespace App\Shared\Tracking;

final class PostbackTemplates
{
    public const EVENTS = ['conversion', 'registration', 'first_deposit', 'deposit', 'cpa', 'revshare', 'chargeback'];

    /** @return list<array{event:string,trigger:string,url:string}> */
    public static function forProfile(string $profile, string $base, string $token): array
    {
        $prefix = rtrim($base, '/') . '/postback?token=' . rawurlencode($token);
        if ($profile === 'affilka') {
            // Affilka custom dynamic parameters use ${name}. Registration and
            // FTD need only the returned click; repeat deposits need a unique ID.
            return [
                ['event' => 'registration', 'trigger' => 'Registration', 'url' => $prefix . '&subid=${click_id}&event=registration&status=pending&payout=0'],
                ['event' => 'first_deposit', 'trigger' => 'First deposit', 'url' => $prefix . '&subid=${click_id}&event=first_deposit&status=approved&payout=0'],
                ['event' => 'deposit', 'trigger' => 'Any deposit', 'url' => $prefix . '&subid=${click_id}&event=deposit&status=approved&payout=0&request_id=${EVENT_ID_MACRO}'],
            ];
        }
        if ($profile === 'keitaro') {
            return [['event' => 'conversion', 'trigger' => 'keitaro', 'url' => $prefix . '&subid={external_id}&status={status:lead=pending sale=approved rejected=rejected}&payout={revenue:USD}&request_id={tid}']];
        }
        $ac = $profile === 'affiliate_control';
        $id = $ac ? '{extid}' : '{CLICK_ID_MACRO}';
        $request = $ac ? '{requestId}' : '{EVENT_ID_MACRO}';
        $player = $ac ? '{playerId}' : '{PLAYER_ID_MACRO}';
        $reward = $ac ? '{revenue}' : '{REWARD_USD_MACRO}';
        $amount = $ac ? '{depositAmount}' : '{DEPOSIT_USD_MACRO}';
        $out = [];
        foreach (['registration' => 'registration', 'first_deposit' => 'firstDeposit', 'deposit' => 'deposit', 'cpa' => 'CPA', 'revshare' => 'RevShare', 'chargeback' => 'chargeback'] as $event => $trigger) {
            $url = $prefix . '&subid=' . $id . '&event=' . $event . '&status=' . ($event === 'registration' ? 'pending' : 'approved');
            $url .= '&payout=' . (in_array($event, ['cpa', 'revshare', 'chargeback'], true) ? $reward : '0');
            $url .= '&request_id=' . $request . '&player_id=' . $player;
            if (in_array($event, ['first_deposit', 'deposit'], true)) $url .= '&amount=' . $amount . '&amount_currency=USD';
            $out[] = ['event' => $event, 'trigger' => $trigger, 'url' => $url];
        }
        return $out;
    }
}
