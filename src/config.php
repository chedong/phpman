<?php
// ─── CONFIGURATION ───────────────────────────────────────────────────────────
// TWO files, one pattern (like WordPress wp-config.php):
//
//   1. phpman.config.php     ← USER OVERRIDES (edit this, NOT this file)
//   2. src/config.php        ← SYSTEM DEFAULTS (this file — DO NOT EDIT)
//
// Load order: phpman.config.php is loaded FIRST (lines below), then
// defaults are defined with if(!defined('X')) guards. User defines always win.
//
// To change any setting: copy phpman.config.php.example → phpman.config.php,
// uncomment and edit the relevant define() line.
// ──────────────────────────────────────────────────────────────────────────────

// Load user overrides FIRST (so defaults don't overwrite them)
// Search order: 1) ../phpman.config.php (dev checkout: src/ next to the config)
//               2) PHPMAN_HOME/phpman.config.php  (deployed install)
//               3) $HOME/.phpman/phpman.config.php
//
// (2) is not redundant with (1): a deployed install does not have to keep src/
// as a direct child of PHPMAN_HOME. The atomic-release layout puts it at
// PHPMAN_HOME/releases/<id>/src/, so (1) misses there. Without (2) the search
// would jump straight to (3) — a hardcoded $HOME/.phpman — and a *staging*
// install would silently load production's config, MCP_API_KEY included. That
// is exactly what happened on 2026-10-02; it showed up as staging MCP requests
// failing closed with -32001 Unauthorized.
$_config_file = dirname(__DIR__) . '/phpman.config.php';
if (!file_exists($_config_file)
    && defined('PHPMAN_HOME')
    && PHPMAN_HOME !== ''
    && !str_starts_with(PHPMAN_HOME, '__')) {   // unpatched __PHPMAN_HOME__ placeholder
    $_config_file = PHPMAN_HOME . '/phpman.config.php';
}
if (!file_exists($_config_file)) {
    $home = getenv('HOME') ?: ($_SERVER['HOME'] ?? '');
    $_config_file = $home . '/.phpman/phpman.config.php';
}
if (file_exists($_config_file)) {
    require_once $_config_file;
}

// ═══════════ SYSTEM DEFAULTS BELOW — DO NOT EDIT ═════════════════════════════
// Override any of these in phpman.config.php instead.

// Default terminal width for man/perldoc output (#49: character width, used as MANROFFOPT -rLL=NNNn).
// Override in phpman.config.php via define('PHPMAN_WIDTH', 120);
if (!defined('PHPMAN_WIDTH')) {
    define('PHPMAN_WIDTH', 100);
}

