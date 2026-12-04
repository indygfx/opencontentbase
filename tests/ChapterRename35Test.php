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
 * Prompt 35 - chapter rename in one place (name + slug on the chapter edit
 * form), draft-save returns/applies the canonical URL, outline form shows its
 * own slug as muted plain text (no readonly input).
 */
final class ChapterRename35Test extends TestCase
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
        $path = sys_get_temp_dir() . '/cb_p35_' . uniqid() . '.sqlite';
        $this->db = new Database($path);
        (new Migrator($this->db))->migrate('core', CoreMigrations::migrations());
        $module = new WritingModule($this->db, new View($this->base), new Csrf($this->db, new Auth($this->db)), new ContentRenderer($this->db, new ModuleRegistry()));
        (new Migrator($this->db))->migrate('writing', $module->migrations());
        $this->auth = new Auth($this->db);
        $this->db->run(
            'INSERT INTO users (id, username, password, role) VALUES (?, ?, ?, ?)',
            ['a1', 'alice', password_hash('x1234567', PASSWORD_BCRYPT), 'user']
        );
        $this->owner = User::fromRow($this->db->one("SELECT id, username, role, language, theme, avatar FROM users WHERE id = 'a1'"));
        $this->db->run("INSERT INTO projects (id, owner_id, title) VALUES ('p1', 'a1', 'Novel')");
        $this->db->run("INSERT INTO chapter_synopses (id, project_id, slug, title) VALUES ('s1', 'p1', 'outline-1', 'Chapter One')");
        $this->db->run("INSERT INTO chapter_synopses (id, project_id, slug, title) VALUES ('s2', 'p1', 'outline-2', 'Chapter Two')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('s1', 'chapter_synopsis', 'outline-1', 'a1')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('s2', 'chapter_synopsis', 'outline-2', 'a1')");
        $this->db->run("INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES ('c1', 'p1', 's1', 'ch1')");
        $this->db->run("INSERT INTO content_objects (id, type, slug, owner_id) VALUES ('c1', 'chapter', 'ch1', 'a1')");
        $this->db->run("INSERT INTO content_revisions (id, object_id, title, body, author_id) VALUES ('r1', 'c1', 'Chapter One', 'body', 'a1')");
        $_POST = [];
        unset($_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH']);
    }

    protected function tearDown(): void
    {
        unset($this->db, $this->auth, $this->owner);
        $_POST = [];
        unset($_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH']);
        if (!$this->translatorWasInitialized) {
            $prop = new \ReflectionProperty(Translator::class, 'instance');
            $prop->setValue(null, null);
        }
    }

    private function chapters(): ChapterController
    {
        $view = new View($this->base);
        $csrf = new Csrf($this->db, $this->auth);
        $access = new ProjectAccess($this->db);
        $renderer = new ContentRenderer($this->db, new ModuleRegistry());
        return new ChapterController($this->db, $view, $csrf, $access, $renderer, new ChapterSynopsisController($this->db, $view, $csrf, $access, $renderer));
    }

    private function synopses(): ChapterSynopsisController
    {
        $view = new View($this->base);
        $csrf = new Csrf($this->db, $this->auth);
        $access = new ProjectAccess($this->db);
        return new ChapterSynopsisController($this->db, $view, $csrf, $access, new ContentRenderer($this->db, new ModuleRegistry()));
    }

    public function testFormSaveRenamesTitleAndSlugInOneTransaction(): void
    {
        $_POST = ['synopsis_id' => 's1', 'slug' => 'renamed-ch', 'title' => 'The New Name', 'body' => 'body v2', 'csrf_token' => 'x'];
        $r = $this->chapters()->update($this->owner, 'p1', 'ch1');
        $this->assertSame(302, $r->status());
        $this->assertSame('/writing/p1/chapters/renamed-ch', $r->header('Location'));
        $this->assertSame('The New Name', $this->db->one("SELECT title FROM chapter_synopses WHERE id = 's1'")['title']);
        $this->assertSame('renamed-ch', $this->db->one("SELECT slug FROM chapters WHERE id = 'c1'")['slug']);
        $this->assertSame('renamed-ch', $this->db->one("SELECT slug FROM content_objects WHERE id = 'c1'")['slug']);
        $this->assertSame('body v2', $this->db->one("SELECT body FROM content_revisions WHERE object_id = 'c1' ORDER BY created_at DESC LIMIT 1")['body']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testRenameReflectsOnChapterViewAndProjectList(): void
    {
        $_POST = ['synopsis_id' => 's1', 'slug' => 'ch1', 'title' => 'Renamed Chapter', 'body' => 'body', 'csrf_token' => 'x'];
        $this->chapters()->update($this->owner, 'p1', 'ch1');
        $chapterView = $this->chapters()->show($this->owner, 'p1', 'ch1')->body();
        $this->assertStringContainsString('Renamed Chapter', $chapterView, 'COALESCE display shows the new synopsis title');
        $view = new View($this->base);
        $writing = new WritingController($this->db, $view, new Csrf($this->db, $this->auth), new ProjectAccess($this->db), new ContentRenderer($this->db, new ModuleRegistry()));
        $projectView = $writing->show($this->owner, 'p1')->body();
        $this->assertStringContainsString('Renamed Chapter', $projectView, 'chapter list shows the new name');
    }

    public function testDraftSaveReturnsCanonicalUrlAndOldSlugIsDead(): void
    {
        $_POST = ['synopsis_id' => 's1', 'slug' => 'draft-renamed', 'title' => 'Draft Rename', 'body' => 'draft body', 'csrf_token' => 'x'];
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $r = $this->chapters()->update($this->owner, 'p1', 'ch1');
        $this->assertSame(200, $r->status());
        $data = json_decode($r->body(), true);
        $this->assertTrue($data['ok']);
        $this->assertSame('/writing/p1/chapters/draft-renamed', $data['url'], 'draft save always returns the canonical URL');
        // Scout 1 regression pin: the old slug no longer resolves, the new one does
        $this->assertSame(404, $this->chapters()->update($this->owner, 'p1', 'ch1')->status(), 'stale pre-rename slug must 404, not silently save');
        $_POST = ['synopsis_id' => 's1', 'slug' => 'draft-renamed', 'title' => 'Draft Rename', 'body' => 'more', 'csrf_token' => 'x'];
        $this->assertSame(200, $this->chapters()->update($this->owner, 'p1', 'draft-renamed')->status(), 'save via the returned URL works');
    }

    public function testEmptyTitleIsAValidationErrorWithNoPartialSave(): void
    {
        $_POST = ['synopsis_id' => 's1', 'slug' => 'ch1', 'title' => '   ', 'body' => 'should not save', 'csrf_token' => 'x'];
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $r = $this->chapters()->update($this->owner, 'p1', 'ch1');
        $this->assertSame(422, $r->status());
        $this->assertSame('Chapter One', $this->db->one("SELECT title FROM chapter_synopses WHERE id = 's1'")['title'], 'no partial rename');
        $this->assertSame('body', $this->db->one("SELECT body FROM content_revisions WHERE object_id = 'c1' ORDER BY created_at DESC LIMIT 1")['body'], 'body untouched');
    }

    public function testReassignmentKeepsNameFieldSemantics(): void
    {
        // reassign to s2 AND rename in one submit: the title applies to the newly selected synopsis
        $_POST = ['synopsis_id' => 's2', 'slug' => 'ch1', 'title' => 'Chapter Two Renamed', 'body' => 'b', 'csrf_token' => 'x'];
        $this->chapters()->update($this->owner, 'p1', 'ch1');
        $this->assertSame('s2', $this->db->one("SELECT chapter_synopsis_id FROM chapters WHERE id = 'c1'")['chapter_synopsis_id']);
        $this->assertSame('Chapter Two Renamed', $this->db->one("SELECT title FROM chapter_synopses WHERE id = 's2'")['title']);
        $this->assertSame('Chapter One', $this->db->one("SELECT title FROM chapter_synopses WHERE id = 's1'")['title'], 'old synopsis untouched');
        // the edit form now renders the newly assigned synopsis's title in the name field
        $body = $this->chapters()->edit($this->owner, 'p1', 'ch1')->body();
        $this->assertStringContainsString('value="Chapter Two Renamed"', $body);
        $this->assertStringContainsString('name="title"', $body);
    }

    public function testOutlineEditShowsMutedSlugLineNotAnInput(): void
    {
        $resp = $this->synopses()->edit($this->owner, 'p1', 'outline-1');
        $editBody = $resp->body();
        fwrite(STDERR, '\nDBG status=' . $resp->status() . ' len=' . strlen($editBody) . ' head=' . substr((string)preg_replace('/\s+/', ' ', $editBody), 0, 120) . "\n");
        $this->assertStringNotContainsString('name="slug"', $editBody, 'A: no slug input name on outline EDIT');
        $this->assertStringNotContainsString('id="slug"', $editBody, 'B: no slug input element on EDIT');
    }

    public function testOutlineEditShowsMutedLineWithHintAndChapterLink(): void
    {
        $editBody = $this->synopses()->edit($this->owner, 'p1', 'outline-1')->body();
        $this->assertStringContainsString('name="title"', $editBody, 'D: title input renders');
        $this->assertStringContainsString('class="muted"', $editBody, 'C: muted line present');
        $this->assertStringContainsString('Outline address: outline-1', $editBody, 'E: hint rendered with slug');
        $this->assertStringContainsString('/writing/p1/chapters/ch1/edit', $editBody, 'E: hint links to the assigned chapter edit page');
    }

    public function testOutlineCreateKeepsEditableSlugInput(): void
    {
        $createBody = $this->synopses()->create($this->owner, 'p1')->body();
        $this->assertStringContainsString('name="slug"', $createBody, 'CREATE still has the editable slug input');
    }

    public function testOutlineEditWithoutAssignedChapterHasPlainHint(): void
    {
        $editBody2 = $this->synopses()->edit($this->owner, 'p1', 'outline-2')->body();
        $this->assertStringNotContainsString('href="/writing/p1/chapters/', $editBody2, 'no chapter link without an assigned chapter');
        $this->assertStringContainsString('Outline address: outline-2', $editBody2);
    }

    public function testAppJsDraftSaveAppliesReturnedUrl(): void
    {
        $js = (string)file_get_contents($this->base . '/public/assets/js/app.js');
        $this->assertStringContainsString("form.setAttribute('action', res.data.url)", $js);
        $this->assertStringContainsString('history.replaceState(null, \'\', res.data.url)', $js);
        $this->assertStringContainsString("form.id === 'chapter-form'", $js);
    }

    public function testSwV13AndI18nParity(): void
    {
        $sw = (string)file_get_contents($this->base . '/public/sw.js');
        $this->assertStringContainsString("const VERSION = 'v13'", $sw);
        $counts = [];
        foreach (['en', 'de', 'es', 'fr'] as $code) {
            $src = (string)file_get_contents($this->base . '/lang/' . $code . '/writing.php');
            foreach (['synopsis_slug_hint', 'synopsis_slug_link', 'chapter_name_hint'] as $key) {
                $this->assertStringContainsString("'" . $key . "'", $src, $code . ' missing ' . $key);
            }
            $counts[] = preg_match_all("/^\s*'[^']+'\s*=>/m", $src);
        }
        $this->assertSame([$counts[0], $counts[0], $counts[0], $counts[0]], $counts, 'writing parity');
    }
}
