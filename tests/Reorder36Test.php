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
use Writing\StoryExporter;
use Writing\WritingController;
use Writing\WritingModule;

/**
 * Prompt 36 - ONE story order: synopsis position is the single authority,
 * outline + chapter reorder endpoints write it (chapter reorder re-sorts the
 * outline in parallel, unassigned-anchor rule), drag&drop UI, export/manifest
 * follow the story order.
 */
final class Reorder36Test extends TestCase
{
    private string $base;
    private bool $translatorWasInitialized = false;
    private Database $db;
    private Auth $auth;
    private User $owner;
    private User $stranger;

    protected function setUp(): void
    {
        $this->base = dirname(__DIR__);
        $this->translatorWasInitialized = Translator::instance() !== null;
        Translator::init($this->base . '/lang');
        Translator::instance()?->setLang('en');
        $path = sys_get_temp_dir() . '/cb_p36_' . uniqid() . '.sqlite';
        $this->db = new Database($path);
        (new Migrator($this->db))->migrate('core', CoreMigrations::migrations());
        $module = new WritingModule($this->db, new View($this->base), new Csrf($this->db, new Auth($this->db)), new ContentRenderer($this->db, new ModuleRegistry()));
        (new Migrator($this->db))->migrate('writing', $module->migrations());
        $this->auth = new Auth($this->db);
        foreach (['a1' => 'alice', 's1' => 'mallory'] as $id => $name) {
            $this->db->run(
                'INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)',
                [$id, $name, password_hash('x1234567', PASSWORD_BCRYPT), 'user']
            );
        }
        $this->owner = $this->user('a1');
        $this->stranger = $this->user('s1');
        $this->db->run("INSERT INTO projects (id, owner_id, title) VALUES ('p1', 'a1', 'Novel')");
        // synopses in creation order s1, sU, s2 (positions after migration: 1,2,3)
        foreach ([['s1', 'alpha', '2026-01-01 10:00:00'], ['sU', 'una', '2026-01-02 10:00:00'], ['s2', 'beta', '2026-01-03 10:00:00']] as [$id, $slug, $ts]) {
            $this->db->run(
                'INSERT INTO chapter_synopses (id, project_id, slug, title, created_at) VALUES (?, ?, ?, ?, ?)',
                [$id, 'p1', $slug, $slug, $ts]
            );
            $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES (?, 'chapter_synopsis', ?, 'a1')", [$id, $slug]);
        }
        // re-run the v17 init UPDATE to assign positions from created_at order
        $this->db->run(
            'UPDATE chapter_synopses SET position = (
                SELECT COUNT(*) FROM chapter_synopses s2
                 WHERE s2.project_id = chapter_synopses.project_id
                   AND (s2.created_at < chapter_synopses.created_at
                        OR (s2.created_at = chapter_synopses.created_at AND s2.title <= chapter_synopses.title))
            )'
        );
        $this->db->run("INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES ('c1', 'p1', 's1', 'ch1')");
        $this->db->run("INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES ('c2', 'p1', 's2', 'ch2')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('c1', 'chapter', 'ch1', 'a1')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('c2', 'chapter', 'ch2', 'a1')");
        $_POST = [];
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    }

    protected function tearDown(): void
    {
        unset($this->db, $this->auth, $this->owner, $this->stranger);
        $_POST = [];
        unset($_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH']);
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    private function user(string $id): User
    {
        return User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = ?", [$id]));
    }

    private function synopses(): ChapterSynopsisController
    {
        $view = new View($this->base);
        $csrf = new Csrf($this->db, $this->auth);
        $access = new ProjectAccess($this->db);
        return new ChapterSynopsisController($this->db, $view, $csrf, $access, new ContentRenderer($this->db, new ModuleRegistry()));
    }

    private function chapters(): ChapterController
    {
        $view = new View($this->base);
        $csrf = new Csrf($this->db, $this->auth);
        $access = new ProjectAccess($this->db);
        $renderer = new ContentRenderer($this->db, new ModuleRegistry());
        return new ChapterController($this->db, $view, $csrf, $access, $renderer, new ChapterSynopsisController($this->db, $view, $csrf, $access, $renderer));
    }

    private function positions(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT id, position FROM chapter_synopses WHERE project_id = ? ORDER BY position ASC', ['p1']) as $row) {
            $out[(string)$row['id']] = (int)$row['position'];
        }
        return $out;
    }

    public function testMigrationSingleAuthorityAndInit(): void
    {
        $synCols = array_column($this->db->all('PRAGMA table_info(chapter_synopses)'), 'name');
        $chCols = array_column($this->db->all('PRAGMA table_info(chapters)'), 'name');
        $this->assertContains('position', $synCols, 'position lives on chapter_synopses');
        $this->assertNotContains('position', $chCols, 'PIN: chapters has NO position column - single authority');
        $this->assertSame(['s1' => 1, 'sU' => 2, 's2' => 3], $this->positions(), 'initialized from the previous order (created_at, title)');
    }

    public function testOutlineReorderNormalizesAndGuards(): void
    {
        $_POST = ['ids' => ['s2', 'sU', 's1']];
        $r = $this->synopses()->reorder($this->owner, 'p1');
        $this->assertSame(200, $r->status());
        $this->assertSame(['ok' => true], json_decode($r->body(), true));
        $this->assertSame(['s2' => 1, 'sU' => 2, 's1' => 3], $this->positions(), 'normalized 1..n in the posted order');
        // guards: stranger 404, foreign id 404
        $this->assertSame(404, $this->synopses()->reorder($this->stranger, 'p1')->status());
        $_POST = ['ids' => ['s1', 'foreign']];
        $this->assertSame(404, $this->synopses()->reorder($this->owner, 'p1')->status());
    }

    public function testChapterReorderResortsSynopsesInParallelWithUnassignedAnchor(): void
    {
        // old order: s1(1), sU(2, unassigned, predecessor s1), s2(3); chapters c1->s1, c2->s2
        $_POST = ['ids' => ['c2', 'c1']]; // new chapter order: c2, c1
        $r = $this->chapters()->reorder($this->owner, 'p1');
        $this->assertSame(200, $r->status());
        // assigned synopses in new order: s2, s1; unassigned sU stays behind its old predecessor s1
        $this->assertSame(['s2' => 1, 's1' => 2, 'sU' => 3], $this->positions(), 'unassigned anchor: sU follows s1');
        // guards
        $this->assertSame(404, $this->chapters()->reorder($this->stranger, 'p1')->status());
        $_POST = ['ids' => ['c1', 'nope']];
        $this->assertSame(404, $this->chapters()->reorder($this->owner, 'p1')->status());
    }

    public function testChapterReorderUnassignedWithoutPredecessorStaysAtFront(): void
    {
        // make sU the front entry: positions sU=1, s1=2, s2=3
        $this->db->run('UPDATE chapter_synopses SET position = 1 WHERE id = ?', ['sU']);
        $this->db->run('UPDATE chapter_synopses SET position = 2 WHERE id = ?', ['s1']);
        $this->db->run('UPDATE chapter_synopses SET position = 3 WHERE id = ?', ['s2']);
        $_POST = ['ids' => ['c2', 'c1']];
        $this->chapters()->reorder($this->owner, 'p1');
        $this->assertSame(['sU' => 1, 's2' => 2, 's1' => 3], $this->positions(), 'no predecessor -> stays at the front');
    }

    public function testExportAndManifestFollowStoryOrder(): void
    {
        // story order: s2, s1 (chapters ch2, ch1) - reversed vs creation order
        $this->db->run('UPDATE chapter_synopses SET position = 1 WHERE id = ?', ['s2']);
        $this->db->run('UPDATE chapter_synopses SET position = 2 WHERE id = ?', ['s1']);
        $exporter = new StoryExporter($this->db);
        $result = $exporter->export('p1');
        $zip = new \ZipArchive();
        $zip->open($result['path']);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        unlink($result['path']);
        $chapters = array_values(array_filter($names, fn (string $n): bool => str_starts_with($n, 'chapters/')));
        $this->assertSame(['chapters/ch2.md', 'chapters/ch1.md'], $chapters, 'ZIP chapters follow the story order');
        // manifest
        $view = new View($this->base);
        $writing = new WritingController($this->db, $view, new Csrf($this->db, $this->auth), new ProjectAccess($this->db), new ContentRenderer($this->db, new ModuleRegistry()));
        $data = json_decode($writing->offlineManifest($this->owner, 'p1')->body(), true);
        $chapterUrls = array_values(array_filter($data['urls'], fn (string $u): bool => str_contains($u, '/chapters/') && !str_contains($u, '/image')));
        $this->assertSame(['/writing/p1/chapters/ch2', '/writing/p1/chapters/ch1'], $chapterUrls, 'manifest chapters in story order');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testProjectPageRendersSortButtonClusterInBothLists(): void
    {
        $view = new View($this->base);
        $writing = new WritingController($this->db, $view, new Csrf($this->db, $this->auth), new ProjectAccess($this->db), new ContentRenderer($this->db, new ModuleRegistry()));
        $body = $writing->show($this->owner, 'p1')->body();
        $this->assertSame(2, substr_count($body, 'data-reorder-list'), 'outline + chapter lists are sortable');
        $this->assertStringContainsString('/synopses/reorder', $body);
        $this->assertStringContainsString('/chapters/reorder', $body);
        $this->assertStringContainsString('data-id="s1"', $body);
        $this->assertStringContainsString('data-id="c1"', $body);
        // prompt 38: single-step arrows are THE interface - up/down in BOTH lists,
        // NO drag handle, NO top/bottom buttons
        $this->assertStringNotContainsString('drag-handle', $body);
        $this->assertStringNotContainsString('data-move="top"', $body);
        $this->assertStringNotContainsString('data-move="bottom"', $body);
        foreach (['data-move="up"', 'data-move="down"'] as $needle) {
            $this->assertGreaterThanOrEqual(2, substr_count($body, $needle), $needle . ' present in BOTH lists (one per row)');
        }
    }

    public function testAppJsDnDRemovedAndHoldToRepeatImplemented(): void
    {
        $js = (string)file_get_contents($this->base . '/public/assets/js/app.js');
        // DnD fully removed (rolled back cleanly, no dead code)
        $this->assertStringNotContainsString('dragstart', $js);
        $this->assertStringNotContainsString('drag-handle', $js);
        $this->assertStringNotContainsString('reorder-placeholder', $js);
        $this->assertStringNotContainsString('AUTOSCROLL_EDGE', $js);
        // hold-to-repeat with acceleration
        $this->assertStringContainsString('var REPEAT_SLOW_MS = 350;', $js);
        $this->assertStringContainsString('var REPEAT_FAST_MS = 100;', $js);
        $this->assertStringContainsString('var ACCEL_AFTER_MS = 1000;', $js);
        $this->assertStringContainsString('heldMs >= ACCEL_AFTER_MS ? REPEAT_FAST_MS : REPEAT_SLOW_MS', $js);
        // stop conditions + final sync on release
        $this->assertStringContainsString('pointerup', $js);
        $this->assertStringContainsString('pointercancel', $js);
        $this->assertStringContainsString('sync(true); } // one final sync on release', $js);
        // endpoint economy: throttled sync
        $this->assertStringContainsString('var SYNC_THROTTLE_MS = 500;', $js);
        $this->assertStringContainsString('Date.now() - lastSync < SYNC_THROTTLE_MS', $js);
        $this->assertStringContainsString('confirmed = order();', $js, 'last server-confirmed order kept');
        $this->assertStringContainsString('revert();', $js, 'revert to last confirmed on failure');
        // request shape: full order as ids[] FormData, same endpoints
        $this->assertStringContainsString("fd.append('ids[]', id)", $js);
        $this->assertStringContainsString("data-reorder-url", $js);
        // prompt 38: top/bottom request paths removed
        $this->assertStringNotContainsString("move === 'top'", $js);
        $this->assertStringNotContainsString("move === 'bottom'", $js);
        // keyboard autorepeat path
        $this->assertStringContainsString('keydown', $js);
        $this->assertStringContainsString('autorepeat fires repeated keydowns', $js);
    }

    public function testCssClusterLayoutOfflineHideWhitelistAndNoDragCss(): void
    {
        $css = (string)file_get_contents($this->base . '/public/assets/css/master.css');
        $this->assertStringContainsString('body.is-offline .reorder-controls { display: none; }', $css, 'cluster hidden offline (write action)');
        $this->assertStringContainsString('min-width: 44px;', $css, '44px touch targets');
        $this->assertStringNotContainsString('max-width: 96px', $css, 'prompt 38: 4-button wrap media query removed - the 2-button cluster closes the gap');
        $this->assertStringNotContainsString('drag-handle', $css);
        $this->assertStringNotContainsString('reorder-placeholder', $css);
        $this->assertStringNotContainsString('reorder-dragging', $css);
        $this->assertStringNotContainsString('-webkit-touch-callout', $css, 'iOS suppression CSS removed with DnD');
        $rootEnd = strpos($css, '}', (int)strpos($css, ':root'));
        $outside = substr($css, 0, (int)strpos($css, ':root')) . substr($css, (int)$rootEnd + 1);
        $this->assertSame(0, (int)preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $outside), 'whitelist green');
    }

    public function testSwV16AndI18nParityWithRemovedKeys(): void
    {
        $sw = (string)file_get_contents($this->base . '/public/sw.js');
        $this->assertMatchesRegularExpression("/const VERSION = 'v(\\d{2,})'/ /* any two-digit+ version from the pin on */", $sw);
        $counts = [];
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $src = (string)file_get_contents($this->base . '/lang/' . $code . '/writing.php');
            foreach (['move_up', 'move_down', 'reorder_failed'] as $key) {
                $this->assertStringContainsString("'" . $key . "'", $src, $code . ' missing ' . $key);
            }
            // prompt 38: removed keys are GONE (not just empty) in all four files
            $this->assertStringNotContainsString("'drag_handle'", $src, $code . ': DnD key removed');
            $this->assertStringNotContainsString("'move_to_top'", $src, $code . ': top key removed');
            $this->assertStringNotContainsString("'move_to_bottom'", $src, $code . ': bottom key removed');
            $counts[] = preg_match_all("/^\s*'[^']+'\s*=>/m", $src);
        }
        $this->assertSame([$counts[0], $counts[0], $counts[0], $counts[0]], $counts, 'writing parity with keys removed');
    }
}
