<div class="form-section" data-offer-integration>
    <span class="form-section-label"><?= e(t('offers.integration.title')) ?></span>
    <p class="form-help" style="margin-bottom:16px"><?= e(t('offers.integration.intro')) ?></p>
    <label class="label-uppercase" for="tracking_profile"><?= e(t('offers.integration.profile')) ?></label>
    <select id="tracking_profile" name="tracking_profile" class="input" x-model="profile" @change="chooseProfile()">
        <?php foreach (['manual', 'affilka', 'affiliate_control', 'keitaro', 'custom'] as $key): ?>
        <option value="<?= $key ?>" <?= $profile === $key ? 'selected' : '' ?>><?= e(t('offers.integration.profiles.' . $key)) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (isset($errors['tracking'])): ?><p class="form-error"><?= e(t($errors['tracking'])) ?></p><?php endif; ?>
    <div x-show="profile !== 'manual'" x-cloak>
        <p class="integration-notice" x-show="profile === 'affilka'" style="margin-top:12px"><?= e(t('offers.integration.affilka_parameters_help')) ?></p>
        <p class="form-help" style="margin:12px 0"><?= e(t('offers.integration.parameters_help')) ?></p>
        <div class="integration-param-head"><span><?= e(t('offers.integration.parameter')) ?></span><span><?= e(t('offers.integration.value')) ?></span><span></span></div>
        <template x-for="(row, i) in rows" :key="i">
            <div class="integration-param-row">
                <input class="input" name="tracking_names[]" x-model="row.name" :aria-label="<?= e(json_encode(t('offers.integration.parameter'))) ?>" placeholder="sub1" maxlength="40">
                <select class="input" name="tracking_sources[]" x-model="row.source" :aria-label="<?= e(json_encode(t('offers.integration.value'))) ?>">
                    <option value=""><?= e(t('offers.integration.disabled')) ?></option>
                    <?php foreach (\App\Shared\Tracking\OfferTracking::SOURCES as $source): ?>
                    <option value="<?= $source ?>"><?= e(t('offers.integration.sources.' . $source)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn-ghost" @click="rows.splice(i, 1)" :aria-label="<?= e(json_encode(t('offers.integration.remove'))) ?>">×</button>
            </div>
        </template>
        <button type="button" class="btn-secondary" @click="addRow()" style="margin-top:10px" x-show="rows.length < 30"><?= e(t('offers.integration.add')) ?></button>
        <p class="form-help" style="margin-top:10px"><?= e(t('offers.integration.missing_context')) ?></p>
        <div x-show="conflicts.length" class="integration-notice" style="margin-top:14px">
            <p><?= e(t('offers.integration.conflicts')) ?> <span class="meta-mono" x-text="conflicts.map(row => row.name).join(', ')"></span></p>
            <button type="button" class="btn-secondary" @click="replaceConfigured()" style="margin-top:8px"><?= e(t('offers.integration.replace')) ?></button>
        </div>
        <div class="integration-preview">
            <label class="label-uppercase"><?= e(t('offers.integration.result')) ?></label>
            <textarea class="input" rows="3" readonly :value="templateUrl" data-integration-template></textarea>
            <p class="form-help"><?= e(t('offers.integration.result_help')) ?></p>
            <label class="label-uppercase" style="margin-top:14px;display:block"><?= e(t('offers.integration.example')) ?></label>
            <textarea class="input" rows="3" readonly :value="exampleUrl" data-integration-example></textarea>
            <p class="form-help"><?= e(t('offers.integration.example_help')) ?></p>
        </div>
    </div>
</div>
