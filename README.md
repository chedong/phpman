# phpMan — Unix Man Page / Perldoc / Info Page Web Interface & MCP Server

phpMan is an open-source Linux Command MCP Server and Structured JSON API web interface with HTML and markdown format. It provides comprehensive Unix/Linux man pages, perldoc, Python 3 (pydoc3), Ruby (ri), and texinfo, optimized for human developers and LLM AI Agents.

**For AI Agents:** Query Unix documentation via MCP protocol or REST API. Get structured man pages with parsed flags, examples, and cross-references.

## Requirements

- PHP 8.1 or higher — `array_is_list()` needs 8.1, `str_starts_with()` needs 8.0, and both run on every request
- SQLite3 extension (bundled with PHP)
- mbstring extension (required — HTML rendering and the search index call `mb_*` unguarded)
- FTS5 enabled (checked at runtime via PRAGMA compile_options)
- Web server (Apache/Nginx) or PHP built-in server

## Quick Start (Local)

One command to download and run phpMan on your machine:

```bash
curl -fsSL https://raw.githubusercontent.com/chedong/phpman/master/install.sh | bash
```

Then open **http://localhost:45678/** in your browser.

> **macOS users:** If `php` is not found, install via Homebrew first:
> ```bash
> brew install php
> ```
>
> **Debian/Ubuntu users:**
> ```bash
> sudo apt-get install -y php-cli php-sqlite3 php-mbstring
> ```
>
> After first launch, build the FTS5 search index for full-text search:
> ```bash
> cd ~/.phpman && php cli/build-index.php
> ```


## Screenshot

