<?php
declare(strict_types=1);

namespace Writing;

use Core\ContentRenderer;
use Core\Csrf;
use Core\Database;
use Core\Response;
use Core\User;
use Core\View;

final class ChapterController
{
    private \Core\ImageStore $images;

    public function __construct(
        private Database $db,
        private View $view,
        private Csrf $csrf,
        private ProjectAccess $access,
        private ContentRenderer $rendererService,
        private ChapterSynopsisController $synopses,
        private ?RevisionController $revisions = null,
        private string $basePath = ''
    ) {
        $this->images = new \Core\ImageStore($basePath !== '' ? $basePath : dirname(__DIR__, 3) . '/data');
    }

    /** Lazily built revision-history reader for the embedded recent list. */
    private function revisions(): RevisionController
    {
        return $this->revisions ??= new RevisionController($this->db, $this->view, $this->csrf, $this->access);
    }

    public function create(User $user, string $projectId): Response
    {
        if ($this->findProject($projectId) === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        return $this->page($user, 'modules/Writing/templates/chapter_edit.php', [
            'title' => 'New chapter',
            'projectId' => $projectId,
            'projectTitle' => $this->projectTitle($projectId),
            'chapter' => null,
            'synopsis' => null,
            'synopsisSummaryHtml' => '',
            'synopses' => $this->synopses->unassigned($projectId),
            'isEdit' => false,
            'error' => null,
        ]);
    }

    public function store(User $user, string $projectId): Response
    {
        if ($this->findProject($projectId) === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        $synopsisId = trim((string)($_POST['synopsis_id'] ?? ''));
        $slugInput = trim((string)($_POST['slug'] ?? ''));
        $body = (string)($_POST['body'] ?? '');
        $synopsis = $synopsisId === '' ? null : $this->synopses->findSynopsisRow($projectId, $synopsisId);
        if ($synopsis === null) {
            return $this->editError($user, $projectId, null, $slugInput, $body,
                t('writing', 'error_pick_outline'));
        }
        $assigned = $this->assignedChapter($projectId, $synopsis['id']);
        if ($assigned !== null) {
            return $this->editError($user, $projectId, null, $slugInput, $body,
                t('writing', 'error_outline_assigned'));
        }
        $slug = slugify($slugInput ?: $synopsis['title']);
        $error = $this->validate($slug);
        if ($error === null && $slugInput !== '' && $this->slugTaken($projectId, $slug)) {
            $error = 'A chapter with that slug already exists in this story.';
        }
        if ($error !== null) {
            return $this->editError($user, $projectId, null, $slugInput, $body, $error, $synopsis);
        }
        if ($slugInput === '') {
            $slug = $this->uniqueSlug($projectId, $slug);
        }
        $this->insertChapter($user, $projectId, $slug, $synopsis['title'], $synopsis['id'], $body);
        return Response::redirect('/writing/' . $projectId . '/chapters/' . rawurlencode($slug));
    }

    public function show(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canAccess($user, $projectId)) {
            return $this->notFound($user);
        }
        return $this->page($user, 'modules/Writing/templates/chapter.php', [
            'title' => (string)$chapter['title'],
            'projectId' => $projectId,
            'projectTitle' => $this->projectTitle($projectId),
            'chapter' => $chapter,
            'rendered' => $this->rendererService->render((string)$chapter['body']),
            'canEdit' => $this->access->canEdit($user, $projectId),
            'recentRevisions' => $this->revisions()->recent((string)$chapter['object_id']),
            'recentBase' => '/writing/' . rawurlencode($projectId) . '/chapters/' . rawurlencode($slug),
            'error' => null,
        
            'imageVersion' => $this->imageVersion($chapter),]);
    }

    public function edit(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        $synopsis = $this->synopses->findSynopsisRow($projectId, (string)$chapter['chapter_synopsis_id']);
        return $this->page($user, 'modules/Writing/templates/chapter_edit.php', [
            'title' => 'Edit: ' . (string)$chapter['title'],
            'projectId' => $projectId,
            'projectTitle' => $this->projectTitle($projectId),
            'chapter' => $chapter,
            'synopsis' => $synopsis,
            'synopsisSummaryHtml' => $synopsis !== null && (string)($synopsis['summary_text'] ?? '') !== ''
                ? $this->rendererService->render((string)$synopsis['summary_text'])
                : '',
            'synopses' => $this->synopses->unassigned($projectId, $synopsis['id'] ?? null),
            'isEdit' => true,
            'error' => null,
            'imageError' => null, // prompt 34: image errors are AJAX-only, never re-rendered
            'imageVersion' => $this->imageVersion($chapter),
        ]);
    }

    /**
     * Prompt 36: chapter reorder - receives the FULL ordered chapter id list.
     * The chapters' assigned synopses are renumbered in that new order (the
     * outline re-sorts IN PARALLEL - one story order). Unassigned-anchor rule:
     * an unassigned synopsis stays attached behind the predecessor it had before
     * (entries without a predecessor stay at the front).
     */
    public function reorder(User $user, string $projectId): Response
    {
        if ($this->findProject($projectId) === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids) || $ids === []) {
            if ($this->wantsJson()) {
                return $this->jsonError(t('writing', 'reorder_failed'));
            }
            return Response::redirect('/writing/' . rawurlencode($projectId));
        }
        $ids = array_values(array_map('strval', $ids));
        $chapterRows = [];
        foreach ($this->db->all('SELECT id, chapter_synopsis_id FROM chapters WHERE project_id = ?', [$projectId]) as $row) {
            $chapterRows[(string)$row['id']] = (string)$row['chapter_synopsis_id'];
        }
        $assignedNew = [];
        foreach ($ids as $id) {
            if (!isset($chapterRows[$id])) {
                return $this->notFound($user); // foreign id
            }
            $assignedNew[] = $chapterRows[$id];
        }
        // current full synopsis order (old positions) + predecessor map
        $all = $this->db->all(
            'SELECT id FROM chapter_synopses WHERE project_id = ? ORDER BY position ASC, title ASC',
            [$projectId]
        );
        $oldOrder = array_map(fn (array $r): string => (string)$r['id'], $all);
        $pred = [];
        $prev = null;
        foreach ($oldOrder as $sid) {
            $pred[$sid] = $prev;
            $prev = $sid;
        }
        $assignedSet = array_fill_keys($assignedNew, true);
        // build the final order: unassigned anchored behind their old predecessor
        $final = [];
        foreach ($oldOrder as $sid) {
            if (!isset($assignedSet[$sid]) && $pred[$sid] === null) {
                $final[] = $sid; // no predecessor -> stays at the front
            }
        }
        foreach ($assignedNew as $sid) {
            $final[] = $sid;
            foreach ($oldOrder as $uid) {
                if (!isset($assignedSet[$uid]) && ($pred[$uid] ?? null) === $sid) {
                    $final[] = $uid; // attached behind its old predecessor
                }
            }
        }
        foreach ($oldOrder as $sid) { // safety net: nothing lost
            if (!in_array($sid, $final, true)) {
                $final[] = $sid;
            }
        }
        $this->db->transaction(function (Database $db) use ($projectId, $final): void {
            $pos = 1;
            foreach ($final as $sid) {
                $db->run('UPDATE chapter_synopses SET position = ? WHERE id = ? AND project_id = ?', [$pos++, $sid, $projectId]);
            }
        });
        if ($this->wantsJson()) {
            return new Response((string)json_encode(['ok' => true]), 200, ['Content-Type' => 'application/json; charset=utf-8']);
        }
        return Response::redirect('/writing/' . rawurlencode($projectId));
    }

