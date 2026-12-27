<?php

declare(strict_types=1);

namespace Tests\Core;

use Core\Auth;
use Core\ContentRenderer;
use Core\CoreMigrations;
use Core\Csrf;
use Core\Database;
use Core\Migrator;
use Core\ModuleRegistry;
use Core\Translator;
use Core\User;
use Core\View;
use PHPUnit\Framework\TestCase;
use Writing\ProjectAccess;
use Writing\WritingController;
use Writing\WritingModule;

/**
 * Prompt 41 - topbar redesign: ONE row everywhere, icon navigation, avatar
 * dropdown (admin-gated Users, logout POST), inert search placeholder, active
 * states, "New page" gone from every menu.
 */
final class Topbar41Test extends TestCase
{
    private string $base;
    private bool $translatorWasInitialized = false;
    private Database $db;
    private Auth $auth;
    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        $this->base = dirname(__DIR__);
        $this->translatorWasInitialized = Translator::instance() !== null;
        Translator::init($this->base . '/lang');
        Translator::instance()?->setLang('en');
        $path = sys_get_temp_dir() . '/cb_p41_' . uniqid() . '.sqlite';
        $this->db = new Database($path);
        (new Migrator($this->db))->migrate('core', CoreMigrations::migrations());
        $this->auth = new Auth($this->db);
        $registry = new ModuleRegistry();
        $renderer = new ContentRenderer($this->db, $registry);
        $module = new WritingModule($this->db, new View($this->base), new Csrf($this->db, $this->auth), $renderer);
        $registry->register($module);
        (new Migrator($this->db))->migrate('writing', $module->migrations());
        foreach ([['a1', 'alice', 'admin'], ['u2', 'bob', 'user']] as [$id, $name, $role]) {
            $this->db->run(
                'INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)',
                [$id, $name, password_hash('x1234567', PASSWORD_BCRYPT), $role]
            );
        }
        $this->admin = User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = 'a1'"));
        $this->member = User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = 'u2'"));
        $this->db->run("INSERT INTO projects (id, owner_id, title) VALUES ('p1', 'a1', 'Novel')");
        $_SERVER['REQUEST_URI'] = '/writing';
    }

    protected function tearDown(): void
    {
        unset($this->db, $this->auth, $this->admin, $this->member, $_SERVER['REQUEST_URI']);
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    private function renderDashboard(User $user, string $uri): string
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $writing = new WritingController($this->db, new View($this->base), new Csrf($this->db, $this->auth), new ProjectAccess($this->db), new ContentRenderer($this->db, new ModuleRegistry()));
        return $writing->index($user)->body();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTopbarStructureAdmin(): void
    {
        $body = $this->renderDashboard($this->admin, '/writing');
        // wordmark: exact spelling, links /writing, brand anchor without underline class rules
        $this->assertStringContainsString('<a class="brand" href="/writing">OpenContenBase</a>', $body);
        // icon order left-to-right (user feedback): search, pages, writing, avatar
        $posAvatar = strpos($body, 'topbar-avatar');
        $posPen = strpos($body, 'href="/writing" aria-current');
        $posPages = strpos($body, 'href="/pages"');
        $posSearch = strpos($body, 'id="nav-search"');
        $this->assertTrue($posAvatar !== false && $posPen !== false && $posPages !== false && $posSearch !== false);
        $this->assertTrue($posSearch < $posPages && $posPages < $posPen && $posPen < $posAvatar, 'left-to-right: search < pages < writing < avatar');
        // 3 inline SVG icons, 44px targets via class
        $this->assertSame(3, substr_count($body, '<svg'));
        $this->assertStringContainsString('topbar-icon', $body);
        // avatar dropdown: data-dropdown mechanics + Profile + Users (admin) + logout POST
        $this->assertStringContainsString('data-dropdown', $body);
        $this->assertStringContainsString('aria-haspopup="true"', $body);
        $this->assertStringContainsString('href="/profile"', $body);
        $this->assertStringContainsString('href="/users"', $body, 'admin sees Users in dropdown');
        $this->assertStringContainsString('action="/logout"', $body);
        $this->assertStringContainsString('data-menu-keep', $body);
        // initials circle (no avatar image): first two letters uppercase
        $this->assertStringContainsString('>AL<', $body, 'initials circle for alice');
        // search placeholder inert with hook + title
        $this->assertStringContainsString('<a href="/search" id="nav-search"', $body, 'hook wired to /search (prompt 42)');
        $this->assertStringContainsString('title="Search"', $body);
        // active state: writing highlighted on /writing
        $this->assertStringContainsString('href="/writing" aria-current="page"', $body);
        // no New page anywhere in the menu, no old flat links / separate profile link
        $this->assertStringNotContainsString('/pages/new', $body);
        $this->assertStringNotContainsString('topbar-user', $body);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTopbarStructureMemberHasNoPagesUsers(): void
    {
        $body = $this->renderDashboard($this->member, '/writing/p1');
        $this->assertStringNotContainsString('href="/pages"', $body, 'no pages icon for regular users');
        $this->assertStringNotContainsString('href="/users"', $body, 'no Users item for regular users');
        $this->assertStringContainsString('id="nav-search"', $body, 'search placeholder for everyone');
        $this->assertStringContainsString('>BO<', $body, 'initials circle for bob');
        $this->assertStringContainsString('href="/writing" aria-current="page"', $body, 'writing active on /writing/p1');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testActiveStateMapping(): void
    {
        $body = $this->renderDashboard($this->admin, '/pages');
        $this->assertStringContainsString('href="/pages" aria-current="page"', $body, 'pages active on /pages');
        $this->assertStringNotContainsString('href="/writing" aria-current="page"', $body);
        $body2 = $this->renderDashboard($this->admin, '/profile');
        $this->assertStringContainsString('href="/profile" aria-current="page"', $body2, 'profile active in dropdown on /profile');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testAnonymousTopbar(): void
    {
        $view = new View($this->base);
        $authController = new \Core\AuthController($this->auth, $view, new Csrf($this->db, $this->auth), Translator::instance(), new \Core\LoginThrottler($this->db));
        $body = $authController->showLogin()->body();
        $this->assertStringContainsString('<a class="brand" href="/writing">OpenContenBase</a>', $body);
        $this->assertStringContainsString('href="/login"', $body);
        $this->assertStringNotContainsString('id="nav-search"', $body, 'anonymous: no icon cluster');
        $this->assertStringNotContainsString('topbar-avatar', $body);
    }

    public function testCssJsAndI18nNeedles(): void
    {
        $css = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $this->assertStringContainsString('flex-wrap: nowrap;', $css, 'topbar never wraps');
        $this->assertStringNotContainsString('flex-direction: column; align-items: flex-start;', $css, 'old 480px stacking gone');
        $this->assertStringContainsString('.topbar-label { display: none; }', $css, 'mobile: icons only');
        $this->assertStringContainsString('.topbar-icon[aria-current="page"] { color: var(--accent); background: var(--code-bg); }', $css);
        $this->assertStringContainsString('.brand:hover { text-decoration: none; }', $css);
        $this->assertStringContainsString('min-width: 44px;', $css);
        $this->assertStringContainsString('.topbar-menu .story-menu__entry { justify-content: center; text-align: center; }', $css, 'dropdown entries centered');
        // no inline CSS in the topbar/dropdown markup - everything via master.css
        $layout = (string)file_get_contents($this->base . '/templates/layout.php');
        $this->assertStringNotContainsString('style=', $layout, 'layout.php has zero inline styles');
        $i = strpos($css, ':root');
        $j = strpos($css, '}', $i);
        $outside = substr($css, 0, $i) . substr($css, $j + 1);
        $this->assertSame(0, (int)preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $outside), 'whitelist green');
        $js = (string)file_get_contents($this->base . '/public/assets/js/app.js');
        $this->assertStringContainsString('[data-menu-keep]', $js, 'logout keeps the menu open until the POST fires');
        $sw = (string)file_get_contents($this->base . '/public/sw.js');
        $this->assertMatchesRegularExpression("/const VERSION = 'v(\\d{2,})'/", $sw);
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $src = (string)file_get_contents($this->base . '/lang/' . $code . '/core.php');
            foreach (['nav_search', 'nav_account', 'nav_profile', 'nav_pages', 'nav_users', 'nav_writing', 'nav_sign_in', 'nav_sign_out'] as $key) {
                $this->assertStringContainsString("'" . $key . "'", $src, $code . ' missing ' . $key);
            }
            $this->assertStringNotContainsString("'brand'", $src, $code . ': wordmark is a literal, key removed');
            $this->assertStringNotContainsString("'nav_new_page'", $src, $code . ': New page left every menu, key removed');
        }
        $counts = [];
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $counts[] = preg_match_all("/^\s*'[^']+'\s*=>/m", (string)file_get_contents($this->base . '/lang/' . $code . '/core.php'));
        }
        $this->assertSame([$counts[0], $counts[0], $counts[0], $counts[0]], $counts, 'core parity');
        // Part 4: pages list keeps its create button
        $pagesList = (string)file_get_contents($this->base . '/modules/Pages/templates/index.php');
        $this->assertStringContainsString('/pages/new', $pagesList, 'create affordance lives in the pages list');
        // stable search hook documented in README
        $readme = (string)file_get_contents($this->base . '/README.md');
        $this->assertStringContainsString('nav-search', $readme, 'search hook documented');
    }
}
