<?php
/** @var array<string,mixed> $item */
/** @var bool $reveal */
$title = t('postback_logs.detail'); require __DIR__ . '/../../_partials/page-header.php';
$postbackTab = true; require __DIR__ . '/_tabs.php';
?>
<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:24px">
<a class="btn-secondary" href="<?= e(url('/admin/conversions/postbacks')) ?>"><?= e(t('postback_logs.back')) ?></a>
<a class="btn-secondary" href="<?= e(url('/admin/conversions/postbacks/' . $item['id'] . ($reveal ? '' : '?reveal=1'))) ?>"><?= e(t($reveal ? 'postback_logs.hide' : 'postback_logs.reveal')) ?></a>
<?php if ($item['conversion_id']): ?><a class="btn-secondary" href="<?= e(url('/admin/conversions/postbacks?conversion_id=' . $item['conversion_id'])) ?>"><?= e(t('postback_logs.related')) ?></a><?php endif; ?>
</div>
<div class="tbl-wrap" style="margin-bottom:24px"><table class="tbl"><tbody>
<?php foreach (['received_at','method','protocol','source_ip','peer_ip','response_status','duration_ms','outcome','click_id','event_type','request_id','conversion_id','campaign_name','offer_name','request_bytes','response_bytes','request_sha256'] as $key): ?>
<tr><th style="width:220px"><?= e(t('postback_logs.fields.' . $key)) ?></th><td class="meta-mono" style="overflow-wrap:anywhere"><?= e($key === 'outcome' ? t('postback_logs.outcomes.' . $item[$key]) : (string)($item[$key] ?? '—')) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php foreach (['uri','headers','network','request_display','response_headers','response_display'] as $key): ?>
<section style="margin-bottom:24px"><h2 style="font-size:1rem;margin-bottom:10px"><?= e(t('postback_logs.fields.' . $key)) ?></h2>
<?php if (($key === 'request_display' && $item['request_truncated']) || ($key === 'response_display' && $item['response_truncated'])): ?><p><?= e(t('postback_logs.truncated')) ?></p><?php endif; ?>
<pre style="font-family:var(--font-mono);font-size:0.8rem;white-space:pre-wrap;overflow-wrap:anywhere;background:var(--color-surface);border:1px solid var(--color-border);border-radius:8px;padding:16px;max-height:500px;overflow:auto"><?= e((string)($item[$key] ?? '')) ?></pre></section>
<?php endforeach; ?>
