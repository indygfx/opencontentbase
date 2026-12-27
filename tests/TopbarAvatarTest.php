<?php

declare(strict_types=1);

namespace Tests\Core;

use Core\Auth;
use Core\Avatar;
use Core\CoreMigrations;
use Core\Csrf;
use Core\Database;
use Core\Migrator;
use Core\Translator;
use Core\User;
use Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Prompt 25: the logged-in user's avatar sits in the topbar next to the
 * username/profile link, via the shared avatar_tag() single source (image when
 * uploaded, initials circle otherwise). Decorative: alt=""/aria-hidden, no own
 * click target, hidden below 480px so the wrapped topbar is not squeezed.
 * Guests see no avatar.
 */
final class TopbarAvatarTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private string $base;
    private string $tmpBase;
    private bool $translatorWasInitialized = false;
    private Database $db;
    private Auth $auth;
    private User $user;

    protected function setUp(): void
    {
        $this->base = dirname(__DIR__);
        $this->tmpBase = sys_get_temp_dir() . '/cb_topbar_' . uniqid();
        mkdir($this->tmpBase . '/data', 0775, true);
        Avatar::$basePathOverride = $this->tmpBase;
        $this->translatorWasInitialized = Translator::instance() !== null;
        Translator::init($this->base . '/lang');
        Translator::instance()?->setLang('en');
        $this->db = new Database($this->tmpBase . '/data/contentbase.sqlite');
        (new Migrator($this->db))->migrate('core', CoreMigrations::migrations());
        $this->auth = new Auth($this->db);
        $this->db->run(
            'INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)',
            ['u1', 'alice', password_hash('x1234567', PASSWORD_BCRYPT), 'user']
        );
        $this->user = User::fromRow($this->db->one(
            'SELECT id, username, role, language, theme, avatar FROM users WHERE id = ?',
            ['u1']
        ));
    }

    protected function tearDown(): void
    {
        Avatar::$basePathOverride = null;
        unset($this->db, $this->auth, $this->user);
        foreach (glob($this->tmpBase . '/data/avatars/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->tmpBase . '/data/avatars');
        @unlink($this->tmpBase . '/data/contentbase.sqlite');
        @rmdir($this->tmpBase . '/data');
        @rmdir($this->tmpBase);
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    private function renderLayout(?User $user): string
    {
        return (new View($this->base))->render('templates/layout.php', [
            'title' => 'T',
            'user' => $user,
            'csrf' => new Csrf($this->db, $this->auth),
            'content' => '<p>x</p>',
        ]);
    }

    private function topbar(string $html): string
    {
        $start = strpos($html, '<header class="topbar">');
        $end = strpos($html, '</header>');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        return substr($html, $start, $end - $start);
    }

    public function testGuestSeesNoAvatarInTopbar(): void
    {
        $topbar = $this->topbar($this->renderLayout(null));
        $this->assertStringNotContainsString('avatar', $topbar);
    }

    public function testLoggedInUserWithoutAvatarGetsInitialsCircleBeforeUsernameLink(): void
    {
        $topbar = $this->topbar($this->renderLayout($this->user));
        // decorative initials circle inside the profile link, before the username text
        // prompt 41: initials circle sits inside the avatar dropdown button (first TWO letters)
        $this->assertMatchesRegularExpression(
            '/<button type="button" class="topbar-avatar"[^>]*>\s*<span class="avatar avatar-tone-\d+" aria-hidden="true">AL<\/span>\s*<\/button>/',
            $topbar
        );
    }

    public function testLoggedInUserWithAvatarGetsDecorativeImgWithCacheBuster(): void
    {
        mkdir($this->tmpBase . '/data/avatars', 0775, true);
        file_put_contents($this->tmpBase . '/data/avatars/u1.png', base64_decode(self::PNG));
        $this->db->run("UPDATE users SET avatar = 'u1.png' WHERE id = 'u1'");
        $user = User::fromRow($this->db->one('SELECT id, username, role, language, theme, avatar FROM users WHERE id = ?', ['u1']));
        $topbar = $this->topbar($this->renderLayout($user));
        // prompt 41: avatar image inside the dropdown button
        $this->assertMatchesRegularExpression(
            '/<button type="button" class="topbar-avatar"[^>]*>\s*<img class="avatar avatar-img" src="\/avatars\/u1\?v=\d+" alt="" aria-hidden="true" loading="lazy">\s*<\/button>/',
            $topbar,
            'uploaded avatar renders as decorative img inside the avatar button'
        );
    }

    public function testOneRowTopbarBelow480pxAndTargetsIntact(): void
    {
        // prompt 41: the topbar is ONE row on phones now - no stacking, labels hidden, avatar stays
        $css = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $phone = substr($css, (int)strpos($css, '@media (max-width: 480px)'));
        $this->assertStringContainsString('.topbar-label { display: none; }', $phone, 'mobile: icons only');
        $this->assertStringNotContainsString('flex-direction: column; align-items: flex-start;', $phone, 'no stacking anymore');
        $this->assertStringContainsString('flex-wrap: nowrap;', $css, 'topbar never wraps');
        $this->assertMatchesRegularExpression('/\.topbar nav a \{[^}]*min-height: 44px;/', $css);
        $this->assertStringContainsString('.topbar-icon { display: inline-flex; align-items: center; justify-content: center; gap: 0.35rem; min-width: 44px; min-height: 44px;', $css);
    }
}
