<?php
/**
 * Unit tests: deploy/coauthor-trailer.sh (#295)
 *
 * The release commit is created by the shell, so the Makefile asks this script
 * for the repo's Co-Authored-By line. It must read the session values, and must
 * print NOTHING when it cannot — a fabricated trailer is worse than none.
 */
declare(strict_types=1);
require_once __DIR__ . '/../test_helper.php';

$repo = dirname(__DIR__, 2);
$script = $repo . '/deploy/coauthor-trailer.sh';
$tmp = sys_get_temp_dir() . '/phpman_coauthor_' . getmypid() . '_' . bin2hex(random_bytes(3));
@mkdir($tmp, 0755, true);

$bin = $tmp . '/claude';
file_put_contents($bin, "#!/bin/sh\necho '2.1.332 (Claude Code)'\n");
chmod($bin, 0755);

$transcript = $tmp . '/session.jsonl';
file_put_contents($transcript, "{\"model\":\"glm-5.4\"}\n{\"model\":\"glm-5.4\"}\n");

/** Run the script with a clean, explicit environment. */
function coauthor(string $script, array $env): array {
    $cmd = 'env';
    foreach ($env as $k => $v) $cmd .= ' ' . $k . '=' . escapeshellarg($v);
    $cmd .= ' sh ' . escapeshellarg($script);
    $out = [];
    $rc = 0;
    exec($cmd . ' 2>&1', $out, $rc);
    return [trim(implode("\n", $out)), $rc];
}

echo "=== Unit: Co-Authored-By trailer (#295) ===\n\n";

[$out, $rc] = coauthor($script, [
    'CLAUDE_BIN' => $bin,
    'CLAUDE_TRANSCRIPT' => $transcript,
    'ANTHROPIC_BASE_URL' => 'https://taotoken.net/api',
]);
assert_equals(0, $rc, "exit 0");
assert_equals(
    'Co-Authored-By: Claude code 2.1.332 with glm-5.4 <noreply@taotoken.net>',
    $out,
    "version / model / host come from the session, not hard-coded"
);

[$out, $rc] = coauthor($script, [
    'CLAUDE_BIN' => $bin,
    'CLAUDE_TRANSCRIPT' => $tmp . '/missing.jsonl',
    'ANTHROPIC_BASE_URL' => 'https://taotoken.net/api',
]);
assert_equals('', $out, "no transcript → no trailer (never invent one)");

[$out, $rc] = coauthor($script, [
    'CLAUDE_BIN' => $bin,
    'CLAUDE_TRANSCRIPT' => $transcript,
    'ANTHROPIC_BASE_URL' => '',
]);
assert_equals('', $out, "no ANTHROPIC_BASE_URL → no trailer");

[$out, $rc] = coauthor($script, [
    'CLAUDE_BIN' => $tmp . '/nope',
    'CLAUDE_TRANSCRIPT' => $transcript,
    'ANTHROPIC_BASE_URL' => 'https://taotoken.net/api',
]);
assert_equals('', $out, "no claude binary → no trailer");

$empty = $tmp . '/empty.jsonl';
file_put_contents($empty, "{\"type\":\"x\"}\n");
[$out, $rc] = coauthor($script, [
    'CLAUDE_BIN' => $bin,
    'CLAUDE_TRANSCRIPT' => $empty,
    'ANTHROPIC_BASE_URL' => 'https://taotoken.net/api',
]);
assert_equals('', $out, "transcript without a model → no trailer");

@unlink($bin);
@unlink($transcript);
@unlink($empty);
@rmdir($tmp);

exit(test_summary());