// Tuning knobs — overrideable in phpman.config.php
if (!defined('PHPMAN_TOC_THRESHOLD')) {
    define('PHPMAN_TOC_THRESHOLD', 80);       // min lines to show TOC sidebar
}
if (!defined('PHPMAN_GZIP_MIN_BYTES')) {
    define('PHPMAN_GZIP_MIN_BYTES', 1000);     // min response size for gzip compression
}
if (!defined('PHPMAN_TLDR_MAX_EXAMPLES')) {
    define('PHPMAN_TLDR_MAX_EXAMPLES', 16);     // max examples in TLDR output
}
if (!defined('PHPMAN_JSON_MAX_CONTENT_BYTES')) {
    define('PHPMAN_JSON_MAX_CONTENT_BYTES', 1048576);  // total section text kept for json/mcp output (1MB)
}
if (!defined('PHPMAN_JSON_MAX_SECTION_BYTES')) {
    define('PHPMAN_JSON_MAX_SECTION_BYTES', 524288);   // per-section share of that budget (512KB)
}
// Whole-page cap for the markdown body. Deliberately separate from (and much
// larger than) the JSON budget above: that one bounds section *text* for machine
// consumers, this one only exists so a runaway page cannot exhaust memory_limit
// while the body is concatenated and then gzcompressed for the cache. (#227)
//
// Sized from measurement, not guesswork (web SAPI is 128M):
//   info py, the largest page served — 17.9MB raw, 18.0MB out, 60MB peak, 8.0s.
//   A synthetic 52.7MB page — "Allowed memory size of 134217728 bytes exhausted"
//   in format_markdown.php, which is the 500 this cap exists to prevent.
// So the cap sits above every real page (nothing truncates today) while still
// refusing to grow without bound. Lower it and info py starts losing its tail.
if (!defined('PHPMAN_MD_MAX_BYTES')) {
    define('PHPMAN_MD_MAX_BYTES', 25165824);   // 24MB retained markdown body
}
// Unified data-cache TTL: PageCache found entries + TLDR cache expire on the
// same schedule so no cache tier silently outlives another. "Month" = 30 days
// for determinism → 7 months = 210 days = 18,144,000s.
// Nothing writes ttl=0 any more: the never-expire exemption belonged to the
// emoji layer, removed in v4.10/v5.0. Rows it left behind may still carry it,
// which is why every expiry check in cache.php guards on `ttl > 0`.
if (!defined('PHPMAN_CACHE_TTL_MONTHS')) {
    define('PHPMAN_CACHE_TTL_MONTHS', 7);
}
if (!defined('PHPMAN_CACHE_TTL_FOUND')) {
    define('PHPMAN_CACHE_TTL_FOUND', PHPMAN_CACHE_TTL_MONTHS * 30 * 86400);
}
if (!defined('PHPMAN_CACHE_TTL_NOT_FOUND')) {
    define('PHPMAN_CACHE_TTL_NOT_FOUND', 86400);  // 1 day — retry missing pages sooner
}
// #248: how long the negative row written after a *subprocess timeout* lives.
//
// Much shorter than the 24h above, because a timeout says "we could not find
// out", not "it does not exist" — it has to get a chance to retry soon. But it
// cannot be left unwritten either, which is what the code did before: production
// measured the same name being asked again 2 seconds to 42 seconds later
// (NullProvider timed out at 01:55:50 and again at 01:55:52; `IPv…` ten times in
// a day), each one paying the full 20s pydoc scan, and a handful of those
// concurrently saturate the FastCGI pool — that is the 503 burst on 2026-10-20.
//
// Written once per window, not refreshed on every hit (see cacheOrSearchFallback):
// the UPSERT would otherwise renew the TTL for as long as traffic continues,
// which is "never retry" again by another route.
if (!defined('PHPMAN_CACHE_TTL_TIMEOUT')) {
    define('PHPMAN_CACHE_TTL_TIMEOUT', 600);     // 10 minutes
}
if (!defined('PHPMAN_GA_ID')) {
    define('PHPMAN_GA_ID', '');                  // Google Analytics GA4 measurement ID (empty = disabled)
}
if (!defined('PHPMAN_ADSENSE_ID')) {
    define('PHPMAN_ADSENSE_ID', '');              // Google AdSense publisher ID (empty = disabled)
}
if (!defined('PHPMAN_HOME_TITLE')) {
    define('PHPMAN_HOME_TITLE', 'phpman - Linux Command Reference, JSON API & MCP Server for AI Agents');
}
if (!defined('PHPMAN_PROJECT_NAME')) {
    define('PHPMAN_PROJECT_NAME', 'phpman');
}

// PHPMAN_HOME: base directory for all local data (cache, logs, backups).
// Default: PHPMAN_HOME env var > HOME env var > $_SERVER['HOME'] > posix_getpwuid
// staging should use ~/.phpman_test to avoid sharing DB/logs/backups with production.
//
// phpMan.php pre-defines PHPMAN_HOME = '__PHPMAN_HOME__' (replaced by sed at deploy).
// Locally, we resolve the placeholder to ~/.phpman for filesystem operations.
$_phpman_home = defined('PHPMAN_HOME') ? PHPMAN_HOME : '';
if ($_phpman_home === '' || $_phpman_home === '__PHPMAN_HOME__' || str_starts_with($_phpman_home, '__')) {
    $home = getenv('HOME') ?: ($_SERVER['HOME'] ?? '');
    if (!$home && function_exists('posix_getpwuid')) {
        $pw = posix_getpwuid(posix_getuid());
        $home = $pw['dir'] ?? '';
    }
    $_phpman_home = getenv('PHPMAN_HOME') ?: $home . '/.phpman';
}

// Derived paths — use resolved $_phpman_home, not raw PHPMAN_HOME constant
if (!defined('PHPMAN_CACHE_DIR')) {
    define('PHPMAN_CACHE_DIR', $_phpman_home . '/db');
}
if (!defined('PHPMAN_LOG_DIR')) {
    define('PHPMAN_LOG_DIR', $_phpman_home . '/logs');
}
if (!defined('PHPMAN_BACKUP_DIR')) {
    define('PHPMAN_BACKUP_DIR', $_phpman_home . '/backups');
}