| Desktop | Mobile |
|---------|--------|
| [![phpMan Desktop](https://sourceforge.net/p/phpunixman/screenshot/phpman_screenshot-5d0e2fc2.png)](https://sourceforge.net/p/phpunixman/screenshot/phpman_screenshot-5d0e2fc2.png) | [![phpMan Mobile](https://sourceforge.net/p/phpunixman/screenshot/phpman_mobile-f6008fa4.jpg)](https://sourceforge.net/p/phpunixman/screenshot/phpman_mobile-f6008fa4.jpg) |

---


## Configuration

All settings live in a **single file**: `~/.phpman/phpman.config.php`. The webroot contains no config files — `PHPMAN_HOME` is baked into `phpMan.php` at deploy time.

| File | Location | Purpose | Edit? |
|------|----------|---------|-------|
| `phpman.config.php` | `~/.phpman/` | **Your settings** — API keys, MCP auth, GA tracking, debug mode | **Yes** |
| `phpman.config.php.example` | `~/.phpman/` (git) | **Template** — copied by `install.sh` on first run | No |

**Zero config**: If `~/.phpman/phpman.config.php` doesn't exist, everything works with defaults — no LLM, no GA tracking, and MCP switched off (`POST /mcp` returns `401` without a key).

**Minimal config** (production):
```php
define('PHPMAN_BASE_URL', 'https://www.example.com/phpMan.php');
```

**Required to use MCP** (the key is fail-closed — empty means `401` for everyone):
```php
define('PHPMAN_BASE_URL', 'https://www.example.com/phpMan.php');
define('MCP_API_KEY', 'your-secret-key-here');
```

> **Security**: API keys are NEVER in webroot. If PHP parsing fails, only `PHPMAN_HOME` and version strings are exposed — no secrets.
>
> See `phpman.config.php.example` for all available options.

---

## Project Home

- **GitHub:** <https://github.com/chedong/phpman>
- **Live Demo:** <https://www.chedong.com/phpMan.php>
- **Archived at SourceForge:** <https://sourceforge.net/projects/phpunixman>

> **Development has moved to GitHub.** The SourceForge repository is frozen at v2.1 and will not receive further updates.

## Screenshot (perldoc)

![phpMan: perldoc page with TOC sidebar](https://sourceforge.net/p/phpunixman/screenshot/phpman-c72f9a50.png)

---
## Quick Start for Agents

phpMan implements [Model Context Protocol](https://modelcontextprotocol.io/) (MCP) via **Streamable HTTP** transport — no local installation or `npx` wrapper needed. Just point your MCP client at the endpoint URL.

> **Authentication**: `POST /mcp` is fail-closed — it answers `401` until you set `MCP_API_KEY` in `~/.phpman/phpman.config.php`, and then every request must send it in the `X-Api-Key` header. Add `"headers": {"X-Api-Key": "your-secret-key-here"}` to the `phpman` block in any config below.

### Claude Desktop

Edit `~/Library/Application Support/Claude/claude_desktop_config.json` (macOS) or `%APPDATA%\Claude\claude_desktop_config.json` (Windows):

```json
{
  "mcpServers": {
    "phpman": {
      "url": "https://www.chedong.com/phpMan.php/mcp"
    }
  }
}
```

### Cursor

Open **Settings → MCP** and click **Add new MCP server**, or edit `.cursor/mcp.json` in your project root:

```json
{
  "mcpServers": {
    "phpman": {
      "url": "https://www.chedong.com/phpMan.php/mcp"
    }
  }
}
```

### OpenAI Codex CLI

Add to `~/.codex/config.json`:

```json
{
  "mcp_servers": {
    "phpman": {
      "url": "https://www.chedong.com/phpMan.php/mcp"
    }
  }
}
```

### Claude Code

```bash
claude mcp add --transport http phpman https://www.chedong.com/phpMan.php/mcp
```

### Generic MCP Client (YAML)

Any MCP-compatible client that accepts YAML config:

```yaml
mcpServers:
  phpman:
    url: "https://www.chedong.com/phpMan.php/mcp"
```

### REST API (Fallback)

For clients that don't support MCP, use the REST endpoints directly:

```bash
# Get structured man page as JSON
curl "https://www.chedong.com/phpMan.php/man/ls/1/json"
```


---

## MCP Server Protocol

phpMan implements the [Model Context Protocol](https://modelcontextprotocol.io/) (MCP) specification version `2024-11-05` via Streamable HTTP transport.

### Endpoint

```
POST https://www.chedong.com/phpMan.php/mcp
Content-Type: application/json
```

### Available Tools

#### 1. `cli_help` — Get Command Documentation

Returns structured documentation for any Unix command, Perl module, or GNU info page.

**Input Schema:**
```json
{
  "command": "string (required) — Command name (e.g. 'ls', 'git', 'File::Basename')",
  "section": "string (optional) — Manual section (e.g. '1', '3pm'). Omit for best-match."
}
```

**Returns:**
- `content[0].text` — Full JSON response as string (for LLM parsing)
- `structuredContent` — Programmatic access to flags, examples, synopsis, and cross-references

**Example:**
```bash
curl -X POST "https://www.chedong.com/phpMan.php/mcp" \
  -H "Content-Type: application/json" \
  -d '{
    "jsonrpc": "2.0",
    "id": 1,
    "method": "tools/call",
    "params": {
      "name": "cli_help",
      "arguments": {"command": "tar", "section": "1"}
    }
  }'
```

**Auto-detection:**
- Commands containing `::` or section `3pm`/`3perl` → `perldoc` mode
- Commands containing `#` → `ri` mode (Ruby)
- Commands containing `.` (no `::`) → `pydoc` mode (Python)
- Other commands → `man` mode

#### 2. `cli_search` — Search Documentation

Search across man pages, Python modules, and Ruby classes using the FTS5 full-text index (page names and one-line summaries). On a host whose index was never built, command-line fallbacks (apropos / pydoc3 -k / ri) answer instead; once `make reindex` has run, search is answered by the index alone.

**Input Schema:**
```json
{
  "query": "string (required) — Search keyword (e.g. 'recursive delete', 'network', 'cron')",
  "section": "string (optional) — Restrict to manual section (e.g. '1', '8')"
}
```

**Returns:**
- `content[0].text` — JSON with search results
- `structuredContent` — Programmatic access to results array

**Example:**
```bash
curl -X POST "https://www.chedong.com/phpMan.php/mcp" \
  -H "Content-Type: application/json" \
  -d '{
    "jsonrpc": "2.0",
    "id": 2,
    "method": "tools/call",
    "params": {
      "name": "cli_search",
      "arguments": {"query": "cron"}
    }
  }'
```

### MCP Protocol Flow

**1. Initialize** (handshake):
```json
{"jsonrpc":"2.0", "id":1, "method":"initialize", "params":{"protocolVersion":"2024-11-05"}}
```
Response includes `serverInfo.name = "phpMan"`, `capabilities.tools.listChanged = false`

**2. List Tools**:
```json
{"jsonrpc":"2.0", "id":2, "method":"tools/list"}
```
Returns the two tools above with their `inputSchema`

**3. Call Tool**:
```json
{"jsonrpc":"2.0", "id":3, "method":"tools/call", "params":{"name":"cli_help", "arguments":{...}}}
```

**4. Notifications** (optional):
```json
{"jsonrpc":"2.0", "method":"notifications/initialized"}
```
Server returns HTTP 202 (no-op)

### Error Handling

MCP errors follow JSON-RPC 2.0:

```json
{
  "jsonrpc": "2.0",
  "id": 3,
  "error": {
    "code": -32603,
    "message": "Internal error: Unknown tool: nonexistent"
  }
}
```

**Common error codes:**
- `-32700` — Parse error (invalid JSON)
- `-32600` — Invalid request (missing method)
- `-32601` — Method not found
- `-32602` — Invalid params
- `-32603` — Internal error (tool execution failed)

---

## JSON Schema Reference

Both MCP `structuredContent` and REST `/json` endpoints return the same schema.

### Man Page Response

```json
{
  "mode": "man",
  "parameter": "tar",
  "section": "1",
  "url": "https://www.chedong.com/phpMan.php/man/tar/1/json",
  "generated": "2026-01-15T10:30:00Z",
  
  "synopsis": "tar [OPTION...] [FILE]...",
  "summary": "tar - An archiving utility",
  
  "sections": {
    "NAME": {
      "content": "tar - An archiving utility",
      "subsections": []
    },
    "SYNOPSIS": {
      "content": "tar [OPTION...] [FILE]...",
      "subsections": []
    },
    "DESCRIPTION": {
      "content": "The GNU tar program...",
      "subsections": []
    },
    "OPTIONS": {
      "content": "",
      "subsections": [
        {
          "name": "-c, --create",
          "content": "Create a new archive",
          "flag": "-c",
          "long": "--create",
          "arg": null
        },
        {
          "name": "-f, --file=ARCHIVE",
          "content": "Use archive file or device ARCHIVE",
          "flag": "-f",
          "long": "--file",
          "arg": "ARCHIVE"
        }
      ]
    },
    "EXAMPLES": {
      "content": "tar -cvf archive.tar file1 file2\ntar -xvf archive.tar",
      "subsections": []
    }
  },
  
  "flags": [
    {
      "flag": "-c",
      "long": "--create",
      "arg": null,
      "description": "Create a new archive"
    },
    {
      "flag": "-f",
      "long": "--file",
      "arg": "ARCHIVE",
      "description": "Use archive file or device ARCHIVE"
    }
  ],
  
  "examples": [
    "tar -cvf archive.tar file1 file2",
    "tar -xvf archive.tar"
  ],
  
  "see_also": [
    {
      "name": "gzip",
      "section": "1",
      "url": "https://www.chedong.com/phpMan.php/man/gzip/1/json"
    }
  ]
}
```

### Field Descriptions

| Field | Type | Description |
|-------|------|-------------|
| `mode` | string | `"man"`, `"perldoc"`, `"info"`, `"pydoc"`, `"ri"`, or `"search"` |
| `parameter` | string | Command or module name |
| `section` | string | Manual section number (e.g. `"1"`, `"3pm"`) |
| `url` | string | Canonical JSON API URL for this page |
| `generated` | string | ISO 8601 timestamp (UTC) |
| `synopsis` | string | Command synopsis (extracted from SYNOPSIS section) |
| `summary` | string | One-line description (extracted from NAME section) |
| `sections` | object | Map of section names → section objects |
| `sections[name].content` | string | Section body text (newline-separated) |
| `sections[name].subsections` | array | Level-2 headings within section |
| `subsections[].name` | string | Subsection heading (e.g. `"-c, --create"`) |
| `subsections[].content` | string | Subsection body text |
| `subsections[].flag` | string\|null | Short flag (e.g. `"-c"`) — only for option subsections |
| `subsections[].long` | string\|null | Long flag (e.g. `"--create"`) — only for option subsections |
| `subsections[].arg` | string\|null | Argument placeholder (e.g. `"ARCHIVE"`) — only for option subsections |
| `flags` | array | Extracted command-line flags with descriptions |
| `flags[].flag` | string | Short flag (e.g. `"-c"`) |
| `flags[].long` | string\|null | Long flag (e.g. `"--create"`) |
| `flags[].arg` | string\|null | Argument placeholder |
| `flags[].description` | string | Flag description (single line) |
| `examples` | array | Command usage examples (from EXAMPLES section) |
| `see_also` | array | Cross-references to related man pages |
| `see_also[].name` | string | Related command name |
| `see_also[].section` | string | Related command section |
| `see_also[].url` | string | JSON API URL for related command |

### Search Response

Search results aggregate three documentation sources:

```json
{
  "mode": "search",
  "query": "json",
  "count": 26,
  "results": [
    {"name": "JSON::PP", "section": "3perl", "description": "JSON::XS compatible pure-Perl module"},
    {"name": "json_pp", "section": "1", "description": "JSON::PP command utility"}
  ],
  "pydoc_results": [
    {"name": "json", "description": "JSON (JavaScript Object Notation)"},
    {"name": "json.decoder", "description": "Implementation of JSONDecoder"}
  ],
  "ri_results": [
    {"name": "Psych::JSON", "description": "Ruby class/module"},
    {"name": "ActiveSupport::JSON", "description": "Ruby class/module"}
  ]
}
```

| Field | Description |
|-------|-------------|
| `results` | Man page / perldoc matches |
| `pydoc_results` | Python 3 module matches |
| `ri_results` | Ruby class/module matches |

### MCP Wrapper Format

When using MCP POST, the response is wrapped:

```json
{
  "content": [
    {
      "type": "text",
      "text": "<full JSON response as string>"
    }
  ],
  "structuredContent": {
    "command": "tar",
    "section": "1",
    "mode": "man",
    "summary": "tar - An archiving utility",
    "synopsis": "tar [OPTION...] [FILE]...",
    "flags": [...],
    "examples": [...],
    "see_also": [...],
    "section_outline": [
      {
        "name": "NAME",
        "lines": 1,
        "subsections": []
      },
      {
        "name": "OPTIONS",
        "lines": 45,
        "subsections": [
          {"name": "-c, --create", "lines": 3, "flag": "-c", "long": "--create"},
          {"name": "-f, --file=ARCHIVE", "lines": 5, "flag": "-f", "long": "--file", "arg": "ARCHIVE"}
        ]
      }
    ]
  }
}
```

The `content[0].text` field contains the full JSON response as a string (for LLM consumption). The `structuredContent` field provides programmatic access to key metadata (for agent tooling).

---

## REST API Endpoints

For clients that don't support MCP, phpMan exposes REST endpoints with identical structured output.

### JSON API

Append `/json` to any detail page URL, or send `Accept: application/json` header:

```bash
# Man page with structured sections
curl "https://www.chedong.com/phpMan.php/man/ls/1/json"

# Apropos search results
curl "https://www.chedong.com/phpMan.php/search/git/json"

# Accept header (works on any URL)
curl -H "Accept: application/json" "https://www.chedong.com/phpMan.php/man/bash"
```

### TLDR (Integrated in Man Pages)

TLDR cheatsheets are embedded directly in man page detail pages. When viewing a man section 1 command page, phpMan fetches from [tldr-pages](https://github.com/tldr-pages/tldr) (with [cheat.sh](https://cheat.sh) fallback) and caches results in SQLite with the same TTL as page content (default 7 months). The TLDR block appears at the top of the man page with collapsible examples.

```bash
# TLDR is integrated directly into man page output
curl "https://www.chedong.com/phpMan.php/man/tar/1/markdown"
```

| Format | TLDR location |
|--------|-------------|
| HTML | Collapsible block at top of page |
| Markdown | `## TLDR` section before man content |
| JSON | `tldr_summary` + `tldr_examples` fields |
| MCP | `structuredContent.tldr_summary` + `tldr_examples` |

---

## What's New

See [CHANGELOG.md](CHANGELOG.md) for the complete history.

### Unreleased

> Version numbering here is genuinely muddled and worth flagging: `CHANGELOG.md`'s
> last released entry is **4.11.1**, git tags stop at **v4.9.31**, and several
> commits and docs refer to a **v5.0** that has no CHANGELOG entry (the CSS commit
> that claimed v5.0 was renumbered to 4.8). The items below are what is in
> `CHANGELOG.md` `[Unreleased]` today; treat the number as undecided.

- **`mcp` is no longer a URL format** — `/{mode}/{param}/mcp`, `/search/{query}/mcp` and `?format=mcp` now fall back to HTML. Use `POST /mcp` for the MCP envelope. Retired-suffix requests 301 to the command's real section.
- **MCP authentication is fail-closed** — an unset `MCP_API_KEY` now rejects every request with `401` instead of serving `POST /mcp` to the world. Set the key in `~/.phpman/phpman.config.php`.
- **`GET /status` is gone** — it was an undocumented dashboard for the batch job removed in v4.10. `status` is no longer an allowed mode.
- **Deploys are atomic** — `phpMan.php` and `src/` upload into `~/.phpman/releases/<tag>/` and are activated by swapping one `current` symlink, so no request can observe a half-old/half-new version. `make rollback` flips that symlink back a release.
- **Wrong or retired section numbers 301 instead of 404ing** — `/man/mount/1` redirects to `/man/mount/8`, `/man/ls/9/markdown` to `/man/ls/1/markdown`, carrying the format suffix through. Junk in the format slot 301s to the canonical URL instead of silently degrading to a 200 HTML page.
- **`RENDERER_VERSION`** — the cache stores *finished output* under a long TTL, so a renderer fix used to stay invisible until the row expired (it took a 1,703-row manual purge to land the OSC-8 fix, and the footer fix below needed a bump to `2` for the same reason). A hand-bumped `RENDERER_VERSION` is now part of the cache read, so a row written by an older renderer reads as a miss and re-renders on its next request. Nothing needs purging and there is no re-render herd.
- **The footer's dead MCP chip is gone** — it pointed at `/{mode}/{param}/mcp`, a format that no longer parses. MCP is advertised by the `Link: </mcp>; rel="mcp-server"` header and `/.well-known/mcp.json` instead.
- **`cli/cache.php`** — `stats` and `flush` for the sharded cache, wrapped by `make cache-stats` / `cache-flush`. It replaces `rm -f phpman_cache.db*`, which matched no shard at all.
- **Cache schema rollback provision removed** — `CACHE_SCHEMA_VERSION`, both migration ladders and the version stamps are gone; both openers run `CREATE ... IF NOT EXISTS` unconditionally, so an additive schema change needs no migration.
- **Split sitemaps** — an HTML sitemap for search engines plus a markdown/JSON sitemap for AI bots, with `llms.txt`.
- **A section segment on a mode that has no sections now 301s** — `/perldoc/File::Find/notaformat` used to render a 200 for `perldoc(notaformat)`, minting an unbounded URL space of duplicates. Only `man` and `search` treat a section as a lookup parameter.
- **Search rebuild is atomic** — the index clear is inside the rebuild transaction, and an empty rebuild is refused rather than committed, so a failed run can't leave search serving nothing.
- **`tools_config.php` is deployed atomically** — written to a temp file and renamed. The old in-place `>` truncated first, and a request in that window died with `Undefined constant PHPMAN_HAS_PERLDOC`; the fallback now covers a partially-written file too, not just a missing one.
- **`make logcheck`** — now pipes `cli/logcheck.sh` over SSH for a per-day / per-type error summary instead of tailing.
- **Rendering fixes** — ANSI color escapes (util-linux, systemd) and groff OSC 8 hyperlinks no longer leak into HTML/JSON/Markdown as literal garbage; JSON `sections[].content` is plain text, not markdown link syntax; markdown output is capped at 24MB so an oversized page can't OOM the worker.

### v4.11 (2026-09-24; v4.11.1 2026-09-26) — Sharded page cache, payload limits

- **Page cache sharded per mode** — the page cache now lives in `phpman_cache_<mode>.db` (man / perldoc / info / pydoc / ri / search), removing SQLite write-lock contention between search and page rendering. The central `phpman_cache.db` is infrastructure only — `meta`, `search_fts`, `search_index_meta`, `tldr_cache` — and has **no `cache` table**.
- **Unified cache TTL** — page content and TLDR cheatsheets expire on the same schedule (default 7 months; set `PHPMAN_CACHE_TTL_MONTHS`).
- **JSON/MCP payload limits** — `PHPMAN_JSON_MAX_CONTENT_BYTES` (1 MB) and `PHPMAN_JSON_MAX_SECTION_BYTES` (512 KB), so a huge `info` page can't blow up the envelope.
- **Large-page memory fix** — `info` pages no longer route through an IR string for MCP/JSON output.
- **v4.11.1** — removed the last LLM-era scaffolding (orphaned hooks in `src/search_index.php`, dead `PHPMAN_ENHANCE_*` constants).

### v4.10 (2026-08-08) — LLM enhancement removed

- **phpMan is a pure documentation server.** The LLM emoji-enhancement layer was deleted — `cli/batch-enhance.php`, `callLLM()`, `enhanceManPage()`, `cleanEmojiHtml()`, `formatMarkdownToHTML()` and the enhancement cache are all gone. phpMan makes **zero outbound LLM calls** and needs no API key. Pre-existing `emoji_html` / `emoji_md` cache rows are inert.

### v4.4 (2026-06-21) — Code Split & CLI Consolidation

- **Code split** — 5660-line monolith → dispatcher + source files in `src/`. Webroot contains only `phpMan.php` + `phpman.css` + `phpman.js`.
- **CLI consolidation** — All CLI tools under `cli/` with a shared bootstrap (`_bootstrap.php`). Today: `build-index.php`, `build-sitemap.php`, `cache.php`, `detect-tools.php`, `logcheck.sh`, `log-analyze.sh`. (The `batch-enhance.php` this entry introduced was deleted in v4.10 — see above.)
- **Security hardening** — `isLocalRequest()` restricts to loopback only. `getSearchPage()` gracefully falls back when the cache DB is unavailable.
- **Markdown format purity** — Search results in Markdown use pure `- ` list items, no HTML wrappers.
- **install.sh improvements** — Config generated from `.example` (single source of truth). `--update` checks for new config options. `PHPMAN_VERSION` written by `make release`.
- **MCP search** — `cli_search` returns structured results (mode/search/count/results) via POST `/mcp`.

### v3.6+ (2026-06-08)

- **TLDR embedded in man pages** — TLDR is now integrated directly into man page rendering (HTML/Markdown/JSON/MCP), fetching from tldr-pages + cheat.sh with a SQLite cache (7-month TTL since v4.11). The old `/tldr` route and `TLDR_CACHE_DIR` env vars are removed.
- **FTS5 single-query search** — one SQL query covers man/pydoc/ri, routing results by section
- **pydoc3 / ri FTS5 indexing** — Python and Ruby documentation searchable alongside man pages
- **Case-insensitive matching** — searching `json` matches `JSON::Ext::Parser`, `Psych::JSON`, `json.decoder`

### v2.1

### Cross-Platform Width Control

- **perldoc**: Uses `pod2text -w N` pipeline for consistent output width on Linux and macOS
- **man (macOS/BSD)**: `MANWIDTH` fallback when `groff -Tutf8` is unavailable
- **man (Linux)**: `MANROFFOPT=-rLL=Nn` + `groff -Tutf8` for precise width

### Roadmap

See [docs/05-PLAN.md](docs/05-PLAN.md) for the full project plan:

- **pydoc / ri** — ✅ Shipped in v3.6 — Python and Ruby documentation support with FTS5 search
- **Search** — ✅ Shipped in v3.6 — FTS5 full-text index with three-source aggregation (man + pydoc + ri)
- **MCP** — Streaming output, error standardization, dynamic tool discovery
- **I18N** — LANG-based locale support
- ~~**LLM-powered** — AI translation (identifier-preserving), cheat sheets, example generation~~ — dropped; the LLM layer was removed in v4.10 (see above)

---

## Generating ri (Ruby) Documentation for Gems

On shared servers, Ruby gems are typically installed in system directories (e.g. `/usr/lib/x86_64-linux-gnu/rubygems-integration/` or `/usr/share/rubygems-integration/all/gems/`). The `gem rdoc` command fails silently because it cannot write to those directories, and `ri` finds no gem documentation. This means `ri -l` won't list gem classes like `JSON::Ext::Parser`, `ActiveSupport::JSON`, etc., and phpMan's FTS5 search won't index them.

The solution is to use `rdoc --ri` to generate ri data into `~/.local/share/rdoc/`, which `ri` scans by default. After generating, run `php cli/build-index.php` to rebuild the FTS5 search index with the new ri entries.

### One-Command Setup

```bash
# Generate ri docs for all gems across all system gem paths
for dir in \
  /usr/lib/x86_64-linux-gnu/rubygems-integration/3.0.0/gems \
  /usr/share/rubygems-integration/all/gems \
  /var/lib/gems/3.0.0/gems; do
  [ -d "$dir" ] || continue
  for gem in "$dir"/*/lib; do
    [ -d "$gem" ] || continue
    name=$(basename "$(dirname "$gem")")
    echo "Generating ri for $name..."
    RUBYOPT="-Eutf-8:utf-8" rdoc --ri "$gem" -o ~/.local/share/rdoc 2>/dev/null
  done
done
```

### Verify

```bash
ri --list-doc-dirs    # Should include ~/.local/share/rdoc
ri Nokogiri::HTML     # Should show documentation
ri ActiveRecord::Base # Should show documentation
```

### Important Notes

- **Output directory must be `~/.local/share/rdoc`** — `ri` auto-discovers this path. Subdirectories within it are **not** scanned separately.
- **All gems must write to the same directory** — `rdoc --ri` merges data incrementally. Don't use per-gem subdirectories; `ri` won't find them.
- **`RUBYOPT="-Eutf-8:utf-8"`** is needed to avoid `invalid byte sequence in UTF-8` errors on some gems.
- **`2>/dev/null`** silences per-gem rdoc warnings. Remove it to debug individual failures.
- **`cache.ri`** is auto-generated by `rdoc` in the output directory. If `ri` can't find classes after a fresh generate, delete `~/.local/share/rdoc/cache.ri` and regenerate.

### Why Not `gem rdoc --all`?

| Approach | Works on shared servers? | Output location | ri discovers? |
|----------|--------------------------|-----------------|----------------|
| `gem rdoc --all` | ❌ Fails silently (no write access to system gem dirs) | System doc dirs | N/A |
| `gem rdoc <gem> --ri` | ❌ Same permission issue | N/A | N/A |
| `rdoc --ri <lib-dir> -o ~/.local/share/rdoc` | ✅ | `~/.local/share/rdoc` | ✅ |

### Future Gems

To generate ri docs for a single newly installed gem:

```bash
RUBYOPT="-Eutf-8:utf-8" rdoc --ri /path/to/gem/lib -o ~/.local/share/rdoc
```

To auto-generate on `gem install`, add to `~/.gemrc`:

```yaml
gem: --document ri
```

Then for system-installed gems, manually run the `rdoc --ri` command above after install.

### After Generating ri Docs

Rebuild the FTS5 search index so phpMan's search includes the new ri entries:

```bash
php /path/to/phpman/cli/build-index.php
```

This adds the newly discovered ri classes to `search_fts`, making them searchable alongside man pages and pydoc modules.

---

## Features

- **Man Pages** — Browse any Unix/Linux manual page with `-Tutf8` output (SGR bold/underline support)
- **Perldoc** — Read Perl module documentation in-browser
- **Python 3 (pydoc3)** — Browse Python module documentation via `pydoc3`
- **Ruby (ri)** — Browse Ruby class/module documentation via `ri`
- **Info Pages** — View GNU info documentation
- **Apropos Search** — Full-text search across man pages, Python modules, and Ruby classes (FTS5 index, built by `make reindex`; command-line fallback only on hosts without an index)
- **TOC Sidebar** — Two-level floating table of contents for navigation
- **Markdown Output** — Append `/markdown` for machine-readable format
- **JSON API** — Append `/json` for structured JSON output with semantic fields
- **MCP Server** — Model Context Protocol endpoint for AI agent integration
- **TLDR Integration** — Inline cheatsheets from tldr-pages + cheat.sh, cached in SQLite
- **SEO Optimized** — Canonical URLs, meta description, robots directives
- **Clean URLs** — PATH_INFO routing: `/man/ls/1`

## Comparison: man / Info / Perldoc / pydoc / ri Modes

phpMan supports five Unix documentation retrieval methods, each corresponding to different system commands, data sources, and documentation format specifications.

### 1. man Mode

| Item | Description |
|------|-------------|
| **System Command** | `man -Tutf8 <argument>` |
| **Data Source** | `/usr/share/man/`, `/usr/local/share/man/` — files with `.1.gz`, `.3pm.gz` etc. |
| **Source Format** | **troff / groff** (AT&T typesetting language), original content contains overstrike sequences (e.g., `W^HWA^HAR^HRN^H...`) |
| **Standard** | **man-pages(7)** — 9 sections: 1=user commands, 2=system calls, 3=C library functions, 4=device files, 5=file formats, 6=games, 7=miscellaneous, 8=system administration, 9=kernel routines |
| **Internal Structure** | Flat document per page, fixed sections include NAME, SYNOPSIS, DESCRIPTION, OPTIONS, EXAMPLES, SEE ALSO, etc. |
| **Subsections** | Supports second-level subsections (`.SS` macro → bold/underline), fully displayed in TOC |

### 2. info Mode

| Item | Description |
|------|-------------|
| **System Command** | `info <argument>` |
| **Data Source** | `/usr/share/info/` — files with `.info.gz`, `.info` |
| **Source Format** | **Texinfo** (GNU documentation format), original content includes typesetting markers (`* Menu:`, section numbers `4.1`, cross-references `(node)`) |
| **Standard** | **Texinfo** → can generate PDF, HTML, and info. Node is the basic unit, with hypertext links via `(node)` forming a documentation tree |
| **Internal Structure** | Tree-like node structure, can contain submenu nodes, supports jump navigation |
| **Subsections** | Plain text output from `info` has only section numbers (`3.1`, `3.2`) and indentation, no identifiable explicit heading macros, so TOC shows **only first level** |

### 3. perldoc Mode

| Item | Description |
|------|-------------|
| **System Command** | `perldoc <module>` → `perldoc -f <function>` → `perldoc -q <regex>` (three-level fallback) |
| **Data Source** | `.pod` files in Perl installation paths |
| **Source Format** | **POD** (Plain Old Documentation), Perl documentation format, uses `=head1`, `=head2`, `=over`, `=item` markers |
| **Standard** | **perlpod(1)** — `=head1` for major sections, `=head2` for subsections |
| **Internal Structure** | Flat document with clear `=head1` → `=head2` hierarchy |
| **Subsections** | Supports second-level subsections (`=head2`), fully displayed in TOC |

### 4. pydoc3 Mode

| Item | Description |
|------|-------------|
| **System Command** | `pydoc3 <module>` for documentation, `pydoc3 -k <keyword>` for search, `pydoc3 modules` for index |
| **Data Source** | Python 3 standard library + installed packages |
| **Source Format** | **Plain text** — no overstrike or ANSI, uses ALL CAPS section headers (`NAME`, `DESCRIPTION`, `CLASSES`, `FUNCTIONS`) |
| **Standard** | Python docstring conventions (PEP 257) |
| **Internal Structure** | Flat document with ALL CAPS L1 sections, indented class/function definitions as L2 |
| **Subsections** | L2 via `class Name(Parent)` and `funcName(args)` patterns |
| **URL Pattern** | `/pydoc/{module}`, `/pydoc/{module}/{format}` |

### 5. ri (Ruby) Mode

| Item | Description |
|------|-------------|
| **System Command** | `ri <Class#method>` for documentation, `ri -l` for class index |
| **Data Source** | Ruby core + installed gem ri data (see [Generating ri Documentation for Gems](#generating-ri-ruby-documentation-for-gems) below) |
| **Source Format** | **Overstrike** (same as man pages), uses RDoc markers (`= Heading`, `== Subheading`) |
| **Standard** | **RDoc** — Ruby documentation format |
| **Internal Structure** | Flat document with `=` L1 and `==` L2 headings |
| **Subsections** | `==` subheadings, fully displayed in TOC |
| **URL Pattern** | `/ri/{Class}`, `/ri/{Class#method}/{format}` |
| **Search** | No native `ri -k`; phpMan uses `ri <query>` (built-in fuzzy match) + FTS5 index |

### 6. Cross-Comparison

| Dimension | man | info | perldoc | pydoc3 | ri |
|-----------|-----|------|---------|--------|-----|
| Ecosystem | BSD / Unix general | GNU project | Perl | Python 3 | Ruby |
| Source Format | troff / groff | Texinfo | POD | Plain text / docstrings | RDoc |
| Overstrike Output | ✅ Yes | ❌ No | ❌ No (ANSI) | ❌ No | ✅ Yes |
| Second-level Headings | `.SS` → bold | Section number | `=head2` | `class`/`func()` | `==` markers |
| TOC Depth | ✅ Full two levels | ❌ First level only | ✅ Full two levels | ✅ Full two levels | ✅ Full two levels |
| Linking | Weak (cross-ref) | Strong (node tree) | Weak (module ref) | Weak (module ref) | Weak (`::` ref) |
| Typical Content | Command refs, syscalls | GNU manuals | Perl API refs | Python API refs | Ruby API refs |

## Check Out Source Code

### HTTPS (read-only)

```bash
git clone https://github.com/chedong/phpman.git
```

### SSH (developers)

```bash
git clone git@github.com:chedong/phpman.git
```

## Publish Updates (Maintainer Only)

The repository includes a `Makefile` for CI/CD (staging, release, rollback, cache
management). This is for the phpMan maintainer — requires SSH access to target servers.

For self-hosting, use the [install script](#quick-start-local) instead:
```bash
curl -fsSL https://raw.githubusercontent.com/chedong/phpman/master/install.sh | bash
```

Site-specific values are loaded from `.deploy.mk`, which is gitignored.

Create your local deployment config from the example:

```bash
cp .deploy.mk.example .deploy.mk
```

Then edit `.deploy.mk` for your server:

```make
TEST_HOST = user@example.com
TEST_PORT = 22
TEST_PATH = /path/to/example.com/test
TEST_URL  = https://example.com/test/phpMan.php

DEMO_HOST = user@example.com
DEMO_PORT = 22
DEMO_PATH = /path/to/example.com
DEMO_URL  = https://example.com/phpMan.php
```

### 1. Test Locally

```bash
make test
```

### 2. Commit Locally

```bash
git add phpMan.php README.md Makefile .deploy.mk.example .gitignore
git commit -m "description of changes"
```

Do **not** push yet. `make release` pushes `master` together with the version tag,
after the code is actually live. Pushing earlier is not *wrong* — the guards only
require `origin/master` to be an ancestor of HEAD, so intermediate commits may be
pushed freely — it just publishes a commit that is not deployed anywhere yet.

### 3. Update Staging Demo

```bash
make staging
```

Runs the syntax check, then uploads `phpMan.php`, `src/`, and the CSS/JS into
`~/.phpman_test/releases/<id>/` on the staging host and activates them with a
single `current` symlink swap (`deploy/atomic-release.sh`).

Staging advertises `staging-<sha>` (or `staging-<sha>-dirty` when the working tree
has changes under the deployed paths) rather than a release version. Tagging
happens at release time, so the commit staging is running usually has no tag — and
naming it after the last release would make staging look *newer* than production
while running older code.

### 4. Update Production Demo

```bash
make release     # guards + version + atomic release + tag + post-deploy log check
make verify      # curl health check on staging and production
```

`make release` is atomic: `phpMan.php` and `src/` land in `~/.phpman/releases/<id>/`
and are activated by one symlink swap, so no request can observe one half of an
install from the new version and the other from the old. `make rollback` flips
that symlink back a release (`STEP=n` for *n* releases) — it does not restore a
`.bak` copy, because copying a file over the entry script would write *through*
the symlink and corrupt the live release.

#### What `make release` does, in order

1. **Guards** (`deploy/release-precheck.sh`) — aborts before anything is uploaded if
   `origin/master` is not an ancestor of HEAD (stale checkout), if HEAD is already
   tagged (this commit was released before), or if the working tree is dirty under
   the deployed paths.
2. **Version** (`deploy/next-version.sh`) — computed from **origin's** tags, not the
   local ones: patch + 1 of the highest three-component tag. Pass `VERSION=x.y` for a
   minor or major bump (`make release VERSION=4.13` → tag `v4.13.0`). A version that
   is not strictly greater than the newest on origin is refused.
3. **Deploy** — the usual atomic release, with the version baked into `PHPMAN_VERSION`,
   `GIT_DESCRIBE`, the release directory name, `?v=`, ETag and the MCP `serverInfo.version`.
4. **Tag and push** (`_release-tag`) — only after every deploy step has succeeded:
   `git tag -a v<x.y.z>` then `git push origin master refs/tags/v<x.y.z>`.

Steps 1–2 run before any upload, and step 4 runs after everything else, so a failure
anywhere leaves either nothing done or a deployed-but-untagged release that a re-run
completes. There is no `make tag` any more — tagging is part of releasing.

### 5. Create GitHub Release

The version tag already exists (step 4). Create the GitHub release from it:

```bash
gh release create v4.12.3 --title "v4.12.3" --notes "Release notes here"
```

Or upload a release artifact via the Makefile:

```bash
make upload-release TAG=v4.12.3
```

### Cache management

```bash
make cache-stats              # rows / bytes / stale per shard (production)
make cache-flush              # delete the production page-cache shards
make cache-flush-staging      # same for staging
```

The page cache is sharded per mode (`phpman_cache_<mode>.db`). `flush` deletes the
shard files and deliberately leaves the central `phpman_cache.db` alone — it holds
the FTS search index and the TLDR cache, and has no page-cache table at all.


### 6. Rebuild FTS5 Search Index

The search engine uses a SQLite FTS5 index built from system `apropos`, `pydoc3`, and `ri` data.
Rebuild the index when search results become stale or after installing new packages:

```bash
# Rebuild index
php cli/build-index.php

# Rebuild index (cron mode with timestamp)
php cli/build-index.php --cron
```

Cron example (daily at 3am):
  0 3 * * * /usr/bin/php /path/to/phpman/cli/build-index.php --cron

The script clears search_fts + search_index_meta + stale search cache, then
rebuilds from scratch via `apropos -s N .` for man pages, `pydoc3 modules` for
Python 3, and `ri -l` for Ruby. Typically completes in ~10 seconds for ~14,000 entries
(9,600 man + 340 pydoc + 3,900 ri).

### 7. Sitemaps

Since v4.11 the sitemap is split in two: an HTML sitemap for search engines and a
markdown/JSON one for AI bots, plus `llms.txt`. `make reindex` / `make reindex-staging`
regenerate both together with the search index; `cli/build-sitemap.php` builds them
standalone. Note the index drifts: a library installed after the last `make reindex`
is not searchable until the next one (the command-line fallbacks are disabled once
the index exists — see `docs/04-SEARCH.md` §4.2).

```bash
php cli/build-sitemap.php --output sitemap-phpman.xml.gz --formats html
php cli/build-sitemap.php --output sitemap-phpman-ai.xml.gz --formats markdown,json \
  --llms-output llms.txt
```

## License

GNU General Public License v2.0 — see [copyright page](https://www.chedong.com/phpMan.php/copyright).

## Author

Che Dong — <https://www.chedong.com/>
