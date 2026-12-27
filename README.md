# ContentBase

ContentBase is a modular content platform that deliberately favors lightness: PHP 8.2 and SQLite instead of a heavy framework – Composer serves only as an autoloader. At its core the system works with generic content objects (UUID, type, slug) instead of fixed tables; actual functionality comes from modules that follow a uniform interface and bring their own tables and versioned migrations. The core knows nothing about module internals – it manages only what modules report through defined channels.

Content is written in Markdown (CommonMark with GFM), with security taking priority: raw HTML is escaped, unsafe links are neutralized. Internal references use the `[[type:slug]]` syntax and are resolved through the module registry; unresolvable links render as broken-link markers.
 
## Profile: avatar upload

Every user can upload their own avatar on `/profile` (self-service only):
JPG/PNG/WebP/GIF, max 5 MB - the same validation and storage mechanism as the
character portraits (`Core\ImageStore`, files under `data/avatars/`, served
via the access-checked route `GET /avatars/{user}` with a `?v=filemtime`
cache-buster). Removing the avatar sets the column back to NULL and the
generated initials circle returns. Rendering is single-source
(`Core\Avatar::render` via the `avatar_tag()` template helper): image when set,
initials circle otherwise - everywhere avatars appear (writing overview stack,
setup sharing block, story header stack, profile preview). In the topbar
the logged-in user's avatar sits next to the username/profile link (decorative:
`alt=""`/`aria-hidden`, 28 px, hidden below 480 px so the wrapped topbar is not
squeezed); guests see no avatar.

## UI polish (default theme)

- **Slideshow** (`story-slider.js`): auto-advance interval is the named
  constant `SLIDE_INTERVAL_MS` (16 s, deliberately slow), pauses on
  `pointerenter`/`pointerleave` (Pointer Events, so touch behaves too) and is
  disabled entirely under `prefers-reduced-motion: reduce` (dots still work).
  The active slide is in normal flow at all viewports, so long excerpts grow
  the slider box instead of overflowing it, and the dot navigation sits in its
  own row below the text (never overlapping it).
- **Buttons**: labels are centered horizontally and vertically app-wide (`display: inline-flex; align-items: center; justify-content: center; text-align: center` on `button, .button` - works for `<button>` and `<a class="button">` alike, incl. two-line labels past the 44 px min-height).
  Action buttons in main content get `margin-block: 16px`
  (vertical rhythm); chrome contexts (topbar, inline forms, table cells,
  slider dots, editor toolbar, the story menu button) keep compact spacing,
  and side-by-side buttons keep a `0.5rem` horizontal gap. Mobile buttons are
  `width: auto` again (the 44 px min touch target stays). Width/padding/ink
  are theme variables (`--button-width`, `--button-padding`, `--button-ink`).
- **Story header menu**: the project dashboard has a header with the story
  title and a menu button (`aria-label` = translated `story_actions`); its
  dropdown holds exactly the three actions graph / Markdown export / novel
  setup (setup for the owner only). Interaction: `aria-haspopup` +
  `aria-expanded`, close on outside click and ESC (app.js); on mobile it opens
  as a fixed bottom sheet like the editor dropdowns.
- **Selects/dropdowns**: native selects get 44 px min-height, button-matching
  radius/border and a pure-CSS chevron (`appearance: none` + gradient, no image
  files); dropdown menus use `--surface`/`--line`/`--shadow` with 44 px entries.
- **Edit views** (prompt 27): every edit form (chapter/synopsis/character/
  background/outline/relationship, novel setup, story import, page edit/new)
  has a **Cancel** button next to Save - a quiet secondary variant
  (`.button-secondary`), a plain GET link to the canonical back target (entity
  detail page, index, or project dashboard). Edit views render with the body
  class `editing`; on mobile (<=768px) they go edge-to-edge
  (`body.editing .card/.content/main` padding 0), while labels, inputs, selects
  and textareas keep 16px inner margins and the Save button gets
  `margin-left: 16px` - only the writing/editor surface is truly full-bleed.
  Read views are pixel-identical (all rules scoped to `body.editing`).
  Consistency rule: in edit views on mobile, all elements keep 16px horizontal
  spacing except the writing surface (full-bleed by design).
