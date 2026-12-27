<section class="card">
    <h1><?= e(t('writing', 'search_title')) ?></h1>
    <form method="get" action="/search">
        <label for="q"><?= e(t('writing', 'search_label')) ?></label>
        <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="<?= e(t('writing', 'search_placeholder')) ?>" autofocus>
        <button type="submit"><?= e(t('writing', 'search_submit')) ?></button>
    </form>
</section>

<?php if ($searched): ?>
    <section class="card">
        <p class="muted"><?= e(t('writing', 'search_results_count', ['n' => (string)count($results)])) ?>
            <?php if ($limited): ?> <?= e(t('writing', 'search_limit_hint', ['n' => '50'])) ?><?php endif; ?>
        </p>
        <?php if ($results === []): ?>
            <p class="muted"><?= e(t('writing', 'search_no_results')) ?></p>
        <?php else: ?>
            <?php foreach ($results as $r): ?>
                <article class="search-result">
                    <h2><a href="<?= e($r['url']) ?>"><?= e($r['title']) ?></a>
                        <small class="muted"> · <?= e($r['project_title']) ?> · <span class="badge"><?= e($r['type_label']) ?></span></small></h2>
                    <?php if ($r['snippet'] !== ''): ?>
                        <p class="search-snippet"><?= $r['snippet'] /* escaped in SearchController, only <mark> added there */ ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="card">
        <p class="muted"><?= e(t('writing', 'search_empty_hint')) ?></p>
    </section>
<?php endif; ?>
