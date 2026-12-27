<?php $ta = theme_assets($user ?? null); ?>
<!DOCTYPE html>
<html lang="<?= e(Core\Translator::instance()?->lang() ?? Core\Translator::FALLBACK) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'ContentBase') ?></title>
    <link rel="stylesheet" href="/assets/css/master.css">
    <link rel="stylesheet" href="/assets/css/editor.css">
    <?php if ($ta['themeCss'] !== null): ?>
    <link rel="stylesheet" href="<?= e($ta['themeCss']) ?>?v=<?= (int)filemtime($ta['themeCssAbs']) ?>">
    <?php endif; ?>
    <?php if ($ta['overridesCss'] !== null): ?>
    <link rel="stylesheet" href="<?= e($ta['overridesCss']) ?>?v=<?= (int)filemtime($ta['overridesCssAbs']) ?>">
    <?php endif; ?>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="<?= e($ta['themeColor']) ?>">
    <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
</head>
<body<?= ($bodyClass ?? '') !== '' ? ' class="' . e($bodyClass) . '"' : '' ?> data-session-expired="<?= e(t("core", "session_expired")) ?>" data-update-available="<?= e(t('core', 'update_available')) ?>" data-reload-now="<?= e(t('core', 'reload_now')) ?>">
<header class="topbar">
    <?php
    // prompt 41: active section for aria-current (Writing /writing*, Pages /pages*, Users /users*, Profile /profile*)
    $navPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $navSection = str_starts_with($navPath, '/writing') ? 'writing'
        : (str_starts_with($navPath, '/pages') ? 'pages'
        : (str_starts_with($navPath, '/users') ? 'users'
        : (str_starts_with($navPath, '/search') ? 'search'
        : (str_starts_with($navPath, '/profile') ? 'profile' : ''))));
    $navCurrent = static fn (string $section): string => $navSection === $section ? ' aria-current="page"' : '';
    ?>
    <a class="brand" href="/writing">OpenContenBase</a>
    <nav>
        <?php if (($user ?? null) !== null): /* user feedback: visual order left->right = search, pages, writing, avatar */ ?>
            <a href="/search" id="nav-search" class="topbar-icon"<?= $navCurrent('search') ?> aria-label="<?= e(t('core', 'nav_search')) ?>" title="<?= e(t('core', 'nav_search')) ?>">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
            </a>
            <?php if ($user->isAdmin()): ?>
                <a class="topbar-icon" href="/pages"<?= $navCurrent('pages') ?> aria-label="<?= e(t('core', 'nav_pages')) ?>">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
                    <span class="topbar-label"><?= e(t('core', 'nav_pages')) ?></span>
                </a>
            <?php endif; ?>
            <a class="topbar-icon" href="/writing"<?= $navCurrent('writing') ?> aria-label="<?= e(t('core', 'nav_writing')) ?>">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                <span class="topbar-label"><?= e(t('core', 'nav_writing')) ?></span>
            </a>
            <div class="story-menu-wrap topbar-avatar-wrap">
                <button type="button" class="topbar-avatar" data-dropdown aria-haspopup="true" aria-expanded="false" aria-label="<?= e(t('core', 'nav_account')) ?>">
                    <?php if (($user->avatar() ?? '') !== ''): ?>
                        <?= avatar_tag($user->username(), $user->id(), $user->avatar(), true) ?>
                    <?php else: ?>
                        <span class="avatar avatar-tone-1" aria-hidden="true"><?= e(\Core\Avatar::initialsTwo($user->username())) ?></span>
                    <?php endif; ?>
                </button>
                <div class="story-menu topbar-menu" hidden>
                    <a class="story-menu__entry" href="/profile"<?= $navCurrent('profile') ?>><?= e(t('core', 'nav_profile')) ?></a>
                    <?php if ($user->isAdmin()): ?>
                        <a class="story-menu__entry" href="/users"<?= $navCurrent('users') ?>><?= e(t('core', 'nav_users')) ?></a>
                    <?php endif; ?>
                    <form class="inline" method="post" action="/logout" data-menu-keep>
                        <?= ($csrf ?? null) !== null ? $csrf->field() : '' ?>
                        <button type="submit" class="story-menu__entry story-menu__logout"><?= e(t('core', 'nav_sign_out')) ?></button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <a href="/login"><?= e(t('core', 'nav_sign_in')) ?></a>
        <?php endif; ?>
    </nav>
</header>
<main>
<?= $content ?>
</main>
<script src="/assets/js/app.js" defer></script><script src="/assets/js/editor.js" defer></script><script src="/assets/js/story-slider.js" defer></script>
<?php if ($ta['themeJs'] !== null): ?><script src="<?= e($ta['themeJs']) ?>?v=<?= (int)filemtime($ta['themeJsAbs']) ?>" defer></script><?php endif; ?>
<?php if ($ta['overridesJs'] !== null): ?><script src="<?= e($ta['overridesJs']) ?>?v=<?= (int)filemtime($ta['overridesJsAbs']) ?>" defer></script><?php endif; ?>
</body>
</html>