    public function update(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        $currentSynopsisId = (string)$chapter['chapter_synopsis_id'];
        $synopsisId = trim((string)($_POST['synopsis_id'] ?? ''));
        $newSlug = slugify(trim((string)($_POST['slug'] ?? '')) ?: (string)$chapter['slug']);
        $body = (string)($_POST['body'] ?? '');
        // prompt 35: the chapter edit form carries the name (synopsis title) next
        // to the slug - both are updated in the same transaction below
        $titleInput = array_key_exists('title', $_POST) ? trim((string)$_POST['title']) : null;
        if ($synopsisId !== $currentSynopsisId) {
            $synopsis = $synopsisId === '' ? null : $this->synopses->findSynopsisRow($projectId, $synopsisId);
            if ($synopsis === null) {
                if ($this->wantsJson()) {
                    return $this->jsonError(t('writing', 'error_pick_outline'));
                }
                return $this->editError($user, $projectId, $slug, $newSlug, $body,
                    t('writing', 'error_pick_outline'), null, true);
            }
            $assigned = $this->assignedChapter($projectId, $synopsis['id']);
            if ($assigned !== null) {
                if ($this->wantsJson()) {
                    return $this->jsonError(t('writing', 'error_outline_assigned'));
                }
                return $this->editError($user, $projectId, $slug, $newSlug, $body,
                    t('writing', 'error_outline_assigned'), $synopsis, true);
            }
            $newSynopsisId = $synopsis['id'];
            $newTitle = $synopsis['title'];
        } else {
            $newSynopsisId = $currentSynopsisId;
            $newTitle = (string)$chapter['title'];
        }
        // prompt 35: validate the posted name like the synopsis form does
        // (required, maxlength 200 via the input; server enforces non-empty)
        if ($titleInput !== null && $titleInput === '') {
            if ($this->wantsJson()) {
                return $this->jsonError(t('writing', 'error_title_empty'));
            }
            return $this->editError($user, $projectId, $slug, $newSlug, $body,
                t('writing', 'error_title_empty'), null, true);
        }
        if ($titleInput !== null) {
            $newTitle = $titleInput; // applies to the synopsis selected in THIS submit
        }
        if ($newSlug !== $slug) {
            $error = $this->validate($newSlug);
            if ($error === null && $this->slugTaken($projectId, $newSlug)) {
                $error = 'A chapter with that slug already exists in this story.';
            }
        } else {
            $error = null;
        }
        if ($error !== null) {
            if ($this->wantsJson()) {
                return $this->jsonError($error);
            }
            return $this->editError($user, $projectId, $slug, $newSlug, $body, $error, null, true);
        }
        $currentSynopsis = $this->synopses->findSynopsisRow($projectId, $currentSynopsisId);
        $summaryText = (string)($currentSynopsis['summary_text'] ?? '');
        $this->db->transaction(function (Database $db) use ($chapter, $newSlug, $newSynopsisId, $newTitle, $summaryText, $body, $user, $titleInput): void {
            if ($newSlug !== (string)$chapter['slug']) {
                $db->run(
                    'UPDATE content_objects SET slug = ? WHERE id = ?',
                    [$newSlug, (string)$chapter['object_id']]
                );
                $db->run('UPDATE chapters SET slug = ? WHERE id = ?', [$newSlug, (string)$chapter['id']]);
            }
            $db->run(
                'UPDATE chapters SET chapter_synopsis_id = ? WHERE id = ?',
                [$newSynopsisId, (string)$chapter['id']]
            );
            if ($titleInput !== null && $newSynopsisId !== '') {
                // prompt 35: rename the assigned synopsis (= the chapter's displayed name)
                $db->run('UPDATE chapter_synopses SET title = ? WHERE id = ?', [$newTitle, $newSynopsisId]);
            }
            $db->run(
                'INSERT INTO content_revisions (id, object_id, title, summary, body, author_id) VALUES (?, ?, ?, ?, ?, ?)',
                [\Core\Auth::uuid4(), (string)$chapter['object_id'], $newTitle,
                    $summaryText, $body, $user->id()]
            );
        });
        if ($this->wantsJson()) {
            // prompt 35 (Scout 1 fix): ALWAYS return the canonical chapter URL, so a
            // draft save after a slug rename lets the client move the form action -
            // the next save can never target the stale old slug (which would 404)
            return new Response(
                (string)json_encode(['ok' => true, 'url' => '/writing/' . $projectId . '/chapters/' . rawurlencode($newSlug)]),
                200,
                ['Content-Type' => 'application/json; charset=utf-8']
            );
        }
        return Response::redirect('/writing/' . $projectId . '/chapters/' . rawurlencode($newSlug));
    }

