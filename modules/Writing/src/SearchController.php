<?php

declare(strict_types=1);

namespace Writing;

use Core\Csrf;
use Core\Database;
use Core\Response;
use Core\User;
use Core\View;

/**
 * Prompt 42 - full-text search page (GET /search?q=).
 *
 * Deliberate technology decision: LIKE-based search, NOT FTS5. Private app,
 * small text volume, zero index-sync complexity. If the data volume ever grows,
 * FTS5 is the documented upgrade path (README) - not built here.
 *
 * Scope: ALL texts of the user's own projects (owner or member): chapter texts
 * (latest revision), synopsis titles + summary texts, project idea and short
 * description. Characters/backgrounds are deliberately NOT in scope (candidates
 * for a later prompt).
 *
 * Multi-term AND: the query is whitespace-split, every term must match.
 * LIKE wildcards in user input (% _ \) are escaped with ESCAPE '\' so a query
 * can never inject wildcard semantics. Case folding: SQLite LIKE is
 * case-insensitive for ASCII only - non-ASCII (e.g. German umlauts) may not
 * match case-variants; documented in README.
 */
final class SearchController
{
    private const MAX_RESULTS = 50;
    private const SNIPPET_RADIUS = 80;

    public function __construct(
        private Database $db,
        private View $view,
        private Csrf $csrf,
        private ProjectAccess $access
    ) {
    }

