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
use Writing\ProjectAccess;
use Writing\SearchController;
use Writing\WritingModule;

/**
 * Prompt 42 - full-text search page: GET /search?q=, LIKE-based, multi-term
 * AND, escaped wildcards, snippet + <mark>, 50-result limit, topbar wiring.
 */
final class Search42Test extends TestCase
{
    private string $base;
    private bool $translatorWasInitialized = false;
    private Database $db;
    private Auth $auth;
    private User $owner;
    private User $stranger;
    private SearchController $controller;

    protected function setUp(): void
    {
        $this->base = dirname(__DIR__);
        $this->translatorWasInitialized = Translator::instance() !== null;
        Translator::init($this->base . '/lang');
        Translator::instance()?->setLang('en');
        $path = sys_get_temp_dir() . '/cb_p42_' . uniqid() . '.sqlite';
        $this->db = new Database($path);
        (new Migrator($this->db))->migrate('core', CoreMigrations::migrations());
        $this->auth = new Auth($this->db);
        $registry = new ModuleRegistry();
        $renderer = new ContentRenderer($this->db, $registry);
        $module = new WritingModule($this->db, new View($this->base), new Csrf($this->db, $this->auth), $renderer);
        $registry->register($module);
        (new Migrator($this->db))->migrate('writing', $module->migrations());
        foreach ([['a1', 'alice', 'user'], ['s1', 'mallory', 'user']] as [$id, $name, $role]) {
            $this->db->run('INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)', [$id, $name, password_hash('x1234567', PASSWORD_BCRYPT), $role]);
        }
        $this->owner = User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = 'a1'"));
        $this->stranger = User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = 's1'"));
        $this->db->run("INSERT INTO projects (id, owner_id, title, idea, blurb) VALUES ('p1', 'a1', 'Novel', 'A dragon guards the golden hoard', 'Short teaser about dragons')");
        $this->db->run("INSERT INTO chapter_synopses (id, project_id, slug, title, summary_text) VALUES ('s1', 'p1', 'o1', 'The dragon awakens', 'The hero meets the dragon in the cave')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('s1', 'chapter_synopsis', 'o1', 'a1')");
        $this->db->run("INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES ('c1', 'p1', 's1', 'ch1')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('c1', 'chapter', 'ch1', 'a1')");
        $this->db->run("INSERT INTO content_revisions (id, object_id, title, body, author_id) VALUES ('r1', 'c1', 'The dragon awakens', 'Deep in the mountain the dragon opens one golden eye and remembers the hoard.', 'a1')");
        $this->controller = new SearchController($this->db, new View($this->base), new Csrf($this->db, $this->auth), new ProjectAccess($this->db));
        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/search';
    }

