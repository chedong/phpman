<?php
/**
 * Test runner — runs all unit + integration tests (no network required)
 * Usage: php test/run_all.php
 */

$testDir = __DIR__;
$suites = [
    "Unit" => [
        "{$testDir}/unit/test_detect.php",
        "{$testDir}/unit/test_normalize.php",
        "{$testDir}/unit/test_parseFlag.php",
        "{$testDir}/unit/test_overstrike.php",
        "{$testDir}/unit/test_search_fts.php",
        "{$testDir}/unit/test_search_fts_db.php",
        "{$testDir}/unit/test_page_cache.php",
        "{$testDir}/unit/test_negative_cache_body.php",
        "{$testDir}/unit/test_cache_db.php",
        "{$testDir}/unit/test_tldr_guard.php",
        "{$testDir}/unit/test_tldr_disable.php",
        "{$testDir}/unit/test_path_guard.php",
        "{$testDir}/unit/test_malformed_segment.php",
        "{$testDir}/unit/test_mcp_arg_validation.php",
        "{$testDir}/unit/test_profiling_append.php",
        "{$testDir}/unit/test_footer_format_links.php",
        "{$testDir}/unit/test_tools_config_fallback.php",
        "{$testDir}/unit/test_config_resolution.php",
        "{$testDir}/unit/test_safe_host.php",
        "{$testDir}/unit/test_info_valid_files.php",
        "{$testDir}/unit/test_mf_render_log.php",
        "{$testDir}/unit/test_next_version.php",
        "{$testDir}/unit/test_release_precheck.php",
        "{$testDir}/unit/test_exec_timeout.php",
        "{$testDir}/unit/test_security_hardening.php",
        "{$testDir}/unit/test_logcheck_families.php",
        "{$testDir}/unit/test_no_match_notice.php",
        "{$testDir}/unit/test_pydoc_scan_policy.php",
        "{$testDir}/unit/test_pydoc_primary_outcome.php",
        "{$testDir}/unit/test_metrics.php",
        "{$testDir}/unit/test_source_indexed.php",
        "{$testDir}/unit/test_corpus_normalize.php",
        "{$testDir}/unit/test_corpus_capture.php",
        "{$testDir}/unit/test_corpus_render.php",
        "{$testDir}/unit/test_corpus_check.php",
        "{$testDir}/unit/test_changelog_cut.php",
        "{$testDir}/unit/test_coauthor_trailer.php",
    ],
    "Integration" => [
        "{$testDir}/integration/test_formatter_html.php",
        "{$testDir}/integration/test_formatter_markdown.php",
        "{$testDir}/integration/test_formatter_json.php",
        "{$testDir}/integration/test_formatter_mcp.php",
        "{$testDir}/integration/test_formatter_tldr.php",
        "{$testDir}/integration/test_json_content_cap.php",
        "{$testDir}/integration/test_search_rebuild_atomicity.php",
        "{$testDir}/integration/test_search_index_descriptions.php",
        "{$testDir}/integration/test_search_fts_clear_failure.php",
        "{$testDir}/integration/test_markdown_content_cap.php",
    ],
];

$totalPass = 0;
$totalFail = 0;
$failed = [];

echo "╔══════════════════════════════════════════════╗\n";
echo "║  phpMan Test Suite                          ║\n";
echo "╚══════════════════════════════════════════════╝\n\n";

foreach ($suites as $suite => $files) {
    echo "━━━ {$suite} ━━━\n";
    foreach ($files as $file) {
        $name = basename($file);
        if (!file_exists($file)) {
            echo "  ⏭️  {$name} (not found)\n";
            continue;
        }
        $output = [];
        $exitCode = 0;
        exec("php " . escapeshellarg($file) . " 2>&1", $output, $exitCode);
        
        // Extract pass/fail counts from any summary line in output
        $pass = 0;
        $fail = 0;
        foreach ($output as $line) {
            if (preg_match('/(\d+) passed, (\d+) failed/', $line, $m)) {
                $pass = (int)$m[1];
                $fail = (int)$m[2];
                break;
            }
        }
        
        $icon = $exitCode === 0 ? "✅" : "❌";
        echo "  {$icon} {$name}: {$pass} passed";
        if ($fail > 0) echo ", {$fail} failed";
        echo "\n";
        
        if ($exitCode !== 0) {
            $failed[] = $name;
            // Show failure details. The expected/actual lines do not contain ❌
            // themselves, so a filter on ❌ alone printed the assertion label and
            // dropped the two lines that say what went wrong — which is exactly
            // the information needed when this runs in CI, where the file cannot
            // be re-run by hand. Print the ❌ line and anything indented under it.
            $printing = false;
            foreach ($output as $line) {
                $isFail = strpos($line, "❌") !== false;
                $isDetail = preg_match('/^\s+(expected|actual):/', $line) === 1;
                if ($isFail) {
                    echo "     {$line}\n";
                    $printing = true;
                } elseif ($isDetail && $printing) {
                    echo "     {$line}\n";
                } else {
                    $printing = false;
                }
            }
        }
        
        $totalPass += $pass;
        $totalFail += $fail;
    }
    echo "\n";
}

echo "═══════════════════════════════════════════════\n";
echo "  Total: {$totalPass} passed, {$totalFail} failed\n";
if (count($failed) > 0) {
    echo "  Failed files: " . implode(", ", $failed) . "\n";
}
echo "═══════════════════════════════════════════════\n";

echo "\nℹ️  E2E tests require network — run separately:\n";
echo "   php test/e2e/test_user_scenarios.php\n";
echo "   php test/e2e/test_agent_scenarios.php\n";
echo "   php test/e2e/test_spider_scenarios.php\n";
echo "   php test/e2e/test_security.php\n";
echo "\nℹ️  External validation:\n";
echo "   bash test/phpman-regression.sh\n";

exit($totalFail > 0 ? 1 : 0);