    public function show(User $user): Response
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $searched = $q !== '';
        $results = [];
        $limited = false;
        if ($searched) {
            $results = $this->search($user, $q);
            $limited = count($results) > self::MAX_RESULTS;
            $results = array_slice($results, 0, self::MAX_RESULTS);
        }
        $content = $this->view->render('modules/Writing/templates/search.php', [
            'q' => $q,
            'searched' => $searched,
            'results' => $results,
            'limited' => $limited,
        ]);
        return Response::html($this->view->render('templates/layout.php', [
            'title' => t('writing', 'search_title'),
            'user' => $user,
            'csrf' => $this->csrf,
            'content' => $content,
            'bodyClass' => '',
        ]));
    }

    /**
     * @return list<array{type: string, type_label: string, title: string, project_id: string, project_title: string, url: string, snippet: string}>
     */
    private function search(User $user, string $q): array
    {
        $terms = array_values(array_unique(array_filter(preg_split('/\s+/u', $q) ?: [], static fn (string $t): bool => $t !== '')));
        if ($terms === []) {
            return [];
        }
        $projectIds = array_map(static fn (array $p): string => (string)$p['id'], $this->access->visibleProjects($user));
        if ($projectIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
        // per-term AND across the searchable fields, wildcards escaped (ESCAPE '\')
        $like = static function (array $fields) use ($terms): array {
            $sql = [];
            $params = [];
            foreach ($terms as $term) {
                $esc = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
                $or = [];
                foreach ($fields as $f) {
                    $or[] = "$f LIKE ? ESCAPE '\\'";
                    $params[] = '%' . $esc . '%';
                }
                $sql[] = '(' . implode(' OR ', $or) . ')';
            }
            return [implode(' AND ', $sql), $params];
        };

        $results = [];
        // chapters: latest revision body + title (synopsis title via COALESCE)
        [$where, $params] = $like(['r.body', 'COALESCE(s.title, o.slug)']);
        $rows = $this->db->all(
            "SELECT c.id, c.slug, COALESCE(s.title, o.slug) AS title, COALESCE(r.body, '') AS body,
                    c.project_id, p.title AS project_title
             FROM chapters c
             JOIN content_objects o ON o.id = c.id AND o.type = 'chapter'
             JOIN projects p ON p.id = c.project_id
             LEFT JOIN chapter_synopses s ON s.id = c.chapter_synopsis_id
             LEFT JOIN content_revisions r ON r.object_id = o.id
              AND r.created_at = (SELECT MAX(r2.created_at) FROM content_revisions r2 WHERE r2.object_id = o.id)
             WHERE c.project_id IN ($placeholders) AND $where
             ORDER BY p.title ASC, c.slug ASC",
            array_merge($projectIds, $params)
        );
        foreach ($rows as $row) {
            $results[] = $this->result('chapter', t('writing', 'search_type_chapter'), (string)$row['title'],
                (string)$row['project_id'], (string)$row['project_title'],
                '/writing/' . rawurlencode((string)$row['project_id']) . '/chapters/' . rawurlencode((string)$row['slug']),
                [(string)$row['title'], (string)$row['body']], $terms);
        }
        // synopses (outline): title + summary text
        [$where, $params] = $like(['s.title', 's.summary_text']);
        $rows = $this->db->all(
            "SELECT s.slug, s.title, s.summary_text, s.project_id, p.title AS project_title
             FROM chapter_synopses s JOIN projects p ON p.id = s.project_id
             WHERE s.project_id IN ($placeholders) AND $where
             ORDER BY p.title ASC, s.position ASC",
            array_merge($projectIds, $params)
        );
        foreach ($rows as $row) {
            $results[] = $this->result('outline', t('writing', 'search_type_outline'), (string)$row['title'],
                (string)$row['project_id'], (string)$row['project_title'],
                '/writing/' . rawurlencode((string)$row['project_id']) . '/synopses/' . rawurlencode((string)$row['slug']),
                [(string)$row['title'], (string)$row['summary_text']], $terms);
        }
        // project idea + short description
        [$where, $params] = $like(['p.idea', 'p.blurb']);
        $rows = $this->db->all(
            "SELECT p.id, p.title, COALESCE(p.idea, '') AS idea, COALESCE(p.blurb, '') AS blurb
             FROM projects p
             WHERE p.id IN ($placeholders) AND $where
             ORDER BY p.title ASC",
            array_merge($projectIds, $params)
        );
        foreach ($rows as $row) {
            foreach ([['idea', 'search_type_idea', (string)$row['idea']], ['description', 'search_type_description', (string)$row['blurb']]] as [$type, $labelKey, $text]) {
                $hit = false;
                foreach ($terms as $term) {
                    if (mb_stripos($text, $term) !== false) {
                        $hit = true;
                        break;
                    }
                }
                if (!$hit) {
                    continue;
                }
                $results[] = $this->result($type, t('writing', $labelKey), (string)$row['title'],
                    (string)$row['id'], (string)$row['title'],
                    '/writing/' . rawurlencode((string)$row['id']),
                    [$text], $terms);
            }
        }
        return $results;
    }

    /**
     * @param list<string> $fields
     * @param list<string> $terms
     * @return array{type: string, type_label: string, title: string, project_id: string, project_title: string, url: string, snippet: string}
     */
    private function result(string $type, string $typeLabel, string $title, string $projectId, string $projectTitle, string $url, array $fields, array $terms): array
    {
        // snippet around the FIRST match across all fields (~±80 chars), escaped,
        // terms wrapped in <mark> on the ESCAPED text only (never raw injection)
        $bestPos = null;
        $bestField = '';
        foreach ($fields as $field) {
            foreach ($terms as $term) {
                $pos = mb_stripos($field, $term);
                if ($pos !== false && ($bestPos === null || $pos < $bestPos)) {
                    $bestPos = $pos;
                    $bestField = $field;
                }
            }
        }
        $snippet = '';
        if ($bestPos !== null) {
            $start = max(0, $bestPos - self::SNIPPET_RADIUS);
            $snippet = ($start > 0 ? '…' : '') . mb_substr($bestField, $start, self::SNIPPET_RADIUS * 2 + mb_strlen($terms[0]));
            if ($start + self::SNIPPET_RADIUS * 2 + mb_strlen($terms[0]) < mb_strlen($bestField)) {
                $snippet .= '…';
            }
        }
        $escaped = e($snippet);
        foreach ($terms as $term) {
            $escapedTerm = preg_quote(e($term), '/');
            $escaped = (string)preg_replace('/' . $escapedTerm . '/iu', '<mark>$0</mark>', $escaped);
        }
        return [
            'type' => $type,
            'type_label' => $typeLabel,
            'title' => $title,
            'project_id' => $projectId,
            'project_title' => $projectTitle,
            'url' => $url,
            'snippet' => $escaped,
        ];
    }
}
