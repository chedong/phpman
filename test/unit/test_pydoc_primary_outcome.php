<?php
/**
 * Unit tests: the pydoc 404 row's TTL follows the PRIMARY lookup (#293)
 *
 * The negative cache row for a missing pydoc page means "pydoc3 <name>
 * completed and found nothing". What the hint fallback returns cannot change
 * that verdict: a missing "did you mean" hint only means the module index had
 * nothing, not that the module might exist. The page fallback used to set
 * `$indeterminate = ($body === '')`, so every hint-less miss was written with
 * the 10-minute timeout TTL and re-ran `pydoc3 <name>` (importing parents such
 * as pandas) every ten minutes.
 *
 * phpMan.php now asks getPydocPage() whether its primary lookup was cut off and
 * sets $indeterminate from that alone. These tests pin the signal, the flag,
 * and the call-site wiring.
 */
declare(strict_types=1);
define('PHPMAN_TEST_MODE', true);
require_once __DIR__ . '/../test_helper.php';
require_once __DIR__ . '/../../phpMan.php';

echo "=== Unit: pydoc primary-lookup outcome (#293) ===\n\n";

// ──────────────────────────────────────────────
// The cut-off predicate
// ──────────────────────────────────────────────
echo "--- pydocLookupWasCutOff() ---\n";
// timeout(1) exits 124; SIGKILL is reported by PHP's exec() as 9 and by a
// shell as 137. Anything else is the command speaking for itself.
assert_equals(true,  pydocLookupWasCutOff(124), "124 (timeout) is a cut-off");
assert_equals(true,  pydocLookupWasCutOff(9),   "9 (PHP's SIGKILL report) is a cut-off");
assert_equals(true,  pydocLookupWasCutOff(137), "137 (shell's SIGKILL report) is a cut-off");
assert_equals(false, pydocLookupWasCutOff(0),   "success is not a cut-off");
assert_equals(false, pydocLookupWasCutOff(1),   "pydoc3's 'no such module' is definitive, not indeterminate");
assert_equals(false, pydocLookupWasCutOff(127), "a missing/failed pydoc3 is not a timeout");

// ──────────────────────────────────────────────
// getPydocPage() reports the primary outcome
// ──────────────────────────────────────────────
echo "\n--- getPydocPage() reports the outcome ---\n";

// Use a fake pydoc3 so the outcome is deterministic on every host (production,
// CI, macOS without timeout(1)). The command is `pydoc3 <name>`; the fake
// branches on that name.
$fakeDir = sys_get_temp_dir() . '/phpman_fake_pydoc_' . getmypid();
@mkdir($fakeDir, 0755, true);
file_put_contents($fakeDir . '/pydoc3', "#!/bin/sh\ncase \"\$1\" in\n  cut_off) exit 124 ;;\n  *) exit 1 ;;\nesac\n");
chmod($fakeDir . '/pydoc3', 0755);

$oldPath = getenv('PATH');
putenv('PATH=' . $fakeDir . PATH_SEPARATOR . $oldPath);

$timedOut = null;
$page = getPydocPage('missing_module', 'markdown', $timedOut);
assert_equals('', $page, "a completed lookup with no module renders no page");
assert_equals(false, $timedOut,
    "…and reports NOT cut off: 'pydoc3 says it does not exist' is definitive (#293)");

$timedOut = false;
$page = getPydocPage('cut_off', 'markdown', $timedOut);
assert_equals('', $page, "a cut-off lookup renders no page either");
assert_equals(true, $timedOut,
    "…but reports the cut-off, so the caller can keep the negative row short-lived");

putenv('PATH=' . $oldPath);
@unlink($fakeDir . '/pydoc3');
@rmdir($fakeDir);

// The default is still an optional parameter, so the ~12 existing call sites
// that ignore the outcome keep working.
$ref = new ReflectionFunction('getPydocPage');
assert_equals(3, $ref->getNumberOfParameters(), "getPydocPage() takes the outcome as an optional third parameter");
assert_equals(true, $ref->getParameters()[2]->isPassedByReference(),
    "…passed by reference, like getPydocSearchPage()'s callers expect");

// ──────────────────────────────────────────────
// The call site uses the primary outcome, not the fallback body
// ──────────────────────────────────────────────
echo "\n--- phpMan.php wiring ---\n";
$phpMan = (string) file_get_contents(__DIR__ . '/../../phpMan.php');
assert_contains('getPydocPage($parameter, $format, $primaryTimedOut)', $phpMan,
    "the page generator hands getPydocPage() a variable to report into");
assert_contains('$indeterminate = $primaryTimedOut;', $phpMan,
    "the fallback sets \$indeterminate from the primary lookup's outcome (#293)");
assert_not_contains('$indeterminate = ($body === \'\');', $phpMan,
    "the old body-empty rule is gone — an empty hint is not an indeterminate lookup");

exit(test_summary());
