# Changelog

All notable changes to phpMan are documented in this file.

Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [4.12.34] — 2026-12-16

- No user-facing changes documented for this release.

## [4.12.33] — 2026-12-15

- No user-facing changes documented for this release.

## [4.12.32] — 2026-12-14

- No user-facing changes documented for this release.

## [4.12.31] — 2026-12-08

### Fixed
- **渲染器：行尾的 SGR 状态变化不再产生空的强调标记（#292）。** `sgrToTags()` 循环后有一段 `if ($pending) $flush(...)`，一行以 `ESC[1m` 结尾时会输出 `x<b></b>` / Markdown `x****`；正确的输出是 `x`（终态闭合本来就由最后的 `$flush(false,false)` 负责）。groff 的输出不受影响——语料里以 SGR 结尾的 2,504 行全部以 `ESC[0m` 结束，黄金文件不变，`RENDERER_VERSION` 无需 bump。**同 issue 的第二部分（以空格结尾的粗体 `**tar -A **` 在 CommonMark 下不构成强调）只登记不修**：那是 Markdown 语义问题，修它会改变三个 man 黄金文件，需要单独决定（见 #292）。
- **MCP `cli_search` 只拒前导 `-` 与控制字符，不再把合法查询当成缺失参数（#297）。** `normalizeParameter()` 是为页面名设计的，`2>&1`、`R&D` 这类查询会被元字符守卫清成空串，入口随即报「Missing required parameter: query」。新增共享的 `parseSearchQuery()`（分类错误）/ `normalizeSearchQuery()`（web 视图：非法 → 空搜索），规则只有三条：拒前导 `-`（#299 的选项注入面）、拒控制字符、拒非法 UTF-8（#268）；`/ & | ; < > $ !` 等保留——它们经 `escapeshellarg()` 成单个 argv 元素进 apropos，经绑定参数进 FTS5。web 路由只在 `mode=search` 时换用（`phpMan.php:226`），其余模式不变；MCP 侧区分「缺失」（未提供/空白）与「非法」（`Invalid query: …`）。
- **pydoc 404 的负缓存行：只有主查询被切断才用短 TTL（#293）。** #282 之后回退闭包把「没有提示」也标成 indeterminate，写 10 分钟的短 TTL 行；但这条行的语义（页面不存在）来自主查询 `pydoc3 <name>` 失败，索引只提供提示，索引滞后不会到达这个分支——含点号的名字（86.9% 的 pydoc 404）连索引都不查。`getPydocPage()` 现在用 `?bool &$timedOut` 报告主查询结果（退出码 9/124/137 经 `pydocLookupWasCutOff()` 判定），只有被切断才 indeterminate；确定的未命中保留 24 小时。ri 路径未动。
- **metrics/采样（#296）。** `parseSince()` 的裸数字按秒（`--help` 本来就这么说；`1h`/`30m`/`7d` 等后缀不变）。`--check-slo` 只在「已证明通过」时退出 0：违反用 `✗`、指标未知用 `·`、分位的等概率样本不足 `MIN_SLO_SAMPLES`（100）用 `?`，三者都非 0 退出。采样键从页面身份改为每个请求独立抽样——按页面采样时一个慢页面要么永远在样本里、要么永远不在，p95 看不见它（§C 的已知缺陷）；rate 0/1 短路保留，`phpman_render_sampled_total` 暴露样本量。
- **语料回归门补双向检查，`make release` 现在运行语料门（#287）。** token 多重集合检查原来只查「原文的词都进了 HTML」，HTML 侧的丢行、丢锚点、丢 `<b>`/`<u>`、去缩进都通过（变异测试证实）。现在反向也查：HTML 文本里不得出现原文没有的词。`release` 与 `release-reindex` 加入 `test-corpus` 前置依赖——此前真正的语料门只在推送后的 CI 跑，改了渲染器忘了重新生成黄金文件会在发布时只得到一条提示。
- **语料 capture 的健壮性（#290 #291）。** `pod2text --version` 不是合法选项，`VERSIONS.md` 里永远是 `(unavailable)`；改用 `perl -MPod::Text -e 'print $Pod::Text::VERSION'`，并记录渲染用的 PHP 版本。`capture` 逐页收集、全部成功才落盘（不再留半截结果），检查退出码与「illegal option」式输出（BSD man 会把报错存成语料）。`check.php` 核对 `VERSIONS.md` 的 sha256；`pages.txt` 缺失或为空从静默 `[SKIP]` 改为失败；行拆分对齐 `exec()` 的语义（每行 `rtrim`）。
- **发布守卫 4：只认发布 tag、拒绝版本号回退，并补上行为测试（#288）。** 基线从 `git describe --tags --abbrev=0` 改为 `--match 'v[0-9]*'`——仓库里有 `v`、`time`、`phpMan_2`、`archive/…` 四个杂 tag，一条就近的杂 tag 会缩短比较窗口让守卫静默放行。`RENDERER_VERSION` 变小同样拒绝。守卫 4 此前只有四条字符串包含断言，现在四种结果（变了没 bump / 变了 bump 了 / 基线解析不出 / 无 tag 跳过）都在真实临时仓库里执行。
- **发布收尾流程（#295）。** 定版提交带 `-- CHANGELOG.md`（暂存区里的其它文件不再被卷进 tag），`git add`/`git commit` 失败立即中止（此前会继续打 tag 并推送），`git push --atomic` 让 master 与 tag 同进退；`changelog-cut` 的空段判定从「有 `- ` 行」改为「去空白后非空」，散文 / 引用 / `*` 列表不再被占位说明覆盖；`_release-code` 在上传前 `--dry-run` 试运行定版。
- **#282 的收尾（#294）。** pydoc 404 的提示文案如实说明现在只比对索引里的模块名（不再暗示搜过摘要）；删掉没有调用者的 `pydocShouldShellScan()`（其判断在两个调用点各写了一份）。
- **`RENDERER_VERSION` 7→8 的理由订正。** 提交信息与注释声称 #283 的修复改变了页面正文，实际那两个提交只改了 `phpManLog()` 写进错误日志的字符串；bump 已发生（缓存失效的代价已付出），只订正 `src/config.php` 里的说明。

## [4.12.30] — 2026-12-07

- No user-facing changes documented for this release.

## [4.12.29] — 2026-11-27

### Security
- **MCP `cli_help`/`cli_search` 参数现在与 web 路由同标准校验，堵住 man 选项注入 → RCE。** 安全审查（2026-10-31）发现：MCP 路径的 `command`/`section`/`query` 只做 `trim()` 就传入渲染链——`escapeshellarg()` 挡得住 shell 元字符，挡不住**选项注入**：`getManPage()` 把 section 参数放在页面操作数**之前**，man-db 把带引号的 `-` 开头参数解析成自己的选项。`section:"-Hsh -c '…'"` → man 的 `-H`（html pager）→ man 渲染后以 `/bin/sh -c "<pager> <tmpfile>"` 执行 → 以 web 用户身份任意命令执行；`section:"-l"` + `command:"/etc/passwd"` → `man -l` 任意本地文件读取。web 路由早有 `normalizeSection()`（`^[A-Za-z0-9_]+$`，天然拒绝 `-` 开头）与 `normalizeParameter()` 防线，MCP 是绕过了同一防线的旁路。修复：新增 `normalizeMcpArg()`（`src/mcp_server.php`），两个 MCP 工具入口的三个参数全部过 normalizer，并对 command/query 显式拒绝 `-` 开头的值（真实页面名/搜索词无此前缀；option-shaped section 由 normalizeSection 还原为空串）。21 个新单测（`test/unit/test_mcp_arg_validation.php`，已入 `run_all.php` 清单）覆盖 `-H…`/`-l`/`--help`/元字符/路径穿越与合法名（`ls`、`File::Basename`、`Array#map`、`os.path`、`3pm`）双向用例；入口级回归断言验证 option-shaped section 降级为空信封而非执行。不设 `--` 分隔符（BSD/macOS 的 man 对 `--` 支持不确定，会破坏 BSD fallback）；allowlist + 前导 `-` 拒绝在两个入口（web/MCP）都已生效。

## [4.12.28] — 2026-11-25