// Fixed filenames under derived dirs (not configurable)
define('PHPMAN_CACHE_DB', PHPMAN_CACHE_DIR . '/phpman_cache.db');
define('PHPMAN_LOG_FILE', PHPMAN_LOG_DIR . '/phpman_error.log');
// #251: machine-render telemetry gets its own file. It is not an error, and
// sharing phpman_error.log meant the telemetry crowded the error view out of
// `make logcheck` — during the 2026-10-19 outage that view reported "fatals 0"
// for the whole nine hours while thousands were being written. Kept separate,
// "the error log is growing" becomes a usable health signal again.
// Guarded so a test can point it at a temp file.
if (!defined('PHPMAN_MF_LOG_FILE')) {
    define('PHPMAN_MF_LOG_FILE', PHPMAN_LOG_DIR . '/phpman_mf.log');
}

// #244: log a line per machine-format render that took at least this long. The
// threshold is the volume control, and it sits where the two populations
// separate cleanly: measured on staging 2026-10-13, a cache hit renders in
// 30-90ms and a cold render of the same page in 400-4200ms (zshall 4.2s,
// numpy 2.5s, perldiag 1.7s). 500 therefore keeps the log proportional to
// pages crawled for the first time, not to all machine-format traffic. 0 disables
// *this* trigger only — the bytes trigger below is OR'd with it, so telemetry
// stops only when both thresholds are 0.
if (!defined('PHPMAN_MF_LOG_MS')) {
    $phpman_mf_log_ms = getenv('PHPMAN_MF_LOG_MS');
    define('PHPMAN_MF_LOG_MS', ($phpman_mf_log_ms === false || $phpman_mf_log_ms === '') ? 500 : (int) $phpman_mf_log_ms);
}

// #249: ...or when the response body is at least this many bytes. The two
// conditions are OR'd: a render is logged if it was slow **or** large.
//
// Why the elapsed threshold alone cannot answer #249: the 500s that lose their
// body are LARGE, not slow — measured production bodies were 77-81 KB truncated
// against full sizes of 157-646 KB, and every one of the six sampled 500s was a
// warm cache hit rendering in ~150ms. A 150ms render can never cross a 500ms
// elapsed threshold, so those requests were structurally invisible: 133 mf lines
// against 3,102 machine-format requests, 4.3%.
//
// With this in place every large response leaves a line carrying `bytes=`, and
// comparing that against the access log's `%b` says whether the body arrived
// whole. Caveat: `%b` is what was *sent*, so for gzipped responses (JSON above
// PHPMAN_GZIP_MIN_BYTES with Accept-Encoding: gzip) it is legitimately smaller —
// the comparison is only conclusive for responses that were not compressed.
//
// 0 disables the size trigger (elapsed only, i.e. the pre-#249 behaviour).
if (!defined('PHPMAN_MF_LOG_BYTES')) {
    $phpman_mf_log_bytes = getenv('PHPMAN_MF_LOG_BYTES');
    define('PHPMAN_MF_LOG_BYTES', ($phpman_mf_log_bytes === false || $phpman_mf_log_bytes === '') ? 65536 : (int) $phpman_mf_log_bytes);
}

// #256: HTML had no telemetry at all. The 31-Oct incident's 7,805 200s were
// almost entirely HTML pages, and the mf log could not see a single one of them
// — so any p95 derived from the log was a percentile of the machine formats
// only, which is not the traffic that saturates the pool.
//
// Two knobs, because HTML volume (~28k/day) makes "log everything" useless:
//
//   PHPMAN_HTML_LOG_MS  same role as PHPMAN_MF_LOG_MS, for HTML (default 500).
//                       A slow HTML render is always logged, no sampling.
//   PHPMAN_HTML_SAMPLE  fraction of ALL HTML renders to log, independent of the
//                       threshold (default 0.01 = 1%). cli/metrics.php computes
//                       percentiles only from `sampled=1` lines; without the
//                       sample the log holds only the slow tail, and a p95 over
//                       a tail-only sample describes the bad requests, not the
//                       traffic. Machine formats have the same knob:
//                       PHPMAN_MF_SAMPLE, below.
//
// Sampling is an independent per-request trial (#296): the page identity plus
// request-local entropy is hashed, so every request is sampled with probability
// $rate. Keying on the page alone made a page either always sampled or never
// sampled, which biases the percentiles. 0 disables the sample; the elapsed/
// size thresholds still apply.
if (!defined('PHPMAN_HTML_LOG_MS')) {
    $phpman_html_log_ms = getenv('PHPMAN_HTML_LOG_MS');
    define('PHPMAN_HTML_LOG_MS', ($phpman_html_log_ms === false || $phpman_html_log_ms === '') ? 500 : (int) $phpman_html_log_ms);
}
if (!defined('PHPMAN_HTML_SAMPLE')) {
    $phpman_html_sample = getenv('PHPMAN_HTML_SAMPLE');
    define('PHPMAN_HTML_SAMPLE', ($phpman_html_sample === false || $phpman_html_sample === '') ? 0.01 : (float) $phpman_html_sample);
}

