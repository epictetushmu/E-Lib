# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

E-Lib is a PHP 8.4 digital library management app (Hellenic Mediterranean University) built on a **custom MVC framework** (no Laravel/Symfony) with MongoDB as the sole datastore. It handles PDF book uploads, thumbnail generation, an in-browser PDF reader, JWT + session + CAS authentication, reviews, and an admin panel.

## Commands

```bash
composer install                       # install PHP deps
php -S localhost:8000 -t public        # run dev server (serves from public/)
docker compose up -d --build           # local Docker: app + throwaway MongoDB (http://localhost:8081) — needs COMPOSE_FILE from .env.example
DEPLOY_HOST=... DEPLOY_DIR=... ./deploy.sh   # production: rsync + `docker compose up -d --build` on the server

composer run lint                      # PHPCS, PSR-12 (App/, public/index.php, scripts/, etc.)
composer run lint:fix                  # PHPCBF autofix
composer run analyse                   # PHPStan (level 6, App/ only)
composer run check                     # lint + analyse + phpunit (what CI runs)

php scripts/mongo-ping.php             # verify MongoDB connectivity from the CLI (use when DB init fails)
php scripts/eval-content-search.php    # content-search quality (hit@1/MRR/precision) on tests/Eval/*.json — read-only, needs Atlas + embedder

cd frontend && npm install             # install frontend deps (Vue 3 + Vite + TS)
cd frontend && npm run dev             # Vite dev server on :5173, proxies /api to localhost:8000
cd frontend && npm run build           # vue-tsc typecheck + build to public/dist/ (what PHP serves)
cd frontend && npm run typecheck       # vue-tsc --noEmit only
cd frontend && npm run lint            # ESLint (eslint-plugin-vue "essential" + typescript-eslint) on frontend/src
cd frontend && npm run lint:fix        # ESLint autofix
cd frontend && npm test                # node assert self-check of src/utils/citation.ts (APA/BibTeX/RIS; no test framework)

npm install                            # install e2e tooling deps (repo root — separate package.json from frontend/)
npm run lint                           # ESLint (typescript-eslint + eslint-plugin-playwright) on e2e/ + playwright.config.ts
npm run lint:fix                       # ESLint autofix
```

`composer run check` runs PHPUnit: `tests/Unit/` (mocked collaborators via `tests/Support/*TestCase.php`) and `tests/Integration/` (models against a real MongoDB, each test in its own throwaway database — for what mocks can't check: upserts, unique `_id`s, aggregations on 4.4). Integration tests are skipped unless `MONGO_TEST_URI` is set — deliberately not `MONGO_URI`, so a local `.env` pointing at Atlas is never touched; locally: `docker run -d --rm -p 27099:27017 mongo:4.4` then `MONGO_TEST_URI=mongodb://127.0.0.1:27099 composer test`. CI sets it (`lint.yml`). Query logic belongs in an integration test; mocks are for service-level branching.

Nix users: `shell.nix` provides a PHP 8.4 environment with the exact extensions the app needs (mongodb, imagick, gd, etc.) plus poppler-utils/imagemagick for the thumbnail pipeline — no local MongoDB is included, the shell expects `MONGO_URI` to point at Atlas.

## Architecture

### Request flow
`public/index.php` is the sole entry point: it loads the Composer autoloader, loads `.env` via `App\Includes\Environment`, initializes the MongoDB connection through `DatabaseRepository::getInstance()` (dying with a 503 if it fails — **MongoDB is required, there is no fallback**), then builds a `BaseRouter` and registers middleware before calling `handleRequest()`.

`BaseRouter` splits every request by path prefix: `/api/*` goes to `ApiRouter`, everything else to `PageRouter`. `ApiRouter::ROUTES` is a flat list of `['method', 'path' (regex), 'handler' => [ControllerClass, method]]` routes (the controller is built only for the route that matched) matched with `preg_match`; MongoDB ObjectIds in paths are matched with `([0-9a-f]{24})` and passed as captured args to the handler. `PageRouter` has no route table at all: it special-cases `/cas-login` (see Auth below) and otherwise serves `public/dist/index.html` (the built Vue SPA) for every other path — client-side routing (Vue Router) takes it from there. Static files under `public/dist/assets/*` are served directly by Apache/PHP's built-in server before `index.php` ever runs.

### Middleware
`MiddlewareManager` wraps the router's final handler in middleware registered in `public/index.php`, innermost-out (`array_reverse`), each middleware calling `$next($request)` itself (`MiddlewareInterface`). `JwtAuthMiddleware` (Bearer token) protects the routes in `ApiRouter::PROTECTED_ROUTES` (plain paths match by prefix, regex paths exactly); controllers also check the caller via `AuthenticatedUser`. A new route must be either covered by that list or declared public in `tests/Unit/Router/ApiRouteAuthTest.php` — the test fails otherwise. `AuthenticatedUser::id()` / `::isAdmin()` are the shared way to read the current user from session or JWT (session still applies if a request happens to carry the `PHPSESSID` cookie `UserController::handleLogin` sets, but the SPA's own auth is JWT-only).

