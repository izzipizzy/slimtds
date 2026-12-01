<nav class="tabs" style="margin-bottom:20px" aria-label="<?= e(t('conversions.title')) ?>">
    <a class="tab <?= ($postbackTab ?? false) ? '' : 'is-active' ?>" <?= ($postbackTab ?? false) ? '' : 'aria-current="page"' ?> href="<?= e(url('/admin/conversions')) ?>"><?= e(t('conversions.title')) ?></a>
    <a class="tab <?= ($postbackTab ?? false) ? 'is-active' : '' ?>" <?= ($postbackTab ?? false) ? 'aria-current="page"' : '' ?> href="<?= e(url('/admin/conversions/postbacks')) ?>"><?= e(t('postback_logs.title')) ?></a>
</nav>
