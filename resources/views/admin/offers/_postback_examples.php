<div class="form-section" x-show="profile !== 'manual'" x-cloak data-postback-examples>
    <span class="form-section-label"><?= e(t('offers.integration.postbacks')) ?></span>
    <p class="form-help" style="margin-bottom:16px"><?= e(t('offers.integration.postbacks_help')) ?></p>
    <?php if ($offer === null): ?>
    <p class="integration-notice"><?= e(t('offers.integration.save_first')) ?></p>
    <?php else: ?>
    <label class="label-uppercase" for="callback_base"><?= e(t('offers.integration.callback_base')) ?></label>
    <input id="callback_base" class="input" x-model="callbackBase" type="url">
    <p class="form-help"><?= e(t('offers.integration.callback_help')) ?></p>
    <p class="integration-notice" x-show="profile === 'custom'"><?= e(t('offers.integration.custom_help')) ?></p>
    <p class="integration-notice" x-show="profile === 'affilka'"><?= e(t('offers.integration.affilka_postbacks_help')) ?></p>
    <p class="integration-notice" x-show="profile === 'keitaro'"><?= e(t('offers.integration.keitaro_help')) ?></p>
    <div class="integration-event-picker" x-show="profile !== 'keitaro'">
        <label class="label-uppercase" for="postback_event"><?= e(t('offers.integration.event_filter')) ?></label>
        <select id="postback_event" class="input" x-model="selectedEvent">
            <?php foreach (array_slice(\App\Shared\Tracking\PostbackTemplates::EVENTS, 1) as $event): ?>
            <option value="<?= $event ?>" :disabled="!postbacks.some(pb => pb.event === '<?= $event ?>')" x-show="postbacks.some(pb => pb.event === '<?= $event ?>')"><?= e(t('offers.integration.events.' . $event)) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="form-help" style="display:flex;align-items:center;gap:6px;margin-top:10px"><input type="checkbox" x-model="showAllPostbacks"> <?= e(t('offers.integration.show_all')) ?></label>
    </div>
    <template x-for="pb in postbacks" :key="pb.event">
        <div class="integration-postback" :data-postback-event="pb.event" x-show="showAllPostbacks || pb.event === selectedEvent">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
                <strong x-text="<?= e(json_encode(array_combine(\App\Shared\Tracking\PostbackTemplates::EVENTS, array_map(static fn ($event) => t('offers.integration.events.' . $event), \App\Shared\Tracking\PostbackTemplates::EVENTS)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>[pb.event]"></strong>
                <button type="button" class="btn-secondary" @click="copy(pb.url, pb.event)" x-text="copied === pb.event ? <?= e(json_encode(t('offers.integration.copied'))) ?> : <?= e(json_encode(t('offers.integration.copy'))) ?>"></button>
            </div>
            <p class="form-help"><span><?= e(t('offers.integration.trigger')) ?> </span><code x-text="pb.trigger"></code></p>
            <textarea class="input" rows="3" readonly :value="pb.url" :aria-label="pb.event"></textarea>
        </div>
    </template>
    <p class="form-help"><?= e(t('offers.integration.event_help')) ?></p>
    <p class="form-help" x-show="showAllPostbacks || selectedEvent === 'chargeback'"><?= e(t('offers.integration.refund_help')) ?></p>
    <?php endif; ?>
</div>