    /** Prompt 33: upload/replace the chapter illustration (data/chapters/<id>.<ext>). */
    public function uploadImage(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        $file = $_FILES['image'] ?? null;
        $ext = $file !== null && is_array($file) ? $this->images->validateUpload($file) : null;
        $error = match (true) {
            $file === null || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                => t('writing', 'error_no_file'),
            ($file['size'] ?? 0) > \Core\ImageStore::MAX_BYTES
                => t('writing', 'chapter_image_too_big'),
            $ext === null
                => t('writing', 'error_cover_type'),
            default => null,
        };
        // prompt 34: image actions are fetch-only - errors come back as 422 JSON,
        // NEVER as a re-rendered edit page (a re-render would wipe unsaved editor text)
        if ($error !== null) {
            if ($this->wantsJson()) {
                return $this->jsonError($error);
            }
            return Response::redirect('/writing/' . $projectId . '/chapters/' . rawurlencode($slug) . '/edit');
        }
        if ((string)($chapter['image_path'] ?? '') !== '') {
            $this->images->delete('chapters', (string)$chapter['image_path']);
        }
        $name = $chapter['id'] . '.' . $ext;
        $this->images->store($file, 'chapters', $name);
        $this->db->run('UPDATE chapters SET image_path = ? WHERE id = ?', [$name, (string)$chapter['id']]);
        $imageUrl = '/writing/' . $projectId . '/chapters/' . rawurlencode($slug) . '/image';
        if ($this->wantsJson()) {
            return new Response(
                (string)json_encode(['ok' => true, 'url' => $imageUrl, 'version' => $this->imageVersion($this->findChapter($projectId, $slug)) ?? time()]),
                200,
                ['Content-Type' => 'application/json; charset=utf-8']
            );
        }
        return Response::redirect('/writing/' . $projectId . '/chapters/' . rawurlencode($slug) . '/edit');
    }