// #284: machine formats need the same traffic sample as HTML. A percentile
// computed from the mf log alone is a percentile of the *slow* population —
// every unsampled machine line is there because it crossed 500ms or 64KB — so
// "p95 < 3s" could never describe traffic. A `sampled=1` line is an independent
// 1% slice of ALL machine renders (slow ones included), and cli/metrics.php
// computes duration quantiles only from those lines. 0 disables the sample; the
// elapsed/size thresholds still apply, and both thresholds at 0 still turn
// telemetry off entirely.
if (!defined('PHPMAN_MF_SAMPLE')) {
    $phpman_mf_sample = getenv('PHPMAN_MF_SAMPLE');
    define('PHPMAN_MF_SAMPLE', ($phpman_mf_sample === false || $phpman_mf_sample === '') ? 0.01 : (float) $phpman_mf_sample);
}

// #248: upper bound, in seconds, on every document-render subprocess (man,
// perldoc, pydoc3, ri, info — see src/exec.php). Without it a single request can
// hold a FastCGI slot for the whole time the command runs, and production has
// measured 36-second renders whose response body was 34 bytes. A few of those
// concurrently saturate the mod_fcgid pool and everyone else gets 503.
//
// 15s, not 10s: `pydoc3 -k` (the pydoc search fallback) measured 9.5s on
// production by itself, so a 10s bound would cut a working path. The bound exists
// to cut the pathological tail — mf telemetry puts p50 at 799ms and p99 at 4.1s.
// 0 = no limit (not recommended; the pre-#248 behaviour).
if (!defined('PHPMAN_CMD_TIMEOUT')) {
    $phpman_cmd_timeout = getenv('PHPMAN_CMD_TIMEOUT');
    define('PHPMAN_CMD_TIMEOUT', ($phpman_cmd_timeout === false || $phpman_cmd_timeout === '') ? 15 : (int) $phpman_cmd_timeout);
}

// #285: `timeout N cmd` only *asks* the child to stop (SIGTERM). If the child
// ignores SIGTERM, timeout(1) waits for it and the "bound" is not a bound:
// measured on production, `timeout 1 sh -c 'trap "" TERM; sleep 5'` returned
// after 5.01s, while `timeout -k 1 1 …` returned after 2.00s. This is how long
// timeout waits after SIGTERM before sending SIGKILL, so the real ceiling is
// PHPMAN_CMD_TIMEOUT + PHPMAN_CMD_KILL_AFTER seconds. 0 = no -k (pre-#285).
if (!defined('PHPMAN_CMD_KILL_AFTER')) {
    $phpman_cmd_kill_after = getenv('PHPMAN_CMD_KILL_AFTER');
    define('PHPMAN_CMD_KILL_AFTER', ($phpman_cmd_kill_after === false || $phpman_cmd_kill_after === '') ? 5 : (int) $phpman_cmd_kill_after);
}

// #247: a longer bound for `pydoc3 -k` alone, which is the one command that
// legitimately runs this long. It imports every module on the path to build its
// summary list, so it costs 10-14s whether or not it matches — measured
// 2026-10-20: database 14.11s, DataBase 13.79s, json 13.00s, and 12.47s for a
// term that matches nothing at all. Under the global 15s that sits right on the
// edge, and the same query answered differently depending on server load:
// /pydoc/DataBase had been served from cache, while /pydoc/database was killed
// at 15.27s and fell through to an empty page. Raising the *global* bound would
// weaken the slot guarantee everywhere for the sake of one command (#248), so
// this is scoped to the call site instead.
if (!defined('PHPMAN_PYDOC_K_TIMEOUT')) {
    $phpman_pydoc_k_timeout = getenv('PHPMAN_PYDOC_K_TIMEOUT');
    define('PHPMAN_PYDOC_K_TIMEOUT', ($phpman_pydoc_k_timeout === false || $phpman_pydoc_k_timeout === '') ? 20 : (int) $phpman_pydoc_k_timeout);
}
// There is no CACHE_SCHEMA_VERSION. Both cache DBs create their schema with
// CREATE ... IF NOT EXISTS on every open, so an additive change needs no
// migration; and since the pre-sharding DB is gone and rollback to older code is
// not supported, there is no older shape to migrate from. The version stamps
// that used to record it (meta.schema_version, PRAGMA user_version) existed so a
// rolled-back deploy could re-stamp and re-migrate — that is the rollback
// provision, and it is gone. For invalidating cached *output*, see
// RENDERER_VERSION below; that one is read back, which is the whole difference.