    protected function tearDown(): void
    {
        unset($this->db, $this->auth, $this->owner, $this->stranger, $this->controller, $_GET, $_SERVER['REQUEST_URI']);
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    private function search(string $q): string
    {
        $_GET['q'] = $q;
        return $this->controller->show($this->owner)->body();
    }

    public function testRouteRegisteredWithUserRole(): void
    {
        $module = (string)file_get_contents($this->base . '/modules/Writing/src/WritingModule.php');
        $this->assertStringContainsString("'pattern' => '/search'", $module);
        $this->assertMatchesRegularExpression("/'pattern' => '\/search'.*?'roles' => \['user'\]/s", $module);
    }

    public function testFindsChapterSynopsisTitleAndIdea(): void
    {
        $body = $this->search('dragon');
        $this->assertStringContainsString('3 results', $body);
        // chapter (body), outline (title + summary), idea + description -> dragon appears in 4 spots; count >= 3 distinct objects
        $this->assertStringContainsString('search-result', $body);
        $this->assertStringContainsString('<mark>dragon</mark>', $body, 'term highlighted with <mark>');
        $this->assertStringContainsString('/writing/p1/chapters/ch1', $body, 'chapter result links to chapter view');
        $this->assertStringContainsString('/writing/p1/synopses/o1', $body, 'outline result links to outline view');
        $this->assertStringContainsString('Novel', $body, 'story context shown');
        $this->assertStringContainsString('Chapter', $body, 'type label chapter');
        $this->assertStringContainsString('Outline', $body, 'type label outline');
        // idea/description link to the project page
        $this->assertStringContainsString('Idea', $body);
        $this->assertStringContainsString('Short description', $body);
    }

    public function testMultiTermAnd(): void
    {
        $body = $this->search('dragon hoard');
        $this->assertStringContainsString('search-result', $body, 'both terms in one text -> hit');
        $body2 = $this->search('dragon nonexistentterm');
        $this->assertStringContainsString('No results.', $body2, 'AND: one term missing -> no results');
    }

    public function testLikeWildcardsAreEscaped(): void
    {
        // % must match literally, not as wildcard: no text contains a literal %
        $body = $this->search('100%');
        $this->assertStringContainsString('No results.', $body, '% is literal, not a wildcard');
        // _ likewise: insert a literal '100%' into the chapter body and find it
        $this->db->run("UPDATE content_revisions SET body = body || ' Revenue: 100% sure.' WHERE id = 'r1'");
        $body2 = $this->search('100%');
        $this->assertStringContainsString('<mark>100%</mark>', $body2, 'literal % found and highlighted');
        $body3 = $this->search('golden_eye');
        $this->assertStringContainsString('No results.', $body3, '_ is literal');
    }

    public function testHostileQueryStaysInert(): void
    {
        $body = $this->search('<script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body, 'query escaped in output');
        $this->assertStringContainsString('&lt;script&gt;', $body);
        $this->assertStringContainsString('No results.', $body);
    }

    public function testEmptyQueryShowsHintNoResultsBlock(): void
    {
        $body = $this->search('');
        $this->assertStringContainsString('Enter a search term above.', $body);
        $this->assertStringNotContainsString('search-result', $body, 'no results block without a query');
        $this->assertStringContainsString('name="q"', $body, 'GET form is bookmarkable');
        $this->assertStringContainsString('method="get" action="/search"', $body);
    }

    public function testResultLimit50(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $id = 'sx' . $i;
            $this->db->run("INSERT INTO chapter_synopses (id, project_id, slug, title, summary_text, position) VALUES (?, 'p1', ?, ?, 'needle number ' || ?, ?)", [$id, 'ox' . $i, 'Outline ' . $i, (string)$i, $i + 10]);
            $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES (?, 'chapter_synopsis', ?, 'a1')", [$id, 'ox' . $i]);
        }
        $body = $this->search('needle');
        $this->assertSame(50, substr_count($body, 'class="search-result"'), 'capped at 50 results');
        $this->assertStringContainsString('first 50', $body, 'limit hint shown');
    }

    public function testStrangerSeesNoForeignResults(): void
    {
        $_GET['q'] = 'dragon';
        $body = $this->controller->show($this->stranger)->body();
        $this->assertStringContainsString('No results.', $body, 'search is scoped to the own/member projects');
    }

    public function testTopbarAndCssAndSwNeedles(): void
    {
        $layout = (string)file_get_contents($this->base . '/templates/layout.php');
        $this->assertStringContainsString('<a href="/search" id="nav-search"', $layout, 'hook is a real link now');
        $this->assertStringNotContainsString('aria-disabled', $layout, 'no longer inert');
        $this->assertStringContainsString("str_starts_with(\$navPath, '/search')", $layout, 'active-state mapping extended');
        $css = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $this->assertStringContainsString('body.is-offline #nav-search { display: none; }', $css, 'hidden offline');
        $i = strpos($css, ':root');
        $j = strpos($css, '}', $i);
        $this->assertSame(0, (int)preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', substr($css, 0, $i) . substr($css, $j + 1)), 'whitelist green');
        $sw = (string)file_get_contents($this->base . '/public/sw.js');
        $this->assertMatchesRegularExpression("/const VERSION = 'v(21|2\\d)'/", $sw);
        $counts = [];
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $src = (string)file_get_contents($this->base . '/lang/' . $code . '/writing.php');
            foreach (['search_title', 'search_label', 'search_placeholder', 'search_submit', 'search_results_count', 'search_no_results', 'search_empty_hint', 'search_limit_hint', 'search_type_chapter', 'search_type_outline', 'search_type_idea', 'search_type_description'] as $key) {
                $this->assertStringContainsString("'" . $key . "'", $src, $code . ' missing ' . $key);
            }
            $counts[] = preg_match_all("/^\s*'[^']+'\s*=>/m", $src);
        }
        $this->assertSame([$counts[0], $counts[0], $counts[0], $counts[0]], $counts, 'writing parity');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSearchPageActiveStateAndRender(): void
    {
        $_SERVER['REQUEST_URI'] = '/search?q=dragon';
        $_GET['q'] = 'dragon';
        $body = $this->controller->show($this->owner)->body();
        $this->assertStringContainsString('id="nav-search" class="topbar-icon" aria-current="page"', $body, 'search icon active on /search');
        $this->assertStringContainsString('value="dragon"', $body, 'query prefilled');
    }
}
