<section class="card">
    <p class="muted"><a href="/writing/<?= e($projectId) ?>">&larr; <?= e($projectTitle) ?></a></p>
    <article>
        <h1><?= e($chapter['title'] ?? $chapter['slug']) ?></h1>
        <?php if (!empty($chapter['summary'])): /* prompt 40: synopsis summary renders
               as safe markdown here too (same renderer as the body) - slider stays plain */ ?>
            <div class="content summary-block"><strong><?= e(t('writing', 'summary')) ?>:</strong> <?= markdown_html((string)$chapter['summary']) ?></div>
        <?php endif; ?>
        <?php if (($chapter['image_path'] ?? '') !== '' && ($imageVersion ?? null) !== null): ?>
            <img class="chapter-illustration" src="/writing/<?= e($projectId) ?>/chapters/<?= e($chapter['slug']) ?>/image?v=<?= (int)$imageVersion ?>" alt="<?= e((string)($chapter['title'] ?? $chapter['slug'])) ?>">
        <?php endif; ?>
        <div class="content"><?= $rendered /* already escaped/sanitized by ContentRenderer */ ?></div>
    </article>
    <?php if ($canEdit): ?>
        <p>
            <a class="button" href="/writing/<?= e($projectId) ?>/chapters/<?= e($chapter['slug']) ?>/edit"><?= e(t('writing', 'edit')) ?></a>
            <a class="button" href="/writing/<?= e($projectId) ?>/chapters/<?= e($chapter['slug']) ?>/revisions"><?= e(t('writing', 'history')) ?></a>
            <form class="inline" method="post" action="/writing/<?= e($projectId) ?>/chapters/<?= e($chapter['slug']) ?>/delete" data-confirm="<?= e(t('writing', 'confirm_delete_chapter')) ?>">
                <?= $csrf->field() ?>
                <button type="submit"><?= e(t('core', 'users_delete')) ?></button>
            </form>
        </p>
    <?php endif; ?>
    <?php /* compact recent-revisions list; renders nothing when there are
           no revisions besides the current one */ ?>
    <?php $recentBase = $recentBase ?? ''; $recentRevisions = $recentRevisions ?? []; ?>
    <?php include __DIR__ . '/_recent_revisions.php'; ?>
</section>