// RENDERER_VERSION — bump this by hand whenever a change alters the *rendered
// output* of a page (formatForOutput(), the HTML/markdown/JSON renderers, the
// OSC-8 link handling). PageCache::get() treats any row written by a different
// version as a miss, so a bump invalidates stale renders lazily: each page is
// re-rendered on its next request and the row overwritten in place. Nothing has
// to be purged by hand, and there is no re-render herd, because the whole cache
// is never dropped at once.
//
// This exists because the page cache stores finished output under a 210-day TTL
// (PHPMAN_CACHE_TTL_FOUND), so a renderer fix otherwise never reaches a page
// that was already cached — which is exactly what happened to the OSC-8 and
// JSON-markdown fixes before v4.11.3, and needed a 1,703-row manual purge.
//
// Do NOT auto-derive this from a deploy stamp or a source hash: that would
// invalidate on every deploy, including ones that cannot change a single byte of
// output.
//
// History to avoid repeating: schema v5→v6 dropped cache.generator_version,
// which held GIT_DESCRIBE on every set(). Nothing ever read it back, so it
// invalidated nothing. A version is only worth storing if get() filters on it.
//
// 2 — the footer stopped emitting the dead /{mode}/{param}/mcp link (#238).
//     Cached HTML still held it, so the deploy alone did not reach a single
//     already-cached page: the footer link stayed live on production until this
//     bump. Any change to what showFooter()/showHeader() emit needs a bump for
//     the same reason as a formatter change.
// 3 — the pydoc miss fallback stopped scanning dotted names (#247). A cached
//     negative row for e.g. /pydoc/sos.report.plugins.kafka holds the old body,
//     and a negative row is reused whatever it carries, so without this bump the
//     old list would keep being served for the whole 24h not_found TTL.
// 4 — MATCH is scoped to {name description} and pydoc/ri no longer store a
//     constant description (#280). Cached `/search/python` pages hold the 100
//     arbitrary pydoc links the constant produced, and cached pydoc page titles
//     read "<name> - Python 3 module - pydoc"; a page row is reused whatever it
//     carries, so the deploy alone would not reach them.
// 5 — section listings no longer run the pydoc/ri FTS lookup (#280). Cached
//     `/search/(1)` pages carry a "Ruby (ri)" block whose three entries match
//     `"1"*` on their names, and a page row is reused whatever it carries.
// 6 — SGR attribute changes produce well-nested markup in both paths (#255),
//     and pydoc's indented-L2 heuristics no longer fire outside pydoc (#281).
//     Cached rows hold the old interleaved `<b>-f <u></b>ARCHIVE</u>` in HTML
//     and `**-f _**ARCHIVE_` in markdown, plus perldoc body lines promoted to
//     `### chomp` headings; a page row is reused whatever it carries.
// 7 — the pydoc 404 fallback no longer runs the 8–20s `pydoc3 -k` scan and
//     answers its "did you mean" hint from the module index (#282). A row
//     written before the deploy holds scan-derived suggestions, or an empty
//     body where the scan timed out; not_found rows live 24h, so the deploy
//     alone would keep serving them for a day.
define('RENDERER_VERSION', 8);  // 7→8：误增 —— #283 只改了 phpManLog() 的错误日志文案，页面渲染输出没有变化（见 #288）。不回退：再变一次又会让全库缓存失效。

// PHPMAN_VERSION — numeric version (e.g. "4.9.19").
// Set by Makefile in phpMan.php at deploy time; provide fallback for CLI scripts.
if (!defined('PHPMAN_VERSION')) {
    define('PHPMAN_VERSION', defined('GIT_DESCRIBE') ? ltrim(GIT_DESCRIBE, 'v') : '0.0.0');
}