    /** Prompt 33: remove the chapter illustration (file + column together). */
    public function removeImage(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canEdit($user, $projectId)) {
            return $this->notFound($user);
        }
        if ((string)($chapter['image_path'] ?? '') !== '') {
            $this->images->delete('chapters', (string)$chapter['image_path']);
        }
        $this->db->run('UPDATE chapters SET image_path = NULL WHERE id = ?', [(string)$chapter['id']]);
        if ($this->wantsJson()) {
            return new Response(
                (string)json_encode(['ok' => true, 'url' => null]),
                200,
                ['Content-Type' => 'application/json; charset=utf-8']
            );
        }
        return Response::redirect('/writing/' . $projectId . '/chapters/' . rawurlencode($slug) . '/edit');
    }

    /** Prompt 33: serve the illustration - guarded exactly like the chapter view. */
    public function image(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canAccess($user, $projectId)) {
            return $this->notFound($user);
        }
        $name = (string)($chapter['image_path'] ?? '');
        $file = $this->images->path('chapters', $name);
        $mime = $file === null ? null : $this->images->contentType('chapters', $name);
        if ($name === '' || $mime === null) {
            return $this->notFound($user);
        }
        return new Response(
            (string)file_get_contents($file),
            200,
            ['Content-Type' => $mime, 'Cache-Control' => 'public, max-age=31536000, immutable']
        );
    }

    private function imageVersion(array $chapter): ?int
    {
        $name = (string)($chapter['image_path'] ?? '');
        if ($name === '') {
            return null;
        }
        $file = $this->images->path('chapters', $name);
        return $file === null ? null : (int)filemtime($file);
    }

    public function destroy(User $user, string $projectId, string $slug): Response
    {
        $chapter = $this->findChapter($projectId, $slug);
        if ($chapter === null || !$this->access->canAccess($user, $projectId)) {
            return $this->notFound($user);
        }
        if (!$this->access->isOwner($user, $projectId)
            && (string)($chapter['owner_id'] ?? '') !== $user->id()) {
            return $this->forbidden($user);
        }
        $this->db->transaction(function (Database $db) use ($chapter): void {
            $db->run('DELETE FROM chapters WHERE id = ?', [(string)$chapter['id']]);
            $db->run('DELETE FROM content_objects WHERE id = ?', [(string)$chapter['object_id']]);
        });
        return Response::redirect('/writing/' . $projectId);
    }

    private function validate(string $slug): ?string
    {
        if ($slug === '' || preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
            return t('writing', 'error_slug_derive');
        }
        return null;
    }

    private function uniqueSlug(string $projectId, string $slug): string
    {
        $base = $slug;
        $n = 2;
        while ($this->slugTaken($projectId, $slug)) {
            $slug = $base . '-' . $n;
            $n++;
        }
        return $slug;
    }

    private function slugTaken(string $projectId, string $slug): bool
    {
        return $this->db->one(
            'SELECT 1 FROM content_objects o JOIN chapters c ON c.id = o.id
             WHERE o.type = \'chapter\' AND o.slug = ? AND c.project_id = ?',
            [$slug, $projectId]
        ) !== null;
    }

    private function insertChapter(
        User $user,
        string $projectId,
        string $slug,
        string $title,
        string $synopsisId,
        string $body
    ): void {
        $this->db->transaction(function (Database $db) use ($user, $projectId, $slug, $title, $synopsisId, $body): void {
            $objectId = \Core\Auth::uuid4();
            $db->run(
                "INSERT INTO content_objects (id, type, slug, owner_id) VALUES (?, 'chapter', ?, ?)",
                [$objectId, $slug, $user->id()]
            );
            $db->run(
                'INSERT INTO chapters (id, project_id, chapter_synopsis_id, slug) VALUES (?, ?, ?, ?)',
                [$objectId, $projectId, $synopsisId, $slug]
            );
            $summary = (string)($db->one(
                'SELECT summary_text FROM chapter_synopses WHERE id = ?',
                [$synopsisId]
            )['summary_text'] ?? '');
            $db->run(
                'INSERT INTO content_revisions (id, object_id, title, summary, body, author_id) VALUES (?, ?, ?, ?, ?, ?)',
                [\Core\Auth::uuid4(), $objectId, $title, $summary, $body, $user->id()]
            );
        });
    }

    /** @return array<string, mixed>|null */
    private function assignedChapter(string $projectId, string $synopsisId): ?array
    {
        return $this->db->one(
            'SELECT c.slug, s.title FROM chapters c
             JOIN chapter_synopses s ON s.id = c.chapter_synopsis_id
             WHERE c.project_id = ? AND c.chapter_synopsis_id = ?',
            [$projectId, $synopsisId]
        );
    }

    /** @return array<string, mixed>|null */
    private function findChapter(string $projectId, string $slug): ?array
    {
        return $this->db->one(
            "SELECT o.id AS object_id, o.slug, o.owner_id, c.id, c.chapter_synopsis_id, c.image_path,
                    COALESCE(s.title, r.title, o.slug) AS title,
                    COALESCE(s.summary_text, r.summary, '') AS summary, r.body
             FROM content_objects o
             JOIN chapters c ON c.id = o.id
             LEFT JOIN chapter_synopses s ON s.id = c.chapter_synopsis_id
             LEFT JOIN content_revisions r ON r.object_id = o.id
              AND r.created_at = (
                  SELECT MAX(r2.created_at) FROM content_revisions r2 WHERE r2.object_id = o.id
              )
             WHERE o.type = 'chapter' AND o.slug = ? AND c.project_id = ?",
            [$slug, $projectId]
        );
    }

    /** @return array<string, mixed>|null */
    private function findProject(string $projectId): ?array
    {
        return $this->db->one('SELECT id, title FROM projects WHERE id = ?', [$projectId]);
    }

    private function projectTitle(string $projectId): string
    {
        $project = $this->findProject($projectId);
        return $project === null ? '' : (string)$project['title'];
    }

    /**
     * Prompt 31 (draft save): AJAX requests signal JSON via Accept or
     * X-Requested-With and get JSON responses instead of redirects/re-renders.
     */
    private function wantsJson(): bool
    {
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        return str_contains($accept, 'application/json')
            || (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    private function jsonError(string $message): Response
    {
        return new Response(
            (string)json_encode(['ok' => false, 'errors' => [$message]]),
            422,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }

    private function editError(
        User $user,
        string $projectId,
        ?string $slug,
        string $slugInput,
        string $body,
        string $error,
        ?array $synopsis = null,
        bool $isEdit = false
    ): Response {
        $chapter = [
            'slug' => $slugInput,
            'title' => $synopsis['title'] ?? '',
            'body' => $body,
        ];
        $currentId = $synopsis['id'] ?? '';
        $synopses = $this->synopses->unassigned($projectId, $currentId !== '' ? $currentId : null);
        return $this->page($user, 'modules/Writing/templates/chapter_edit.php', [
            'title' => $isEdit ? 'Edit: ' . (string)($chapter['title'] ?? '') : 'New chapter',
            'projectId' => $projectId,
            'projectTitle' => $this->projectTitle($projectId),
            'chapter' => $chapter,
            'synopsis' => $synopsis,
            'synopsisSummaryHtml' => $synopsis !== null && (string)($synopsis['summary_text'] ?? '') !== ''
                ? $this->rendererService->render((string)$synopsis['summary_text'])
                : '',
            'synopses' => $synopses,
            'isEdit' => $isEdit || $slug !== null,
            'error' => $error,
        ], 422);
    }

    /** @param array<string, mixed> $data */
    private function page(User $user, string $innerTemplate, array $data, int $status = 200): Response
    {
        $data['user'] = $user;
        $data['csrf'] = $this->csrf;
        // prompt 27: edit-mode marker for the layout body class - only edit/new/setup/import forms
        $bodyClass = preg_match('#(edit\.php|setup\.php|relationship_form\.php|import\.php)$#', $innerTemplate) === 1 ? 'editing' : '';
        $content = $this->view->render($innerTemplate, $data);
        return Response::html($this->view->render('templates/layout.php', [
            'title' => (string)($data['title'] ?? 'Writing'),
            'user' => $user,
            'csrf' => $this->csrf,
            'content' => $content,
            'bodyClass' => $bodyClass,
        ]), $status);
    }

    private function notFound(User $user): Response
    {
        return $this->page($user, 'templates/error.php', [
            'title' => '404',
            'code' => 404,
            'message' => t('writing', 'chapter_not_found'),
        ], 404);
    }

    private function forbidden(User $user): Response
    {
        return $this->page($user, 'templates/error.php', [
            'title' => '403',
            'code' => 403,
            'message' => t('writing', 'error_delete_chapters_own'),
        ], 403);
    }
}
