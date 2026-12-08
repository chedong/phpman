<?php
/**
 * Golden-corpus tooling (#255).
 *
 * Usage:
 *   php cli/corpus.php render  [--out=DIR]   — render frozen raw into golden files
 *   php cli/corpus.php capture [--out=DIR]   — freeze raw tool output on a host
 *
 * capture (Task 3) runs the real documentation tools (man / perldoc pipeline)
 * on the current host and freezes their output byte-for-byte:
 *   DIR/raw/<id>.txt  — raw stdout of the tool (the exact byte stream, never
 *                       exec()'s per-line split)
 *   DIR/VERSIONS.md   — tool versions (incl. the rendering PHP) + per-page
 *                       byte count and sha256
 *
 * capture is all-or-nothing (#290): every command's exit status and first
 * output line are checked before anything is written, so a failed run leaves
 * no half-populated corpus behind.
 *
 * render (Task 4) replays that frozen raw through the real renderers and
 * writes the regression baseline:
 *   DIR/golden/<id>.md           — formatManPerlDocToMarkdown() output
 *                                  (mode = the page's tool; man pages also
 *                                  carry their section)
 *   DIR/golden/<id>.fingerprint  — jsonStructureFingerprint(buildJsonData(...))
 *
 * Standalone capture by design: the capture path does NOT require _bootstrap.php
 * or src/. Copy cli/corpus.php to any host (`scp cli/corpus.php host:/tmp/`,
 * plus the manifest DIR/pages.txt) and run `capture` there — CI never runs
 * these tools. `render` is different: it replays the raw through the real
 * renderers, so it loads src/bootstrap.php. It is still safe to require this
 * file from a unit test: the main flow only runs when the file is executed
 * directly (realpath($argv[0]) === __FILE__; $argv may be unset when the file
 * is included, hence the isset guards), and render's bootstrap require lives
 * inside corpusRenderMain(), so a bare require defines functions only.
 *
 * WIDTH: the man command pins -rLL=100n and the pod2text pipeline pins
 * -w 100. Both match PHPMAN_WIDTH in src/config.php (default 100, override
 * via phpman.config.php) — the value is written literally here so capture
 * works without loading any phpman code. Keep the two in sync: the golden
 * corpus must be produced by the same commands the live server runs.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(400);
    die("CLI only\n");
}

/** Width for man (-rLL=100n) and pod2text (-w 100). Same source as PHPMAN_WIDTH (src/config.php, default 100). */
const PHPMAN_CORPUS_WIDTH = 100;

/**
 * Build the shell command for one manifest entry.
 *
 * man:     MANROFFOPT=-rLL=100n man -Tutf8 <section> <name>   (same as src/source_man.php)
 * perldoc: perldoc -l <name> | head -1 | tr '\n' '\0' | xargs -0 pod2text -w 100
 *          (same pipeline as src/source_perldoc.php; xargs -0 keeps spaces safe)
 *
 * @param array{id?: string, tool?: string, name?: string, section?: string} $entry
 */
function corpusBuildCommand(array $entry): string {
    $tool = (string)($entry['tool'] ?? '');
    $name = (string)($entry['name'] ?? '');
    $section = (string)($entry['section'] ?? '');
    if ($tool === 'perldoc') {
        return "perldoc -l " . escapeshellarg($name)
            . " 2>/dev/null | head -1 | tr '\\n' '\\0'"
            . " | xargs -0 pod2text -w " . PHPMAN_CORPUS_WIDTH . " 2>/dev/null";
    }
    // man (default tool): env prefix instead of putenv — one-shot, no leak.
    // Section is appended raw only after a strict allowlist check (man
    // section numbers/letters: 1, 5, 3perl, …) so the command matches the
    // brief's canonical form `man -Tutf8 1 'ls'`; anything else (or empty)
    // falls back to escapeshellarg / is omitted, as src/source_man.php does.
    if ($section !== "") {
        $sectionArg = preg_match('/^[0-9A-Za-z]+$/', $section) === 1
            ? $section
            : escapeshellarg($section);
        return "MANROFFOPT=-rLL=" . PHPMAN_CORPUS_WIDTH . "n man -Tutf8 "
            . $sectionArg . " " . escapeshellarg($name);
    }
    return "MANROFFOPT=-rLL=" . PHPMAN_CORPUS_WIDTH . "n man -Tutf8 "
        . escapeshellarg($name);
}

/**
 * VERSIONS.md body: one "- tool: version" line per tool.
 *
 * Tolerates missing tools: a false/null/empty value (command not found)
 * becomes "(unavailable)" instead of an empty line.
 *
 * @param array<string, string|false|null> $versions tool => raw version output
 */