// Include server-specific tool availability (generated by cli/detect-tools.php during deploy).
// Defines PHPMAN_HAS_PERLDOC, PHPMAN_HAS_PYDOC, PHPMAN_HAS_RI, PHPMAN_HAS_INFO.
// Anything the file does not define falls back to "available", which covers two
// cases: the file is missing (pre-deploy, manual install), and the file exists
// but defines nothing (or fewer than all four) because it is still being written.
// The second one is not hypothetical — the deploy used to rewrite it in place
// (`php cli/detect-tools.php > tools_config.php`), so the shell truncated before
// PHP wrote, and a request in that window died in showForm() with "Undefined
// constant PHPMAN_HAS_PERLDOC" because the fallback only ran when the file was
// absent. (#240)
//
// A write cut *inside* a statement is a parse error, which no fallback can
// survive; that is what the atomic rename in the Makefile deploy steps is for.
$toolsConfig = PHPMAN_HOME . '/tools_config.php';
if (file_exists($toolsConfig)) {
    require $toolsConfig;
}
if (!defined('PHPMAN_HAS_PERLDOC')) define('PHPMAN_HAS_PERLDOC', true);
if (!defined('PHPMAN_HAS_PYDOC'))   define('PHPMAN_HAS_PYDOC',   true);
if (!defined('PHPMAN_HAS_RI'))      define('PHPMAN_HAS_RI',      true);
if (!defined('PHPMAN_HAS_INFO'))    define('PHPMAN_HAS_INFO',    true);

// ASCII character classes for overstrike pattern matching:
// RE_ASCII — plain printable ASCII, for raw terminal output (cleanTerminalOutput)
// RE_ASCII_SAFE — printable + placeholder bytes \x05\x06\x07 for &<>, used after
//                 formatManPerlDoc() replaces &<> with placeholders
// Moved here (v4.9.9) so CLI tools can access them without
// loading phpMan.php. These are used by src/format_common.php.
define('RE_ASCII', '[ -~]');
define('RE_ASCII_SAFE', '[ -~' . "\x05\x06\x07" . ']');

// #145: Named constants for cache sentinel and format strings
define('CACHE_SENTINEL_NOT_FOUND', '###NOT_FOUND###');
define('CACHE_FORMAT_JSON',      'json');
define('CACHE_FORMAT_SEARCH',    'search');
define('CACHE_FORMAT_HTML',      'html');
define('CACHE_STATUS_FOUND',     'found');
define('CACHE_STATUS_NOT_FOUND', 'not_found');
define('PHPMAN_CONTENT_MODES', ['man', 'perldoc', 'info', 'pydoc', 'ri']);

// Output formats selectable from a URL segment or ?format=.
// `mcp` is deliberately NOT here: it is an internal rendering core that
// handleMcp() calls (getManPage(..., "mcp")), not a public output format.
// Exposing it as /{mode}/{param}/mcp served the same envelope without any of
// the JSON-RPC endpoint's guards — no API key, no 64KB body cap, no POST-only
// check — and was cacheable for 7 days. See CHANGELOG (Unreleased).
define('PHPMAN_OUTPUT_FORMATS', ['html', 'markdown', 'json']);

// Ensure log dir exists, then set error_log target
if (!is_dir(PHPMAN_LOG_DIR)) @mkdir(PHPMAN_LOG_DIR, 0755, true);
@ini_set('error_log', PHPMAN_LOG_FILE);

// MCP API key: every POST /mcp request must carry it in the X-Api-Key header.
// Fail-closed — the default is empty, and an empty key returns 401 for every
// request rather than disabling the check. Set it in ~/.phpman/phpman.config.php.
if (!defined('MCP_API_KEY')) define('MCP_API_KEY', '');

// #255: kill switch for fetchOfficialTldr() — a man section-1 render would
// otherwise make up to four outbound requests (tldr-pages x3 + cheat.sh), which
// golden-corpus rendering cannot afford: corpus output must be offline and
// deterministic. Set PHPMAN_TLDR_DISABLE=1 in the environment for corpus runs;
// user overrides may also define('PHPMAN_TLDR_DISABLE', true) in
// phpman.config.php (load order above guarantees that wins). Default stays off.
if (!defined('PHPMAN_TLDR_DISABLE')) {
    define('PHPMAN_TLDR_DISABLE', getenv('PHPMAN_TLDR_DISABLE') === '1');
}

// Debug mode: phpman.config.php > env var > default false
if (!defined('PHPMAN_DEBUG')) define('PHPMAN_DEBUG', getenv('PHPMAN_DEBUG') === 'true');
// Profiler::init() called by cache.php after class definition