### Fixed
- **`timeout N cmd` was not a hard bound: it only sends SIGTERM and then waits. `phpManExec()` now passes `-k` (`PHPMAN_CMD_KILL_AFTER`, default 5s).** Measured on production, `timeout 1 sh -c 'trap "" TERM; sleep 5'` returned after **5.01s**, while `timeout -k 1 1 …` returned after **2.00s** — the "wall-clock bound" documented here and in `src/exec.php` only held for TERM-compliant children. The real ceiling is now `PHPMAN_CMD_TIMEOUT + PHPMAN_CMD_KILL_AFTER`. One consequence had to be handled with it: when escalation is needed, **PHP's `exec()` reports the signal number 9, not 137** (verified on production PHP 8.3), so the timeout classifier recognises 9/124/137 and still only calls it a timeout when the bound was applied *and* the elapsed time reached it — a self-inflicted `kill -9` at 0.1s is logged as "not a timeout". `PHPMAN_CMD_KILL_AFTER=0` restores the old behaviour. (#285)
- **The metrics SLO could not fail on slot exhaustion, and its percentiles were the p95 of slow renders.** `cli/metrics.php` parsed the phpMan and access-log timestamps but not Apache's error-log `D M j H:i:s Y` (`Wed Nov 25 09:40:50 2026`) — every line was skipped, so `slot exhausted = 0` was a guaranteed pass; a fixture containing one slot line still exited 0. `parseStamp()` now strips the weekday (putting `D` in the format makes PHP re-derive the date from it and land on a different day) and parses `M j H:i:s Y`, including Apache's space-padded day. A missing or unreadable error log now yields `null` instead of `0`, and the SLO renders as `·` rather than a pass. The percentile half had the same shape: machine telemetry only logged slow/large renders, so "machine p95 < 3s" was computed over a population that is slow by construction. `sampled=1` lines are now an independent 1% sample of **all** renders (machine formats too, via `PHPMAN_MF_SAMPLE`), and duration/bytes percentiles use only those lines; threshold lines remain for attribution. (#284)
- **`make release` now cuts `## [Unreleased]` into `## [<version>]` before tagging, so a tag and its release notes are created by the same step.** `make release` tagged v4.12.3 … v4.12.27 while every entry stayed under `[Unreleased]` — 25 releases a reader could not map to a version. `_release-tag` now runs `cli/changelog-cut.php <version> --allow-empty`, commits the cut (`chore(release): … — CHANGELOG 定版`), and tags that commit; the deployed code is unchanged because CHANGELOG is not a deploy path. The cut is idempotent (a re-run after a failed push does not cut twice), an empty Unreleased gets a factual placeholder instead of blocking a release that is already live, and a new precheck guard rejects a dirty CHANGELOG **before any upload** — otherwise the release commit would sweep unrelated edits in, or the problem would surface only after the code was live and taggable. The 25-tag backlog was folded into one `## [4.12.27] — 2026-11-18` section whose note says it aggregates 4.12.3–4.12.27. (#286)

## [4.12.27] — 2026-11-18

> 本节汇总 4.12.3–4.12.27 的条目（这 25 个 tag 期间 CHANGELOG 未逐版定版）；逐版本对应关系见 git log/tag。自 4.12.28 起由 make release 自动定版（#286）。

### Fixed
- **A real timeout and a command that merely exits 124 are no longer the same thing — the error log had 35 "timed out after 15s" lines for requests that failed in 0.1s.** `phpManExec()` treated exit code 124 as `timeout(1)`'s signature, but 124 is not exclusive to it: GNU `xargs` returns **124 when its child exits 255** (123 = child exited 1–125, 125 = child killed by a signal). The perldoc renderer's command is `perldoc -l X | head -1 | tr '\n' '\0' | xargs -0 pod2text`, so a `.pm` whose POD has a syntax error — `pod2text` exits 255 — makes the whole pipeline return 124 in about 0.1s and the log said "timed out after 15s". Three modules account for all 35 lines: `Plucene::TestCase` (10, "=over without closing =back"), `Plucene::Search::BooleanQuery` (11), `Amazon::S3::Bucket` (14, "Unknown ... at line 1714"). The cost was not the fake line itself: #248's timeout signal — the one number that says "this path is pathological" — could not be trusted, and a genuine render failure was recorded as a timeout that never happened. `phpManExec()` now measures the wall time and only calls it a timeout when the bound was actually applied **and** the command ran into it; everything else logs `exec exited 124 after 159ms — not a timeout (bound 15s)`. Both lines carry the elapsed time. Verified on production against the real command: `exec exited 124 after 159ms — not a timeout (bound 15s): perldoc -l 'Plucene::TestCase' ...`, and against a real cut-off: `exec timed out after 1s (elapsed 1.0s): sleep 30`. New assertions in `test/unit/test_exec_timeout.php`. (#283)
- **A section listing no longer grows a "Ruby (ri)" block.** `/search/(1)` renders the whole of section 1 — and then, below it, three Ruby classes: `ActiveRecord::Migration::Compatibility::V5_1`, `Regexp::Syntax::V1_9_1`, `Regexp::Syntax::V2_4_1`. The html and markdown branches called `searchFtsBySource()` unconditionally, and a section listing reaches FTS as the keyword `"1"*` — which matches any name or description starting with 1. The json branch had gated this from the start (`$sectionOnly ? [] : …`), with a comment saying a section listing legitimately produces an empty FTS result; html and markdown gated only the *shell fallbacks*, not the FTS lookup. pydoc and ri have no man sections, so neither can contribute to a section listing; both lookups are now skipped for it. `RENDERER_VERSION` 4 → 5, because the cached section-listing pages carry the block. (#280)
- **A bare FTS5 `MATCH` searched the `section` and `body` columns, and pydoc/ri stored a description shared by every row of their source — together they made `/search/python` return 100 arbitrary modules.** #280's rebuild fixed the *speed* half of keyword search but left a relevance regression the design note had predicted and the implementation skipped. `search_fts` has four columns, and `MATCH` with no column filter searches all of them: `section` is a per-source constant (`pydoc`, `ri`, `3pm` …) and `body` is empty by design (docs/04-SEARCH.md §2.2), while pydoc stored `Python 3 module` for all 330 modules and ri `Ruby class/module` for all 3,699 classes. Measured read-only on production: `MATCH ri` → **3,720** rows (the entire ri index, through the section column), `MATCH 1` → **3,198** (every section-1 man page), `MATCH python` → **352**, `MATCH module` → **4,295**. `scopeFtsQuery()` now wraps every query as `{name description} : (…)`, which takes `ri` to 23 and `1` to 255 — and the rebuild stores `''` for the two sources whose listing commands (`pydoc3 modules`, `ri -l`) carry no summary. **The scope alone is not enough**: scoped, `python` was still 352 and `module` still 4,295, because every one of those hits is the constant; both halves are required. **`name` alone would be wrong**: `name : ("copy"* AND "files"*)` matches 0 rows while `{name description} : (…)` finds cp(1) — `/search` mirrors `apropos`, which searches the NAME section, so dropping the description would push every multi-word query back into the shell this change exists to avoid. Side effect: pydoc/ri page titles lose the constant (`json - pydoc - [phpMan]` rather than `json - Python 3 module - pydoc - [phpMan]`), since `getTitleDescription()` now gets an empty string back. `RENDERER_VERSION` 3 → 4, because cached `/search/python` rows hold the old hundred links and a page row is reused whatever it carries. Section-listing, `pydoc3 -k` and `ri` behaviour are otherwise unchanged — `sourceIsIndexed()` still keys on row presence; §7.5's `source_state` was re-evaluated and is not needed (its "dotted submodule" case never reached the shell to begin with — `pydocSearchWorthScanning()` already declines dotted terms). New `test/integration/test_search_index_descriptions.php` plus four assertions in `test/unit/test_search_fts_db.php`. **A rebuild is still owed**: production's index holds the old constants until `make reindex` runs. (#280)
- **The search cascade no longer shells out for a source the index already covers — and the pydoc index no longer contains a sentence.** #280 turned out to be two things, and the first was smaller than expected: `rebuildSearchIndex()` has indexed pydoc and ri since v4.4.0, but production's index had **0 rows** for both, so every keyword search fell through to `pydoc3 -k` (8-14s) and `ri`. A rebuild fixes that half: `man 10,093 / pydoc 331 / ri 3,699`, 14,138 rows in 9.3s. The second half is `sourceIsIndexed()`: the cascade used to shell out whenever FTS returned nothing, which is right on a machine whose index was never built but wrong once it was — an FTS miss then means "no such module", not "I cannot answer", and the fallback spends 8–14s importing the whole Python stdlib to confirm the same nothing. The switch is the presence of rows for that source in `search_index_meta`, not a hardcoded list, so a fresh install keeps its fallbacks. `man`'s `apropos` fallback is deliberately kept (0.03s, and it covers man pages installed since the last rebuild). Verified by logging every subprocess: `/search/zzz_no_such_thing_xyz` now runs `apropos` only — no `pydoc3 -k`, no `ri`. Also fixed the pydoc section's parser: it flipped to "in the body" on the first blank line, but `pydoc3 modules` *starts* with a blank line, so the banner was indexed as a module — production's index contained the literal row `Please wait a moment while I gather a list of all available modules...` (a search for "wait" found it). New `test/unit/test_source_indexed.php`.
- **Section-listing searches (`/search/(1)` … `(9)`, `(n)`) no longer run the pydoc/ri cascade.** The 14 `mode=search` renders in a 24-hour window were **100% over 3s, p50 21.6s** — the worst population on the site — and twelve of them were section listings. `apropos -s 1 .` is not the cost: on the server it returns a whole section in **0.03s**. The cost was what ran after it: `pydoc3 -k '(1)'` imports the entire stdlib to match nothing (**7.97s, 0 results**, measured) and `ri '(1)'` likewise (0.39s, 0 results). A section listing is not a keyword, so neither shell command can ever match it. `isSectionListingQuery()` now gates all three format branches' pydoc/ri fallbacks — machine formats included, where previously only HTML skipped pydoc (and only when `apropos` had found something). Verified by logging every subprocess: `/search/(1)` now executes `apropos -s '1' .` and nothing else, while `/search/talk` still runs `apropos 'talk'` and `ri 'talk'`. New assertions in `test/unit/test_normalize.php`. Note the JSON branch needed `elseif (!$sectionOnly)` rather than `else` — a section listing legitimately produces an empty FTS result, and an `else` would have pushed it straight back into the shell.
- **Every render subprocess now has a wall-clock bound, and a timeout is no longer cached as a definitive 404.** `phpManExec()` (new `src/exec.php`) wraps every `man` / `perldoc` / `pydoc3` / `ri` / `info` / `apropos` call in GNU `timeout(1)` — the whole command line goes through `/bin/sh -c`, because `timeout N cmd1 | cmd2` only bounds the first segment — with `PHPMAN_CMD_TIMEOUT` seconds (default 15). `timeout(1)` exits 124, which callers already treat as failure. The bound changes the worst case, not the commands: production had measured a 36.4s `/man/DCB-DCBX/markdown` whose body was 34 bytes, and a few of those concurrently saturated the mod_fcgid pool so everyone else got 503 (#248). Two follow-ons. `phpManExec()` takes a per-call timeout so `pydoc3 -k` can use `PHPMAN_PYDOC_K_TIMEOUT` (20s) without weakening the global bound. And `cacheOrSearchFallback()` writes a timeout-derived negative row with `PHPMAN_CACHE_TTL_TIMEOUT` (600s) instead of 24 hours — written only when no row exists, so repeated timeouts collapse into one scan per window instead of renewing the TTL forever. A bound is per subprocess, not per request: one `man` request can run several sequentially (15 × 2, plus the ALL-CAPS retry and apropos), so the FastCGI-slot guarantee is a ceiling per command, not per request. On hosts without `timeout(1)` (macOS) the bound is skipped and commands run unbounded, as before. New `test/unit/test_exec_timeout.php`. (#248)
- **The `ri` miss path no longer runs its lookup twice, and its 404 page says something.** `getRiPage()` and `getRiSearchPage()` run the *same* command (`ri <name>`) behind the *same* empty guard — `if ($return_code !== 0 || count($lines) === 0) return "";` — so reaching the fallback means the command already came back empty, and the repeat could only come back empty too, for another ~2s. Measured on production: a ri 404 took 2.2–2.7s to produce a 31-byte page. The miss branch now passes an empty-string generator (which keeps the negative-cache row, so the next request is instant) instead of shelling out again. `getRiSearchPage()` itself stays — the `?mode=search` cascade calls it in three places, where it is not a repeat. The page also gets the same treatment as pydoc: an empty fallback used to render as a bare title. The shared envelope logic moved to `noMatchNotice()` in `src/util.php`, with `pydocNoMatchNotice()` and `riNoMatchNotice()` as the two mode-specific wrappers. Deliberately **not** a `RENDERER_VERSION` bump: as with the pydoc notice, it is applied after the cache write, so negative rows still hold an empty body. (#252)
- **The pydoc 404 fallback says what happened instead of rendering a bare title.** When the keyword scan matched nothing, the page was the title and nothing else — 45 bytes for markdown, and **0 bytes for json** (a completely empty response body, which is worse than `{"results":[]}`). Both read as "this page is broken" rather than as "nothing matched", and the page is now served from a 24h negative row, so it stayed that way. `pydocNoMatchNotice()` fills it in per format: a blockquote for markdown, a paragraph for html, and for json/mcp a real envelope — `{mode, parameter, results: [], note}` — keeping the machine-readable empty `results` rather than replacing the shape with prose. The note also says *why* a class or function name can never match, which is the part that was misread as a regression in #252: `pydoc3 -k` compares the term against module names and their one-line summaries, not against full docstrings, so `BaseHTTPRequestHandler` — a class in `http.server`, whose summary is just "HTTP server classes." — has never been findable this way. Applied in `phpMan.php`'s pydoc miss branch rather than inside `getPydocSearchPage()`, because the `?mode=search` cascade uses that function's empty return as its "no pydoc section" signal and must stay unaffected. Deliberately **not** a `RENDERER_VERSION` bump: the notice is added after the cache write, so the negative rows still hold an empty body and the wording is applied fresh on every request — changing it later needs no invalidation. (#252)
- **The pydoc miss fallback no longer scans full dotted module paths, and a timed-out scan is no longer cached as "does not exist".** `pydoc3 -k` costs 10–14s whether or not it matches — it imports every module on the path to build its summary list — so it is paid in full for a term that finds nothing: measured 2026-10-20, `database` 14.11s / 19 results, `json` 13.00s / 91, `zzz_nonexistent_module_xyz` 12.47s / **0**. Over 1,600 production pydoc 404s, **86.9% were dotted full paths** (`sos.report.plugins.kafka`), and of those 1,336 returned an empty body against 72 that returned a list — where a dotted name does resolve it is served as a page and never reaches this fallback at all. `pydocSearchWorthScanning()` now skips the scan for anything containing a dot and answers immediately; bare keywords (`datab`, `DataBase`) still scan, because that is the case the scan is good at — it matches on module *summaries* too, so `database` finds `grp` / `pwd` / `spwd`. Two follow-on fixes came out of the same investigation. (1) **The 15s global bound sat right on the edge of a 10–14s command**, so the same query answered differently under load — `/pydoc/DataBase` had been served from cache while `/pydoc/database` was killed at 15.27s and fell through to an empty page. `phpManExec()` now takes a per-call timeout and the keyword scan gets `PHPMAN_PYDOC_K_TIMEOUT` (default 20s); raising the *global* bound would have weakened the slot guarantee for every render command to help one (#248). (2) **A timeout was being cached as a 24h 404.** `timeout(1)`'s exit code 124 means "could not determine", not "does not exist", but it reached `cacheOrSearchFallback()` as an empty body and was written as a negative row with a 24-hour TTL — so `/pydoc/BaseHTTPRequestHandler` (a real class `pydoc3 -k` resolves to `http.server`) settled into a permanent 404. The fallback generator may now return null for "could not determine": the request is still answered, and a short-lived negative row is written with `PHPMAN_CACHE_TTL_TIMEOUT` (600s, #248) instead of the 24-hour TTL — long enough to collapse repeated enumeration of the same name into one scan, short enough that a transient failure is not frozen for a day. The row is written only when none exists, so repeated timeouts do not renew it. `RENDERER_VERSION` 2 → 3, because cached negative rows for dotted names still hold the old body and a negative row is reused whatever it carries. (#247)
- **Machine-render telemetry no longer shares `phpman_error.log` — it has its own file, `phpman_mf.log`.** The telemetry added for #244 went through `error_log()`, which writes to `phpman_error.log`, so that file stopped being an error log: at the time of the report it was **8,786 lines, all 8,786 of them `mf` telemetry, 0 errors**. The cost was not tidiness. `make logcheck` runs automatically at the end of `make release` and reports on that file, so it showed "每天一两千条 entries、fatals 全 0" regardless of what the site was doing, and its `top message types` view — which reads only the last 2,000 lines — could have a real error burst pushed out of it by telemetry. **On 2026-10-19 that is what happened**: a `TypeError` regression 500'd every cache miss for nine hours and wrote 3,071 fatals, while logcheck's fatal column stayed at 0. `phpManLogMachine()` now appends to `PHPMAN_MF_LOG_FILE` (`~/.phpman/logs/phpman_mf.log`) under `LOCK_EX`, mirroring `error_log()`'s own `[date] ` framing so the two files stay diffable, and swallowing write failures — telemetry must never be able to break a request. `cli/log-rotate.sh` rotates and prunes both logs, each scoped to its own rotated-name pattern so a bad glob still cannot delete anything else; `cli/logcheck.sh` reports the telemetry file on its own line, keeping its volume visible without reading it as errors. New assertions in `test/unit/test_mf_render_log.php` pin the split — a telemetry line must not reach `error_log()`. Deliberately **not** a `RENDERER_VERSION` bump: no rendered output changes. (#251)
- **Release version numbers now come from origin's tags, not the machine you happen to run `make` on** — production was advertising `v4.11.2-59-gf06411a` for code that was already past `v4.12.2`, and staging showed `v4.12.2` while running older code than production. The cause was not a slip: `GIT_TAG`/`GIT_VERSION` were `$(shell git describe ...)`, which reads **the tag set of the machine running make**. The same commit is `v4.12.2-1-gf06411a` on a checkout with current tags and `v4.11.2-59-gf06411a` on one whose tags stop at v4.11.2 — both strings look entirely legitimate, so nothing failed and the wrong number reached the footer, the release directory name, `?v=`, the ETag, the MCP `serverInfo.version` and the User-Agent. `make tag` had the same defect in a worse direction: it derived the next version from `git tag -l | sort -V | tail -1`, so on a stale checkout it would compute a **backwards** version, create it, and `git push` it — a permanently recorded wrong tag. (#250)
- **`make tag` and `make tag-minor` are gone; tagging is now part of `make release`** — one place computes the version instead of two. `make release` / `make release-reindex` now run three guards, compute the version from **origin's** tags, deploy, and only then create the annotated tag and push `master` + tag. Default is patch + 1; `VERSION=4.13` / `VERSION=5.0` overrides for a minor or major bump, normalised to three components (`VERSION=4.13` → tag `v4.13.0` — without normalisation the next default release would not see `v4.13` at all and would compute `v4.12.3`, reintroducing the very regression this fixes). A version not strictly greater than the newest on origin is refused.
- **Three release guards, all failing loudly before anything is uploaded** (`deploy/release-precheck.sh`): `origin/master` must be an ancestor of HEAD (a stale checkout would deploy old code and then tag it with a *new* version number — a failure mode this change itself introduces, and one that occurred for real on 2026-10-16 while the work was being written); HEAD must not already be tagged on origin (a version identifies a commit, so one commit is released once); the working tree must be clean under the deployed paths (`src/ phpMan.php cli/ deploy/ phpman.config.php.example phpman.css phpman.js` — untracked files under `src/` get rsynced, so they count). Guard 2 checks the **remote** only, so a deploy that succeeds but fails to push self-heals on re-run: the version recomputes identically, and `_release-tag` deletes the local tag before exiting so the re-run is not blocked.
- **Staging advertises `staging-<sha>` (or `staging-<sha>-dirty`) instead of a release version** — tagging happens at release time, so the commit staging runs usually has no tag; naming it after the last release made staging look newer than production while running older code.
- **`make test-unit` is a prerequisite of `release` / `release-reindex`** — `make test` only runs `php -l` and `sh -n` and never invoked `test/run_all.php`, so a regression in the new guards could have shipped without ever being exercised. New `test/unit/test_next_version.php` (36 assertions) and `test/unit/test_release_precheck.php` (20 assertions, real temporary repos). (#250)

### Added
- **Render telemetry now covers HTML, and `cli/metrics.php` turns the logs into numbers instead of a grep (#256).** Every question about this site was being answered by grepping a log by hand — and `phpman_error.log` rotates on its own schedule, so the evidence was often gone before anyone asked. Two parts. (1) **HTML was not in the telemetry at all.** The 31-Oct incident's 7,805 200s were almost entirely HTML pages, and the mf log could not see one of them, so any p95 derived from it was a percentile of the machine formats only — not the traffic that saturates the pool. `phpManLogMachineRender()` now covers all four formats, with two knobs because ~28k HTML requests/day makes "log everything" useless: `PHPMAN_HTML_LOG_MS` (default 500) always logs a slow HTML render, and `PHPMAN_HTML_SAMPLE` (default 0.01) logs 1% of the *fast* ones so the log describes traffic rather than only its slow tail. Sampling is deterministic on the page identity (`phpManSampleHit()`, md5 of mode/name/section/format), not `mt_rand()` — the same page always lands on the same side, so two runs are comparable and a popular page does not swing in and out of the sample. Sampled lines carry `sampled=1`. (2) **`cli/metrics.php`** reads the mf log, the access log, the server error log and the cache shards, and emits Prometheus textfile (`--out`, atomic tmp+rename so a scrape never reads a half-written file), a human snapshot (`--json`), or an SLO gate (`--check-slo`, non-zero on violation): machine p95 < 3s, HTML p95 < 2s, 5xx ratio < 1%, slot exhaustion = 0. An empty window reports `n/a`, never a pass. Web log paths come from `PHPMAN_WEBLOG_DIR` (same contract as `cli/log-analyze.sh`), so the tool carries no site-specific path. **Deliberately not implemented here: the per-family 5xx pairing** — that lives in `cli/logcheck.sh`, which reaches the server over stdin (`ssh host bash -s < logcheck.sh`) and therefore cannot include a sibling file, so a second copy would be a second implementation with its own bugs. This tool reports the totals the SLOs need; `make logcheck` attributes them. Also not done (planned second phase): the sampled cache re-render. New `test/unit/test_metrics.php` (23 assertions) — which caught a real bug in the first version: PHP casts float array keys to int, so `[0.5 => .., 0.95 => ..]` collapsed to key 0 and every exported "quantile" was p0, i.e. the minimum, printed under `quantile="0.95"`.
- **`make release` now verifies the deployed build before it tags, and the repository finally has CI (#253).** The only gate before production used to be `make test` — `php -l` / `sh -n` — which cannot see a behavioural regression: the 2026-10-19 incident shipped a `TypeError` that 500'd every cache miss while `make test` stayed green. Two additions. (1) **`deploy/verify-release.sh <expected-tag> [base-url]`** — read-only HTTP, six checks, `[PASS]`/`[FAIL]`/`[SKIP]` per line, non-zero if anything fails: the footer's `GIT_DESCRIBE` equals the expected tag; the static assets' `?v=` equals `PHPMAN_VERSION`; a known-missing page answers 404 **and carries the fallback notice** rather than a bare title; a repeated request to a cached page returns in under a second; the ETag has the expected shape; and, when `PHPMAN_MCP_KEY` is set, the MCP `initialize` response reports the same version (skipped otherwise — the footer and assets already carry it, and a release machine has no production key). It is wired as `_verify-release`, which runs **before** `_release-tag`: a version number is permanent, so a build that does not behave must not get one. It never rolls back on its own — a verifier that can roll back production is a worse failure mode than a verifier that only shouts — and it does not recompute the ETag, which embeds `cacheAge` and cannot be derived without the DB state. Verified against production: 4 PASS, 1 FAIL (the man notice below had not shipped yet), 1 SKIP, exit 1 — it catches the gap it was written for. (2) **`.github/workflows/ci.yml`** — the behavioural suite on PHP 8.1/8.2/8.3 for every push and PR (`fetch-depth: 0`, because the release-version tests read real tags), plus advisory `shellcheck` and a daily staging smoke run. `unit` is the only blocking job; the other two hit live systems or predate shellcheck, and neither should paint the repository red for a reason unrelated to the change.
- **A man page that matches nothing now says so, instead of rendering a bare title.** `apropos` returning nothing left the markdown body at 41 bytes — `# zzz_phpman_verify - man(1) - [phpMan]` and nothing else — which reads as "this page is broken" rather than "no such page". `manNoMatchNotice()` reuses `noMatchNotice()` (the #252 helper) with man's own wording, which can honestly say the apropos search ran: it costs ~0.03s, unlike pydoc's 10–14s scan. `cacheNotFoundOnce()` still writes the negative row with a NULL body, so the notice is display-time only and changing the wording needs no cache bump. This was found while writing the verifier above — the plan for #253 assumed the notice already existed for `man`, but #252 only covered pydoc and ri.
- **`make logcheck` now separates 5xx into families and prints the window it actually read.** One 5xx line cannot say whether the client gave up mid-response (EPIPE) or the process was killed — the missing half is in the server error log, where a `Broken pipe` line carries the client IP and the minute. The access-log section now pairs the two logs on `(MMDD HH:MM, IP)` in a single awk pass (error log read via `BEGIN` + `getline`, access log on stdin — two file arguments would need `NR==FNR`, which misfires when the first file is empty) and reports `+ body, Broken pipe in server log (EPIPE family)` / `+ body, no Broken pipe match` / `zero-byte body`, with the three counts summing to the total. It also prints `window: last N lines, <start> → <end>`, because the old count silently read only the last `LOGCHECK_RECENT_LINES` lines: on 2026-10-20 it reported "none" while the same file held 38 503s, every one outside the window. A `pairing source` line reports how many `Broken pipe` lines were collected and over what span — the two logs rotate independently, so `EPIPE=0` means "no client gave up" only while the error log still covers the window; otherwise the evidence simply aged out. `(70007)` APR_TIMEUP is a different errno and is deliberately not collected. `LOGCHECK_DAYS` / `LOGCHECK_RECENT_LINES` are now actually forwarded by `make` (the comment promised it; the variables were never passed to `ssh`). New `test/unit/test_logcheck_families.php` (21 assertions). (#249)
- **Machine-format render telemetry (`PHPMAN_MF_LOG_MS`, default 500ms)** — `/markdown`, `/json` and `/mcp` now write one line to `phpman_mf.log` when a render is slow or large (it moved off `phpman_error.log` in #251): `mf mode=man name=zshall sec=1 fmt=markdown elapsed=4164ms peak=94.2MB bytes=1666546`. It exists to tell apart two failures that leave identical traces. A 5xx on a machine format writes nothing today, so "the client abandoned a slow response" and "mod_fcgid killed a slow process" are indistinguishable from the logs — and they want opposite fixes. The line makes them distinguishable **by its presence**: a 5xx *with* a matching line means the render finished and delivery failed; a 5xx *with no* line means the process died before reaching the end. `elapsed` is measured from `REQUEST_TIME_FLOAT`, so it is PHP's own wall time and excludes the mod_fcgid queue wait — comparing it against the client-observed time in the access log is what exposes that wait. The threshold is the whole volume control and sits where the two populations separate cleanly: measured on staging 2026-10-13, a cache hit renders in 30-90ms and a cold render of the same page in 400-4200ms (zshall 4.2s, pydoc/numpy 2.5s, perldiag 1.7s), so 500 keeps the log proportional to pages crawled *for the first time* rather than to all 28k/day machine-format requests. The two thresholds are OR'd: `PHPMAN_MF_LOG_MS` (default 500ms) and `PHPMAN_MF_LOG_BYTES` (default 64KB). 0 on either disables that trigger; both 0 disables telemetry. The page name reaches the line straight from the URL, so `phpManLogSafeField()` collapses control characters and truncates — without it a request for a name containing a newline could append a forged `PHP Fatal error` line to the very file this telemetry is read from. Deliberately **not** a `RENDERER_VERSION` bump: nothing about rendered output changes. New `test/unit/test_mf_render_log.php` (24 assertions). (#244)

## [4.12.2] — 2026-10-13

### Fixed
- **A deploy stops being a "wait a few minutes" operation — `atomic-release.sh` now restarts the PHP workers.** The atomic symlink swap is invisible to a worker that is already running: this host sets `opcache.revalidate_path=0`, so the compiled entry script is keyed by the path it was *requested* as (`$DOCROOT/phpMan.php`), not by what that path resolved to. Retargeting `current` therefore leaves the old bytecode serving, and — unlike a cache entry — it does not age out: the file it was compiled from (`releases/<old-id>/phpMan.php`) is still there, byte-identical, with an unchanged mtime, so `validate_timestamps=On` re-stats it, finds nothing new, and keeps it. On 2026-10-13 production served `v4.11.2-50-g2870e58` for 20+ minutes after `current` had correctly flipped to `releases/v4.12.1-…`, from a pool that had workers both older *and* newer than the flip; one `opcache_reset()` switched it over instantly. Step 4 of `deploy/atomic-release.sh` now does the equivalent — the workers exit and mod_fcgid respawns them on the next request, at a cost of a request or two of 503 per vhost — and `make rollback` inherits it, since it delegates to the same script. Set `PHPMAN_PHP_RESTART=0` to skip it. The stale comment in the script blamed `realpath_cache_ttl` and advised waiting 300s; realpath is not the knob, because with `revalidate_path=0` opcache never asks for the path to be resolved again, so the TTL never comes into play. Verified on production: after the restart the worker compiled `v4.12.1` on its first request, and both vhosts were serving correctly within one request.

## [4.12.0] — 2026-10-13

### Added
- **`cli/cache.php`** — `stats` and `flush` for the sharded page cache, wrapped by `make cache-stats` / `cache-flush` / `cache-flush-staging`. It exists because the command it replaces was silently wrong: `rm -f ~/.phpman/db/phpman_cache.db*` matches the central file and its `-wal`/`-shm` but **no shard at all** — the names diverge at `_` vs `.` — so since v4.11 sharded the page cache it reported success while leaving every shard in place. `stats` opens each shard through a new `$create = false` mode on `pageCacheDb()`, so counting cannot materialise the six empty databases it was supposed to be reporting on; `flush` deletes the shard files and stops there — the central file is deliberately left alone, because it holds the FTS search index and the TLDR cache, and since v4.11 it has no `cache` table to clear at all (see Fixed). (#228)
- **`PHPMAN_ADSENSE_ID` in `phpman.config.php.example`** — the constant was real since v4.9.26 but missing from the example config, so there was nothing to uncomment.
- **`cache.renderer_version` — a renderer change now invalidates cached pages by itself.** The page cache stores *finished* output under a 210-day TTL (`PHPMAN_CACHE_TTL_FOUND`), so a renderer fix never reached a page that had already been cached: the row kept serving the old render until its TTL ran out. That is not theoretical — the OSC-8 and JSON-markdown fixes shipped in this release were invisible on production until 1,703 rows were found and deleted by hand. `RENDERER_VERSION` (a hand-bumped integer in `src/config.php`) is written on every `set()` and is part of `get()`'s `WHERE` clause, so a row from a different renderer reads as a miss and is re-rendered on its next request, overwriting itself in place through the existing UPSERT. **Nothing has to be purged, and there is no re-render herd** — unlike the schema bumps this replaces, which deleted every row and re-rendered the lot at once. Existing rows default to `0`, which no current `RENDERER_VERSION` equals, so the backlog drains gradually through real traffic. `make cache-stats` / `cli/cache.php stats` now report a `stale` count per shard — the only visible sign a bump took effect. **Bump `RENDERER_VERSION` whenever a change alters rendered output**, and note that `get()` filtering on it is the whole point: schema v5→v6 dropped the previous attempt at this, `cache.generator_version`, precisely because nothing ever read it back.

### Changed
- **The code-block copy button is vertically centred** — it was pinned to `top: var(--space-1)`, which clips it against a single-line block. `.code-block` gains `min-height: 36px` so such a block has room, the button moves to `top: 50%` + `translateY(-50%)`, its padding goes 2px 8px → 3px 10px (4px 10px on touch, where it is always visible), and `.code-block pre`'s right padding 48px → 56px to keep the clearance. Recovered from `worktree-simplify-cleanup` (`4e0f731`, 2026-06-27).
- **`baseUrl()` takes its scheme from the configured base URL** — it honoured the configured *host* but always re-derived the scheme from the request, so an install whose `PHPMAN_BASE_URL` says `https://` behind a TLS-terminating proxy (Nginx, Cloudflare, ELB) emitted `http://` canonicals and JSON-LD. The scheme now comes from the configured URL when there is one, then `$_SERVER['HTTPS']`, then `X-Forwarded-Proto`. `getSafeHost()` is deliberately unchanged — it returns `host[:port]` only, and its callers pair it with their own scheme. (#233)
- **Docs synced to the code (emoji cache rows, `mcp` as a format)** — `CLAUDE.md`/`AGENTS.md` listed `mcp` among the URL-selectable formats; it is an internal rendering core `handleMcp()` calls, and `PHPMAN_OUTPUT_FORMATS` has only `html`/`markdown`/`json`. The emoji paragraphs now say what the rows are: **inert**. v4.10 (`7740029`) removed the writer, v4.12.0 (`5bf0025`) removed the reader (the default-view fallback, the `/markdown` preference, the `CACHE_FORMAT_EMOJI_*` constants, the never-expire TTL rule), and the last thing that named those formats — the v3→v4 migration's preserve list — went with the rest of the central DB's `cache` steps (see Fixed). Also fixed `05-PLAN.md` §v4.4, which claimed every test file had replaced `require 'phpMan.php'` with `require PHPMAN_HOME . '/src/bootstrap.php'`; the tests never did, and doing so fatals (see Fixed). (#237 #221)
- **Deploys are atomic** — `phpMan.php` and `src/` now upload into `~/.phpman/releases/<tag>/` and are activated by swapping one `current` symlink (`deploy/atomic-release.sh`), so no request can observe one half from a new version and the other from an old one. The rule this replaces — "upload `src/` before `phpMan.php`" — was only ever correct in one direction: it protects an *additive* change (a new `src/` function the new `phpMan.php` calls, which produced 2 transient 500s on 2026-07-13) and is exactly wrong for a *removal* (a constant deleted from `src/` while the old `phpMan.php` still reads it). The removal case is not hypothetical: it put production into ~20 seconds of `Undefined constant "CACHE_FORMAT_EMOJI_HTML"` fatals on 2026-10-02 (19:51:17–19:51:37 PDT) while the two uploads were in flight. No fixed order fixes both, because the two directions want opposite orders — a rename does. `~/.phpman/src` becomes a symlink to `current/src` so the CLI follows the same release the web does, `~/.phpman/phpMan.php` a symlink to `current/phpMan.php` so `test/run_all.php` still runs from the install home (its `test/unit/*.php` do `require __DIR__ . '/../../phpMan.php'`, which the release layout otherwise resolves into `releases/<id>/`), and `make rollback` flips `current` back a release instead of copying a `.bak` over the entry script (which would now write *through* the symlink and corrupt the release in place). Old releases (5) are the rollback targets, replacing the `.bak` backups.
- **`cleanTerminalOutput()` rewrites its buffer in place** — `formatManPerlDocToMarkdown()` took `array $lines` by value and immediately rebound it to the function's return, so a 430k-line page (`info py`) had two full copies of the buffer alive at once. Both it and `cleanTerminalOutput()` now take `array &$lines` and clean in place, and the two call sites (`format_json.php:12`, `format_markdown.php:4`) drop the assignment. The in-place loop has to be a `for` over the indexes: writing `$lines[$i]` inside a by-value `foreach` makes PHP separate (copy) the array — measured at the same 70MB peak as the old form, i.e. no saving at all — and a by-reference `foreach` avoids the copy but re-boxes every element as a reference (48MB). A non-list input is normalised with `array_values()` first so the loop can index by position; no caller hits that, since both pass `exec()` output, which is always a packed list. Peak on `info py` markdown: **76.0MB → 60.0MB**, and the clean phase alone goes from +34MB to +0MB — the second array is gone entirely. Output is unchanged: markdown for 8 pages (`man ls`/`GCC`/`createuser`, `info flex`/`coreutils`/`py`, `perldoc Image::ExifTool::TagNames`/`LWP::UserAgent`) is byte-identical in md5 and length, and json/mcp for the same pages is identical once the `generated` timestamp is stripped.
- **Docs synced to the code** — `PHPMAN_ADSENSE_ID` documented in `01-PRODUCT.md` (loader-only, needs Auto Ads, don't set on staging); the stale LLM-era config recipe removed from `05-PLAN.md`, which also had `phpman.config.php` living in the webroot — it lives in `~/.phpman/`, outside the webroot, which is where the secrets are.
- **`.codex/` gitignored** — agent local state no longer shows up in `git status`.
- **`test_user_scenarios.php` resynced with the code** — four assertions still described behaviour that deliberate changes had already replaced, so the suite reported 4 phantom failures (U07/U08/U09/U11). U07 asserted `/tldr/ls` returns 200, a route `e70318a` removed; it now asserts the route stays 404 *and* that the TLDR block reaches the user inside `/man/ls/1`. U09 and U11 looked for CSS and JS inline in the HTML, which `b908fcb` externalised to `phpman.css`/`phpman.js` — U09 now fetches the stylesheet and checks the breakpoint there, U11 checks the `ext-nav` body class. U08's expected 404 body was the pre-`10939fd` wording.

### Removed
- **The cache schema's rollback provision — both migration ladders, `CACHE_SCHEMA_VERSION`, and the version stamps.** `cacheDb()` and `pageCacheDb()` created their schema only when the file was *absent*, and migrated it otherwise: a v1→v2→v3 cascade on the central DB, and a v5→v6→v7→v8 ladder on the shards keyed on `PRAGMA user_version`. All of it existed to serve a database written by *older* code — including, deliberately, a rolled-back deploy, which re-stamped `meta.schema_version` so the next forward deploy would re-migrate. That is a rollback provision, and it is not worth its cost: the pre-sharding central DB is gone, every production shard was already at v8 (verified before removing: all six, `PRAGMA user_version` = 8), and the failure mode when the assumption broke was a fatal on the request path, not a degraded cache. Both openers now run their `CREATE ... IF NOT EXISTS` unconditionally on every open, so an additive change needs no migration at all, and `CACHE_SCHEMA_VERSION` is gone with the stamps — `meta` no longer carries `schema_version`, and shards no longer set `user_version`. This is also a small robustness gain the old `file_exists()` check did not have: a truncated or half-created DB file now recovers, where before it took the migration branch and came out with no tables (pinned by a new 0-byte-file test). `RENDERER_VERSION` is untouched — it is read back by `get()`, which is the whole difference. Trade-off worth stating: with no stamp there is no anchor for a *future* schema change, so a column that cannot be added by `CREATE ... IF NOT EXISTS` will need a mechanism added with it. Deploying this against a shard older than v8 would fail on the missing `renderer_version` column, which is why the check above was a precondition, not a formality.
- **The `search_fts_old` swap in `rebuildSearchIndex()`** — dead since v4.9.25 replaced the DROP+RENAME rebuild with `DELETE FROM search_fts` inside the transaction. Nothing has created that table since, so the three places that named it were unreachable: the "clean up leftover from a previous interrupted run" DROP, the DROP after a successful COMMIT, and — the one that mattered — a `#180` recovery branch that tried to restore `search_fts` by renaming `search_fts_old` over it. The recovery it claims to provide is now the transaction's own `ROLLBACK`. Production's central DB still carried the table itself, six objects (`search_fts_old` plus its five FTS5 shadow tables) left by a pre-v4.9.25 rebuild; they were dropped by hand, and no code creates them again.
- **`cache.generator_version`** — the column and the code that wrote it. It stored the deployed `GIT_DESCRIBE` on every `set()`, but nothing ever read it back: `PageCache::get()` selects only `id, content, status, ttl, updated_at`, and no query in the codebase filtered on it. A column nothing consults cannot invalidate anything, so it never did the "which version produced this entry" tracking its comment claimed — it was dead weight on the hot write path. Schema version 5 → 6; the shards that still had it were migrated by the ladder at the time, which has since been removed with the rest of the rollback provision (see above) — no live shard carries the column.
- **`mcp` is no longer a public output format** — `/{mode}/{param}/mcp`, `/search/{query}/mcp` and `?format=mcp` fall back to HTML now; use `POST /mcp` for the MCP envelope. It was never MCP: parameters came from the URL path, GET was allowed, and it bypassed the JSON-RPC endpoint's API-key check, 64KB body cap and POST-only guard, while being served with `Expires: +7d`. The format string itself stays — `handleMcp()` renders through `getManPage(..., "mcp")` — it is simply no longer reachable from a URL. **Breaking** for callers that used the suffix. (Requests for the retired suffix now 301 to the command's real section — see below.)
- **`/status`, and the rest of the LLM-era read side** — v4.10.0 removed the batch-enhance subsystem but left everything that read its output. `GET /status` was a JSON dashboard for a batch job that no longer exists: it watched `/tmp/bm.pid` and four siblings (`bp`/`bi`/`bpy`/`br`) that nothing creates, counted errors by shelling out to `grep -c 'mode='` against `ini_get('error_log')` — which is empty under the web SAPI, so that branch never ran — and reported `last_emoji_min_ago` from `emoji_html`/`emoji_md` rows nothing writes, inside a `catch (\Throwable $ignored) {}` that swallowed whatever went wrong. It was undocumented, called by nothing, and its `isLocalRequest()` guard skipped the API-key check for any request from a local address. The route is gone and `status` is no longer an allowed mode in `phpMan.php` or `normalizeMode()`, so `/status` now answers the ordinary 404 for an unknown command rather than JSON (verified on staging: byte-identical to the 404 for any other unknown name, modulo the echoed name). The read side went with it: the ETag's `emoji_html` lookup (one of two DB queries on every HTML request, for a format that is never written — #213), the `emoji_md` preference in the markdown path, the enhanced-HTML branch that served `emoji_html` in place of the rendered page together with the TLDR-skip lookup above it, the `CACHE_FORMAT_EMOJI_*` constants, and the never-expire TTL rule for those two formats. Every one of those branches was already unreachable, so rendered output is unchanged; the ETag changes value once (it no longer carries the constant `raw` suffix), costing each client a single revalidation. The v3→v4 migration's `format NOT IN ('json','search','emoji_md','emoji_html')` preserve list was its last reference, and that migration has since gone with the rest of the central DB's `cache` steps (see Fixed), so nothing names those formats any more. (#212 #213 #217 #218 #219)

### Fixed
- **Three FTS5 search queries no longer join `search_index_meta`, so duplicate rows stop consuming the result budget** — `src/source_search.php` (both statements) and `searchFtsBySource()` in `src/search_index.php` each carried a `LEFT JOIN search_index_meta m ON m.section = s.section AND (s.name = m.name OR s.name LIKE m.name || ' %')` that selected no column from `m` and, being a LEFT JOIN, filtered nothing. It could only multiply, and each copy took a `LIMIT` slot: nothing on the FTS path deduplicates afterwards — the `array_unique` in `source_search.php` sits in the apropos fallback, which only runs when FTS returned nothing — so a copy reaches the page as a repeated entry. Of the two ways to multiply, one turns out to be impossible. The table is `UNIQUE(name, section, source)`, so one name under two sources is two rows; but the `m.section = s.section` guard rules that out, because section and source are 1:1 by construction — man carries its numeric section (`search_index.php:552`), pydoc `'pydoc'` (`:641`), ri `'ri'` (`:687`) — and no name can be in two of them under one section. The way that does happen is the prefix branch: `search_fts.name` holds `expandNameForFts()` output (`git-commit git commit`), so a row matches every indexed name that is a space-delimited prefix of it in the same section — `git` as well as `git-commit`. The three now select `DISTINCT` from `search_fts` alone, and the two in `source_search.php` raise `LIMIT` 300 → 500 so the *distinct* result count stays where it was. The fourth such query, `searchFtsQuery()` in `src/search_index.php`, keeps its JOIN: it selects `COALESCE(m.name, s.name)`, `m.hits` and `m.source`, so that one is doing real work. Recovered from `worktree-simplify-cleanup` (`3e417d3`, 2026-06-27), which fixed only the two in `source_search.php` and never landed; the third site turned up while porting it. **This removes work that provably could not filter and could only duplicate; it does not fix a defect anyone has seen.** Measured with every worker on the new release, `perl` (301 results), `ssh`, `tar`, `git-commit` and `autoconf` each return exactly as many links as distinct ones on production, and staging — still on `v4.11.2-46`, i.e. pre-fix — differs from production only where the two hosts' indexes differ, never by a duplicate. Full suite: 529 passed, 0 failed.
- **A failed `DELETE FROM search_fts` no longer leaves permanent duplicate rows in the search index (#242)** — the FTS clear in `rebuildSearchIndex()` sat in `catch (\Throwable $ignored) {}` while the `DELETE FROM search_index_meta` two lines below it was unguarded. When the FTS clear threw — a corrupt index, the exact case the v4.9.25 change was written for — execution continued with meta cleared and the FTS rows still there, so every `INSERT OR IGNORE` found no conflict, `$isNew` was true for every entry, and each one was written a second time on top of the rows that had survived. Permanently: `search_index_meta` carries the only `UNIQUE(name, section, source)` (`src/cache.php:170`) and `search_fts` is an FTS5 table with no constraint to stop it, so nothing would ever dedup them again. Nothing logged it, nothing returned an error, and the empty-index guard could not see it because that guard counts **meta** — which had just been refilled. The catch was also unnecessary on its own terms: the `CREATE VIRTUAL TABLE IF NOT EXISTS` earlier in the function already returns early when it fails, so "the table is missing" was never a reason to tolerate a failure here. The DELETE is now unguarded, and a throw reaches the existing handler at the end of the function (log, ROLLBACK, `ERROR:`) — the same semantics as the meta DELETE beside it. **Also added the count invariant the issue asked for**, beside the empty-index guard: `COUNT(*) FROM search_fts` must equal `COUNT(*) FROM search_index_meta`, because every entry inserts meta first and FTS second, gated on the meta insert having actually added a row. Note the scope that implies: a failed FTS *insert* (a per-entry failure the code previously absorbed into `$errors` and kept going) now also refuses the commit, where before it committed an index whose entries were unfindable. That is deliberate — the rollback preserves the previous index and the error names both counts, which beats committing a half-written one — but it is a behaviour change beyond the swallow itself. New `test/integration/test_search_fts_clear_failure.php` (13 assertions, registered in `test/run_all.php`) reproduces both halves. A corrupt FTS5 index is not reproducible from a test, so the failure is injected structurally: `search_fts` is replaced by a plain table whose `BEFORE DELETE` trigger `RAISE(ABORT)`s, which the rebuild cannot distinguish — its `sqlite_master` precheck looks for a table of that name, and `CREATE VIRTUAL TABLE IF NOT EXISTS` over an existing name is a silent no-op. Against the pre-fix code the test fails 8 of 13 and reproduces the defect exactly: `search_fts` ends with **2** rows where 1 was seeded. Full suite: 529 passed, 0 failed.
- **The central DB is infrastructure only — and now the code agrees with the docs, not just the deployed files.** Since v4.11 sharded the page cache, `phpman_cache.db` holds only `meta`, `search_fts`, `search_index_meta` and `tldr_cache`; the page cache lives in `phpman_cache_<mode>.db`. `cacheDb()` did not agree. A **fresh** install still created `cache`, `cache_fts` and four `idx_cache_*` indexes in the central file, so a new deployment diverged from every existing one, and the migration cascade still carried five steps (v3→v4 through v7→v8) that rewrote a table the deployed central DBs do not have. Two of those were live hazards on the request path, and both were the unguarded ones — the `ALTER TABLE`s beside them were wrapped in `try`/`catch`: the **future-schema guard** ran `DELETE FROM cache` unconditionally, so rolling back to older code against a newer central DB raised `no such table: cache` from inside `cacheDb()`, once per request; and **`PageCache::dbFor()` fell back to the central connection** whenever a shard could not be opened, so that fallback ran `SELECT ... FROM cache` against a database without the table (exceptions are enabled at `src/cache.php:114`) and turned an unopenable shard into a 500 instead of a cache miss. Both are gone. `cacheDb()` now touches only `search_fts` and `search_index_meta`; the page-cache schema lives in exactly one place, `pageCacheDb()`. `dbFor()` returns `null`, so an unopenable shard degrades: `get()` returns null and `set()` returns false, and the page is regenerated rather than the request failing. `PageCache::clear()` and `stats()` lose their central-DB blocks with it, and `cli/cache.php flush` stops at the shard files instead of clearing a central `cache` table that does not exist. This change left the version stamp in place; the next one removed it, because the rollback provision it existed for was not worth keeping (see Removed). Verified against production before and after: `sqlite3 ~/.phpman/db/phpman_cache.db` lists `meta`, `search_fts*`, `search_index_meta`, `tldr_cache` and **no `cache`**, with all six shards present — i.e. the deployed state already matched the new code, and only the code's own idea of a fresh DB was wrong. Suite: 454 → 451 assertions, 0 failures; the three are assertions that pinned the central table's *existence*, each replaced by a negative or shard-targeted equivalent — `test/unit/test_cache_db.php` now asserts no `cache` table, no `cache_fts`, no `idx_cache_*` in the central DB, that a future-schema central DB opens without throwing, and that reopening an existing shard preserves all 50 of its rows.
- **Markdown had no output cap, so an oversized page was a mechanism for a 500 (#227)** — json and mcp have payload limits (1MB / 512KB) but markdown did not. The body was concatenated in full and then `gzcompress`ed into the cache, so a large page doubled an unbounded string until `memory_limit` was exhausted — and an OOM kill writes no PHP fatal to the error log, so the request left no trace. A synthetic 52.7MB page died with `Allowed memory size of 134217728 bytes exhausted in format_markdown.php`; the largest real page (`info py`, 17.9MB of source, 18.0MB of output, 60MB peak, 8.0s) is well inside it. The cap is 24MB — above every page that exists today, so nothing is truncated now, but bounded. `mdAppendLine()` refuses a line that will not fit rather than overshooting and stopping afterwards, so the body stays strictly inside the budget; truncation appends a notice pointing at the json view. HTML is untouched: it wraps lines in `<pre>`, where cutting mid-line would leave unclosed `<b>`/`<u>`/`<a>` and break the XHTML purity `AGENTS.md` requires — that needs its own tag-boundary work.
- **`cache_fts` was indexed under the wrong rowid (#229)** — `syncFts()` took the rowid from `lastInsertRowID()`, but an UPSERT's `ON CONFLICT DO UPDATE` branch does not update it: a fresh connection returns `0`, a long-lived one returns the id of some earlier INSERT. `cache_fts` is an external-content table (`content_rowid='id'`), so the index silently pointed at the wrong row — rowid `0` makes any `MATCH` raise `fts5: missing row 0 from content table`, and a stale id pairs two rows' data. The web SAPI is CGI, so every request is a fresh connection and every one of them hit the `0` case. `set()` now does an explicit `SELECT id` (not `RETURNING`, which needs SQLite 3.35 while `install.sh` supports PHP 7.2+, whose bundled SQLite may be older). The existing overwrite test could not catch this: the INSERT immediately before it was the same row, so the stale id happened to equal the correct one. The new case writes a different row in between and reported `expected 25 / actual 26` before the fix. **Production's shards were indexed by the buggy code, so their `cache_fts` tables are misaligned today and need a rebuild after deploying this — `for db in ~/.phpman/db/phpman_cache_*.db; do sqlite3 "$db" "INSERT INTO cache_fts(cache_fts) VALUES('rebuild')"; done`. `make reindex` does *not* cover it: `cli/build-index.php` rebuilds `search_fts` only, and nothing else in the codebase touches `cache_fts` — which is also why the corruption went unnoticed, since no application query reads that table (the unit tests are its only consumer).**
- **`getValidInfoFiles()` hardcoded `/usr/share/info` (#234)** — so on any non-standard prefix (MacPorts' `/opt/local/share/info`, Homebrew, a custom `INFOPATH`) the `info` index linked to pages that do not exist. It now builds a discovery union: `INFOPATH` split on `PATH_SEPARATOR`, then `/usr/local/share/info`, then `/usr/share/info`, then `dirname(info --where dir)`. A `$filtering = !empty($validFiles)` guard keeps the old behaviour when no directory is discovered at all, rather than filtering every entry away. Verified on both platforms (`info --where dir` answers `/usr/share/info/coreutils.info.gz` on the server, `/opt/local/share/info/dir` on macOS; `dirname()` is right for both), and the new `test/unit/test_info_valid_files.php` was shown to fail on the old code — which produced byte-identical output with and without `INFOPATH=/tmp/oldinfo`, never seeing the `foo`/`bar` entries placed there.
- **An unknown command through MCP paid for a TLDR fetch it could not use (#235)** — `buildJsonData()` injected the TLDR before checking whether the page had any sections, and on a TLDR cache miss `fetchOfficialTldr()` makes up to four external requests with a 5s timeout each. An agent asking `cli_help` for a mistyped command waited ~20s to decorate a page that does not exist. The fetch is now skipped when `sections` is empty: measured 0.00s with no `tldr` key and no new `tldr_cache` row, against 1.64s and a new row when the same command goes through `fetchOfficialTldr()` directly. `src/format_mcp.php` no longer triggers its own fetch either — it reads `$data["tldr"]`. The same pass fixed the TLDR read filter, which applied the 7-month `PHPMAN_CACHE_TTL_FOUND` to every source and so never expired a `not_found` row; it now uses `PHPMAN_CACHE_TTL_NOT_FOUND` (1 day) for those. Verified by ageing one row of each kind by 2 days: the `not_found` one expired, the `found` one was kept.
- **JSON `sections[].content` carried markdown link syntax (#236)** — `cleanTerminalOutput()` emits the markdown equivalent of a groff OSC 8 hyperlink, `[text](uri)`, and the JSON and MCP paths reused it, so an OSC 8 link reached consumers as literal `[text](uri)` inside a field that is otherwise plain text. The function takes a `$linkStyle` (`'markdown'` by default, `'plain'` from `buildJsonData()`); plain keeps the link text and drops the target. The scheme allowlist that discards `javascript:`/`data:` applies in both modes.
- **`install.sh` never checked for mbstring (#230)** — it is a hard dependency (HTML rendering and the search index call `mb_*` unguarded), so a host without it fatals on every render. `check_mbstring()` now runs with the other extension checks and exits with a per-platform hint (apt / dnf / yum / pacman / brew); `README.md` lists it and the Debian/Ubuntu line installs `php-mbstring`.
- **`deploy/atomic-release.sh` and `deploy/rollback.sh` assumed GNU `mv` (#232)** — they use `mv -T`, which BSD/macOS `mv` does not have, so the scripts failed somewhere in the middle with a confusing error. Both now test `mv --version` up front and exit 1 with a plain message.
- **`make staging-reindex` kept the pre-split sitemap form (#231)** — `1fdd975` (#225) split the sitemap into an html one for Google and a markdown/json one for AI bots, with `llms.txt`, and updated three of the four targets; `staging-reindex` was the one it missed, so staging never exercised what production serves. It now matches `reindex-staging`, including `--sitemap-url https://test.chedong.com/…` and `--llms-output`.
- **A foreign `Host` header reached the canonical URL and JSON-LD** — `getSafeHost()` accepted any *well-formed* `HTTP_HOST`, which is not a guard: `evil.com` is well-formed. `curl -H 'Host: evil.com' https://www.chedong.com/phpMan.php/man/ls/1` was answered with `<link rel="canonical" href="https://evil.com/phpMan.php/man/ls/1"/>`, the same host in the Schema.org `url`/`author.url`/`publisher.url`, and in every footer format link — while the function's own docblock claimed it "prevents Host header injection attacks on canonical URLs and Schema.org output". The install's configured `PHPMAN_BASE_URL` now decides the host, and the request supplies one only when there is nothing configured to compare against (then a well-formed `HTTP_HOST`, then `SERVER_NAME`, then `localhost`); the constant/env-var lookup is shared with `scriptName()` through a new `configuredBaseUrl()`. No change for legitimate traffic — the configured host is the one requests already arrive with — but a forged `Host` can no longer choose where our canonical points, and a request over a hostname that is not the configured one (a parked domain pointed at the same vhost) no longer emits self-referential canonicals. `test/unit/test_safe_host.php` pins it; the foreign-`Host` case returns `evil.com` on the old code. The e2e assertion that should have caught this (P11) was passing *vacuously*: `test.chedong.com` answers 421 Misdirected Request before PHP runs when the `Host` does not match the TLS SNI, and an error page with no body trivially contains no `evil.com`. P11 now requires HTTP 200 before the body assertions, asserts the canonical names the configured host, and reports a server-level rejection explicitly when the vhost answers 400/421.
- **Title format (#226)** — `<title>` is now `Name - description - mode(section) - [phpMan]`; the mode/section segment is dropped when there is no mode.
- **perldoc title description** — resolves again; a perldoc page's `name` lives in the `3perl`/`3pm` sections of `search_fts`, which the lookup did not cover.
- **GA4 beacon CSP** — `doubleclick` and `ga-audiences` added to `connect-src`; GA4 measurement beacons were being blocked.
- **config-check sed escaping** — the deploy-time config check mangled values containing sed metacharacters.
- **`cli_help` for a command with no page returns an empty result, not an error** — the man → pydoc → ri fallback cascade ended by returning `""`, which `handleMcpToolsCall()` could not decode and reported as `-32603 "Internal error: invalid MCP output"`. An agent could not tell a mistyped command from a broken server. The call now succeeds with an empty envelope (`summary: null`, `sections: []`) — the machine-readable "no page for this name here" signal.
- **Unknown tool and missing parameter answer `-32602`, not `-32603`** — a `tools/call` naming a tool that does not exist, or `cli_help`/`cli_search` without their required argument, fell into the generic `catch (Throwable)` and came back as `-32603 "Internal error"` with the detail discarded. These are the caller's fault, so they now raise `McpInvalidParams` and answer `-32602 "Invalid params: Unknown tool: X"` / `"Missing required parameter: command"`, naming what to fix.
- **`test/TEST_MCP.md` assertions ran against the wrong field** — they parsed `result.content[0].text` as JSON, but that field is a markdown rendering; the structured payload is the sibling `result.structuredContent`. Every assertion now reads `structuredContent`, the error codes are documented, and `test/e2e/test_agent_scenarios.php` gained `structuredContent` assertions plus A11 (nonexistent command → empty result). Both MCP suites take `PHPMAN_TEST_MCP_KEY` now that `POST /mcp` is fail-closed.
- **Deploy-time config check no longer flags `PHPMAN_BASE_URL`** — it matched `define('KEY'` with single quotes only, and both live configs write that one with double quotes, so every deploy printed a false "not in your phpman.config.php". The match is quote-agnostic now, so the warning means what it says. (A09 in `test_agent_scenarios.php` also skips its 304 assertion on a `PHPMAN_DEBUG` target, where per-request profiling timings make the ETag change by design.)
- **CLI tools run from a non-default home resolved `PHPMAN_HOME` to `~/.phpman`** — `cli/_bootstrap.php` fell back to `$HOME/.phpman` whenever the config did not define the constant, so `cd ~/.phpman_test && php cli/build-index.php` — which is what `make reindex-staging` and `make staging-reindex` run — rebuilt **production's** index and left staging's stale. `PHPMAN_HOME` is now the directory holding the `phpman.config.php` that was loaded, which is what every deployment is (`cd <home> && php cli/...`); the `$HOME/.phpman` fallback stays for when there is no config at all. The web path was never affected — `phpMan.php` gets `PHPMAN_HOME` substituted at deploy (`src/config.php:81`).
- **A deployed install could load the wrong `phpman.config.php`** — `src/config.php` looked for `dirname(__DIR__)/phpman.config.php` first, which is only correct while `src/` sits directly in the install home, and otherwise fell through to a hardcoded `$HOME/.phpman/phpman.config.php`. The atomic-release layout above puts `src/` at `PHPMAN_HOME/releases/<id>/src/`, so the first lookup misses there and *every* deployed install resolved to `$HOME/.phpman` — production's directory — wherever it actually lived. Staging therefore loaded production's config: `MCP_API_KEY` came from the wrong file, so MCP requests failed closed with `-32001 Unauthorized` and `test/e2e/test_agent_scenarios.php` died at A03 (`array_map(): Argument #2 ($array) must be of type array, null given`). The search now consults `PHPMAN_HOME/phpman.config.php` between the two, which is the install's real home under any layout. Regression test: `test/unit/test_config_resolution.php` (fails on the old lookup, resolving to the `$HOME/.phpman` file).
- **ANSI color codes no longer leak into rendered pages** — groff emits SGR color escapes for man pages that use them (util-linux, systemd), but only bold (`ESC[1m`) and underline (`ESC[4m`) were handled, so a pair like `ESC[34m…ESC[0m` survived as literal `[34m` / `[0m` in the body text of HTML, JSON and markdown alike. In HTML it was worse than cosmetic: the URL linkifier matches `[\w]+://`, so the `34m` of `ESC[34mhttps://…` was swallowed into the href — `<a href="34mhttps://github.com/util-linux/util-linux/issues">` — a broken *relative* link that resolves to `/man/<cmd>/34mhttps://…`. Crawlers followed it: 122 403s in one day's access log, every one of them a util-linux command. Color sequences are now stripped outright in `formatManPerlDoc()` and `cleanTerminalOutput()`; bold and underline are still converted as before.
- **OSC 8 hyperlinks render as real links** — groff emits `ESC ] 8 ; params ; URI ST` … `ESC ] 8 ; ; ST` for man pages that use `.UR`/`.UE` (netpbm and friends), and the pair reached the page verbatim, so `pbmtoybm(1)` showed visible garbage: `]8;;index.html#commonoptions\ Common Options]8;;\`. `formatManPerlDoc()` now turns each pair into `<a href="URI">text</a>` — kept as a link rather than stripped, because the URL linkifier matches only absolute `scheme://` URLs and these targets are usually relative (`index.html#commonoptions`), so dropping the sequence would lose the target. The URI is held to an allowlist — an absolute URL on `http`/`https`/`ftp`/`mailto`, or a scheme-less relative target — and its charset excludes quotes and every whitespace/control byte, so it can neither break out of the attribute nor smuggle a `javascript:`/`data:` scheme past the guard (browsers strip leading whitespace before resolving a URL, hence excluding it). Anything else leaves the sequence unmatched, and it is dropped with the text kept; window titles and an unclosed `8` go the same way. The generic OSC strip runs *before* `&<>` become the `\x05\x06\x07` placeholders, because it accepts BEL as a terminator and the `\x07` placeholder standing in for `>` would otherwise satisfy that test and truncate the strip mid-sequence. `cleanTerminalOutput()` emits the markdown equivalent, `[text](URI)`. **Note (applies to this and the SGR fix above):** the cache stores *rendered* HTML per mode with a 210-day TTL, so deploying a renderer change does not by itself change what is served — the affected `cache` rows have to be purged, or the pre-fix markup keeps coming back.
- **Wrong or retired section numbers 301 to the real page instead of 404ing** — `/man/mount/1` answered 404 while `/man/mount/8` answered 200, and `/man/<cmd>/mcp` — the format suffix retired above — parsed as `section='mcp'` and 404'd the same way. Between them they were about half of the ~6,700 daily 404s under `/man/`. When a command exists in exactly one section (`search_index_meta` is indexed on `(name, section, source)`, so this is a covering-index lookup), a request naming a different or unknown section now 301s to the real one, carrying a format suffix through: `/man/dmsetup/mcp` → `/man/dmsetup/8`, `/man/ls/9/markdown` → `/man/ls/1/markdown`. A command that really does live in two or more sections still 404s — which one was meant is a guess the URL does not support — and a lookup failure falls through to the old 404 rather than turning it into a 500.
- **The command input had no label** — `showForm()`'s text field was unlabelled to assistive tech while every radio beside it had one. It now carries a visually hidden `<label for="cmd-input">` (`.sr-only`, new in `phpman.css`), so the toolbar's only text field announces itself.
- **`cache_fts` is queryable again** — the table was declared `fts5(mode, name, section, title, content='cache')`, but `cache` had no `title` column. An external-content FTS5 table stores no values of its own: it reads each named column back from the content table, so `syncFts()` was indexing a title that no query could then read — `SELECT COUNT(*) FROM cache_fts` died with `no such column: T.title` and only `MATCH` worked. The column now exists on `cache` (schema v6 → v7), `set()` writes it alongside the index, and the title-extraction logic moved out of `syncFts()` into `extractTitle()` so both get the same value. Nothing in the application queries this table — search uses `search_fts` — so this was latent, not user-visible; the unit tests were the only thing exercising it.
- **A garbage segment in the format position was silently served as the default section in HTML** — phpMan's own markdown output links commands as `[ls](https://.../man/ls/1/markdown)` (`src/search_index.php:196`, `src/source_ri.php:27`, `src/source_search.php:313`). A client extracting URLs with a naive `https?:\S+` regex keeps the closing `)`, so the site gets asked for `/man/ls/1/markdown)`, `/man/ls/1/markdown).`, `/man/ls/1/markdown)($ssl`. None of those match `PHPMAN_OUTPUT_FORMATS`, so `phpMan.php:140-153` read the whole segment as a *section* — and `normalizeSection()` then erased it to `""`, which is indistinguishable from "no section given". `getManPage("ls", "", "html")` therefore returned the full page, and the request was answered **200 with 21.7KB of HTML** instead of the 8.9KB of markdown that was asked for. Measured on 10/05: 7,206 of 9,228 such requests got a 200, each paying for a full render and a PageCache write. The existing canonical 301 at `phpMan.php:382-392` could not catch them: it is guarded by `if ($section !== '')`, and it runs only *after* the content lookup comes back empty — which for `section=""` it never does. New `malformedSegmentRedirect()` (`src/util.php`) decides at parse time, before any content lookup. A format-eligible segment that is non-empty but is not a valid section name is malformed; the canonical path drops it, and when it came last and begins with a currently-valid format token, that token is kept as the format. Retired tokens (`mcp`) are deliberately **not** recovered — `/man/ls/1/mcp` no longer resolves, so recovering it would only add a redirect hop. The safety of the prefix match rests entirely on the "a valid section is never touched" clause: `markdowns` and `html5` are real section names, so they cannot be eaten — verified on staging, where `/man/ls/1/markdowns` and `/man/ls/1/html5` still take the *existing* path to `/man/ls/1` and not to `/man/ls/1/markdown`. Junk deeper than 5 segments (144 requests in the full log) never reaches the rule: `validatePathInfo()`'s `tooDeep` 403s it first. This does **not** reduce FastCGI invocations — the client follows the 301 and still costs one PHP — it removes the render and the cache write, and fixes the wrong-content bug; the layer that saves the process slot is the `.htaccess` 301 shipped earlier the same day, which also drops `mcp` from its alternation so both layers state the same rule (0 requests in the full log carried an `mcp`-prefixed tail, so that part is a provable no-op). Suite: 214 → 252 assertions, 0 failures — `test/unit/test_malformed_segment.php` adds 38, eleven of them negative cases.

### Security
- **MCP API key check is now fail-closed** — `handleMcp()` used to skip authentication entirely when `MCP_API_KEY` was empty (`if (MCP_API_KEY !== '')`), so a missing or emptied `phpman.config.php` silently published `POST /mcp` to the world instead of denying. An unset key now rejects every request with 401. The comparison also uses `hash_equals()` rather than `!==`, so it no longer leaks the key's length and matching prefix through timing. (The `/status` endpoint that used the same shape is gone — see Removed.) **Breaking** for a deployment that intentionally ran MCP unauthenticated: set `MCP_API_KEY` in `~/.phpman/phpman.config.php`.

## [4.11.1] — 2026-09-26

### Removed
- **Orphaned LLM scaffolding** — leftover LLM hooks in `src/search_index.php`, the dead `PHPMAN_ENHANCE_*` constants, and a no-op write to a by-value parameter. No behavior change.

### Changed
- **`pageCachePath()` is the single source of the cache-shard naming rule** — `cli/build-sitemap.php` now reads `PHPMAN_CONTENT_MODES` instead of duplicating the mode list.

### Fixed
- **Docs no longer claim the LLM layer "moved to the doc-enhance project"** — no such repository exists; it was deleted in v4.10.0. The batch-enhance CLI reference and the LLM config keys are gone.

## [4.11.0] — 2026-09-24

### Added
- **Unified cache TTL** — `PageCache` found-entries and the TLDR cache expire on the same schedule (default 7 months) instead of drifting apart.
- **JSON/MCP payload limits** — the envelope exposes them; `formatMcpStructured()` picks fields from a whitelist, so it had to be told about the new limits explicitly. Derived fields are computed in a single pass when wrapping lines.
- **Cache-busting for CSS/JS** — asset URLs carry a version query string.
- **Tailscale mesh tooling** — migrated into the chedong.com repo; skips cross-tailnet shared nodes during discovery, reports each node's exit-node usage, includes the executing node in the measurements, supports local status / config-collected nodes / no-arg help, and uses Mb/s consistently.

### Changed
- **Page cache sharded per mode** — eliminates SQLite write-lock contention between search and page rendering.
- **Markdown formatter fast path** — `baseUrl` and the closures hoisted out of the loop, regex passes guarded with `strpos()`.
- **MCP search description** improved.

### Fixed
- **Large pages no longer route through an IR string for MCP/JSON** — `info` pages were exceeding the memory limit.
- **FTS5 `and`/`not` in names** — a page named `and` or `not` was parsed as an operator (`no such column`); such terms are now escaped.
- **`?debug=1` no longer re-serializes the whole response** just to append the `_profiling` key.
- **Indexed `url` field points at a usable address** — `/man/json` is a page query, not an endpoint.
- **Stale `info` dir-menu entries** filtered by real `.info` files.
- **`showForm()` with markdown/json URLs** — the not-found fallback link was broken.

## [4.10.0] — 2026-08-08

### Removed
- **LLM enhancement** — `batch-enhance`, `callLLM()`, and `enhanceManPage()` are gone, along with the enhancement cache. phpMan no longer makes outbound LLM API calls.

### Added
- **`tailscale-mesh-bench.sh`** — iperf3 bandwidth benchmark for the Tailscale mesh, with `--help` / `-h`.

### Fixed
- **Emoji cache entries never expired** — the 7-day TTL caused mass data loss.
- **`PageCache::set()` no longer overwrites valid content** with an empty `not_found` entry.

## [4.9.26] — 2026-07-24

### Added
- **Google AdSense support** — `PHPMAN_ADSENSE_ID` emits the `adsbygoogle.js` loader from `showFooter()` and widens the CSP automatically. Loader only: ads appear only when Auto Ads is enabled for the site.
- **`log-analyze.sh`** — web access log analysis tool.
- **Runtime process status** in `--status` output.
- **Compressed sitemap** generated during reindex.

### Changed
- **`--rate-limit` is configurable**, default lowered 120→60s (v4.9.21).
- **Tool detection at deploy**, plus a `--cache-only` mode (v4.9.20).
- **Form layout** — single-row desktop layout (search + modes inline), compact mobile form, dark-mode field contrast (v4.9.15–19).
- **Code review cleanup** — dead code removal, abort fix, WAL safety, ETag logging, `X-Forwarded-Proto` (v4.9.17, v4.9.22).
- **`--status` man count** — WAL checkpoint before reading, so it no longer reports 0 (v4.9.13).

### Fixed
- **`GIT_DESCRIBE` guard in `showFooter()`**.
- **URL attack guard** — malformed paths with protocol-prefix traps are rejected.
- **403 guard** — valid Perl modules containing multiple `::` are no longer rejected.
- **PHP `default_socket_timeout`** no longer preempts `CURLOPT_TIMEOUT`.
- **Deploy ordering** — `src/` is deployed before `phpMan.php` to avoid transient 500s mid-release.
- **Man batch abort rate** — `maxConsecutiveFailures` raised 3→10.
- **FTS5 duplicate entries** — `DELETE FROM search_fts` instead of `DROP` + `CREATE`/`RENAME` (v4.9.25).
- **`rebuildSearchIndex` cache cleanup** — deletes `WHERE mode='search'` rather than `format='search'`, and no longer wipes all HTML page caches (v4.9.23–24).
- **Undefined `GIT_DESCRIBE` in `tldr.php:85`** — crashed the CLI batch.

## [4.9.0] — 2026-06-27

### Changed
- **`PHPMAN_VERSION` / `GIT_DESCRIBE` use a `__PLACEHOLDER__` pattern** — a deploy never dirties the local file, and the version comes from the global latest tag rather than the branch-local one.
- **`RE_ASCII`, `RE_ASCII_SAFE`, `GIT_DESCRIBE` defined in the CLI bootstrap** so CLI scripts can use them.
- **Schema migration simplified** — `_old` table logic removed, format tabs moved.
- **Design pass** — +2px font scale, format tabs, mobile search polish.
- **`v4.8.2`** — theme toggle moved to bottom-right, "back to top" shortened.
- **`v4.8.1`** — search heading is dynamic: `man` (FTS5) or `apropos` (fallback).
- **Dead code deduped**, key masking and a shell function simplified.

### Fixed
- **FTS5 search** — useless `LEFT JOIN` removed, `DISTINCT` added, `LIMIT` 300→500.

## [4.8] — 2026-06-26

### Changed
- **Calibrated Terminal CSS** — Geist-inspired token system; version bumped 5.0 → 4.8.

### Fixed
- **`PHPMAN_HOME` placeholder** now resolves to `~/.phpman` for local dev.

## [4.7] — 2026-06-26

### Changed
- **Deploys use `rsync` instead of `scp`**.
- **All deploy-time constants use placeholders** — a deploy never dirties the local file.
- **`--status` man page total** now read from `search_index_meta`.
- **Docs updated for v4.7** — placeholder constants, rsync, theme toggle, mobile screenshot, v4.5+ config architecture.

### Removed
- **Stale `tools/` cleanup** from the deploy targets.

## [4.6.0] — 2026-06-26

### Added
- **Hakusho (白書) light mode** — 20 CSS custom properties with `@media (prefers-color-scheme: light)` auto-switch. Zero JS. Tokyo Night dark defaults, warm paper-tone light palette. Manual toggle via `[data-theme]` selectors + `phpman.js` with localStorage persistence (`phpman-theme-v2` key).
- **Theme toggle button** — `#theme-toggle` (fixed top-left, ☀/☾ icon) in `phpman.js`, with CSS transition on `body` for smooth palette swap.

### Fixed
- **PATH_INFO guard hoist (#181)** — `strlen()` check moved before `explode()` to prevent memory DoS on oversized PATH_INFO.
- **FTS5 colon query error (#192)** — `buildFtsQuery()` now strips leading/trailing colons from search terms. Searching for `SQL:` no longer triggers `no such column: SQL`.
- **SQLite lock retries (#193)** — cache write retries increased 3→8 with exponential backoff + random jitter (~12s max wait vs ~0.9s).
- **LLM_MAX_TOKENS default (#182)** — reduced from 409600 (exceeds all provider limits) to 8192.
- **CSS token names aligned with design docs (#183)** — 19 semantic custom properties (`--bg-main`, `--text-body`, `--text-link`, `--btn-text`…) replace abbreviated names.
- **CLI config fallback (#185)** — `cli/_bootstrap.php` now searches `$HOME/.phpman/phpman.config.php` when project-root config is absent.
- **batch-enhance status config dump (#188)** — `LLM_API_KEY` added to displayed keys (masked); dead masking code removed.
- **GA4 script XHTML compliance (#187)** — `async` replaced with `type="text/javascript"` (tradeoff documented).

### Changed
- **CSS refactored** — all hardcoded hex colors replaced with semantic custom properties in `:root`, one `@media` block for Hakusho, `[data-theme]` overrides with higher specificity (0-2-0).
- **Search index rebuilt** — staging + production reindexed (13,835 entries, 0 errors).

## [3.6.1] — 2026-06-08

### Changed
- **getSearchPage() single FTS5 query covers man/pydoc/ri** — removed `AND section NOT IN ('pydoc','ri')` filter; results routed by section into `$lines` (man), `$pydocFtsLines` (pydoc), `$riFtsLines` (ri)
- Search cascade uses FTS5 results as baseline, only falls back to command-line `pydoc3 -k` / `ri` when FTS5 had no hits for that source
- Removed `searchFtsBySource()` calls from cascade — no longer needed since FTS5 query already covers all sources
- Updated `docs/SEARCH_FTS5_DESIGN.md` to v4: single-query architecture, two-level search flow

## [3.6] — 2026-06-08

### Added
- **FTS5 index now includes pydoc3 and ri entries** — `rebuildSearchIndex()` indexes `pydoc3 modules` (section='pydoc') and `ri -l` (section='ri') alongside man pages
- **`expandNameForFts()` case-insensitive matching** — appends lowercase + dot/colon expansion: `JSON::Ext::Parser` also matches `json`, `parser`, `ext parser`
- **`searchFtsBySource()`** — queries FTS5 for pydoc/ri entries by section (retained as utility function)

### Changed
- Search mode always aggregates apropos + pydoc3 + ri results (no longer only cascades when apropos is empty)
- `getSearchPage()` FTS5 availability check uses all sources (`SELECT COUNT(*) FROM search_index_meta`) not just `source='man'`

### Fixed
- `getRiSearchPage()` now filters `.xxx not found` responses from `ri` command
- Updated test expectations for expanded `expandNameForFts()` output

## [3.5] — 2026-06-06

### Added
- **Standalone rebuild-index.php** — cron-based FTS5 index maintenance with positional dir argument, `--help`, and auto-clear search cache

### Changed
- Cache directories renamed to `phpman_cache/{staging,production}`
- Documentation uses `/path/to` style instead of `/home/your-user`
- `TEST_USER`/`DEMO_USER` merged into single `HOST` as `user@host`

### Fixed
- FTS5 duplicate entries deduplicated via `search_index_meta` before INSERT
- `rebuild-index.php` no-arg now shows help; cron uses full `php` path
- Absolute path for `phpman.css` to work on nested URLs
- CSS extracted to `phpman.css` with try/catch PRAGMA WAL

## [3.4] — 2026-06-05

### Fixed
- SQLite busy timeout moved before PRAGMA exec to prevent "database is locked"
- Removed mobile alpha sidebar overrides — same 30px sidebar for all viewports

## [3.3] — 2026-06-04

### Added
- **Alphabet index sidebar** for search/index pages with >80 results, extended to pydoc/ri index pages
- Search page caching with `hits++` UPDATE removed on cache reads

### Fixed
- Alpha sidebar embedded in cached HTML to survive `cacheOrExecute`
- Mobile alpha sidebar: column layout with larger touch targets, body-consistent sizing
- `#` (symbols) moved to front of alphabet sidebar to match page order

### Changed
- Font sizes normalized to 12px and 14px only (except H1)

## [3.2] — 2026-06-03

### Added
- **Alphabet index sidebar** for search/index pages with >80 results

### Fixed
- Empty TLDR block suppressed when examples have no command text

## [3.1] — 2026-06-03

### Added
- **FTS5 full-text search engine** with profiler and search cascade optimization

### Fixed
- MCP format link hidden on 404/search fallback pages

## [3.0] — 2026-06-02

### Added
- **SQLite cache engine** — persistent disk cache with TTL, negative cache, and WAL mode
- **phpman.config.php** — external configuration file (WordPress wp-config style)
- `SECURITY.md` with vulnerability reporting policy
- Git version tag in footer and deploy pipeline
- Collapsible mobile TOC: narrow screen default collapsed, title row clickable toggle

### Changed
- Config switched to `define()` pattern
- TLDR scoped to man section 1 only, 404 log spam removed
- Standalone `/tldr` route removed — TLDR integrated across all 4 formats
- Security boundary update: rate limit/gzip/headers are server-layer duty
- No root-path files (robots.txt/sitemap/llms.txt) — phpMan may not be at root
- `favicon.png` → `favicon.ico` with correct MIME type

### Fixed
- Code review fixes (#82-#88): pydoc index list format, design doc updates
- `isLocalRequest()` deprecated — HSTS/version to Nginx, debug to env var
- H1 breadcrumb + title format, JSON-LD fix
- MCP error masking

### Added
- **pydoc3 (Python 3) documentation mode** — `/pydoc/{module}/{format}` with HTML/Markdown/JSON/MCP output
- **ri (Ruby) documentation mode** — `/ri/{Class#method}/{format}` with HTML/Markdown/JSON/MCP output
- **Search cascade** — `apropos` → `pydoc3 -k` → `ri` search in all formats (HTML, Markdown, JSON, MCP)
- **pydoc module index** — `pydoc3 modules` parsed and rendered in all 4 formats
- **ri class index** — `ri -l` listing rendered in all 4 formats
- **Auto-detection in MCP cli_help** — dotted names (`json.loads`) → pydoc, `#` suffix (`Array#map`) → ri, `::` → perldoc
- **pydoc class/function heading detection** — indented `class Name(Parent)` and `funcName(args)` as L2 subsections
- **ri RDoc heading detection** — `= Section` and `== Subsection` markers exclusive to ri mode
- **Mode-specific link patterns** — parent class links in pydoc, `::` constant links in ri
- **Not found fallback links** — Python Docs search for pydoc, Ruby-Doc search for ri
- **TOC label cleaning** — strip RDoc `=` / `==` prefixes from TOC entries

### Changed
- MCP tool description updated to mention pydoc3 and ri
- Search radio button order: pydoc and ri placed after info

### Fixed
- Man page regex `[\dnol]\w*` → `(\d\w*|n)` to avoid false matches with pydoc/ri parameter names
- "Not found locally" message not showing for pydoc/ri detail pages
- `PHPMAN_WIDTH` converted from variable to `define()` constant (shared by man + perldoc)

## [2.5] — 2026-06-02

### Fixed
- pydoc index list format: `<ul><li>` instead of `<pre><a><br/>`

## [2.4.1] — 2026-06-02

### Changed
- pydoc index: use `<ul><li>` list format instead of `<pre><a><br/>`

## [2.4] — 2026-06-02

### Added
- Cache design v3.0 with real metrics, PHP 7.2+ floor
- Git version tag in footer and deploy pipeline
- Collapsible mobile TOC

### Changed
- `isLocalRequest()` deprecated — HSTS/version to Nginx, debug to env var
- Security boundary update: rate limit/gzip/headers are server-layer duty
- No root-path files (robots.txt/sitemap/llms.txt)
- `favicon.png` → `favicon.ico`

### Fixed
- H1 breadcrumb + title format
- JSON-LD fix
- MCP error masking

## [2.3] — 2026-06-01

### Added
- **pydoc3 (Python 3) documentation mode** — `/pydoc/{module}/{format}`
- **ri (Ruby) documentation mode** — `/ri/{Class#method}/{format}`
- **Search cascade** — `apropos` → `pydoc3 -k` → `ri`
- **pydoc module index** — `pydoc3 modules` parsed
- **ri class index** — `ri -l` listing
- **Auto-detection in MCP cli_help** — dotted names → pydoc, `#` suffix → ri, `::` → perldoc
- **pydoc class/function heading detection**
- **ri RDoc heading detection**
- **Mode-specific link patterns**
- **Not found fallback links**
- **TOC label cleaning**

### Changed
- MCP tool description updated
- Search radio button order

### Fixed
- Man page regex fix
- "Not found locally" message for pydoc/ri
- `PHPMAN_WIDTH` → `define()` constant

## [2.2] — 2026-06-02

### Added
- **Official tldr-pages embedding** — TLDR cheatsheets from [tldr-pages/tldr](https://github.com/tldr-pages/tldr) GitHub raw, embedded at top of man/perldoc detail pages in all 4 output formats (HTML, JSON, Markdown, MCP)
- **cheat.sh fallback** — commands not covered by tldr-pages fallback to [cheat.sh](https://cheat.sh) plain-text API, with automatic parsing
- **TLDR source attribution** — `tldr-pages` or `cheat.sh` source label shown in HTML TLDR block header, JSON `tldr.source` field, MCP `tldr_source` field, and Markdown `*Source:*` line
- **Clickable TLDR header** — TLDR block title links to full page on tldr.inbrowser.app (official) or cheat.sh
- **Bracket-to-bold conversion** — tldr-pages `[x]` shortcut notation rendered as `<b>x</b>` in HTML TLDR examples

### Changed
- TLDR endpoint: official tldr-pages → cheat.sh → LLM → extraction, zero-config by default
- Fallback link on man detail pages: Linux Command Library → cheat.sh
- Removed "TLDR Docs" nav link (TLDR content now embedded inline)
- Repository migrated from SourceForge to GitHub ([chedong/phpman](https://github.com/chedong/phpman))
- Roadmap reorganized into v2.2 / v3.0 version milestones (PLAN.md, CACHE_DESIGN.md)
- Removed `index.html` (SF static site now deployed independently)

### Security
- `role="search"` removed from `<form>` — invalid in XHTML 1.0 Transitional

## [2.1] — 2026-05-31

### Added
- **Cross-platform width control** — `MANWIDTH` fallback for BSD/macOS, `pod2text -w N` for perldoc
- BSD/macOS fallback when `-Tutf8` is unsupported
- TLDR endpoint (`/tldr?page=...`)
- Project roadmap (`PLAN.md`) with priority matrix

### Changed
- Deploy config split into staging (`make deploy`) and production (`make release`)
- Static `.well-known/` directory removed — MCP discovery is fully dynamic

## [2.0] — 2026-05-29

### Added
- **MCP (Model Context Protocol) server mode** — `/mcp` REST endpoint + JSON-RPC POST
- **Semantic JSON output** — `command`, `summary`, `flags` (flag/long/arg), `examples`, `see_also` with URLs
- TLDR, Cheat, Translate footer links on detail pages
- SKILL.md for AI agent integration
- `.well-known/mcp.json` auto-discovery + deploy system
- Regression test script for external validation

### Changed
- Test suite restructured with 4-level architecture (209 tests)
- TOC sidebar: enforced 80-line threshold, all test cases audited
- Directory renamed `doc/` → `docs/`

### Fixed
- ParseFlagJSON: trailing comma on short flags, standalone arg placeholders
- ALL CAPS sections (SEE ALSO, etc.) incorrectly detected as L2 headings
- Man page header/footer lines filtered from section detection
- Overstrike patterns breaking UTF-8 in man pages with Unicode characters
- Footer links for non-section-1 man pages

### Performance
- **gzip + ETag** for JSON/MCP output (bash manpage 351KB → 97KB gzipped, repeat requests 304 in 2ms)

### Security
- `PHP_SELF` XSS fix — use `h(scriptName())` instead of raw `$_SERVER['PHP_SELF']`
- `getSafeHost()` prevents Host header injection on canonical URL / Schema.org / validator links

## [2.0-rc] — 2026-05-28

### Added
- MCP server mode (first implementation)
- Deployment Makefile with SourceForge FRS upload
- JSON format link added to footer
- SYNOPSIS extracted as top-level `synopsis` field in JSON output
- Mobile responsive CSS — viewport meta, touch-friendly form, `pre-wrap`, P0–P2 improvements

### Changed
- REST `/mcp` format unified with POST `/mcp` JSON-RPC output
- Unified title/h1 format: `{page} - {mode} - phpMan`
- TOC sidebar renamed from "Sections" to "TOC", width doubled (160→320px)
- README translated to English, added man/info/perldoc mode comparison

### Fixed
- Markdown heading level differentiation: `##` for L1, `###` for L2
- Man page `.SH` and `.SS` headings detected for `##`/`###` markers
- Perldoc sub-section headings correctly rendered as `###`
- Bold-formatted man `.SH` headings detected as L1 in TOC
- Man `.TP` tagged paragraphs detected as L2 for config variables
- JSON section detection unified with HTML/Markdown via `detectHeadingType()`
- TOC sidebar shown when 1 L1 section has L2 subsections
- TOC sidebar shown on short man pages; indent false positives prevented
- `formatToJSON()` failure returns `'{}'` instead of `false`
- `section=1` no longer forced when no section specified
- `-Tascii` removed so `MANWIDTH` env var controls line length
- `_^H` overstrike rendering — correctly maps to `<u>`, restored full `<b>` pattern
- SGR regex patterns handle modern man-db output (`ESC[22m`)
- `GROFF_NO_SGR=1` restored for `<b>`/`<u>` tag extraction
- XHTML: 224 duplicate `id` errors fixed
- UTF-8 encoding and W3C validation errors fixed
- Accessibility improved — labels, contrast, `lang` attribute
- Correct SourceForge thumbnail URL (750×400)
- `MANWIDTH=128` preserved in output with overflow scroll

### Security
- Server version hidden (local-only), perldoc index param bug fixed
- Cache reduced 30d → 7d, format whitelist enforced
- `stripslashes` removed, `substr_count` used for safer parsing
- Source and phpinfo entry links removed

### Removed
- Translate link removed from footer
- Internal implementation comment removed from HTML header

---

## 2026 Modern Rewrite

The modern phpMan was rebuilt from scratch starting 2026-05-22 as a single-file PHP application,
replacing the original multi-file CGI-era codebase from 2002. Initial features included:

- Two-level TOC sidebar based on indentation
- Section anchors and floating TOC
- Back-to-top CSS button (no JavaScript required)
- `MANWIDTH=128` with horizontal overflow scroll
- Overstrike (`_^H`) parsing for bold/underline HTML tags
- XHTML 1.0 Transitional output with W3C validation
- SourceForge FRS deployment workflow
- SEO: auto-detect `base_url` from `SCRIPT_NAME` + `HTTP_HOST`

---

## phpMan 2.0 (Original) — 2002-06-05

The original phpMan 2.0, released on SourceForge under the `phpunixman` project.

### Added
- GPL license
- CSS-styled HTML output (XHTML/CSS valid)
- **Man page viewer** with section navigation
- **Perldoc viewer** with module index
- **Info page viewer** (GNU info format)
- Search via `man -k` / `apropos`
- Default landing pages for man, perldoc, and info modes
- Screen-size auto-fit
- Related command/module cross-links
- Email transfer (send man page via email)
- Source code viewer

### Fixed (Jul 2002)
- Perldoc bug with space-to-`%20` translation
- Code formatted with `astyle -j`

### Security
- `escapeshellcmd()` to prevent arbitrary command execution

## phpMan 1.0 (Original) — 2002-05-28

Initial release. A basic PHP-based Unix manual page viewer hosted on SourceForge.

---

## Project Origins — 2002-01-18

Initial checkin to SourceForge CVS. A PHP script to browse Unix man pages over the web.

---

[Unreleased]: https://github.com/chedong/phpman/compare/v3.5...HEAD
[3.5]: https://github.com/chedong/phpman/releases/tag/v3.5
[3.4]: https://github.com/chedong/phpman/compare/v3.4...v3.5
[3.3]: https://github.com/chedong/phpman/compare/v3.3...v3.4
[3.2]: https://github.com/chedong/phpman/compare/v3.2...v3.3
[3.1]: https://github.com/chedong/phpman/compare/v3.1...v3.2
[3.0]: https://github.com/chedong/phpman/compare/v3.0...v3.1
[2.5]: https://github.com/chedong/phpman/compare/v2.4.1...v2.5
[2.4.1]: https://github.com/chedong/phpman/compare/v2.4...v2.4.1
[2.4]: https://github.com/chedong/phpman/compare/v2.3...v2.4
[2.3]: https://github.com/chedong/phpman/releases/tag/v2.3
[2.2]: https://github.com/chedong/phpman/compare/v2.1...v2.2
[2.1]: https://github.com/chedong/phpman/compare/v2.0...v2.1
[2.0]: https://github.com/chedong/phpman/releases/tag/v2.0
