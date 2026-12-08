<?php
/**
 * Unit tests: pydoc scan policy (#282)
 *
 * The page fallback used to run `pydoc3 -k <name>` after the primary
 * `pydoc3 <name>` lookup had already failed — 8–20s to answer a "did you mean"
 * hint. Measured over a day of crawler traffic: 126 distinct non-dotted names,
 * every one costing 8–20s and returning nothing.
 *
 * The policy lives in one pure function plus the caller's `$allowShellScan` flag,
 * so both the decision and the call site can be pinned: dotted paths never scan,
 * the page fallback never scans, and explicit searches keep the scan.
 */
declare(strict_types=1);
define('PHPMAN_TEST_MODE', true);
require_once __DIR__ . '/../test_helper.php';
require_once __DIR__ . '/../../phpMan.php';

echo "=== Unit: pydoc scan policy (#282) ===\n\n";

// ──────────────────────────────────────────────
// The decision function
// ──────────────────────────────────────────────
echo "--- pydocSearchWorthScanning() ---\n";
assert_equals(false, pydocSearchWorthScanning('sos.report.plugins.kafka'),
    "含点号的完整路径不扫描（#247）");
assert_equals(true, pydocSearchWorthScanning('datab'),
    "搜索页里的裸关键词仍然扫描（这正是扫描擅长的）");
assert_equals(true, pydocSearchWorthScanning('  datab  '), "首尾空白被忽略");
assert_equals(true, pydocSearchWorthScanning('DataBase'),
    "大小写不影响判断（pydoc3 -k 本身不区分大小写）");

// #294: pydocShouldShellScan() only had test callers — production duplicated its
// two conditions as the two ifs in getPydocSearchPage(). Pin that it is gone so a
// later cleanup does not reintroduce an attractive-but-unused wrapper.
$pydocSource = (string)file_get_contents(__DIR__ . '/../../src/source_pydoc.php');
assert_equals(false, strpos($pydocSource, 'function pydocShouldShellScan'),
    "没有生产调用者的 pydocShouldShellScan() 已删除（#294）");

// ──────────────────────────────────────────────
// The call site must actually pass the flag
// ──────────────────────────────────────────────
echo "\n--- 页面兜底调用点 ---\n";
$phpMan = (string)file_get_contents(__DIR__ . '/../../phpMan.php');
assert_contains('getPydocSearchPage($parameter, $format, false)', $phpMan,
    "phpMan.php 的 pydoc 404 兜底显式传了 false —— 没有这个参数，不扫描的规则再多也没人用");

// ──────────────────────────────────────────────
// Section listings skip pydoc/ri entirely
// ──────────────────────────────────────────────
echo "\n--- 分节列表不查 pydoc/ri ---\n";
// "/search/(1)" is an apropos section listing, not a keyword. The four pydoc/ri
// FTS lookups in the html and markdown branches must all be gated by
// $sectionOnly; one unguarded call grows the bogus "Ruby (ri)" block back
// (#280, pinned here for #294).
assert_equals(4, substr_count($phpMan, '$sectionOnly ? "" : searchFtsBySource'),
    "html/markdown 的 pydoc/ri FTS 查询都被 \$sectionOnly 跳过（/search/(1) 不再长出 Ruby 块）");

// ──────────────────────────────────────────────
// Behaviour: no shell, no wait
// ──────────────────────────────────────────────
echo "\n--- 不扫描时立刻返回 ---\n";
$t0 = microtime(true);
$out = getPydocSearchPage('DefinitelyNotAModuleZzz123', 'html', false);
$elapsed = microtime(true) - $t0;
assert_equals('', $out, "未知名字没有索引命中 → 空结果");
assert_equals(true, $elapsed < 2.0, "耗时 < 2s（实测 " . round($elapsed, 3) . "s）；扫描路径需要 8–20s");

exit(test_summary());