function corpusVersionsText(array $versions): string {
    $lines = ["# Tool versions", ""];
    foreach ($versions as $tool => $value) {
        $v = trim((string)$value);
        if ($v === '') {
            $v = '(unavailable)';
        }
        $lines[] = "- {$tool}: {$v}";
    }
    return implode("\n", $lines) . "\n";
}

/**
 * Read the tab-separated manifest (same format test/corpus/pages.txt,
 * parsed like corpusReadManifest in test/corpus/normalize.php — duplicated
 * here because capture must run standalone, without the test directory).
 *
 * @return array<int, array{id: string, tool: string, name: string, section: string}>
 */
function corpusLoadManifest(string $path): array {
    $rows = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $rows;
    }
    foreach ($lines as $line) {
        if ($line === '' || $line[0] === '#') { continue; }
        $f = explode("\t", $line);
        if (count($f) < 3) { continue; }
        $rows[] = [
            'id' => $f[0],
            'tool' => $f[1],
            'name' => $f[2],
            'section' => isset($f[3]) ? $f[3] : '',
        ];
    }
    return $rows;
}

/**
 * First non-empty-safe line of a command's output: shell_exec() failure
 * (null) and empty output both map to "", which corpusVersionsText()
 * renders as "(unavailable)". Used for `perl -v` whose first line is blank.
 */
function corpusFirstLine($output): string {
    if ($output === null || $output === false) { return ''; }
    $lines = explode("\n", trim((string)$output));
    return trim($lines[0]);
}

/**
 * Tool => version command, in the order VERSIONS.md lists them.
 *
 * `pod2text` has no --version on any host (it prints "Unknown option:
 * version" and exits 1, #290), so ask the module that does the formatting:
 * Pod::Text. The rendering PHP version is not a shell command and is added
 * by corpusCaptureMain() from PHP_VERSION.
 *
 * @return array<string, string>
 */
function corpusVersionCommands(): array {
    return [
        'man' => 'man --version',
        'groff' => 'groff --version',
        'perl' => 'perl -v',
        'pod2text' => "perl -MPod::Text -e 'print \$Pod::Text::VERSION'",
    ];
}

/**
 * Run one capture command, preserving stdout byte-for-byte AND the exit
 * status. shell_exec() cannot expose the status; exec() alone would split the
 * output into lines and rewrite the bytes we are trying to freeze. Redirect
 * stdout to a temp file instead: the child writes the exact stream, exec()
 * reports the status, and stderr is discarded exactly as before.
 *
 * @return array{bytes: string|null, rc: int} bytes null = could not read it
 */
function corpusRunCaptureCommand(string $cmd): array {
    $tmp = tempnam(sys_get_temp_dir(), 'phpman-corpus-capture-');
    if ($tmp === false) {
        return ['bytes' => null, 'rc' => -1];
    }
    $out = [];
    $rc = 0;
    exec($cmd . ' > ' . escapeshellarg($tmp) . ' 2>/dev/null', $out, $rc);
    $bytes = file_get_contents($tmp);
    unlink($tmp);
    return ['bytes' => $bytes === false ? null : $bytes, 'rc' => $rc];
}

/**
 * Why a capture command's result is unusable, or '' when it is fine.
 *
 * A non-zero exit status is the primary signal. Some hosts print the error
 * on stdout instead — BSD `man` with groff's -Tutf8 flag emits
 * "man: illegal option -- T" — so the first non-empty output line is also
 * checked for tool-error wording. Only the first line is inspected: a real
 * man page that documents an "illegal option" further down must not trip the
 * gate.
 */
function corpusCaptureFailure(?string $bytes, int $rc): string {
    if ($rc !== 0) {
        return "command exited with status {$rc}";
    }
    if ($bytes === null) {
        return 'command produced no output';
    }
    if ($bytes === '') {
        return 'empty output';
    }
    foreach (explode("\n", $bytes) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (preg_match('/(?:^|[\s:])(?:illegal|unknown|invalid|unrecognized) option\b/i', $line) === 1
            || preg_match('/^usage:/i', $line) === 1) {
            return 'tool error on stdout: ' . $line;
        }
        break; // only the first non-empty line can be a tool error banner
    }
    return '';
}

/**
 * capture: run every manifest entry, freeze raw bytes, record versions.
 * Exits 1 on the first page whose command fails or produces no usable output.
 * Nothing is written until every page has succeeded (#290) — a half-written
 * corpus with a zero-byte or stderr-as-stdout page is worse than no corpus:
 * it would look like real evidence.
 *
 * @param string[] $argv
 */
