<?php
/** @var list<array<string,mixed>> $items */
/** @var array<string,string> $filters */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
$title = t('postback_logs.title'); $count = $total;
require __DIR__ . '/../../_partials/page-header.php';
$postbackTab = true; require __DIR__ . '/_tabs.php';
?>
<p class="meta-mono" style="margin-bottom:20px"><?= e(t('postback_logs.notice')) ?></p>
<form method="get" class="filter-bar">
    <div class="filter-field"><label class="filter-label" for="postback-search"><?= e(t('postback_logs.search')) ?></label><input id="postback-search" class="input-sm" name="q" value="<?= e($filters['q']) ?>" style="width:280px"></div>
    <div class="filter-field"><label class="filter-label" for="postback-outcome"><?= e(t('postback_logs.result')) ?></label><select id="postback-outcome" class="input-sm" name="outcome"><option value=""><?= e(t('postback_logs.all')) ?></option><?php foreach (['accepted','unattributed','updated','duplicate','rejected','error','received'] as $outcome): ?><option value="<?= $outcome ?>" <?= $filters['outcome'] === $outcome ? 'selected' : '' ?>><?= e(t('postback_logs.outcomes.' . $outcome)) ?></option><?php endforeach; ?></select></div>
    <?php if ($filters['conversion_id'] !== ''): ?><input type="hidden" name="conversion_id" value="<?= e($filters['conversion_id']) ?>"><span class="meta-mono"><?= e($filters['conversion_id']) ?></span><?php endif; ?>
    <button class="btn-secondary" type="submit"><?= e(t('conversions.apply')) ?></button><a class="btn-secondary" href="<?= e(url('/admin/conversions/postbacks')) ?>"><?= e(t('postback_logs.reset')) ?></a>
</form>
<?php if (!$items): ?><p style="padding:32px 0;color:var(--color-faint)"><?= e(t('postback_logs.empty')) ?></p><?php else: ?>
<div class="tbl-wrap"><div class="tbl-scroll"><table class="tbl"><thead><tr>
    <?php foreach (['time','method','result','ip','click','event','response'] as $key): ?><th><?= e(t('postback_logs.' . $key)) ?></th><?php endforeach; ?>
</tr></thead><tbody><?php foreach ($items as $r): ?><tr>
<td class="meta-mono" style="white-space:nowrap"><a href="<?= e(url('/admin/conversions/postbacks/' . $r['id'])) ?>"><?= e(substr((string)$r['received_at'], 0, 19)) ?></a></td>
<td class="meta-mono"><?= e((string)$r['method']) ?></td>
<td><span class="badge <?= in_array($r['outcome'], ['error','rejected'], true) ? 'badge-danger' : 'badge-neutral' ?>"><?= e(t('postback_logs.outcomes.' . $r['outcome'])) ?></span></td>
<td class="meta-mono"><?= e((string)$r['source_ip']) ?></td><td class="meta-mono" title="<?= e((string)$r['click_id']) ?>"><?= e(substr((string)($r['click_id'] ?? '—'), 0, 12)) ?></td>
<td><?= e((string)($r['event_type'] ?? '—')) ?><div class="meta-mono"><?= e((string)$r['request_id']) ?></div></td>
<td class="meta-mono"><?= e((string)($r['response_status'] ?? '—')) ?> · <?= e((string)($r['duration_ms'] ?? '—')) ?> ms</td>
</tr><?php endforeach; ?></tbody></table></div></div>
<?php $baseUrl = '/admin/conversions/postbacks'; $extraQuery = array_filter($filters, static fn ($v) => $v !== ''); require __DIR__ . '/../../_partials/pagination.php'; ?>
<?php endif; ?>
