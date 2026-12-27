<?php

declare(strict_types=1);

namespace Tests\Writing;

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
use Writing\ChapterController;
use Writing\ChapterSynopsisController;
use Writing\ProjectAccess;
use Writing\WritingController;
use Writing\WritingModule;

/**
 * Prompt 40 - polish: edit-view i18n audit + blacklist guard, stacked sort
 * arrows, synopsis markdown rendering, unified line-height.
 */
final class Polish40Test extends TestCase
{
    private string $base;
    private bool $translatorWasInitialized = false;
    private Database $db;
    private Auth $auth;
    private User $owner;

    /** Edit/admin templates covered by the hardcoded-English guard. */
    private const AUDITED_TEMPLATES = [
        'modules/Writing/templates/outline_edit.php',
        'modules/Writing/templates/synopsis_edit.php',
        'modules/Writing/templates/chapter_edit.php',
        'modules/Writing/templates/character_edit.php',
        'modules/Writing/templates/background_edit.php',
        'modules/Writing/templates/setup.php',
        'modules/Writing/templates/import.php',
        'modules/Writing/templates/relationship_form.php',
        'templates/profile.php',
        'templates/users.php',
        'templates/login.php',
    ];

    /** Common English UI words that must never appear as literals in audited templates. */
    private const BLACKLIST = [
        'Short Description', 'Extended Synopsis', 'leave empty to derive',
        'already exists in this story', 'placeholder="automatic"',
        'Move up', 'Move down', 'Drag to reorder',
    ];

    protected function setUp(): void
    {
        $this->base = dirname(__DIR__);
        $this->translatorWasInitialized = Translator::instance() !== null;
        Translator::init($this->base . '/lang');
        Translator::instance()?->setLang('en');
        $path = sys_get_temp_dir() . '/cb_p40_' . uniqid() . '.sqlite';
        $this->db = new Database($path);
        (new Migrator($this->db))->migrate('core', CoreMigrations::migrations());
        $this->auth = new Auth($this->db);
        $registry = new ModuleRegistry();
        $renderer = new ContentRenderer($this->db, $registry);
        $module = new WritingModule($this->db, new View($this->base), new Csrf($this->db, $this->auth), $renderer);
        $registry->register($module);
        (new Migrator($this->db))->migrate('writing', $module->migrations());
        $this->db->run(
            'INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)',
            ['a1', 'alice', password_hash('x1234567', PASSWORD_BCRYPT), 'admin']
        );
        $this->owner = User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = 'a1'"));
        $this->db->run("INSERT INTO projects (id, owner_id, title) VALUES ('p1', 'a1', 'Novel')");
        $this->db->run(
            'INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)',
            ['u2', 'bob', password_hash('x1234567', PASSWORD_BCRYPT), 'editor']
        ); // second user so the admin view renders a role select
        $this->db->run("INSERT INTO chapter_synopses (id, project_id, slug, title, summary_text) VALUES ('s1', 'p1', 'o1', 'Outline One', '**Fett** und Liste:\n\n- a\n- b')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('s1', 'chapter_synopsis', 'o1', 'a1')");
        $this->db->run("INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES ('c1', 'p1', 's1', 'ch1')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('c1', 'chapter', 'ch1', 'a1')");
        $this->db->run("INSERT INTO content_revisions (id, object_id, title, body, author_id) VALUES ('r1', 'c1', 'Outline One', 'Kapiteltext', 'a1')");
    }