### Data layer
Models (`App/Models`) extend `BaseModel`, which pulls the shared `DatabaseInterface` from `DatabaseFactory` (itself backed by the `DatabaseRepository` singleton — one live MongoDB connection for the whole request) and gives `findAll/findById/create/updateById/deleteById` against `$this->collection`. IDs are validated as 24-hex-char strings and converted with `MongoHelper::createObjectId`; `MongoHelper` also centralizes safe `Regex`/`UTCDateTime` creation and BSON→array conversion (`MongoHelper::toArray`) so callers don't touch the `mongodb` extension's BSON types directly. Controllers call Services (`BookService`, `UserService`, `CasService`, `EmailService`) which call Models — controllers should not talk to `DatabaseFactory`/Models directly.

### Frontend
`frontend/` is a Vue 3 + Vite + TypeScript SPA (Pinia for auth/toast state, Vue Router with `requireAuth`/`requireAdmin` guards, one axios instance per resource in `src/api/*`). `npm run build` type-checks (`vue-tsc`) and outputs to `public/dist/`, which `PageRouter` serves as-is — there is no server-side rendering or templating layer; `App/Views` was deleted in the SPA cutover. The dev workflow is `php -S localhost:8000 -t public` alongside `cd frontend && npm run dev` (Vite on `:5173`, proxying `/api` to the PHP server) — see `docs/architecture/vue-spa-migration-plan.md` for the full migration design.

The UI is in Greek and English via `vue-i18n` (Composition API): `src/i18n.ts` is the only setup (initial locale = saved choice in `localStorage`, else `el` for a Greek browser, else `en`; fallback `en`; sets `<html lang>`), messages live in `src/locales/en.json` + `el.json`, namespaced per view/component with shared strings under `common`. Components use `const { t } = useI18n()`; plain `.ts` imports `t` from `@/i18n` and calls it at use time (never in a module-level constant). **Every new UI string goes into both locale files** — `i18n.ts` assigns each locale to the other's type, so a key missing from either fails `vue-tsc`. Counts use plural messages (`"{n} copy | {n} copies"`, `t(key, n)`); dates go through `utils/date.ts` (active locale). Literal `@ { } | $` in a message must be escaped (`{'@'}`). Server error text stays English. Playwright pins `locale: 'en-US'`, so e2e selectors match the English strings.

### Security headers & CSP
`PageRouter::setSecurityHeaders()` sets CSP/HSTS/frame headers on every non-API page request. The `connect-src` directive is built dynamically from `APP_URL`/`API_BASE_URL` env values plus hardcoded localhost/127.0.0.1 allowances for dev — if you add a new external host the frontend calls (CDN, API), it needs to be added here or requests will be silently blocked by CSP.