function corpusCaptureMain(array $argv): int {
    $outDir = 'test/corpus';
    $argc = count($argv);
    for ($i = 2; $i < $argc; $i++) {
        if (preg_match('/^--out=(.+)$/', $argv[$i], $m) === 1) {
            $outDir = rtrim($m[1], '/');
        }
    }

    $manifestFile = $outDir . '/pages.txt';
    if (!is_file($manifestFile)) {
        fwrite(STDERR, "corpus: manifest not found: {$manifestFile} (--out=DIR, manifest expected at DIR/pages.txt)\n");
        return 1;
    }
    $entries = corpusLoadManifest($manifestFile);
    if (count($entries) === 0) {
        fwrite(STDERR, "corpus: no entries in {$manifestFile}\n");
        return 1;
    }

    $rawDir = $outDir . '/raw';

    // Run every page first. Hold the bytes in memory and write only after the
    // whole manifest has succeeded, so a failure cannot leave a partial raw/.
    $pages = [];
    foreach ($entries as $entry) {
        $cmd = corpusBuildCommand($entry);
        echo "capture {$entry['id']}: {$cmd}\n";
        $result = corpusRunCaptureCommand($cmd);
        $why = corpusCaptureFailure($result['bytes'], $result['rc']);
        if ($why !== '') {
            echo "FAIL {$entry['id']}: {$why}\n";
            echo "capture aborted: nothing written (all pages must succeed)\n";
            return 1;
        }
        $bytes = (string)$result['bytes'];
        $pages[] = [
            'id' => $entry['id'],
            'content' => $bytes,
            'bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ];
    }

    if (!is_dir($rawDir) && !mkdir($rawDir, 0777, true)) {
        fwrite(STDERR, "corpus: cannot create {$rawDir}\n");
        return 1;
    }
    foreach ($pages as $p) {
        if (file_put_contents($rawDir . '/' . $p['id'] . '.txt', $p['content']) === false) {
            fwrite(STDERR, "corpus: cannot write {$rawDir}/{$p['id']}.txt\n");
            return 1;
        }
    }

    // Tool versions: a missing tool is recorded as (unavailable), never a
    // capture failure. The rendering PHP version is the CLI that runs this
    // command (and render); the docs pin the goldens to production's 8.3.
    $versions = [];
    foreach (corpusVersionCommands() as $tool => $versionCmd) {
        $versions[$tool] = corpusFirstLine(shell_exec($versionCmd . ' 2>/dev/null'));
    }
    $versions['php'] = PHP_VERSION;

    $md = corpusVersionsText($versions)
        . "\n## Pages\n\n| id | bytes | sha256 |\n|---|---|---|\n";
    foreach ($pages as $p) {
        $md .= "| {$p['id']} | {$p['bytes']} | {$p['sha256']} |\n";
    }
    if (file_put_contents($outDir . '/VERSIONS.md', $md) === false) {
        fwrite(STDERR, "corpus: cannot write {$outDir}/VERSIONS.md\n");
        return 1;
    }
    echo "wrote {$outDir}/VERSIONS.md (" . count($pages) . " pages)\n";
    return 0;
}

/**
 * render: replay the frozen raw output of every manifest entry through the
 * real renderers and write the golden regression baseline:
 *   DIR/golden/<id>.md           — markdown rendering (mode = page's tool)
 *   DIR/golden/<id>.fingerprint  — JSON structure fingerprint
 * Exits 1 when the manifest, a raw file, or a rendering is missing/empty —
 * an empty golden file would look like real evidence, same rule as capture.
 *
 * Environment isolation is set here, BEFORE the bootstrap require: the golden
 * baseline must not depend on the generating host's user config (PHPMAN_HOME
 * points at a throwaway temp dir, so no user cache/config is read or written)
 * nor on local TLDR fetches (PHPMAN_TLDR_DISABLE), and the pinned
 * PHPMAN_BASE_URL keeps every link identical no matter where render runs.
 *
 * Line splitting mirrors exec(): preg_split('/\n/'), drop the trailing empty
 * element (raw files end with a newline), then rtrim every line — exec() does
 * not keep trailing whitespace on a line, so neither may the frozen input
 * (#291). Internal empty lines are kept, as exec() keeps.
 *
 * The renderers take $lines BY REFERENCE and mutate it (cleanTerminalOutput),
 * so every format call gets its own fresh copy of the line array.
 *
 * @param string[] $argv
 */
function corpusRenderMain(array $argv): int {
    $outDir = 'test/corpus';
    $argc = count($argv);
    for ($i = 2; $i < $argc; $i++) {
        if (preg_match('/^--out=(.+)$/', $argv[$i], $m) === 1) {
            $outDir = rtrim($m[1], '/');
        }
    }

    $manifestFile = $outDir . '/pages.txt';
    if (!is_file($manifestFile)) {
        fwrite(STDERR, "corpus: manifest not found: {$manifestFile} (--out=DIR, manifest expected at DIR/pages.txt)\n");
        return 1;
    }

    // Environment isolation, then the real renderers. render is a CLI tool in
    // the repo, so the corpus libraries are required by relative path too.
    define('PHPMAN_HOME', sys_get_temp_dir() . '/phpman-corpus-home');
    define('PHPMAN_BASE_URL', 'https://www.chedong.com/phpMan.php');
    define('PHPMAN_TLDR_DISABLE', true);
    require_once dirname(__DIR__) . '/src/bootstrap.php';
    require_once dirname(__DIR__) . '/test/corpus/normalize.php';
    require_once dirname(__DIR__) . '/test/corpus/fingerprint.php';

    $entries = corpusReadManifest($manifestFile);
    if (count($entries) === 0) {
        fwrite(STDERR, "corpus: no entries in {$manifestFile}\n");
        return 1;
    }

    $goldenDir = $outDir . '/golden';
    if (!is_dir($goldenDir) && !mkdir($goldenDir, 0777, true)) {
        fwrite(STDERR, "corpus: cannot create {$goldenDir}\n");
        return 1;
    }

    foreach ($entries as $entry) {
        $id = $entry['id'];
        $name = $entry['name'];
        $section = $entry['section'];
        $mode = $entry['tool']; // 'man' | 'perldoc' — also buildJsonData()'s mode

        $rawFile = $outDir . '/raw/' . $id . '.txt';
        if (!is_file($rawFile)) {
            fwrite(STDERR, "corpus: raw output missing: {$rawFile} (run capture first)\n");
            return 1;
        }
        $raw = file_get_contents($rawFile);
        if ($raw === false || $raw === '') {
            fwrite(STDERR, "corpus: raw output empty: {$rawFile}\n");
            return 1;
        }

        $lines = preg_split('/\n/', $raw);
        if ($lines === false) {
            fwrite(STDERR, "corpus: cannot split raw output: {$rawFile}\n");
            return 1;
        }
        // exec() does not yield an empty last line for the trailing newline
        // the tool output ends with — drop exactly that element. It also
        // strips trailing whitespace from every line; mirror that too (#291).
        if ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }
        $lines = array_map(static fn(string $line): string => rtrim($line), $lines);

        // One fresh copy per format: the renderers rewrite the buffer in place.
        $linesMd = $lines;
        $md = $mode === 'perldoc'
            ? formatManPerlDocToMarkdown($linesMd, $name, 'perldoc')
            : formatManPerlDocToMarkdown($linesMd, $name, 'man', $section);
        $linesJson = $lines;
        $fp = jsonStructureFingerprint(buildJsonData($linesJson, $name, $section, $mode));

        if ($md === '' || $fp === '') {
            fwrite(STDERR, "corpus: empty rendering for {$id} (md=" . strlen($md) . " fp=" . strlen($fp) . ")\n");
            return 1;
        }

        file_put_contents($goldenDir . '/' . $id . '.md', $md);
        file_put_contents($goldenDir . '/' . $id . '.fingerprint', $fp);

        // Progress line carries the page's canonical URL on the pinned base —
        // a second, human-visible guard that the baseline URL does not drift
        // with the generating environment.
        $canonical = $mode === 'perldoc'
            ? 'https://www.chedong.com/phpMan.php/perldoc/' . rawurlencode($name) . '/markdown'
            : 'https://www.chedong.com/phpMan.php/man/' . rawurlencode($name)
                . ($section !== '' ? '/' . rawurlencode($section) : '') . '/markdown';
        echo "render {$id}: {$canonical} md=" . strlen($md) . " fp=" . strlen($fp) . "\n";
        echo "  -> {$goldenDir}/{$id}.md {$goldenDir}/{$id}.fingerprint\n";
    }

    echo "wrote " . count($entries) . " golden pages to {$goldenDir}\n";
    return 0;
}

// Main flow only when executed directly — a unit test may require this file.
if (isset($argv) && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $command = isset($argv[1]) ? $argv[1] : '';
    if ($command === 'capture') {
        exit(corpusCaptureMain($argv));
    }
    if ($command === 'render') {
        exit(corpusRenderMain($argv));
    }
    fwrite(STDERR, "Usage: php corpus.php capture|render [--out=DIR]\n");
    exit(1);
}