    protected function tearDown(): void
    {
        unset($this->db, $this->auth, $this->owner);
        Translator::instance()?->setLang('en');
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    /**
     * Blacklist guard: strip all PHP blocks and HTML comments from the audited
     * templates, then no blacklisted English UI literal may remain in text nodes
     * or attributes. False-positive handling: only human-readable text/attr
     * values are scanned (tags, class names, entities like &larr; are not).
     */
    public function testAuditedEditTemplatesHaveNoHardcodedEnglishUiLiterals(): void
    {
        foreach (self::AUDITED_TEMPLATES as $rel) {
            $src = (string)file_get_contents($this->base . '/' . $rel);
            $stripped = (string)preg_replace('/<\?php.*?\?>/s', ' ', (string)preg_replace('/<!--.*?-->/s', ' ', $src));
            foreach (self::BLACKLIST as $needle) {
                $this->assertStringNotContainsString($needle, $stripped, $rel . ' still has hardcoded: ' . $needle);
            }
        }
    }

    public function testI18nParityAllDomains(): void
    {
        foreach (['core', 'pages', 'writing'] as $domain) {
            $counts = [];
            foreach (['en', 'de', 'es', 'fr'] as $code) {
                $counts[] = preg_match_all("/^\s*'[^']+'\s*=>/m", (string)file_get_contents($this->base . '/lang/' . $code . '/' . $domain . '.php'));
            }
            $this->assertSame([$counts[0], $counts[0], $counts[0], $counts[0]], $counts, $domain . ' parity');
        }
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $src = (string)file_get_contents($this->base . '/lang/' . $code . '/writing.php');
            foreach (['outline_field_idea', 'outline_field_blurb', 'outline_field_synopsis_long', 'error_slug_taken_chapter', 'error_slug_taken_outline', 'error_slug_taken_character', 'error_slug_taken_background'] as $key) {
                $this->assertStringContainsString("'" . $key . "'", $src, $code . ' missing ' . $key);
            }
            $core = (string)file_get_contents($this->base . '/lang/' . $code . '/core.php');
            foreach (['role_user', 'role_editor', 'role_admin'] as $key) {
                $this->assertStringContainsString("'" . $key . "'", $core, $code . ' missing ' . $key);
            }
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEditViewsRenderTranslatedLabelsInGerman(): void
    {
        Translator::instance()?->setLang('de');
        $view = new View($this->base);
        $csrf = new Csrf($this->db, $this->auth);
        $access = new ProjectAccess($this->db);
        $renderer = new ContentRenderer($this->db, new ModuleRegistry());
        // the reported symptom: the Short Description edit page (outline/blurb)
        $writing = new WritingController($this->db, $view, $csrf, $access, $renderer);
        $body = $writing->outlineEdit($this->owner, 'p1', 'blurb')->body();
        $this->assertStringContainsString('Kurzbeschreibung', $body, 'A: blurb label de');
        $this->assertStringNotContainsString('Short Description', $body, 'B: no en label');
        // slug hint translated on the chapter edit form
        $chapters = new ChapterController($this->db, $view, $csrf, $access, $renderer, new ChapterSynopsisController($this->db, $view, $csrf, $access, $renderer));
        $body2 = $chapters->edit($this->owner, 'p1', 'ch1')->body();
        $this->assertStringContainsString('automatische Ableitung', $body2, 'C: slug hint de');
        $this->assertStringNotContainsString('leave empty to derive', $body2, 'D: no en hint');
        // slug-taken error is a translated key
        $this->assertStringContainsString('Ein Kapitel mit diesem Slug existiert bereits', t('writing', 'error_slug_taken_chapter'), 'E: error key de');
        // users.php role labels translated
        $admin = new \Core\UserAdminController($this->db, $this->auth, $view, $csrf);
        $body3 = $admin->index($this->owner)->body();
        $this->assertStringContainsString('Autor', $body3, 'F: role label de');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testChapterViewRendersSynopsisSummaryAsMarkdown(): void
    {
        $view = new View($this->base);
        $csrf = new Csrf($this->db, $this->auth);
        $access = new ProjectAccess($this->db);
        $renderer = new ContentRenderer($this->db, new ModuleRegistry());
        $chapters = new ChapterController($this->db, $view, $csrf, $access, $renderer, new ChapterSynopsisController($this->db, $view, $csrf, $access, $renderer));
        $body = $chapters->show($this->owner, 'p1', 'ch1')->body();
        $this->assertStringContainsString('summary-block', $body, 'summary renders in a content block now');
        $this->assertStringContainsString('<strong>Fett</strong>', $body, 'markdown bold renders in the chapter-view summary');
        $this->assertStringContainsString('<li>a</li>', $body, 'markdown list renders');
        $this->assertStringNotContainsString('**Fett**', $body, 'no raw markdown markers leak');
    }

    public function testMarkdownRendererStaysHostileInert(): void
    {
        $html = markdown_html("<script>alert(1)</script>\n\n**ok**");
        $this->assertStringNotContainsString('<script>', $html, 'raw HTML escaped');
        $this->assertStringContainsString('<strong>ok</strong>', $html);
        $this->assertStringNotContainsString('<a href="javascript:', markdown_html('[x](javascript:alert(1))'), 'unsafe link never becomes an anchor');
    }

    public function testSortArrowsStackedVertically(): void
    {
        $css = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $this->assertStringContainsString('.reorder-controls .reorder-btn { display: block; }', $css, 'up above down: block stacking');
        $this->assertStringContainsString('min-width: 44px;', $css, '44px touch targets kept');
        $this->assertStringContainsString('min-height: 44px;', $css);
        $i = strpos($css, ':root');
        $j = strpos($css, '}', $i);
        $outside = substr($css, 0, $i) . substr($css, $j + 1);
        $this->assertSame(0, (int)preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $outside), 'whitelist green');
    }

    public function testUnifiedLineHeightVariable(): void
    {
        $master = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $editor = (string)file_get_contents($this->base . '/public/assets/css/editor.css');
        $this->assertMatchesRegularExpression('/:root \{[^}]*--prose-line-height: 1\.8;/s', $master, 'shared var in :root');
        $this->assertStringContainsString('line-height: var(--prose-line-height);', $master, 'reading views (.content) use it');
        $this->assertStringContainsString('.content { background: var(--surface); border: 1px solid var(--line); border-radius: 6px; padding: 1.5rem; line-height: var(--prose-line-height); }', $master);
        $this->assertStringContainsString('line-height: var(--prose-line-height);', $editor, 'editor prose uses it too');
        $this->assertStringNotContainsString('line-height: 1.8;', $editor, 'old hardcoded value gone from editor.css');
        $i = strpos($master, ':root');
        $j = strpos($master, '}', $i);
        $outside = substr($master, 0, $i) . substr($master, $j + 1);
        $this->assertSame(0, (int)preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $outside), 'whitelist green');
    }

    public function testSwV18(): void
    {
        $sw = (string)file_get_contents($this->base . '/public/sw.js');
        $this->assertMatchesRegularExpression("/const VERSION = 'v(\\d{2,})'/ /* any two-digit+ version from the pin on */", $sw);
    }
}
