<?php
$enabled=($values['plugin_conversion_enabled']??'0')==='1';
$delay=$plugin_draft['plugin_delay']??$values['plugin_conversion_delay']??8;
$behaviorRequired=isset($plugin_draft)?isset($plugin_draft['plugin_behavior_required']):($values['plugin_conversion_behavior_required']??'1')==='1';
$origin=rtrim((string)($_ENV['APP_URL']??''),'/');
?>
<div class="plugin-settings">
<h2><?= e(t('plugins.conversion')) ?></h2>
<p class="plugin-hint"><?= e(t('plugins.summary')) ?></p>
<form method="post" action="<?= e(url('/admin/settings#plugins')) ?>">
<?= csrf_field($csrf_token) ?><input type="hidden" name="section" value="plugins">
<label class="plugin-toggle"><input type="checkbox" name="plugin_conversion_enabled" value="1" <?= $enabled?'checked':'' ?>> <?= e(t('plugins.enable')) ?></label>
<?php if(isset($errors['plugins'])): ?><p role="alert"><?= e($errors['plugins']) ?></p><?php endif; ?>
<label class="plugin-delay" for="plugin-delay"><?= e(t('plugins.delay')) ?><input id="plugin-delay" class="input" type="number" name="plugin_delay" min="1" max="300" required value="<?= e((string)$delay) ?>"></label>
<label class="plugin-toggle"><input type="checkbox" name="plugin_behavior_required" value="1" <?= $behaviorRequired?'checked':'' ?>> <?= e(t('plugins.behavior_required')) ?></label>
<p class="plugin-hint"><?= e(t('plugins.behavior_help')) ?></p>
<p class="plugin-hint"><?= e(t('plugins.pixel_hint')) ?></p>
<button class="btn" type="submit"><?= e(t('plugins.save')) ?></button>
</form>
<?php $studioOn=($values['plugin_offer_studio_enabled']??'0')==='1'; ?>
<h3><?= e(t('plugins.studio_title')) ?></h3>
<p class="plugin-hint"><?= e(t($studioOn?'plugins.studio_on':'plugins.studio_off')) ?></p>
<p><a class="btn" href="<?= e(url('/admin/offer-studio')) ?>"><?= e(t('plugins.studio_edit')) ?></a></p>
<?php if(!$studioOn): ?>
<h3><?= e(t('plugins.ready_popups')) ?></h3>
<iframe src="<?= e(url('/plugins/studio/index.html?tab=rotation&embedded=1')) ?>" title="<?= e(t('plugins.preview_title')) ?>" style="width:100%;height:1200px;border:0;background:transparent" loading="lazy"></iframe>
<?php endif; ?>
<details><summary><?= e(t('plugins.without_pixel')) ?></summary><p class="plugin-hint"><?= e(t('plugins.install_hint')) ?></p><code><?= e('<script defer src="'.$origin.'/plugins.js" data-slim-plugins></script>') ?></code></details>
</div>
<style>.plugin-settings{max-width:760px}.plugin-settings h2{font-size:1.35rem;margin:0 0 12px}.plugin-hint{color:var(--color-muted);font-size:.9rem;line-height:1.6;margin:12px 0 24px}.plugin-delay{display:grid;gap:10px;max-width:260px;font-size:.9rem}.plugin-delay input{min-height:44px}.plugin-toggle{display:flex;align-items:center;gap:12px;min-height:44px;margin-bottom:20px}.plugin-settings form{margin-bottom:24px}.plugin-settings summary{cursor:pointer;min-height:44px;padding-block:12px}.plugin-settings code{overflow-wrap:anywhere;display:block;white-space:pre-wrap}</style>