### Auth
Two mechanisms coexist: JWT bearer tokens (`JwtHelper`, checked by `JwtAuthMiddleware`) for all API auth (`UserController::handleLogin`'s JWT payload carries `user_id`/`email`/`isAdmin`), and CAS SSO (`CasService`) for university login, bridged into that same JWT shape. `PageRouter` special-cases `/cas-login`: it validates the ticket via `CasService::authenticateAndIssueToken()` (which resolves the CAS username to a local user — see the `CAS_EMAIL_DOMAIN`-gated pending-decision comment in `CasService::resolveLocalUser()`, since HMU's exact CAS response shape isn't confirmed yet) and redirects to `APP_URL/auth/callback#token=...` — a URL fragment, so the token is never sent to/logged by the server; `AuthCallback.vue` reads `location.hash` client-side. `JWT_SECRET_KEY` falls back to a hardcoded dev-only string in `App/bootstrap.php` if unset — this must be set in production `.env`.

### File handling
`App/Helpers/FileHelper.php` validates and stores uploaded PDFs (extension allowlist — PDF only, not MIME-only) and drives thumbnail generation via Imagick, falling back to `pdftoppm` — see `MongoSchematics.png` and `docs/architecture/` for the data-model/refactor background.

### Lending (PDF loans + physical books)
Two kinds of lent book, both counted by `loan_copies` with a `loan_days` period (default 14):
- **PDF** with `loan_copies > 0` (0 = open access): read only while borrowed, never downloadable — `streamBookFile` (`/file`, the reader's PDF source) needs an active loan unless admin, `downloadBook` refuses, the reader hides Print. The loan ends by itself at the due date. This gates who receives the PDF; a borrower can still save the bytes the reader fetched.
- **Physical** (`file_type: 'physical'`, no file, `shelf_location`; added via Dashboard → "Add physical book", `POST /api/v1/books/physical`; 0 copies = reference only): a reader reserves online (held `Loans::PICKUP_DAYS` for pickup, then frees itself), a librarian marks it picked up or checks a walk-in out by email (`POST /api/v1/admin/loans/checkout`, from the book page or the Loans page), and checks it in (`/checkin`). Physical loans never free themselves — past due they're `overdue`.

`Loans` holds one slot doc per copy, `_id = "<bookId>:<n>"`, with `free_at` (PDF loan: due date; hold — physical reservation or a copy kept for the waitlist's head: pickup deadline, `due_at` null; physical loan: year 9999 until check-in). Taking a copy upserts a slot only if `free_at` has passed, so the unique `_id` alone enforces the copy limit — no transactions, no cleanup job. Slots are reused, so each loan is also a `LoanHistory` doc (`slot.history_id`); `BookService::loanState()` derives the status shown on the admin Loans page (`/admin/loans`) and the profile's Loans tab.

When every copy is out, readers join `Waitlist` (`_id = "<bookId>:<userId>"`, ordered by `joined_at`). While anyone waits, `BookService::borrow()` refuses newcomers (`'queue'`) and `promoteWaitlist()` turns each free copy into a hold for the head of the line (3 days to pick up / 1 day to start reading a PDF) and notifies them — right after a return, and from the scheduler for copies that free themselves. Renewals (`Loans::MAX_RENEWALS` = 2, a fresh loan period from today) are refused while anyone waits; overdue loans only by an admin.

Notifications (`NotificationService`) are written to `Notifications` straight away (profile → Notifications) and emailed later by the scheduler (`email_status` pending → sent/failed after 3 tries; `skipped` when `MAIL_HOST` is empty or the `.env.example` placeholder, so enabling mail later doesn't flood readers). `scripts/scheduler.php` — run every minute by the `scheduler` compose service, every job idempotent — promotes waitlists, sends "due soon" (2 days) and "overdue" notices once per loan, and sends queued email. Physical books get their thumbnail from Open Library's cover API by ISBN at creation (stored locally via `FileHelper::storeCover`, so no CSP change and no third-party request from readers' browsers).

### Reviews and reply threads
Reviews live embedded in the book (`reviews[]`, one per user — `Books::saveReview` upserts by `user_id`; re-submitting the form edits it, `DELETE /api/v1/reviews/{bookId}` removes it and recounts `average_rating`). Each review has a nested reply thread in `ReviewReplies` (`book_id` + `review_user_id` identify the review, `parent_id` the reply being answered — null for answers to the review; the SPA builds the tree in `ReplyNode.vue`, indenting at most 4 levels); `GET /api/v1/reviews/{bookId}` returns reviews with their `replies` attached. Replies are edited/deleted via `PUT`/`DELETE /api/v1/replies/{id}`, scoped by `user_id` in the query itself, so only the author can — there's no admin moderation yet. Deleting a reply that has answers leaves a `deleted` placeholder (text/author cleared) so the answers keep their place; placeholders with no answers left are removed. Deleting a review deletes its thread; deleting a book deletes all of them.

### Friends
`Friendships` holds one doc per pair, `_id = "<smallerUserId>:<largerUserId>"` (`Friendships::pairId`), `status` `pending` (with `requester_id`) or `accepted`. Requests are by exact email (`POST /api/v1/friends`); if the other reader already asked you, your request accepts theirs. Only the asked user can accept, and decline/cancel/unfriend all delete the doc. Friends see what each other shares (`GET /api/v1/friends/{id}/library`, 403 otherwise, rendered by `FriendLibrary.vue`): one switch per section in `users.sharing` (`GET`/`POST /api/v1/user/sharing`, the Friends tab) — saved books, reviews, books borrowed right now, downloads, notes. `FriendService::SHARING_DEFAULTS` applies to unset switches: saved/reviews on, loans/downloads/notes off. Shared notes appear only in the reader (`GET /api/v1/books/{id}/annotations/friends`, gated by `BookService::canRead` — the same rule as the PDF, so quotes never reach someone who can't open the book), read-only, as dotted underlines the reader can hide. An unshared section comes back `null` (not `[]`); drafts never show. Full loan history is never shared. Requests and accepts notify through `NotificationService`.

### Reading progress
`ReadingProgress` holds one doc per reader and book, `_id = "<userId>:<bookId>"` (`page`, `total_pages`, `updated_at`), upserted by `PUT /api/v1/books/{id}/progress` — only for a PDF the caller can read right now (`BookService::canRead`; else 403) with integer `1 <= page <= total_pages <= BookService::MAX_PAGES` (else 422). `total_pages` is the reader's count (the server never parses the PDF). Signed in, `Reader.vue` opens at the saved page (`GET .../progress`; `?page=N` still wins) and saves 2 s after the last page turn, plus a final flush on leaving the reader or hiding the tab — via axios's fetch adapter with `keepalive`, not `sendBeacon`, which can't send the Bearer header. Guests keep the old per-browser `localStorage` page; signed-in readers don't write it. Home's "Continue reading" row (`GET /api/v1/user/reading`, `ReadingProgress::inProgressFor`: unfinished — `page < total_pages` — public books, newest first, max 10; a `$lookup` drops drafts/deleted books before the limit) links each card into the reader at that page; a book whose loan has ended stays listed (`can_read: false`) and links to its page to borrow it again. The row stays hidden while loading, when empty, and on error. Deleting a book deletes its progress.

### Catalog search
`GET /api/v1/catalog` (`BookService::catalog` → `Books::catalog`) backs the search page's "Catalog" mode: title-or-author substring match (escaped, not regex) plus subject/author/format filters and a published-year range, one `$facet` aggregation returning a page of books, per-filter counts and the year span (range placeholders). Each facet is counted with every filter except its own, so options show what picking them gives. Filters live in the URL (`?category=a&category=b&year_from=2005`). Plain MongoDB (works on CI's 4.4 — keep it that way, e.g. no 3-argument `$ifNull`).

### Content search ("search inside books")
`GET /api/v1/content-search?q=` (public; drafts only for admins) fuses two Atlas searches over the `BookChunks` collection (one doc per PDF page: `book_id, page, text, embedding, embedding_model, status`) with Reciprocal Rank Fusion in `ContentSearchService::fuse()`: `$search` (BM25, Greek+English analyzers) and `$vectorSearch` (int8 BSON vectors from a self-hosted bge-m3 `embedder` container; only books whose best page scores ≥ `SEMANTIC_MIN_SCORE` and within `SEMANTIC_MARGIN` of the top page are shown — keyword hits only rank pages inside them, since BM25 matches common words in every book; contents/index pages are skipped at indexing via `isNavigationPage()`). If the embedder is down/slow (`EMBEDDING_TIMEOUT`), search degrades to keyword-only. Indexing never happens in a web request: `scripts/index-worker.php` (the `worker` compose service, scalable) claims books atomically via `Books::claimNextForIndexing()` (Mongo is the job queue; `index_*` fields on the book are the state: lease, progress for resume, attempts/backoff, `no_text` for scanned PDFs) — existing books need no backfill, and changing `EMBEDDING_MODEL` re-embeds everything in the background. `Books::deleteBook`/`updateBook` cascade deletes/status changes to the chunks. The Atlas indexes are created by `scripts/db-setup.php` (needs Atlas or the `mongodb/mongodb-atlas-local` dev image; plain mongo — e.g. CI's `mongo:4.4` — just gets a warning, so content search has no e2e coverage in CI).

### Admin statistics
`/admin/stats` (`Stats.vue`, linked from the dashboard) shows `GET /api/v1/admin/stats` (`BookController::adminStats` → `StatsService::adminStats`, admin-only): most-borrowed books (`Loans::mostBorrowed`, LoanHistory with `borrowed_at`, so uncollected reservations don't count), waitlist lengths (`Loans::waitlistLengths`), the overdue rate (`Loans::openLoans()` classified by `BookService::loanState` — overdue / active+out+overdue — so it can't drift from the Loans page), and the top searches and zero-result searches of the last 30 days from `SearchLog`. Deleted books are left out of both book lists (LoanHistory outlives them). Searches are logged by the controller after a successful search, except admins' own (testing the catalog would skew the counts): content searches always, catalog searches only when they're a plain text query (no filters, default sort, page 1 — refinements re-run the same search). `SearchLog` docs are `{query (trimmed, lowercased), source: catalog|content, results, created_at}` — no user id, on purpose; `SearchLog::log` never throws. Old entries expire via a TTL index from `scripts/db-setup.php`, and the queries filter by age too.

### Docker
`docker-compose.yml` is the **production** stack (Caddy + app; uploads in the `uploads` named volume, `.env` mounted read-only, never baked into the image — see `.dockerignore`). The content-search `worker` + `embedder` services are behind the `search` profile — on only with `COMPOSE_PROFILES=search` in `.env` (set it in production). The app reads the same variable (`ContentSearchService::enabled()`, exposed to the SPA via `GET /api/v1/features`): off, the content-search API 404s and the UI hides it. `docker-compose.dev.yml` overrides it for local dev (bind-mounted code/uploads/logs, `APP_ENV=development`, a throwaway `mongo` container) and is selected via `COMPOSE_FILE` in the local `.env`; the server's `.env` must not set it (`deploy.sh` refuses). CI's PHPUnit and Playwright jobs don't use compose — they run their own `mongo:4.4` service container, so tests never touch Atlas. The `production-stack` job in `elib.yml` does: it boots `docker-compose.yml` + `docker-compose.ci.yml` (Caddy + the app image + a throwaway `mongo:4.4`, reading `.env.ci`, never `.env`) and runs `docker/https-smoke.sh` over HTTPS — redirect, HSTS, CSP `connect-src` for the https origin, the `Secure` session cookie, Bearer auth through the proxy. Behaviour that only differs behind TLS gets a check there.

## Conventions

- PSR-12 is enforced by CI (`.github/workflows/lint.yml`) via `composer run lint`/`composer run analyse`; line length limit is 140 (soft) / 220 (hard) per `phpcs.xml`.
- Bootstrap/entry scripts (`App/bootstrap.php`, `public/index.php`, `docker-entrypoint.php`, `check-system.php`) are explicitly exempted from PSR1's side-effect rule since they mix declarations and top-level execution by design.
- `.env` is loaded manually by `App\Includes\Environment` (no vlucas/phpdotenv); values are read with `Environment::get($key, $default)`, never `$_ENV`/`getenv` directly, so defaults stay consistent across the app.
