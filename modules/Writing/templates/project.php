<?php
/**
 * @param array{ratio: float, actual: int, target: int, done: bool} $entry
 */
function progressBar(string $section, array $entry, string $label): string
{
    $percent = (int)round($entry['ratio'] * 100);
    $class = $entry['done'] ? ' is-done' : ($entry['ratio'] > 0.0 ? ' is-partial' : '');
    return '<div class="progress" data-section="' . e($section) . '">'
        . '<div class="progress-track"><div class="progress-bar' . $class . '" style="width: ' . $percent . '%"></div></div>'
        . '<span class="progress-label">' . e($label) . '</span>'
        . '</div>';
}
?>
<section class="card">
    <p class="muted"><a href="/writing">&larr; <?= e(t('writing', 'all_stories')) ?></a></p>
    <div class="story-header">
        <h1><?= e($project['title']) ?></h1>
        <?php if (($members ?? []) !== []): ?>
            <?php $stackMembers = $members; $stackHref = $isOwner ? '/writing/' . $project['id'] . '/setup' : null; include __DIR__ . '/_avatar_stack.php'; ?>
        <?php endif; ?>
        <div class="story-menu-wrap">
            <button type="button" class="story-menu-btn" data-dropdown aria-haspopup="true" aria-expanded="false" aria-label="<?= e(t('writing', 'story_actions')) ?>">&#9776;</button>
            <div class="story-menu" hidden>
                <a class="story-menu__entry" href="/writing/<?= e($project['id']) ?>/graph"><?= e(t('writing', 'graph_open')) ?></a>
                <a class="story-menu__entry" href="/writing/<?= e($project['id']) ?>/export"><?= e(t('writing', 'export_story')) ?></a>
                <?php if ($isOwner): ?>
                <a class="story-menu__entry" href="/writing/<?= e($project['id']) ?>/setup"><?= e(t('writing', 'novel_setup')) ?></a>
                <?php endif; ?>
                <div class="story-menu__entry story-menu__switch" hidden
                    data-project="<?= e($project['id']) ?>"
                    data-msg-success="<?= e(t('writing', 'offline_success')) ?>"
                    data-msg-failed="<?= e(t('writing', 'offline_failed')) ?>"
                    data-label-busy="<?= e(t('writing', 'offline_busy')) ?>">
                    <label for="offline-switch-<?= e($project['id']) ?>"><?= e(t('writing', 'offline_story_toggle')) ?></label>
                    <input type="checkbox" role="switch" id="offline-switch-<?= e($project['id']) ?>" class="offline-switch">
                </div>
            </div>
        </div>
    </div>
    <?php if ((string)($project['cover'] ?? '') !== ''): ?>
        <p><img class="cover-preview" src="/writing/<?= e($project['id']) ?>/cover" alt="<?= e(t('writing', 'cover_alt', ['title' => (string)$project['title']])) ?>"></p>
    <?php endif; ?>
    <div class="progress progress--overall" data-section="overall">
        <div class="progress-track"><div class="progress-bar<?= $overall >= 1.0 ? ' is-done' : ' is-partial' ?>" style="width: <?= (int)round($overall * 100) ?>%"></div></div>
        <span class="progress-label"><?= number_format($overall * 100) ?>% <?= e(t('writing', 'overall')) ?></span>
    </div>
    <?php if (!empty($importSuccess)): ?>
        <p class="success"><?= e($importSuccess) ?></p>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endif; ?>

    <h2><?= e(t('writing', 'idea')) ?></h2>
    <p class="muted"><?= $progress['idea']['done'] ? '&#10003; ' . e(t('writing', 'set')) : '&mdash; ' . e(t('writing', 'missing')) ?></p>
    <p class="muted"><?= e(t('writing', 'idea_hint')) ?></p>
    <?php if ((string)$project['idea'] !== ''): ?>
        <?= read_more_block((string)$project['idea'], 0) ?>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'not_written_yet')) ?></p>
    <?php endif; ?>
    <?php if ($isOwner): ?>
        <p><a href="/writing/<?= e($project['id']) ?>/outline/idea"><?= e(t('writing', 'edit')) ?></a></p>
    <?php endif; ?>

    <h2><?= e(t('writing', 'blurb')) ?></h2>
    <?= progressBar('blurb', $progress['blurb'], number_format($progress['blurb']['actual']) . ' / ' . number_format($progress['blurb']['target']) . ' ' . t('writing', 'words')) ?>
    <p class="muted"><?= e(t('writing', 'blurb_hint')) ?></p>
    <?php if ((string)$project['blurb'] !== ''): ?>
        <?= read_more_block((string)$project['blurb'], (int)$progress['blurb']['target']) ?>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'not_written_yet')) ?></p>
    <?php endif; ?>
    <?php if ($isOwner): ?>
        <p><a href="/writing/<?= e($project['id']) ?>/outline/blurb"><?= e(t('writing', 'edit')) ?></a></p>
    <?php endif; ?>


    <h2><?= e(t('writing', 'synopsis_long')) ?></h2>
    <?= progressBar('synopsis', $progress['synopsis'], number_format($progress['synopsis']['actual']) . ' / ' . number_format($progress['synopsis']['target']) . ' ' . t('writing', 'words')) ?>
    <p class="muted"><?= e(t('writing', 'synopsis_long_hint')) ?></p>
    <?php if ((string)$project['synopsis_long'] !== ''): ?>
        <?= read_more_block((string)$project['synopsis_long'], (int)$progress['synopsis']['target']) ?>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'not_written_yet')) ?></p>
    <?php endif; ?>
    <?php if ($isOwner): ?>
        <p><a href="/writing/<?= e($project['id']) ?>/outline/synopsis_long"><?= e(t('writing', 'edit')) ?></a></p>
    <?php endif; ?>



    <h2><?= e(t('writing', 'chapter_outlines')) ?></h2>
    <?= progressBar('outlines', $progress['outlines'], $progress['outlines']['actual'] . ' / ' . $progress['outlines']['target'] . ' ' . t('writing', 'chapters')) ?>
    <p class="muted"><?= e(t('writing', 'chapter_outlines_hint')) ?></p>
    <?php if ($synopses !== []): ?>
        <div class="table-scroll"><table data-reorder-list data-reorder-url="/writing/<?= e($project['id']) ?>/synopses/reorder" data-msg-failed="<?= e(t('writing', 'reorder_failed')) ?>">
            <tr><th></th><th>#</th><th><?= e(t('writing', 'outline')) ?></th><th><?= e(t('writing', 'summary')) ?></th><th><?= e(t('writing', 'prose')) ?></th><th></th></tr>
            <?php foreach ($synopses as $i => $s): ?>
                <tr data-id="<?= e($s['id']) ?>">
                    <td class="reorder-controls"><?php if ($isOwner): /* prompt 37: arrows are THE sorting
                           interface (hold-to-repeat + top/bottom); DnD removed after device testing */ ?>
                        <button type="button" class="reorder-btn" data-move="up" aria-label="<?= e(t('writing', 'move_up')) ?>">&uarr;</button>
                        <button type="button" class="reorder-btn" data-move="down" aria-label="<?= e(t('writing', 'move_down')) ?>">&darr;</button>
                        <button type="button" class="reorder-btn" data-move="top" aria-label="<?= e(t('writing', 'move_to_top')) ?>">&#x2912;</button>
                        <button type="button" class="reorder-btn" data-move="bottom" aria-label="<?= e(t('writing', 'move_to_bottom')) ?>">&#x2913;</button>
                    <?php endif; ?></td>
                    <td><?= $i + 1 ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/synopses/<?= e($s['slug']) ?>"><?= e($s['title']) ?></a></td>
                    <td class="muted"><?= e(mb_strimwidth((string)$s['summary_text'], 0, 80, '…')) ?></td>
                    <td><?= $s['chapter_slug'] !== null
                        ? '<a href="/writing/' . e($project['id']) . '/chapters/' . e($s['chapter_slug']) . '">' . e(t('writing', 'written')) . '</a>'
                        : '<span class="muted">' . e(t('writing', 'open')) . '</span>' ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/synopses/<?= e($s['slug']) ?>/edit"><?= e(t('writing', 'edit')) ?></a></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'no_outlines_yet')) ?></p>
    <?php endif; ?>
    <p><a class="button" href="/writing/<?= e($project['id']) ?>/synopses/new"><?= e(t('writing', 'new_chapter_outline')) ?></a></p>

    <h2><?= e(t('writing', 'characters_header')) ?></h2>
    <?= progressBar('characters', $progress['characters'], $progress['characters']['actual'] . ' / ' . $progress['characters']['target'] . ' ' . t('writing', 'characters')) ?>
    <p class="muted"><?= e(t('writing', 'characters_hint')) ?></p>
    <?php if ($characters !== []): ?>
        <div class="table-scroll"><table>
            <tr><th><?= e(t('writing', 'name')) ?></th><th><?= e(t('pages', 'table_slug')) ?></th><th></th></tr>
            <?php foreach ($characters as $ch): ?>
                <tr>
                    <td><a href="/writing/<?= e($project['id']) ?>/characters/<?= e($ch['slug']) ?>"><?= e($ch['title']) ?></a></td>
                    <td class="muted"><?= e($ch['slug']) ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/characters/<?= e($ch['slug']) ?>"><?= e(t('writing', 'open')) ?></a></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'no_characters_yet')) ?></p>
    <?php endif; ?>
    <p><a class="button" href="/writing/<?= e($project['id']) ?>/characters/new"><?= e(t('writing', 'new_character')) ?></a></p>

    <h2><?= e(t('writing', 'relationship_web')) ?></h2>
    <?= progressBar('relations', $progress['relations'], $progress['relations']['actual'] . ' / ' . $progress['relations']['target'] . ' ' . t('writing', 'relations')) ?>
    <p class="muted"><?= e(t('writing', 'relationship_web_hint')) ?></p>
    <?php if ($relations !== []): ?>
        <div class="table-scroll"><table>
            <tr><th><?= e(t('writing', 'from')) ?></th><th><?= e(t('writing', 'kind')) ?></th><th><?= e(t('writing', 'to')) ?></th><th><?= e(t('writing', 'conflict')) ?></th><th></th></tr>
            <?php foreach ($relations as $r): ?>
                <tr>
                    <td><a href="/writing/<?= e($project['id']) ?>/characters/<?= e($r['from_slug'] ?? '') ?>"><?= e($r['from_title']) ?></a></td>
                    <td><?= e($r['kind']) ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/characters/<?= e($r['to_slug'] ?? '') ?>"><?= e($r['to_title']) ?></a></td>
                    <td class="muted"><?= e($r['description']) ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/relations/<?= e($r['id']) ?>/edit"><?= e(t('writing', 'edit')) ?></a></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'no_relationships_yet')) ?></p>
    <?php endif; ?>
    <p><a class="button" href="/writing/<?= e($project['id']) ?>/relations/new"><?= e(t('writing', 'new_relationship')) ?></a></p>

    <h2><?= e(t('writing', 'backgrounds_header')) ?></h2>
    <?= progressBar('backgrounds', $progress['backgrounds'], $progress['backgrounds']['actual'] . ' / ' . $progress['backgrounds']['target'] . ' ' . t('writing', 'backgrounds')) ?>
    <p class="muted"><?= e(t('writing', 'backgrounds_hint')) ?></p>
    <?php if ($backgrounds !== []): ?>
        <div class="table-scroll"><table>
            <tr><th><?= e(t('pages', 'table_title')) ?></th><th><?= e(t('pages', 'table_slug')) ?></th><th></th></tr>
            <?php foreach ($backgrounds as $b): ?>
                <tr>
                    <td><a href="/writing/<?= e($project['id']) ?>/backgrounds/<?= e($b['slug']) ?>"><?= e($b['title']) ?></a></td>
                    <td class="muted"><?= e($b['slug']) ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/backgrounds/<?= e($b['slug']) ?>"><?= e(t('writing', 'open')) ?></a></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'no_backgrounds_yet')) ?></p>
    <?php endif; ?>
    <p><a class="button" href="/writing/<?= e($project['id']) ?>/backgrounds/new"><?= e(t('writing', 'new_background')) ?></a></p>

    <h2><?= e(t('writing', 'written_chapters')) ?></h2>
    <?= progressBar('chapters', $progress['chapters'], number_format($progress['chapters']['actual']) . ' / ' . number_format($progress['chapters']['target']) . ' ' . t('writing', 'words')) ?>
    <p class="muted"><?= e(t('writing', 'written_chapters_hint')) ?></p>
    <?php if ($chapters !== []): ?>
        <div class="table-scroll"><table data-reorder-list data-reorder-url="/writing/<?= e($project['id']) ?>/chapters/reorder" data-msg-failed="<?= e(t('writing', 'reorder_failed')) ?>">
            <tr><th></th><th>#</th><th><?= e(t('writing', 'chapter')) ?></th><th></th></tr>
            <?php foreach ($chapters as $i => $ch): ?>
                <tr data-id="<?= e($ch['id']) ?>">
                    <td class="reorder-controls"><?php if ($isOwner): /* prompt 37: arrows are THE sorting
                           interface (hold-to-repeat + top/bottom); DnD removed after device testing */ ?>
                        <button type="button" class="reorder-btn" data-move="up" aria-label="<?= e(t('writing', 'move_up')) ?>">&uarr;</button>
                        <button type="button" class="reorder-btn" data-move="down" aria-label="<?= e(t('writing', 'move_down')) ?>">&darr;</button>
                        <button type="button" class="reorder-btn" data-move="top" aria-label="<?= e(t('writing', 'move_to_top')) ?>">&#x2912;</button>
                        <button type="button" class="reorder-btn" data-move="bottom" aria-label="<?= e(t('writing', 'move_to_bottom')) ?>">&#x2913;</button>
                    <?php endif; ?></td>
                    <td><?= $i + 1 ?></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/chapters/<?= e($ch['slug']) ?>"><?= e($ch['title']) ?></a></td>
                    <td><a href="/writing/<?= e($project['id']) ?>/chapters/<?= e($ch['slug']) ?>/edit"><?= e(t('writing', 'open')) ?></a></td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?>
        <p class="muted"><?= e(t('writing', 'no_written_chapters_yet')) ?></p>
    <?php endif; ?>
    <p><a class="button" href="/writing/<?= e($project['id']) ?>/chapters/new"><?= e(t('writing', 'new_chapter')) ?></a></p>

    <?php if (!$isOwner): ?>
        <p class="muted"><?= e(t('writing', 'shared_note', ['owner' => (string)($project['owner_name'] ?? '')])) ?></p>
    <?php endif; ?>
</section>
