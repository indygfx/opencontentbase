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
use Core\UserAdminController;
use Core\View;
use PHPUnit\Framework\TestCase;
use Writing\ProjectAccess;
use Writing\StorySlider;
use Writing\WritingController;
use Writing\WritingModule;

/**
 * Prompt 39 - slider polish: admin view availability, uniform height from the
 * tallest block, strictly-more-than-20-words filter.
 */
final class Slider39Test extends TestCase
{
    private string $base;
    private bool $translatorWasInitialized = false;
    private Database $db;
    private Auth $auth;
    private User $owner;

    protected function setUp(): void
    {
        $this->base = dirname(__DIR__);
        $this->translatorWasInitialized = Translator::instance() !== null;
        Translator::init($this->base . '/lang');
        Translator::instance()?->setLang('en');
        $path = sys_get_temp_dir() . '/cb_p39_' . uniqid() . '.sqlite';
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
        $this->db->run("INSERT INTO chapter_synopses (id, project_id, slug, title) VALUES ('s1', 'p1', 'o1', 'Outline One')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('s1', 'chapter_synopsis', 'o1', 'a1')");
        $this->db->run("INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES ('c1', 'p1', 's1', 'ch1')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('c1', 'chapter', 'ch1', 'a1')");
    }

    protected function tearDown(): void
    {
        unset($this->db, $this->auth, $this->owner);
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    private function para(int $words): string
    {
        return implode(' ', array_map(fn (int $i): string => 'w' . $i, range(1, $words)));
    }

    private function setChapterBody(string $body): void
    {
        $this->db->run("INSERT INTO content_revisions (id, object_id, title, body, author_id) VALUES ('r1', 'c1', 'Outline One', ?, 'a1')", [$body]);
    }

    private function slider(): StorySlider
    {
        return new StorySlider($this->db);
    }

    public function testExactly20WordsExcluded21Included(): void
    {
        // 4 paragraphs of exactly 20 words -> chapter does not qualify
        $this->setChapterBody(implode("\n\n", [$this->para(20), $this->para(20), $this->para(20), $this->para(20)]));
        $this->assertSame([], $this->slider()->slides($this->owner, 'seed'), 'exactly 20 words -> excluded (strictly greater required)');

        // 4 paragraphs of 21 words -> qualifies
        $this->db->run('DELETE FROM content_revisions');
        $this->setChapterBody(implode("\n\n", [$this->para(21), $this->para(21), $this->para(21), $this->para(21)]));
        $slides = $this->slider()->slides($this->owner, 'seed');
        $this->assertNotEmpty($slides, '21 words -> included');
        foreach ($slides as $slide) {
            $words = preg_split('/\s+/u', trim($slide['text']));
            $this->assertGreaterThan(20, count($words), 'displayed block has more than 20 words');
        }

        // mixed: one 20-word paragraph among 21-word ones -> only 21-word blocks can be picked
        $this->db->run('DELETE FROM content_revisions');
        $this->setChapterBody(implode("\n\n", [$this->para(20), $this->para(21), $this->para(22), $this->para(23)]));
        $slides = $this->slider()->slides($this->owner, 'seed');
        $this->assertNotEmpty($slides);
        $this->assertGreaterThan(20, count(preg_split('/\s+/u', trim($slides[0]['text']))));
    }

    public function testLongTextIncluded(): void
    {
        $this->setChapterBody(implode("\n\n", [$this->para(200), $this->para(150), $this->para(120), $this->para(100)]));
        $slides = $this->slider()->slides($this->owner, 'seed');
        $this->assertNotEmpty($slides, 'long text included');
        $words = preg_split('/\s+/u', trim(str_replace("\u{2026}", '', $slides[0]['text']))); // trailing ellipsis is not a word
        $this->assertLessThanOrEqual(80, count($words), 'excerpt still capped at MAX_WORDS');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEmptyResultSetRendersNoSliderShell(): void
    {
        // only short blocks -> no qualifying content -> the dashboard has NO slider markup at all
        $this->setChapterBody(implode("\n\n", [$this->para(5), $this->para(6), $this->para(7), $this->para(8)]));
        $view = new View($this->base);
        $writing = new WritingController($this->db, $view, new Csrf($this->db, $this->auth), new ProjectAccess($this->db), new ContentRenderer($this->db, new ModuleRegistry()));
        $body = $writing->index($this->owner)->body();
        $this->assertStringNotContainsString('class="story-slider"', $body, 'no empty shell, no dots without content (layout still loads story-slider.js)');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testAdminViewRendersSameSlider(): void
    {
        $this->setChapterBody(implode("\n\n", [$this->para(30), $this->para(31), $this->para(32), $this->para(33)]));
        $view = new View($this->base);
        $admin = new UserAdminController($this->db, $this->auth, $view, new Csrf($this->db, $this->auth));
        // same selection logic as the writing dashboard (wired in App.php)
        $admin->setSlidesProvider(fn (User $user): array => (new StorySlider($this->db))->slides($user, 'seed'));
        $body = $admin->index($this->owner)->body();
        $this->assertStringContainsString('class="story-slider"', $body, 'admin view renders the slider');
        $this->assertStringContainsString('story-slide', $body);
        // and the writing dashboard renders the same content
        $writing = new WritingController($this->db, $view, new Csrf($this->db, $this->auth), new ProjectAccess($this->db), new ContentRenderer($this->db, new ModuleRegistry()));
        $dash = $writing->index($this->owner)->body();
        $this->assertStringContainsString('class="story-slider"', $dash);
        // without a provider (e.g. un-wired) the admin view stays slider-free rather than broken
        $admin2 = new UserAdminController($this->db, $this->auth, $view, new Csrf($this->db, $this->auth));
        $this->assertStringNotContainsString('class="story-slider"', $admin2->index($this->owner)->body());
    }

    public function testHeightLogicNeedles(): void
    {
        $js = (string)file_get_contents($this->base . '/public/assets/js/story-slider.js');
        $this->assertStringContainsString('function measureTallest()', $js);
        $this->assertStringContainsString('slide.offsetHeight > max', $js, 'measures the tallest current block');
        $this->assertStringContainsString("wrap.style.height = max + 'px'", $js, 'one height for the content area');
        $this->assertStringContainsString('var RESIZE_DEBOUNCE_MS = 150;', $js, 'resize debounce');
        $this->assertStringContainsString("window.addEventListener('resize'", $js);
        $this->assertStringContainsString('is-measuring', $js);
        $css = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $this->assertStringContainsString('.story-slide.is-measuring { position: static; visibility: hidden; }', $css);
        $this->assertStringContainsString('.story-slides { position: relative; transition: height 0.2s ease; }', $css);
        $i = strpos($css, ':root');
        $j = strpos($css, '}', $i);
        $outside = substr($css, 0, $i) . substr($css, $j + 1);
        $this->assertSame(0, (int)preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $outside), 'whitelist green');
    }

    public function testSwV17AndI18nUnchanged(): void
    {
        $sw = (string)file_get_contents($this->base . '/public/sw.js');
        $this->assertMatchesRegularExpression("/const VERSION = 'v(\\d{2,})'/ /* any two-digit+ version from the pin on */", $sw); // prompt 40 bumped to v18
        $counts = [];
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $counts[] = preg_match_all("/^\s*'[^']+'\s*=>/m", (string)file_get_contents($this->base . '/lang/' . $code . '/writing.php'));
        }
        $this->assertSame([$counts[0], $counts[0], $counts[0], $counts[0]], $counts, 'parity unchanged (no new keys)');
    }
}