- **Editing-comfort typography** (prompt 27b, `editor.css` base rules, desktop
  AND mobile): the prose surface uses `line-height: 1.8` and `font-size: 120%`
  with `min-height: 9rem` (empty chapters don't collapse) and `outline: none`
  (the visible caret is the focus indicator; focus outlines on all other
  interactive elements are untouched). This is a deliberate difference: the
  editor renders larger than the 100% reading view. Prose h1-h3 keep their
  absolute rem sizes.
- **Detail-page actions** (edit/history on chapters, synopses, characters,
  backgrounds, pages) render as `.button`.

## Editor

All Markdown fields (chapter prose, outline fields, chapter synopsis summaries, page/character/background bodies) use a single-surface WYSIWYG-style editor built on Tiptap/ProseMirror (like the Nextcloud Text editor): formatting renders subtly in place – bold shows bold, headings show as headings – with no separate preview pane. Markdown remains the storage format.

- **Stack**: `@tiptap/core` directly (no Vue/React), StarterKit (includes Underline, Link, lists) plus Highlight, Table, TaskList/TaskItem, Placeholder ("Start writing...") and CharacterCount extensions, and the official `@tiptap/markdown` extension (load with `contentType: 'markdown'`, save with `editor.getMarkdown()`). Highlight round-trips as GFM `==text==`.
- **Toolbar** (top, sticky, Nextcloud-Text-style with Material Design SVG icons): undo/redo, headings dropdown (paragraph, H1–H3), bold, italic, underline, strikethrough, highlight, lists dropdown (bulleted, numbered, task), blocks dropdown (blockquote, code block), insert table, insert link. Buttons reflect the active state at the cursor via `aria-pressed`; undo/redo disable when the history is exhausted; a character counter sits at the right end of the toolbar.
- **Shortcuts**: Ctrl/Cmd+B/I, Ctrl/Cmd+K (link), Ctrl/Cmd+S saves the surrounding form.
- **Forms unchanged**: the editor writes `editor.getMarkdown()` back into the original hidden `<textarea>` on every update and on submit, so the server flow (CSRF, validation, Markdown persistence) is untouched; server-side rendering via league/commonmark stays the single source of truth for display.
- **Progressive enhancement**: without JavaScript the plain `<textarea>` keeps working as fallback.
- **Mobile (below 768 px, CSS in `editor.css` + a small block in `app.js`; the editor bundle is untouched and needs no rebuild)**: the toolbar **wraps** into multiple rows (`flex-wrap: wrap`); while collapsed only the first row is visible (`.editor-toolbar.is-collapsed { max-height: 44px; overflow: hidden }` - exactly one visible 44 px row) and a chevron toggle on the toolbar's right edge reveals/hides the wrapped rows (`display: none` by default, only rendered inside the 768 px block; sticky: resize and breakpoint changes re-measure but keep the chosen state, so an expanded toolbar stays expanded until the toggle is tapped again). `app.js` measures after collapsing whether wrapped rows are actually hidden (`scrollHeight > clientHeight`) and only then shows the toggle - one-row viewports never see it; on desktop the toolbar is never collapsed. Buttons and menus never shrink (`flex: 0 0 auto`), every button and the toggle get a 44×44 px touch target, the character counter sits inline at the row's end, and dropdown menus (headings/lists/blocks) open as fixed bottom sheets (`position: fixed; left/right: 0.5rem; bottom: 0.5rem; max-height: 60vh`) with full-width 44 px entries, so no menu can overflow a viewport edge; outside-click closing works unchanged. Above 768 px nothing changes.
- **Future editor options (would need a bundle change)**: a "⋯" overflow menu for rarely used block actions and a bottom-anchored toolbar.

### Build step (editor bundle)

The editor sources live in `assets/editor/main.js` and are bundled with esbuild into a single committed file `public/assets/js/editor.js`:

```bash
npm install
npm run build   # esbuild -> public/assets/js/editor.js
```

The built bundle is committed, so a plain PHP deployment needs no Node toolchain. Rebuild it whenever `assets/editor/` or the npm dependencies change.



Getting started is deliberately minimal – `composer install` and a built-in PHP server are enough. There are **no hardcoded credentials**: on a fresh install every route redirects to the first-start setup page (`/setup`) where you create the first admin account (username + password); once any user exists, `/setup` is gone for good. For scripted setups the CLI offers `php bin/user create <username> [--role=<admin|editor|user>]` with an interactive password prompt. composer.lock is intentionally not checked in, so every system keeps its own locally pinned versions. Of the roadmap, the core, the content pipeline, the pages reference module, the writing app module and the weighted relationship graph are done, as are version history with diffs (see "Version history and diffs"); the remaining roadmap item is a board.

## Polish session (prompt 30)

- **Mobile editor spellcheck:** on touch devices (`pointer: coarse`) `app.js`
  sets `spellcheck="false"` on `.editor-prose` (one-shot MutationObserver, since
  the bundle creates it after load). Reason: on Android Chrome, tapping a
  red-underlined word opens the native suggestion menu and ends the IME session
  (keyboard closes). Keyboard-side autocorrect while typing is unaffected.
  Desktop keeps native spellcheck. Editor bundle untouched.
- **Setup values are motivation, not limits:** the targets configured in Novel
  Setup (idea/synopsis/chapter counts) are used EXCLUSIVELY to calculate and
  display the progress bars. They are NOT storage or validation limits - texts
  may be any length, and no validation is based on them.
- **Dashboard full texts:** idea, short description (blurb) and long synopsis
  are always rendered in FULL as server-side Markdown (league/commonmark,
  `html_input=escape`, `allow_unsafe_links=false`, links get `rel="noopener"`)
  - so the offline-cached dashboard shows formatted text too. If the word count
  exceeds the personal target from Novel Setup, the block is collapsed via CSS
  line-clamp (6 lines) with a 44px "Show more/Show less" toggle
  (`aria-expanded`); at or below the target it shows fully without a toggle.
  The idea has no word target (its progress entry is binary), so it always shows
  in full. Exception: the story slider on the writing index deliberately stays
  plain escaped text.
- **Story menu:** the header dropdown is a normal anchored dropdown (absolute,
  right-aligned under the ☰ button) on ALL viewports - the mobile fixed
  bottom-sheet override was removed; the bottom-sheet pattern no longer exists
  anywhere in the project (editor toolbar dropdowns are anchored popovers too).

## Editor polish (prompt 31)

- **Undo/redo fixed:** the toolbar buttons existed and tracked their disabled
  state, but `MARK_COMMANDS` had no undo/redo entries, so no click handlers were
  attached (no-op buttons). Fixed in `assets/editor/main.js`
  (`undo: e => e.chain().focus().undo().run()`, same for redo; the StarterKit
  history extension was already bundled) and rebuilt with `npm run build`
  (esbuild -> `public/assets/js/editor.js`). While at it, `package.json` gained
  the two tiptap v3 packages the source already imported
  (`@tiptap/extension-highlight`, `@tiptap/extension-list`, pinned to the locked
  3.31.4) - the documented build was broken without them.
- **Save draft:** "Save draft" button next to Save/Cancel on the chapter edit
  form AND in the sticky save dock. It POSTs the existing save endpoint via
  fetch with `Accept: application/json` + `X-Requested-With: XMLHttpRequest`;
  the endpoint answers `{ok:true}` (200) or `{ok:false, errors:[...]}` (422) -
  same validation/guards, no duplicated logic, no new route. No navigation, no
  reload, caret/focus untouched; toasts on success/failure.
- **Sticky save dock** (`.editor-save-dock`, fixed bottom-centered with
  `env(safe-area-inset-bottom)`): fades in only on meaningful DOWNWARD scroll
  (delta > 24 px), fades out 1.2 s after scrolling stops; upward scroll or
  typing alone never shows it. Hidden state uses `visibility` (not focusable).
  Contains Save (normal form submit) + Save draft. The static form footer is
  unchanged.

**Manual checklist:** type mid-text -> scroll down -> dock fades in -> "Save
draft" -> toast, caret untouched -> keep typing; stop scrolling -> dock fades
out; scroll down again -> dock returns; undo/redo buttons work on desktop and
mobile.

## Session / CSRF expiry (prompt 32)

**Root cause (diagnosed):** the CSRF token lived in two places - the
`sessions.csrf_token` column and the `cb_csrf` session cookie. When the browser
lost the session cookie (restart with "continue session", eviction) while the
persistent `cb_session` cookie still logged the user in, a NEW cookie token was
generated that no longer matched the stored one -> every POST failed with 403
while the page still looked logged in. SW-cached page snapshots amplified this
(old embedded token). **Fix:** no rotation - while a session exists,
`sessions.csrf_token` is the single source of truth and the cookie is synced to
it, so the token is stable for the whole session lifetime and cached snapshots
stay valid until the session expires.

- **A CSRF 403 is never silent:** AJAX POSTs get `403 {code:'csrf_expired',
  login:...}`; app.js wraps `fetch` globally - on any POST 403 it stashes a
  rescue draft (editor pages), shows the "Session expired" toast and redirects
  to `/login?return=<current>&expired=1`. Plain form POSTs get a 302 to the same
  URL; the login page shows the notice via `expired=1`. After re-login the
  `return` parameter (same-origin paths only) lands the user back where they were.
- **Draft rescue:** on a 403 on the chapter edit page, the current editor
  Markdown is stashed in `localStorage['draft-rescue/<project>/<chapter>']` with
  a timestamp. After re-login + return, a non-blocking banner at the top of the
  editor offers Restore (fills the editor via the hidden textarea + reload) /
  Discard. The slot is cleared on every successful save (draft and form).
- **Logout always works:** `/logout` bypasses the CSRF check (a mismatch means
  the session state is broken - destroying it is exactly what the user wants);
  the anomaly is logged via `error_log`.
- **Early detection:** navigation already hits the auth guard (expired session
  -> redirect to login). Additionally a heartbeat in app.js pings
  `GET /session-check` (204 authed / 401 not, network-only in the SW, no
  rendering) on `visibilitychange` -> visible AND online, throttled to once per
  5 minutes; on 401 it toasts and redirects to login with the return URL.

## Chapter illustrations (prompt 33)

- Each chapter can have ONE image, uploaded in the chapter edit form (block
  between slug and editor): preview, multipart upload, "Remove image".
  Storage: `data/chapters/<chapterId>.<ext>` via the existing
  `Core\ImageStore` (already generalized - directory is a parameter, no
  avatar-shaped code left; no changes needed). Validation identical to
  avatars/portraits: jpeg/png/webp/gif, max 5 MB, verified via `getimagesize`,
  traversal-safe names. Column: `chapters.image_path` (migration v16, nullable).
- Serving: `GET /writing/{id}/chapters/{slug}/image` - guarded exactly like the
  chapter view (members only, strangers get 404), served with the image mime
  type; pages reference it with a `?v=<filemtime>` cache-buster.
- Read page: chapters WITH an image render it above the chapter text in a
  bounded container (max-height 320px, `object-fit: cover`); chapters without
  render nothing. Chapter list and slider deliberately unchanged.
- Offline: chapter image URLs join the per-story offline manifest, so a
  precached story serves its illustrations offline from `offline-stories-v1`.
- Export: the ZIP gains `images/chapter-<id>.<ext>` and the chapter's markdown
  file starts with `![title](images/chapter-<id>.<ext>)`. (Cover export does
  not exist yet - noted, not added here.)

**Manual checklist:** upload an image in a chapter (mobile + desktop) -> shows
on the read page -> replace it -> remove it -> make the story available offline
-> airplane mode -> chapter shows the image -> export the bundle -> image file
present and referenced.

**Draft-safe by design (prompt 34):** the chapter image upload/remove are
fetch-only (AJAX multipart) and live OUTSIDE the save form - they never
navigate, never re-render the edit page, and never touch the editor DOM, so
unsaved text and caret survive. The browser pre-validates type
(jpeg/png/webp/gif) and size (5 MB) BEFORE anything is sent; server-side the
image routes answer JSON only (`{ok:true,url,version}` / 422 `{errors:[...]}`),
never an HTML re-render. Limits are shown in the upload UI (5 MB, formats).

**Manual phone-only checklist:** upload a normal image -> toast + preview
swaps, typed text still in the editor untouched -> try an oversized camera
photo (> 5 MB) -> friendly size error, NOTHING sent, text still there ->
remove image -> preview placeholder returns, text still there -> save ->
image persisted.

## Chapter rename in one place (prompt 35)

- The chapter edit form carries **Name + Slug together** (Name = the assigned
  outline entry's title, editable; Slug editable as before). Saving (form save
  AND draft save - same action) updates synopsis title, slug and content in one
  transaction. Empty name = validation error, no partial save.
- **Draft save returns the canonical URL**: the JSON branch always answers
  `{ok:true, url:"/writing/{id}/chapters/{newSlug}"}`; the client moves the form
  action and `history.replaceState` to it - a rename via draft save can never
  leave the next save targeting the stale old slug (which 404s). No reload,
  caret/content untouched. Other slug-bearing links on the already-rendered
  page (chapter list, breadcrumbs, image URLs) stay stale until the next full
  load - documented behavior.
- The outline (synopsis) form shows its OWN slug as a **muted plain-text line**
  ("Outline address: {slug} - ... chapter page") with a link to the assigned
  chapter's edit page - no readonly input anymore, and the value is not part
  of the submitted form data. On CREATE the slug input stays editable (it is
  genuinely settable exactly once there).
- Old chapter-slug URLs 404 permanently after a rename - deliberate, no aliases.

**Manual checklist (phone-friendly):** open a chapter's edit form -> change Name
AND Slug -> draft save -> toast, address bar shows the new slug (a refresh
lands there) -> form save -> everything persisted -> the outline list shows the
new name -> the outline edit view shows the grey "Outline address" line with
the hint instead of an input.

## ONE story order - sorting via single-step arrows (prompt 38)

- **Single authority (prompt 36, unchanged):** `chapter_synopses.position`;
  chapters derive their order via the assigned synopsis. Endpoints
  `POST /writing/{id}/synopses/reorder` and `.../chapters/reorder` (full ordered
  id list, chapter reorder re-sorts the outline in parallel, unassigned-anchor
  rule, foreign ids 404, JSON `{ok:true}`).
- **THE sorting interface is exactly one interaction: the single-step up/down
  arrows** per row (44px, i18n aria-labels, owner-only, hidden under
  `body.is-offline`). Tap = neighbor swap; **hold = accelerated repeat**
  (first repeat after 350 ms, then every 350 ms, dropping to 100 ms after
  1000 ms of holding; stops on release/leave/cancel; keyboard gets native
  keydown autorepeat on the focused button). Drag & drop and move-to-top/bottom
  were removed after device testing - do not re-add without a device test.
- **Endpoint economy:** the DOM reorders locally while holding; the full new
  order (FormData `ids[]`) syncs at most once per 500 ms plus one final sync on
  release - never one request per row. Last server-confirmed order is kept;
  on failure the DOM reverts to it + error toast.
- Export ZIP and offline manifest follow the story order.

**Manual phone checklist:** tap up/down -> neighbor swap; HOLD up ->
accelerated run across several rows, throttled sync (network tab: max one
request per 500 ms while holding); reload -> persisted; same in the other
list -> both stay consistent; buttons hidden in airplane mode; export ZIP
follows the story order.

## Excerpt slider (prompt 39)

- **Where:** shared partial `templates/_story_slider.php`, rendered by the
  writing dashboard AND the admin view (`/users`) with the SAME selection logic
  (`StorySlider::slides()` over the current user's own stories).
- **Content filter:** a text block qualifies only with strictly MORE than 20
  words (trim + whitespace split, counted on the plain text as displayed;
  exactly 20 = excluded, 21 = included). Chapters additionally need more than 3
  paragraphs; excerpts stay capped at 80 words, plain text (no markdown). If
  nothing qualifies, no slider markup is rendered at all (no empty shell).
- **Uniform height:** the content area gets one height measured from the
  tallest current block after render (JS measurement via a temporary
  static/hidden `is-measuring` state - pure CSS stretch cannot measure content),
  recomputed on window resize (debounced 150 ms). Height is constant per content
  set, so sliding never jumps vertically; mobile and desktop behave the same.

**Manual phone checklist:** open the dashboard -> all slides same height, no
vertical jump while sliding -> rotate the phone -> height adapts -> a very short
teaser no longer appears in the slider -> the admin view (/users) shows the
slider too.

## Polish pass (prompt 40)

- **Edit views fully localized:** all edit/admin templates use i18n keys only
  (audit fixed: outline field labels like "Short Description", the slug
  placeholder/title hint, the slug-taken error messages, the admin role
  labels). A static blacklist guard (tests/Polish40Test) scans the audited
  templates with PHP blocks/comments stripped and fails on hardcoded English
  UI literals.
- **Sort arrows are a vertical stepper:** up above down at the row edge, one
  44px-wide cluster (fits 360px rows; table scrolls horizontally if needed).
  Hold-to-repeat + throttled sync unchanged.
- **Synopsis markdown coverage:** outline view, chapter view (incl. the
  synopsis summary block), character/background views and the dashboard
  outline fields all render through the safe markdown renderer (escape-then-
  format, whitelisted subset). The excerpt SLIDER stays plain text -
  documented exception. The outline TABLE cell stays a truncated plain preview.
- **Unified line spacing:** one `--prose-line-height: 1.8` in `:root`, used by
  BOTH the editor prose (`.editor-prose`, editor.css - outside the bundle)
  and the reading views (`.content`). Prose headlines at 120% scaling
  untouched.

**Manual phone checklist:** switch UI language -> edit views localized; sort
arrows sit above each other, hold-to-repeat works; a formatted synopsis
(bold/list) renders in chapter view and outline; reading text breathes
like the editor text (360px + desktop).
## Topbar (prompt 41)

- **ONE row on every viewport** (mobile/PWA ≤480px included: icons only, labels
  hidden, no stacking/wrapping): wordmark **OpenContenBase** left (brand anchor
  to `/writing`, never underlined), right-aligned icon cluster from right to
  left: **avatar/account dropdown, pen (Writing), page (Pages, admin only),
  magnifier (search placeholder)**. Anonymous: wordmark + Sign in only.
- All icons are inline SVG (currentColor) in 44px targets with aria-labels.
  Desktop shows Writing/Pages as text + icon; mobile shows icons only.
- **Avatar dropdown** (existing `data-dropdown` mechanism, right-aligned under
  the avatar, 44px items): avatar image if present (`/avatars/{id}?v=`),
  otherwise a CSS initials circle (first two letters, uppercase). Items:
  Profile (/profile), Users (/users, admin only), Logout (POST /logout with
  `data-menu-keep` stopPropagation so the menu stays open until the POST fires).
- **Search placeholder:** `#nav-search` button is INERT (aria-disabled, title
  = `nav_search` key). Stable hook for the upcoming search prompt: the element
  id **`nav-search`** - wire it there without markup changes. No search route
  exists yet.
- **Active state:** `aria-current="page"` on the matching icon (Writing for
  /writing*, Pages for /pages*, Users for /users*, Profile for /profile*),
  styled with variables (accent color + code-bg tint).
- **"New page" left every menu** - creating a page works via the button inside
  the pages list view (same pattern as "new novel" in Writing).

**Manual phone checklist (admin):** ONE row at 360px (wordmark left, 4 icons
right) -> tap pen -> Writing, pen highlighted -> tap avatar -> dropdown
Profile/Users/Logout -> logout works -> re-login -> pages icon -> /pages with
"New page" button there -> magnifier visible and clearly inert. Non-admin: no
pages icon, no Users item. Without avatar image: initials circle shows.

## Full-text search (prompt 42)

- **Page-based, not fancy:** the topbar magnifier (`#nav-search`) links to
  `GET /search` - a dedicated page with a search form on top and results below.
  GET form => searches are bookmarkable and back-button friendly. No overlay,
  no live-as-you-type. Hidden under `body.is-offline` (needs the server).
- **Technology decision (deliberate):** LIKE-based search, NOT FTS5 - private
  app, small text volume, zero index-sync complexity. **Upgrade path:** if the
  data volume ever grows, migrate to SQLite FTS5 (documented here, not built).
- **Scope:** all texts of the user's own projects (owner or member): chapter
  texts (latest revision), synopsis titles + summaries, project idea and short
  description. Characters/backgrounds are deliberately NOT covered yet
  (candidates for a later prompt).
- **Query semantics:** whitespace-split, ALL terms must match (AND). LIKE
  wildcards in the input (`%`, `_`, `\`) are escaped with `ESCAPE '\'` - a
  query can never inject wildcard semantics. **Case folding limitation:**
  SQLite LIKE is case-insensitive for ASCII only; non-ASCII case variants
  (e.g. German umlauts) may not match. **Limit:** max 50 results with a
  "showing the first 50" hint.
- **Result anatomy:** linked title (chapter view / outline view / project
  page), story name for context, type badge (i18n), an escaped context snippet
  (~±80 chars around the first match) with the terms wrapped in `<mark>`.
  Highlighting happens on the escaped snippet only - never raw HTML injection.

**Manual phone checklist:** tap the magnifier -> search page opens, keyboard
up -> type a word from a chapter -> results below, term highlighted -> tap a
result -> lands on the chapter -> back -> two-word phrase (both terms in one
chapter) -> hit -> nonexistent term -> friendly empty state -> airplane mode ->
magnifier hidden.

## Architecture

- **Generic content objects**: `content_objects` (UUID, `type`, `slug`) instead of a fixed `pages` table in the core; modules bring their own tables.
- **ModuleInterface contract**: `id()`, `routes()`, `migrations()`, `contentTypes()`, `resolveLink()` – the core knows no module details.
- **Versioned migrations per module**: `schema_versions (module, version)`, executed by `Core\Migrator` in individual transactions.
- **Generalized internal links**: `[[type:slug]]` in content, resolved via the module registry (`ModuleRegistry::resolveLink`); unresolvable links render as broken-link markers.
- **CommonMark + GFM** via `league/commonmark` – raw HTML is escaped, unsafe links neutralized (`allow_unsafe_links: false`, `DisallowedRawHtml`).
- **Array-based i18n**: `lang/<code>/<domain>.php` files (English default plus German, Spanish and French); lookup falls back to English, then to the raw key – missing translations never break the UI.

## Stack

| Component | Choice |
| --- | --- |
| Language | PHP >= 8.2, `strict_types`, PSR-4 via Composer |
| Database | SQLite (WAL, `foreign_keys ON`, `busy_timeout 5000`) |
| Dependencies | `league/commonmark ^2.4` |
| Dev | `phpunit ^10`, `phpstan ^1.10` |
| CI | GitHub Actions: syntax check, phpstan, phpunit on every push/PR |
| Frontend | Server-rendered PHP templates, Tiptap-based WYSIWYG Markdown editor (esbuild bundle), minimal vanilla JS (Cmd+S save, auto slugs) |

## Smoke test (local, end-to-end)

`smoke-test.sh` boots the built-in PHP server on **127.0.0.1 only** with a fresh temporary database (your `data/contentbase.sqlite` is not touched) and probes the critical paths:

1. First start: every route (e.g. `/login`) redirects to the setup page (`/setup`); the setup form renders
2. Create the first admin account via the setup form (username + password, guest-CSRF cookie + token); redirects to the login page and `/setup` is 404 afterwards
3. Log in with the created credentials; the writing dashboard renders (`/writing`) with the new-story form
4. Account language switch to German via `POST /profile/language` (incl. CSRF) and German UI check
5. Language dropdown on the profile page
6. Switch back to English
7. Pages module (admin) and 404 handling for unknown stories
8. Login page renders for guests

All steps verified green locally (fresh instance, temp database). CI does not run the smoke test - it is a manual probe against a fresh or running instance.

```bash
composer install
./smoke-test.sh
```

Already running your own instance? Probe it instead (uses the real database):

```bash
BASE_URL=http://localhost:8080 ./smoke-test.sh
```

The script needs `php-cli`, `php-sqlite3` and a command-line HTTP client, exits non-zero on failure and cleans up the temp instance on exit.

## Automated checks (CI)

On every push and every pull request, a check runs automatically via GitHub Actions (`.github/workflows/ci.yml`):

1. **Syntax check**: `php -l` over all PHP files in `src/`, `modules/`, `public/`
2. **Static analysis**: `phpstan` over `src/` and `modules/`
3. **Tests**: `phpunit` over `tests/`

Run the same checks locally:

```bash
vendor/bin/phpstan analyse src modules --no-progress
vendor/bin/phpunit --no-progress
```

A run takes about a minute; green check mark on the commit/PR = all good, red X = error message in the log.

## Getting started

```bash
composer install
php -S localhost:8080 -t public
```

> **Note on `composer.lock`:** The lock file is intentionally not checked in (see `.gitignore`). It is created locally by `composer install` and pins the exact package versions there. When debugging "works on my machine" situations or after `composer update`, remember that every system has its own lock file – document versions if needed.

## Structure

```
src/Core/          Kernel, Router, Database, Migrator, Auth, Renderer, Registry, Translator, Diff, LoginThrottler
bin/               CLI tools (user management: bin/user)
lang/              Language files: en/ (default), de/, es/, fr/, one file per domain (core, writing, pages)
modules/Pages/     Reference module (routes, migration, controller, templates)
modules/Writing/   Writing app: projects, chapter synopses, chapters, characters, relationships, backgrounds
templates/         Layout, Login, Profile, Users, Error
docs/              Project docs: mobile-audit.md (mobile-first findings), more as needed
public/assets/css/ master.css (master theme, :root custom properties), editor.css (editor styles, themed via the same variables)
public/assets/js/  app.js (page glue), editor.js (Tiptap bundle), story-slider.js
public/index.php   Front controller
```

## Theming

All styling lives in external stylesheets loaded by the layout; no template
contains inline `<style>`/`<script>` blocks (the Tiptap JS bundle `editor.js`
and `story-slider.js` stay separate files).

**Load order** (`templates/layout.php`): `master.css` -> `editor.css` ->
active theme `themes/<slug>/css/theme.css` -> user override
`overrides/css/theme.css` (all theme/override links carry a `?v=filemtime`
cache-buster, because the service worker caches `/assets/` cache-first).
Same for JS at the end of `<body>`: app.js, editor.js, story-slider.js, then
optional theme `js/theme.js`, then optional override `js/theme.js`.

- **Master theme**: `public/assets/css/master.css` holds all rules and every
  color/font in a `:root` variable block (base colors, stance groups, slider,
  diff, progress, avatar palette, fonts, `--topbar-bg`/`--topbar-ink`/`--link`/
  `--button-ink`/`--button-padding`/`--button-width`, `--code-bg`,
  `--highlight`, `--accent-soft`, `--shadow`, `--avatar-ink`). `editor.css`
  is our hand-maintained editor stylesheet and contains **no literals outside
  `:root`** - it only references the shared variables. Enforced by
  `tests/ThemeExtractionTest.php` (no color/font literals outside `:root` in
  either file).
- **Theme registry**: themes are plain static folders under
  `public/assets/themes/<slug>/` with a machine-readable `theme.json`
  (`name`, `version` required; optional `developer`, `theme_color`,
  `background_color`, `icons`), `css/theme.css` (variables only - the rule
  "override variables, never classes" is test-enforced) and optional
  `js/theme.js` (first-party trusted code, same trust level as app.js).
  `Core\ThemeRegistry` scans the live folder, so deployment-only themes appear
  automatically; slugs are strictly validated (no path traversal).
- **Shipped example theme**: **Nerdline** (green brand variant by nerdline media
  solutions) lives at `public/assets/themes/nerdline/`. The **default stays
  plain master.css** (`users.theme` defaults to `'default'` = no theme); the
  theme is picked per user from the dropdown on `/profile` (next to the
  language), which lists only installed theme folders - when none are
  installed, the Theme section shows an info message instead of a dropdown.
- **Themes are deployment artifacts, not git content**: `.gitignore` excludes
  `public/assets/themes/*` except `nerdline`, and `public/assets/overrides/`
  entirely - additional themes are dropped on the server, and a power user's
  own override (css/js) always loads last and wins, so users never edit
  tracked core files and updates never touch their theme.
- **PWA note**: `manifest.webmanifest` is static (green, matching Nerdline);
  the `<meta name="theme-color">` follows the active theme's `theme_color`.
  A dynamic per-theme manifest from `theme.json` is a documented follow-up.

## Mobile-first

The audit and the fix phases are tracked in [docs/mobile-audit.md](docs/mobile-audit.md).
Strategy: **desktop stays the base** - all mobile adjustments live in two
override blocks at the END of `master.css`: `@media (max-width: 768px)`
(tablet) and `@media (max-width: 480px)` (phone). Nothing changes visually
above 768 px.

- **Tables**: every list `<table>` is wrapped in `<div class="table-scroll">`
  (`overflow-x: auto; -webkit-overflow-scrolling: touch`) - tables keep their
  natural width and scroll sideways on phones instead of squeezing columns.
  Recipe for new views: always wrap tables in `.table-scroll`
  (enforced by `tests/MobileFirstTest.php`).
- **Touch targets**: buttons, nav links and slider dots have a 44 px minimum
  hit area (padding-based, no font growth) - base CSS, not breakpoint-bound.
- **Topbar**: wraps via `flex-wrap` (pure CSS, no hamburger/JS); below 480 px
  it stacks brand over nav.
- **Graph**: the SVG keeps its 900 px design width; below 768 px
  `.graph-wrap` scrolls sideways (`.relationship-graph { min-width: 900px }`)
  so labels stay legible, and a translated hint (`graph_scroll_hint`, visible
  only below 768 px via `.graph-scroll-hint`) tells the user to swipe.
- **Slider**: below 768 px the excerpt slides are not clipped anymore - the
  active slide defines the height (`min-height: 0` on `.story-slides`,
  `overflow: visible`), the cross-fade and dots keep working.
- **Forms**: `select` elements render full-width below 768 px like inputs
  (`select { width: 100%; max-width: 100% }` in the 768 px block).
- **Dashboard actions**: below 768 px the secondary actions (export) form a
  labeled group (`more_actions`, translated) with full-width buttons; the label
  is hidden and the layout unchanged above 768 px.
- **Users table**: below 768 px the inline action forms (role select, password
  reset, delete) stack vertically inside the `.table-scroll` wrapper instead of
  overflowing their cells.
- **Progress bars**: below 768 px the label wraps below the bar
  (`.progress { flex-wrap: wrap }`, `.progress-label { flex: 1 1 100% }`)
  instead of squeezing the track.
- **Overflow safety (base rules, all viewports)**: `.content` images, `pre`
  blocks and tables get `max-width: 100%` (`pre` also `overflow-x: auto`), and
  long words wrap via `overflow-wrap: break-word` on `main`, `.card`, `.notice`
  and `.badge`.

## PWA stage 2b: offline writing dashboard + per-story switch

**Offline entry point is now the real writing dashboard** (`/writing`), not the
fallback page:

- SW strategy: `/writing` is **network-first** (always fresh online) with the
  cached copy as offline fallback; the copy lives in the story cache
  (`offline-stories-v1`, survives VERSION bumps). All other `/writing/*` pages
  stay network-only unless individually precached per story (SWR on cache hit).
- `app.js` **auto-warms** on SW-controller ready: precaches `['/writing']` plus
  every `img[src^="/avatars/"]` URL found in the DOM. A **60-minute timer**
  re-warms the dashboard and re-precaches index stories whose `ts` is older than
  **12 h** (one story is refreshed at most every 12 h, regardless of the timer).
  Silent on success; error toast on failure.
- **Avatars** (`/avatars/*`) are **SWR** into the story cache - safe because the
  URLs carry `?v=filemtime` cache-busters - so avatars render in the offline
  dashboard and on precached story pages.
- CSRF note: the cached dashboard HTML contains a CSRF token snapshot; a stale
  token only matters for POSTs, which require the network anyway (accepted).
- Per-story offline is a **switch in the story header dropdown** (below "Novel
  Setup"): checkbox `role="switch"`, custom CSS from variables only; toggling
  runs manifest fetch -> `PRECACHE_STORY`/`REMOVE_STORY` -> localStorage index
  `offline-stories` (+ `ts`); busy = disabled, failure reverts + toast; clicking
  it does not close the menu. Hidden without an SW controller (HTTP dev).
- Offline dashboard UX: while `!navigator.onLine`, `body.is-offline` is set and
  project rows NOT in the offline index get `.is-online-only` (links disabled,
  "Online only" hint via CSS); rows in the index stay fully usable. Reverts on
  `online`. Purely client-side.
- `offline.html` stays as the last-resort fallback with the offline library.
- SW `VERSION` bumped with every asset change (currently v6).

**Manual checklist (device):** airplane mode -> app opens on the dashboard with
stories listed and avatars visible; offline stories openable, non-offline rows
muted with hint -> toggle a story offline via the dropdown switch -> open it
offline -> back online -> rows revert, silent refresh runs (check switch state /
DevTools cache). iOS Safari + Android Chrome + installed PWA.

## PWA icons (code-generated)

The app icons are **drawn in code** - no binary source file, no internet access:

```bash
php scripts/generate-pwa-icons.php
```

The script (ext-gd) renders a rounded-square canvas with a vertical `#14532d` -> `#16a34a` gradient and a white motif (open book + base bar), and writes:

- `public/assets/icons/icon-192.png` (192x192, motif drawn natively at this size)
- `public/assets/icons/icon-512.png` (512x512, full-bleed motif)
- `public/assets/icons/icon-512-maskable.png` (512x512, motif at 70% for the maskable safe zone)

Colors and all proportions are named constants at the top of `scripts/generate-pwa-icons.php` - tweak them there and re-run the script; commit the script and the three PNGs together so they never drift. Verified by `tests/PwaIconTest.php` (exact dimensions, loadable PNGs, brand colors).

## PWA (stage 1: install + offline reading)

Stage 1 makes the app installable and readable offline. Plain static files, no build step: `public/manifest.webmanifest`, `public/sw.js` (root scope `/`), `public/offline.html`, plus a guarded registration block in `public/assets/js/app.js`.

- **Install**: the layout links the manifest, `<meta name="theme-color" content="#16a34a">` and an apple-touch-icon. Manifest: name `OpenContentBase`, short name `OCB`, `start_url: /writing`, `scope: /`, `display: standalone`; `theme_color`/`background_color` come from the **icon palette** (`#16a34a`/`#14532d`), not the blue web theme. Icons are the three code-generated PNGs (incl. `purpose: "maskable"`).
- **Offline behavior by route class** (SW `VERSION = 'v1'`, versioned caches):
  - `/assets/...` + manifest: **cache-first** (versioned static cache).
  - Public reading pages (`/`, `/pages...`, `/blog...`): **stale-while-revalidate** for GET.
  - Other app pages (`/login`, `/profile`, `/users`, ...): **network-first** for GET; the cached copy is served only when the network fails.
  - Writing module (`/writing...`): **network-only, never cached**; on failure the offline page is served. Offline editing is out of scope.
  - POST/PUT/DELETE: never cached; on failure a navigation gets the offline page.
  - Any failed navigation without a cache entry gets `/offline.html` (precached at install; shows the offline message in en/de/es/fr picked via `navigator.language`, with a retry button).
- **Update flow**: the SW calls `skipWaiting()` + `clients.claim()` on activate and deletes caches of older `VERSION` keys; `app.js` listens for `updatefound`/`controllerchange` and shows a translated toast ("Update available - reload" / "Reload now", keys `core.update_available` / `core.reload_now` in all four languages) with a reload action.
- **Dev limitation**: registration is guarded by `window.isSecureContext && 'serviceWorker' in navigator`, so the plain-HTTP dev host (`opencontentbase.test`) stays completely untouched and warning-free; the app itself is unaffected either way.

**Manual verification checklist** (the SW runtime needs an HTTPS host or `localhost`; it is not unit-testable - `tests/PwaStage1Test.php` pins the static artifacts):

1. Serve over HTTPS (or `php -S localhost:8000 -t public`): the browser offers the install prompt; after install the app opens standalone with the green icon.
2. Visit a few reading pages online, then go offline (DevTools): reloading them still works (stale-while-revalidate / network-first cache).
3. Offline, open a `/writing/...` URL: the offline page appears; editing forms require a connection.
4. Deploy a new SW `VERSION`: the update toast appears; "Reload now" activates the new worker.

**Known limitations**: (a) offline-cached reading pages render the **guest topbar** for logged-in users (the SW cannot read the session); (b) offline app pages show the **last-seen state**; forms and edits always require a connection.

## Languages (i18n)

The UI is fully translated via flat PHP array files – no gettext, no tooling, no build step.

- **Files**: `lang/<code>/<domain>.php` returns a `key => string` map. Domains: `core` (auth, profile, users, nav), `writing`, `pages`. English (`en/`) is the **default and source of truth**; `de/` (German), `es/` (Spanish) and `fr/` (French) are complete translations with identical key sets (enforced by `tests/TranslatorTest.php`, which fails if keys drift apart).
- **Full UI coverage**: all views (core, pages and writing module templates) render their labels, buttons, confirm dialogs, placeholders, table headers, empty states and alt texts through `t()` - no hardcoded UI strings in templates.
- **Adding a language**: copy `lang/en/`, translate the values, keep the keys, and add a `lang_<code>` entry to every `core.php`. The language then appears automatically in the profile dropdown and in `Translator::availableLanguages()`.
- **Lookup**: `t('domain', 'key', ['name' => $value])` – helper is globally available. Fallback chain: **active language → `en` → raw key**, so a half-finished language file never breaks the UI. `{name}` placeholders are replaced after lookup.
- **Language selection** (in order): per-account setting (`users.language`, set via the profile page) → `cb_lang` cookie → `Accept-Language` header → English default.
- **Account settings**: the profile page (`/profile`) has a language dropdown listing all available languages with their native names; `POST /profile/language` persists the choice (CSRF-protected, unknown codes rejected).

**Add your own language** (this is the open-source workflow):

1. Copy the English default: `cp -r lang/en lang/<code>` (e.g. `lang/pt`)
2. Translate the values, keep the keys unchanged – a missing key simply falls back to English
3. Done – the language automatically appears in the profile dropdown (`Translator::availableLanguages()` scans `lang/`); add a `'lang_<code>'` entry (e.g. `'lang_pt' => 'Português'`) in every `lang/<code>/core.php` for the native name

For translators there is nothing to install: plain text editor, PHP array syntax, and the parity test reports untranslated keys on the next `phpunit` run.

## Writing module: story dashboard (snowflake)

Each story has a dashboard (`/writing/{id}`) that follows the snowflake method top-down:

- **Novel Setup** (`/writing/{id}/setup`): title and album cover upload (JPG, PNG, WebP or GIF, max 5 MB). Covers are stored in `data/covers/` and delivered through an access-checked route (`GET /writing/{id}/cover`); only the story owner can upload or remove a cover. The setup page also holds the "Progress Targets" fieldset (see below), editable by the owner only.
- **Idea**: the story's core in one sentence (logline).
- **Short Description** (blurb): the story in one paragraph – setup, three turning points, ending.
- **Extended Synopsis**: the whole story line in one detailed draft.
- **Chapter Outlines** (chapter synopses): the plan for each chapter – title and a short summary of what happens; each outline shows whether the prose is already written.
- **Characters**: appearance, biography, motivation and wounds.
- **Relationship Web**: who knows whom, how they are connected – and where the conflict lies. Relations are two-layer: the **kind** describes the structural relation (role) and the **stance** describes the feeling – both directional, so A->B may be `spouse` + `love` while B->A is `spouse` + `hatred`. Uniqueness rule: one relation per character pair per direction, regardless of kind or stance – enforced by both the application validation and the database UNIQUE index on `character_relations (from_character_id, to_character_id)` (migration v14); the stance column was added in migration v15 (nullable, old rows render as neutral).
- **Backgrounds**: the world your story stands on – its historical, geographical, religious and political context.

## Writing module: sharing state on the story overview

The overview (`/writing`) lists every visible project with its sharing state. All members are fetched with ONE grouped query (`ProjectAccess::membersForProjects`, grouped by project id in PHP - no per-row queries):

- **Own projects**: after the title an inline avatar stack - overlapping 28 px circles with white initials on a deterministic tone picked from the `--avatar-1..6` palette in `master.css` `:root` (child themes override variables only; `border: 2px solid var(--surface)` + negative margin create the overlap). Cap: the first 3 members; a final muted `+N` circle counts the rest. The stack's `title` attribute lists all member names (comma-separated), the `aria-label` reads the translated "Shared with {names} ({count}) - manage sharing".
- **The stack is a link** to the story's setup page (`<a class="avatar-stack share-stack" href="/writing/{id}/setup">`), a sibling of the title link (never nested). Touch devices cannot hover the tooltip, so the link is how the `+N` counter is resolved on mobile: the setup page's **Sharing** block lists ALL shared accounts (avatar circle + username + role per row, revoke buttons inline).
- **Shared projects** (you are a member): a "Shared by {name}" hint with the owner's single avatar circle - no stack, and deliberately NO link, because the setup page is owner-only (`GET /writing/{id}/setup` returns 403 for members).
- **Own projects without members**: no sharing block at all.
- The stack is fixed-size and inline (28 px circles, 24 px advance), so it needs no responsive rules and stays safe at 360 px.

## Writing module: story excerpt slider

Once a user has written a real chapter (more than three paragraphs), the writing dashboard (`/writing`) shows a header slider with excerpts from their own stories:

- **Qualifying chapters**: only chapters of projects the user owns, with more than three paragraphs (paragraphs are separated by blank lines; empty or non-text blocks do not count).
- **Excerpt**: one random paragraph per qualifying chapter, reduced to plain text (Markdown markup stripped) and truncated to 80 words – at a sentence boundary if possible, otherwise with an ellipsis.
- **Slides**: at most three excerpts, each labelled with the story title and a link to the chapter.
- **Session-stable selection**: the random pick is deterministically seeded from the session CSRF token, so the same session always shows the same slides; a new session picks fresh excerpts.
- **Rendering**: CSS cross-fade without JavaScript for a single slide; `public/assets/js/story-slider.js` adds automatic rotation (8 s) and navigation dots for two or more slides.
- **Privacy**: only the user's own chapters are ever shown; shared stories of other users do not qualify.

## Writing module: export & import as a Markdown bundle (format version 1)

Every story dashboard has an **Export** button (`GET /writing/{id}/export`, owner and members only) that downloads a ZIP archive – a portable, human-readable Markdown bundle with one file per object. The format is **stable (format version 1)** and documented here as the contract for import tools.

### ZIP layout

```
story.md                       story overview
synopses/{slug}.md             one file per chapter synopsis
chapters/{slug}.md             one file per written chapter
characters/{slug}.md           one file per character
backgrounds/{slug}.md          one file per background
relations.json                 relationship web as structured data
bundle.json                    manifest: format version, story metadata, object counts
```

### File format

- Each Markdown file starts with a **YAML frontmatter** block (`---` fenced): `uuid`, `slug` (where applicable), `type`, `title`, `created_at`, `updated_at` (latest revision, where tracked) and type-specific fields – chapters carry `synopsis_uuid` (the assigned synopsis).
- Frontmatter values are always double-quoted with escaped backslashes/quotes/control characters, so titles containing colons, quotes or dashes cannot inject YAML structure.
- The body below the frontmatter is the **stored raw Markdown, unmodified** (no re-rendering).
- `story.md` contains the Novel Setup metadata in frontmatter and the Idea / Short Description / Extended Synopsis as `##` sections.
- `relations.json` holds one entry per relation: `uuid`, `from_uuid`, `to_uuid`, `kind`, `conflict` (stored description) and a `uuids` object with all three ids for convenience.
- `bundle.json` records `format_version: 1`, `story_uuid`, `story_title`, `exported_at` (UTC) and `object_counts` per entity type.

### Implementation notes

- Built on PHP's bundled `ZipArchive`, writing to a temp file (no dependency additions).
- Slugs are sanitized to `[a-z0-9-]` for archive paths; download filename is the slugified story title (`{story-slug}.zip`).
- Empty stories produce a valid ZIP containing only `story.md` + `bundle.json`; `relations.json` is omitted when no relations exist.
- **Server requirement:** the export needs the PHP ZIP extension (`ext-zip`, listed in composer `suggest`). Servers without it never crash: the exporter guards the extension up front (`ExportUnavailableException`), and the controller renders a translated, friendly error page (503, "export unavailable") instead of a fatal `Class "ZipArchive" not found`; other server-side export problems (temp directory, disk space) render a 500 error page. Tests substitute a failing export provider to cover both error pages.
- Tests: `tests/StoryExportTest.php` covers ZIP structure, frontmatter escaping and round-trip of special characters, exact body preservation, relations references, access control (stranger gets 403, no ZIP), the empty-story case and the friendly error pages for missing/broken export capability.

### Import (format version 1)

`GET/POST /writing/import` (login required) uploads a format-v1 bundle ZIP
(max 10 MB) and imports it as a **new story** owned by the importing user -
the counterpart to the export for instance-to-instance migration and
restores from an exported archive. The writing dashboard carries an
"Import story" link next to the "New story" form.

- **Always a new story, never a merge**: the import never touches existing
  data. If the source story still exists elsewhere, both coexist with
  different UUIDs.
- **UUID remapping**: every imported object gets a fresh UUID via a
  source-UUID -> new-UUID map, so chapter->synopsis and relation->character
  references stay intact after the import.
- **Slugs**: source slugs are preserved, deduplicated within the new story
  (`same-slug`, `same-slug-2`, ...).
- **Conservative & transactional**: the full bundle is validated before
  anything is written (manifest present, format version 1, story.md and
  frontmatter parseable, no path-traversal entries, no dangling synopsis or
  relation references); on any inconsistency the import aborts with a
  translated error and NOTHING is written. Inserts run inside one SQLite
  transaction - a failure rolls back completely.
- **v1 scope**: bundles carry no stance, so imported relations get stance
  NULL (neutral rendering). Kinds unknown to RelationKinds are allowed -
  the graph falls back to the neutral group.
- **Security**: entry names are validated against the known bundle layout
  (no `..`, no absolute paths, no backslashes, max 1000 entries).
- **Server configuration**: the upload goes through PHP's file upload
  mechanism, so `upload_max_filesize` (and `post_max_size`) must be at
  least 10 MB - PHP's default of 2M makes bigger bundles fail with a
  friendly upload error before the importer even runs.
- **Bundle authoring note**: the schema enforces one chapter per chapter
  synopsis (`UNIQUE (chapters.chapter_synopsis_id)`), so a bundle with two
  chapters referencing the same `synopsis_uuid` is rejected as invalid.
- Tests: `tests/StoryImportTest.php` covers the golden path (build ->
  export -> import with identical chapter bodies, synopsis remapping,
  relations pointing at the new characters), the export -> import ->
  export roundtrip (bundle.json identical except story_uuid/exported_at),
  all error cases (not a ZIP, missing manifest, unsupported version,
  missing story.md, dangling references, path traversal, broken
  frontmatter), slug deduplication, unknown-kind tolerance and the upload
  form (rendering, 422 without a file, 302 to the new dashboard).

## Writing module: progress targets and dashboard progress bars

The owner defines measurable targets per section in **Novel Setup** ("Progress Targets" fieldset, `POST /writing/{id}/targets`, CSRF-protected). The dashboard then renders a slim progress bar under each section headline, computed server-side on every render (no JS, no persistence):

- **Targets table** (`project_targets`, one row per project, created with defaults on story creation): `target_chapters` (40), `target_words_total` (genre-dependent), `target_words_blurb` (150), `target_words_synopsis` (600), `target_min_characters` (3), `target_min_relations` (2), `target_backgrounds` (4). The genre is stored on `projects.genre`; a genre `<select>` auto-fills the total-words field live (pure JS, overridable).
- **Genre word defaults**: Fantasy 110,000 · Sci-Fi 100,000 · Romance 80,000 · Thriller/Crime 90,000 · Young Adult 70,000 · General 90,000. Existing stories are backfilled with `General`/90,000.
- **Calculation** (`ProjectProgress::calculate()`): ratio = actual / target, capped at 0–1.0. Word counts use the raw Markdown (with `[[...]]` links stripped); chapter prose is counted from the latest revision per chapter. The relations target is `target_min_characters × target_min_relations` (at least N relations per main character). Table sections count rows (`12 / 40 chapters`), text sections count words (`18,450 / 90,000 words`), the Idea section shows only a "set/missing" badge.
- **Overall progress**: a single weighted bar next to the title in the header – idea 5%, blurb 10%, synopsis 10%, outlines 15%, chapters 30%, characters 10%, relations 10%, backgrounds 10%.
- **Visibility**: progress bars are visible to all story members; the targets form is owner-only. Changing targets never deletes content – the bars simply recompute.
- **Tests**: `tests/ProjectProgressTest.php` covers word counting, genre defaults and fallbacks, the relations formula, latest-revision word counting, weighted overall progress and target updates (including invalid input and stranger access).

## Writing module: chapters are created from chapter synopses

The writing module separates planning from prose:

- **Chapter outlines (chapter_synopses)**: standalone entities per story that own the chapter title and an optional summary. Managed on the story dashboard ("Chapter Outlines") and on their own pages (`/writing/{id}/synopses/...`).
- **Written chapters (chapters)**: the actual prose. Every chapter has a mandatory, UNIQUE link to exactly one chapter synopsis (`chapters.chapter_synopsis_id`); the chapter takes its title from the assigned synopsis.
- **Create flow**: "New chapter" shows a dropdown of unassigned synopses of the story (server-side validated); the selected synopsis summary is displayed read-only above the Markdown editor.
- **Edit flow**: the assigned synopsis can be changed via dropdown (unassigned synopses plus the current one); the synopsis summary stays read-only; there is no title field on the chapter page (titles are edited only on the synopsis pages).
- **Delete rules**:
  - Deleting a written chapter deletes only the chapter text and detaches it from its synopsis; the synopsis (title + summary) remains intact and becomes available for a new chapter.
  - Deleting a synopsis that is currently assigned to a written chapter is blocked; the user is told to delete the assigned chapter text first or reassign it to another (or a new) synopsis.
- **Migration safety**: existing chapters are backfilled automatically - for each pre-existing chapter a matching synopsis (title from the chapter, summary from the chapter summary) is created and linked, so no data is lost.

Routes (per story `{id}`):

```
GET  /writing/{id}/synopses/new            new outline form (POST /writing/{id}/synopses creates it)
GET  /writing/{id}/synopses/{slug}         outline page
GET  /writing/{id}/synopses/{slug}/edit    edit outline (title + summary)
POST /writing/{id}/synopses/{slug}         update outline
POST /writing/{id}/synopses/{slug}/delete  delete outline (blocked while assigned)
GET  /writing/{id}/chapters/new            new chapter (synopsis dropdown + prose editor)
POST /writing/{id}/chapters                create chapter from a synopsis
GET  /writing/{id}/chapters/{slug}         chapter page
GET  /writing/{id}/chapters/{slug}/edit    edit chapter (prose + synopsis reassignment)
POST /writing/{id}/chapters/{slug}         update chapter
POST /writing/{id}/chapters/{slug}/delete  delete chapter text (synopsis is kept)
```

## Writing module: character portrait images

Characters can have one optional portrait image each (shown as a small
portrait above the character details):

- **Storage**: files live under `data/characters/<character-uuid>.<ext>`;
  the shared `ImageStore` helper is used for story covers and character
  portraits alike. The storage directory is never exposed directly -
  all access goes through the delivery route.
- **Upload rules** (server-side validated, same rules as story covers):
  JPG, PNG, WebP or GIF only, max 5 MB; the MIME type and the actual
  image content (`getimagesize`) are checked. Only story owner/members
  may upload.
- **One image per character**: uploading a new image replaces the old
  file on disk. "Remove image" (POST, CSRF-protected) deletes the file
  and sets `characters.image_path` to NULL (NULL = no image).
- **Delivery route**: `GET /writing/{id}/characters/{slug}/image`
  serves the stored file with the correct Content-Type; 404 when no
  image exists. Only story owner/members can access it (strangers get
  404, same guard pattern as the story cover route).
- **Delete cleanup**: deleting a character (controller or the central
  `ObjectDeleter` flow) removes its image file from disk.

## Writing module: mention-based character weighting

How often a character is *mentioned* in the chapter prose determines
its weight in the relationship graph:

- **Counting** (`modules/Writing/CharacterMentions.php`): case-insensitive
  occurrences of each character title in the chapter prose. Only the
  latest revision per chapter counts; alias support is out of scope.
- **On-demand cache**: counts are stored in `character_mention_counts`
  (story_id, character_id, total_mentions). A recount runs only when
  the chapter prose changed since the last count - detected via a
  cheap fingerprint (MAX revision timestamp + chapter count, stored in
  `character_mention_meta`). Reading never recomputes.
- **Level formula** (single authoritative place, `levelFor()`):
  `level = min(10, round(sqrt(mentions) * 1.5))` - 0 means never
  mentioned, 10 means protagonist-level.

## Writing module: weighted circular relationship graph

`GET /writing/{id}/graph` renders the character web as pure server-side
SVG (no JavaScript):

- **Layout** (`modules/Writing/RelationshipGraph.php`): characters with
  level >= 7 form the protagonist zone in the center (multiple
  protagonists on a small deterministic inner circle, sorted by level
  desc, then name). All other characters sit evenly on the outer ring
  (same deterministic order). Without a protagonist, everyone stays on
  the outer ring.
- **Nodes**: the radius scales with the level (~8px at level 0 up to
  ~24px at level 10). Characters with an image render as a circular
  clipped `<image>` (via the access-checked image route), others as a
  plain circle. The label renders below the node as `Name · L<level>`
  with a subtle background rectangle so edges stay readable. Nodes link
  to the character pages.
- **Edges**: reciprocal pairs (A->B and B->A) merge into ONE
  outward-bowed Bezier curve with two labels - the A->B kind near B's
  end, the B->A kind near A's end. One-directional relations get an
  arrowhead pointing at the target. **Edge color = stance, edge label =
  role**: each edge carries its stance group's CSS class
  (`Stances::classFor`, see below) and the label shows the fine role
  kind, translated. Relations without a stance (pre-v15 rows) render
  with the neutral class. Unknown stances resolve to the neutral group
  class. The tooltip (native SVG `<title>`) shows the conflict text plus
  the translated stance when present; self-references are skipped
  defensively.
- **Page**: SVG plus a translated stance group->color legend (iterating
  `Stances::groups()`, with colored swatches), a short explanation
  of the level system and a link back to the relationship section.
  Friendly empty states for 0 and 1 characters.
- **Determinism**: the same characters and relations always produce an
  identical SVG (fixed sort orders, no time or randomness).

### Two-layer relation taxonomy (data-driven)

Relations have two independent dimensions, each with its own single
source of truth:

- **Role kinds** (`modules/Writing/src/RelationKinds.php`) describe the
  structural relation: `kin`, `parent`, `child`, `grandparent`,
  `grandchild`, `sibling`, `cousin`, `spouse`, `engaged`, `heir`,
  `guardian`, `in_law` (family); `friend`, `ally`, `companion`,
  `teammate`, `neighbor` (alliance); `employer`, `employee`, `colleague`,
  `business_partner` (work); `mentor`, `apprentice` (mentorship);
  `related` (generic fallback), `acquaintance`, `doctor` (other).
  The kind dropdown, validation and the graph edge labels read from
  `RelationKinds::allKinds()` - nowhere else is a kind list hardcoded.
  Roles are labels, not colors; the legacy `CLASSES`/`classFor()`
  helpers remain for backward compatibility but no longer drive the
  graph.
- **Stances** (`modules/Writing/src/Stances.php`) describe the feeling:
  `love`, `passion`, `devotion` (love); `affection`, `friendship`,
  `loyalty`, `protectiveness` (bond); `respect`, `gratitude`, `admiration`
  (esteem); `hatred`, `resentment`, `jealousy`, `contempt` (hostility);
  `rivalry`, `competition` (rivalry); `fear`, `awe` (fear);
  `indifference`, `complicated` (neutral). The stance dropdown,
  validation, the graph edge colors and the legend read from
  `Stances::allStances()` / `Stances::groups()`. The stance is optional
  (empty renders as neutral) and directional: A->B may be `love` while
  B->A is `hatred` - reciprocal pairs naturally express asymmetric
  feelings.

Both classes resolve unknown/legacy values to their neutral group, so old
data never breaks rendering. The actual colors live as CSS custom properties
in `public/assets/css/master.css` (see "Theming"), never inline in PHP.

**Color decision:** the edge color tells the emotion (stance), the edge
label tells the role (kind). Colors reuse the previous palette where
groups coincide (`love` -> pink, `hostility` -> red, `esteem` -> blue,
`bond` -> green, `neutral` -> gray) plus two new harmonious colors for
`rivalry` (amber) and `fear` (violet).

**Recipe - add a role kind:**
1. One line in `RelationKinds::GROUPS` (`'<kind>' => '<group>'`).
2. One lang line per language: `kind_<key>` in `lang/<code>/writing.php`
   for every shipped language (`en`, `de`, `es`, `fr`). The parity test
   (`TranslatorTest::testRelationKindLangParity`) enforces completeness.

**Recipe - add a stance:**
1. One line in `Stances::STANCE_GROUPS` (`'<stance>' => '<group>'`).
2. One lang line per language: `stance_<key>` in `lang/<code>/writing.php`
   for every shipped language (`en`, `de`, `es`, `fr`). The parity test
   (`TranslatorTest::testStanceLangParity`) enforces completeness.

**Recipe - add a stance group:**
1. One `STANCE_GROUPS` entry (a stance assigned to the new group).
2. One CSS class in `public/assets/css/master.css` (`.rel-<group>`) covering
   all three color contexts: `stroke` for graph edges, `fill` for
   edge labels (`.graph-edge-label.rel-<group>`), and `background`
   for the legend swatches (`.graph-legend-swatch.rel-<group>`) - each
   reading its own `:root` variable (`--rel-<group>-stroke`,
   `--rel-<group>-fill`, `--rel-<group>-bg`).
3. `stancegroup_<group>` lang lines in every language
   (`lang/<code>/writing.php` for `en`, `de`, `es`, `fr`). The legend
   picks the group up automatically.

**Guideline:** keep the stance groups at exactly 7 for legend
readability; prefer fitting a new stance into an existing group over
creating a new one. Edge labels always show the fine role kind and the
tooltip shows the conflict text plus the translated stance; only the
stroke color is stance-group-level.

## Security (current state)

- Passwords: `password_hash()` (bcrypt)
- Sessions: 64-byte random tokens, only SHA-256 hash in the DB, `httpOnly` + `SameSite=Lax`, 30 days, expiry check per query
- Password change in the profile (`/profile`) with session revocation of all other sessions
- Login with session rotation (old session is discarded on re-login)
- CSRF protection for all POST routes (session-bound token, cookie fallback for guests, `hash_equals` comparison)
- Login rate-limiting (`src/Core/LoginThrottler.php`): 5 failed attempts for a username within 15 minutes block that username for 1 minute, doubling per further 5 failures, capped at 15 minutes (1 -> 2 -> 4 -> 8 -> 15). The block applies per USERNAME (typical small/private hosting behind a shared NAT makes IP blocks counterproductive; the IP is still recorded for forensics). While blocked, credentials are not verified at all - correct logins are rejected too. Failures older than 24 h do not count; a successful login clears the username's rows.
- First-start setup (`/setup`): no hardcoded admin/admin anywhere; the users table being empty is the single source of truth for the setup state, and once any user exists the route 404s forever
- CLI `bin/user create <username> [--role=...]`: shared validation with the setup wizard and user admin (`Core\UserCreator`), interactive hidden password prompt, STDERR + non-zero exit on failure
- Role guard per route (`admin > editor > user`), unauthenticated -> redirect to `/login`, 403 template
- User management (admin only): create users, change roles, reset passwords, delete users; no username is protected - the self-protection rules (own role immutable, no self-deletion) make an empty-admin state unreachable, so the last remaining admin can neither demote nor delete themselves. The overview shows the number of active (non-expired) sessions per user – expired sessions no longer count

## Version history and diffs

Every save already writes a row into `content_revisions`; the history
views make that data usable - list and diff - for chapters, characters
and backgrounds (Writing module) and for pages. The history is a pure
reference tool: there is **no restore** - copy & paste from the diff
view is the intended way back to an old state (history is never
rewritten either way).

**Routes (Writing):** `GET /writing/{id}/{type}s/{slug}/revisions`
(`{type}` = chapter|character|background; synopses have no history),
`GET .../revisions/{revisionId}` (diff vs. the predecessor; the oldest
revision diffs against empty text) and `GET
.../revisions/compare?from=A&to=B` (any two revisions of the same
object - foreign ids yield 404). Object pages carry a "History" link.

**Routes (Pages):** `GET /pages/{slug}/revisions` and
`GET .../revisions/{revisionId}` - admin-only, same rendering, no
compare form.

**List (capped at 10):** every revision list shows at most the **10
newest revisions** (newest first; older ones are simply not listed) as
a table with revision link, author, timestamp, `+added/−removed` line
counts vs. the predecessor (computed by the diff engine, not stored)
and a "current" badge on the latest revision.

**Embedded "Recent revisions" on Writing object pages:** the chapter,
character and background pages embed a compact, collapsed (`<details>`)
list of up to 10 revisions - date, author, `+N/−N` per row, each row
linking directly to its diff view. The current revision is skipped (it
is the page itself) with a hint instead; a link to the full history
page remains.

**Diff engine:** `src/Core/Diff.php` (pure PHP, static, no
dependencies) - `compare()` computes a line-based LCS and returns
ordered segments `['type' => 'same'|'added'|'removed', 'text' => ...]`;
`stats()` derives the +/- line counts. Inputs above 5000 lines skip the
LCS table and degrade to a "whole block replaced" result, so huge
documents still diff instantly. The diff view renders removed lines
with a red background and a `−` marker, added lines with green and `+`,
unchanged lines dimmed; at most 3 context lines around each change, the
collapsed gap opens via a "show all" `<details>` element. A title
change is shown above the diff.

Unknown or foreign revision ids yield 404; strangers get 404 on every
history route (access checks mirror the object pages).

## Known gaps (roadmap phase 5)
- **Pages module purpose is undecided (open decision)**: what pages are
  actually used for (public site content, static info pages, something
  else) is not yet decided. Until then the pages list, creation and
  editing are admin-only (`/pages`); the root URL `/` opens the writing
  app for every logged-in user instead of listing pages.

- Router without HTTP method spoofing, without optional segments

## Roadmap

1. Core + auth + module registry (done)
2. Content pipeline with `[[type:slug]]` (done in the core)
3. pages reference module (done)
4. Writing app module: projects -> characters (n) with portrait images, relationships (n:m, two-layer taxonomy of structural role kinds and emotional stances), chapters -> text via content_revisions, backgrounds (4 categories), mention-based weighting, story export and bundle import (done; see the "export & import" section)
5. Editor refinements, diffs, graph UI, revisions per content object (done: weighted circular relationship graph, version history with diffs for chapters, characters, backgrounds and pages - reference-only, capped at the 10 newest revisions with an embedded recent list, no restore), board (open)
6. UI languages via array files (en, de, es, fr), per-account language setting (done)

Detailed planning for step 4 (projects, sharing, visibility) is documented in [PLANNING.md](PLANNING.md); the current project status and the open roadmap items (theme extraction, mobile-first + read-only PWA, board) are documented in [ROADMAP.md](ROADMAP.md).
