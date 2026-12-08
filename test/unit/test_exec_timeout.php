<?php
/**
 * Unit tests: src/exec.php — 渲染子进程的时间上界
 * Requirement: docs/… 与 issue #248 / #247
 *
 * 为什么需要它：所有文档渲染都要 fork 外部命令（man / perldoc / pydoc3 / ri / info），
 * 原来全是裸 exec()、没有上界。实测生产上 `/man/DCB-DCBX/markdown` 跑 36.4 秒而响应体
 * 只有 34 字节 —— 在 mod_fcgid 的固定池下，几个并发就能让池饱和（#248）。
 *
 * 测试手法：phpManTimeoutPrefix() 用 static 缓存探测结果，所以**每个场景都要在全新的
 * PHP 进程里跑**（php -r），否则第一个场景的缓存会污染后面的。
 */
declare(strict_types=1);
require_once __DIR__ . '/../test_helper.php';

echo "=== Unit: Render subprocess timeout ===\n\n";

/** 全新进程里加载 src/exec.php 并跑 phpManExec，返回 ['ok'=>bool,'rc'=>int,'lines'=>array] */
function execInFreshProcess(string $timeoutExpr, string $cmd, string $killAfterExpr = '5'): array {
    $code = 'define("PHPMAN_CMD_TIMEOUT", ' . $timeoutExpr . ');'
          . 'define("PHPMAN_CMD_KILL_AFTER", ' . $killAfterExpr . ');'
          . 'require ' . var_export(__DIR__ . '/../../src/exec.php', true) . ';'
          . '$l=[];$rc=0;$ok=phpManExec(' . var_export($cmd, true) . ',$l,$rc);'
          . 'echo json_encode(["ok"=>$ok,"rc"=>$rc,"lines"=>$l]);';
    $out = [];
    $exit = 0;
    exec('php -r ' . escapeshellarg($code) . ' 2>&1', $out, $exit);
    $decoded = json_decode(implode("\n", $out), true);
    return is_array($decoded) ? $decoded : ['ok' => null, 'rc' => $exit, 'lines' => $out];
}

/** 全新进程里跑 phpManExecString */
function execStringInFreshProcess(string $timeoutExpr, string $cmd): string {
    $code = 'define("PHPMAN_CMD_TIMEOUT", ' . $timeoutExpr . ');'
          . 'require ' . var_export(__DIR__ . '/../../src/exec.php', true) . ';'
          . 'echo phpManExecString(' . var_export($cmd, true) . ');';
    $out = [];
    $exit = 0;
    exec('php -r ' . escapeshellarg($code) . ' 2>&1', $out, $exit);
    return implode("\n", $out);
}

/**
 * 全新进程里跑 phpManExec，并抓它写进日志的行。
 *
 * phpManLog() 由探针自己定义一个同名函数：exec.php 只在 function_exists()
 * 时调用它，所以这里截获的就是生产上会落进 phpman_error.log 的那行文本，
 * 不需要去读真实日志文件。
 *
 * @return array{ok:?bool, rc:int, elog:string}
 */
function execCaptureLog(string $timeoutExpr, string $cmd, string $killAfterExpr = '5'): array {
    $code = 'define("PHPMAN_CMD_TIMEOUT", ' . $timeoutExpr . ');'
          . 'define("PHPMAN_CMD_KILL_AFTER", ' . $killAfterExpr . ');'
          . 'function phpManLog(string $m): void { echo "LOG|" . $m . "\n"; }'
          . 'require ' . var_export(__DIR__ . '/../../src/exec.php', true) . ';'
          . '$l=[];$rc=0;$ok=phpManExec(' . var_export($cmd, true) . ',$l,$rc);'
          . 'echo "JSON|" . json_encode(["ok"=>$ok,"rc"=>$rc]);';
    $out = [];
    $exit = 0;
    exec('php -r ' . escapeshellarg($code) . ' 2>&1', $out, $exit);
    $log = '';
    $decoded = null;
    foreach ($out as $line) {
        if (strpos($line, 'LOG|') === 0) $log .= substr($line, 4);
        if (strpos($line, 'JSON|') === 0) $decoded = json_decode(substr($line, 5), true);
    }
    return [
        'ok'   => $decoded['ok'] ?? null,
        'rc'   => (int)($decoded['rc'] ?? -1),
        'elog' => $log,
    ];
}

// 这台机器上有没有 timeout(1)？没有（macOS 默认）时，切断类断言无从谈起 ——
// 但要**显式跳过并说明**，不能让它静默通过。
$hasTimeout = is_executable('/usr/bin/timeout') || is_executable('/bin/timeout');

echo "--- 正常路径 ---\n";

$r = execInFreshProcess('15', 'echo hello');
assert_equals(true, $r['ok'], "快命令成功返回 true");
assert_equals(0, $r['rc'], "快命令退出码 0");
assert_equals(['hello'], $r['lines'], "输出被收进 \$lines");

$r = execInFreshProcess('15', 'printf "a\nb\n"');
assert_equals(['a', 'b'], $r['lines'], "多行输出按行收进 \$lines");

$r = execInFreshProcess('15', 'exit 3');
assert_equals(false, $r['ok'], "非 0 退出返回 false");
assert_equals(3, $r['rc'], "退出码原样传回");

echo "\n--- 调用点不初始化 \$rc（#248 回归） ---\n";

// 真实的 12 个调用点（source_perldoc / source_man / source_pydoc / source_ri）
// 都不初始化 $return_code。旧代码是裸 exec()，它第三个参数无类型、可选、可空，
// 所以不初始化一直是合法的。phpManExec() 最初把 $rc 收成必填的 int，于是这 12 处
// 全部抛 TypeError，生产上表现为「每次页面缓存未命中都 500，命中则正常」。
// 这个用例就是钉住那次收窄 —— 上面 execInFreshProcess() 自己写了 `$rc=0`，
// 所以整个套件在 bug 期间是绿的。
// 注意：下面 $rc 是**故意**不初始化的，不要「顺手」补上。
$probe = 'define("PHPMAN_CMD_TIMEOUT", 15);'
       . 'require ' . var_export(__DIR__ . '/../../src/exec.php', true) . ';'
       . '$l=[];'                                   // $lines 初始化，$rc 不初始化
       . '$ok=phpManExec("echo hi", $l, $rc);'
       . 'echo json_encode(["ok"=>$ok,"rc"=>$rc,"lines"=>$l]);';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
$decoded = json_decode(implode("\n", $out), true);

assert_equals(true, is_array($decoded),
    "未初始化的 \$rc 不再抛 TypeError（抛了的话这里拿到的是 fatal 文本，json_decode 得 null）");
if (is_array($decoded)) {
    assert_equals(true, $decoded['ok'], "未初始化 \$rc 时命令照常执行");
    assert_equals(0, $decoded['rc'], "函数内部把 \$rc 赋成 int，调用点拿到的是 int 而不是 null");
    assert_equals(['hi'], $decoded['lines'], "输出照常收进 \$lines");
}

echo "\n--- 切断慢命令 ---\n";

if (!$hasTimeout) {
    echo "  ⏭️  本机没有 /usr/bin/timeout（macOS 默认如此），跳过切断类断言\n";
    echo "     这些断言在生产（Linux）上才有意义 —— 但也不能因此就不写：\n";
    echo "     它们用绝对路径探测，所以同一份测试在服务器上会真的执行。\n";
} else {
    $t0 = microtime(true);
    $r = execInFreshProcess('1', 'sleep 30; echo never');
    $elapsed = microtime(true) - $t0;

    assert_equals(false, $r['ok'], "超时返回 false（调用方按失败处理，与原来 \$rc !== 0 一致）");
    assert_equals(124, $r['rc'], "超时的退出码是 124（timeout(1) 的约定）");
    assert_equals([], $r['lines'], "被切断的命令不产出半截输出");
    assert_equals(true, $elapsed < 10, "1 秒的上界真的生效（实测耗时 " . round($elapsed, 1) . "s，而非 30s）");
}

echo "\n--- #283：124 不是 timeout(1) 独有的 ---\n";

// GNU xargs 的约定：子进程以 1–125 退出 → xargs 返回 123；**子进程以 255 退出
// → xargs 返回 124**；被信号杀死 → 125。perldoc 的渲染管道是
//   perldoc -l X | head -1 | tr '\n' '\0' | xargs -0 pod2text
// 所以 pod2text 只要因为 POD 语法错以 255 失败，整条管道就返回 124，和
// timeout(1) 切出来的 124 完全一样。生产上 35 条「exec timed out after 15s」
// 全是这个来路（Plucene::TestCase / Plucene::Search::BooleanQuery /
// Amazon::S3::Bucket 三个模块），实测每条只跑 0.1 秒。判据因此带上了耗时。
$r = execCaptureLog('15', 'exit 124');
assert_equals(124, $r['rc'], "命令自己返回 124 时，退出码原样传回");
assert_equals(false, strpos($r['elog'], 'timed out') !== false,
    "…但日志不能说「超时」（这是 xargs 的子进程-255，不是上界切断）");
assert_equals(true, strpos($r['elog'], 'not a timeout') !== false,
    "…而要说它不是超时");
assert_equals(true, (bool)preg_match('/\d+ms/', $r['elog']),
    "…并带上真实耗时（毫秒）：" . $r['elog']);

if ($hasTimeout) {
    $r = execCaptureLog('1', 'sleep 30');
    assert_equals(124, $r['rc'], "真超时的退出码同样是 124");
    assert_equals(true, strpos($r['elog'], 'timed out after 1s') !== false,
        "…这一次日志必须说「超时」：" . $r['elog']);
    assert_equals(true, (bool)preg_match('/elapsed \d+\.\d+s/', $r['elog']),
        "…并带上真实耗时（秒）");
} else {
    echo "  ⏭️  本机没有 timeout(1)，真超时那一半跳过（CI 的 Ubuntu 与生产会真跑）\n";
}

echo "\n--- #283：没有上界时，124 一定来自命令自己 ---\n";

// PHPMAN_CMD_TIMEOUT=0 时 phpManTimeoutPrefix() 返回空串，命令根本没被 timeout
// 包住 —— 这时候任何 124 都只能是命令自己返回的，不能记成超时。
$r = execCaptureLog('0', 'exit 124');
assert_equals(124, $r['rc'], "无上界时 124 原样传回");
assert_equals(false, strpos($r['elog'], 'timed out') !== false,
    "无上界时更不能说「超时」");

echo "\n--- PHPMAN_CMD_TIMEOUT=0 表示不限制 ---\n";

$t0 = microtime(true);
$r = execInFreshProcess('0', 'sleep 2; echo done');
$elapsed = microtime(true) - $t0;
assert_equals(true, $r['ok'], "0 = 不限制，命令能跑完");
assert_equals(['done'], $r['lines'], "0 = 不限制时输出完整");
assert_equals(true, $elapsed >= 1.5, "确实等满了 2 秒（说明没被切断）");

echo "\n--- #285：timeout 还要能 SIGKILL ---\n";

// `timeout N cmd` 只发 SIGTERM，然后**等**子进程退出。忽略 TERM 的子进程会把
// 上界拖长：生产实测 `timeout 1 sh -c 'trap "" TERM; sleep 5'` 跑了 5.01s。
// -k 让它在 N + killAfter 秒后发 SIGKILL，才是真的上界。
//
// 孙进程必须把 stdout 重定向走，否则测的是另一件事：CI 上 `sleep` 继承了捕获
// 管道并活过被杀的 sh，timeout 在 2s 就返回了（rc 137），而 PHP 的 exec() 要
// 等到管道 EOF 才回来，实测 5.05s。上界保证的是「命令在 N+killAfter 内被杀」，
// 不是「孤儿子孙进程也立刻消失」—— 产品的命令（man/perldoc/pydoc3/ri）都不
// fork 出占着管道的子进程，但测量时要把这两个变量分开。
if (!$hasTimeout) {
    echo "  ⏭️  本机没有 timeout(1)，跳过；CI 的 Ubuntu 与生产会真跑\n";
} else {
    $t0 = microtime(true);
    $r = execInFreshProcess('1', 'trap "" TERM; sleep 5 >/dev/null 2>&1', '1');
    $elapsed = microtime(true) - $t0;

    // 退出码取决于 timeout 在不在链路里：有 timeout 时它自己以 137（128+9）
    // 退出，PHP 看到的就是 137；没有 timeout、由 shell 直接被杀时才是信号号 9。
    // 实现(src/exec.php)同时认 9 / 124 / 137，测试也必须接受这两种编码。
    assert_equals(true, in_array($r['rc'], [9, 137], true),
        "需要 SIGKILL 时退出码是 9（信号号）或 137（timeout 的 128+9），不是 124；实际 {$r['rc']}");
    assert_equals(true, $elapsed < 3.5,
        "1s 上界 + 1s kill-after 生效（实测 " . round($elapsed, 2) . "s，而非 5s+）");

    // 真的靠 SIGKILL 才停下时，timeout(1) 返回 137（128+9），不是 124 —— 日志
    // 必须仍把它算作超时，否则 #248 的超时信号会漏掉这一半。
    $r = execCaptureLog('1', 'trap "" TERM; sleep 5 >/dev/null 2>&1', '1');
    assert_equals(true, in_array($r['rc'], [9, 137], true),
        "kill-after 触发的退出码是 9 或 137；实际 {$r['rc']}");
    assert_equals(true, strpos($r['elog'], 'timed out after 1s') !== false,
        "…这一次日志必须说「超时」：" . $r['elog']);
    assert_equals(1, preg_match('/rc (9|137)/', $r['elog']),
        "…并带上退出码：" . $r['elog']);
}

// 9 也可能来自命令自己（OOM / kill -9），不能只看退出码 —— 与 #283 的 124
// 同一条规则：带耗时，跑到上界才算超时。退出码同样有 9 / 137 两种编码。
$r = execCaptureLog('15', 'kill -9 $$');
assert_equals(true, in_array($r['rc'], [9, 137], true),
    "命令自己 SIGKILL 时退出码是 9 或 137；实际 {$r['rc']}");
assert_equals(false, strpos($r['elog'], 'timed out') !== false, "…不能记成超时");
assert_equals(true, strpos($r['elog'], 'not a timeout') !== false, "…要说明它不是超时");

echo "\n--- phpManExecString ---\n";

assert_equals('abc', execStringInFreshProcess('15', 'echo abc'), "输出被 trim");
assert_equals('', execStringInFreshProcess('15', 'exit 1'), "失败时返回空串");

if ($hasTimeout) {
    assert_equals('', execStringInFreshProcess('1', 'sleep 30; echo never'), "超时同样返回空串");
}

echo "\n--- timeout(1) 探测 ---\n";

$probe = 'require ' . var_export(__DIR__ . '/../../src/exec.php', true) . ';'
       . 'define("PHPMAN_CMD_TIMEOUT", 7);'
       . 'define("PHPMAN_CMD_KILL_AFTER", 5);'
       // 包进括号：exec() 会吃掉每行末尾的空白，而这个前缀的尾随空格是有意义的
       // （它要直接前置到命令前面）。不包的话测的是被 trim 过的值，永远对不上。
       . 'echo "[" . phpManTimeoutPrefix() . "]";';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
$prefix = implode("\n", $out);

if ($hasTimeout) {
    assert_equals('[/usr/bin/timeout -k 5 7 ]', $prefix,
        "有 timeout(1) 时前缀含 -k（SIGTERM 后 5s SIGKILL）");
} else {
    assert_equals('[]', $prefix, "没有 timeout(1) 时前缀为空 —— 退回裸 exec，本地开发不受影响");
}

// kill-after 0 = 退回只有 SIGTERM 的旧行为（显式可选，不是默认）。
$probe = 'require ' . var_export(__DIR__ . '/../../src/exec.php', true) . ';'
       . 'define("PHPMAN_CMD_TIMEOUT", 7);'
       . 'define("PHPMAN_CMD_KILL_AFTER", 0);'
       . 'echo "[" . phpManTimeoutPrefix() . "]";';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
$prefix = implode("\n", $out);
if ($hasTimeout) {
    assert_equals('[/usr/bin/timeout 7 ]', $prefix,
        "PHPMAN_CMD_KILL_AFTER=0 时不加 -k（旧行为可显式恢复）");
} else {
    assert_equals('[]', $prefix, "没有 timeout(1) 时仍为空");
}

echo "\n--- 降级路径的守卫 ---\n";

// pydocSearchLinesFromFts() 在没有 FTS 层时必须返回空数组而不是崩掉
// （它是 404 兜底页的一部分，崩掉会把一个「没找到」变成 500）。
$probe = 'require ' . var_export(__DIR__ . '/../../src/source_pydoc.php', true) . ';'
       . 'echo json_encode(pydocSearchLinesFromFts("json"));';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
assert_equals('[]', implode("\n", $out), "searchFtsBySource 不存在时返回空数组，不崩");

echo "\n--- #247：哪些名字值得付那次 10–14s 的扫描 ---\n";

// 只对「裸关键词」扫描。dotted 是全模块路径，pydoc3 -k 无论匹配与否都要
// 10–14s，而线上 86.9% 的 pydoc 404 都是这一类，其中 1336 个返回空、72 个有
// 结果 —— 扫描几乎全是白付。
$probe = 'require ' . var_export(__DIR__ . '/../../src/source_pydoc.php', true) . ';'
       . '$cases = ["database", "DataBase", "datab", "sos.report.plugins.kafka",'
       . ' "django.db.backends.mysql.introspection", "  datab  ", "a.b"];'
       . '$r = [];'
       . 'foreach ($cases as $c) { $r[$c] = pydocSearchWorthScanning($c); }'
       . 'echo json_encode($r);';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
$got = json_decode(implode("\n", $out), true) ?: [];

assert_equals(true,  $got['database'] ?? null,   "裸关键词 database 值得扫描");
assert_equals(true,  $got['DataBase'] ?? null,   "大小写不影响判断（pydoc3 -k 本身不区分大小写）");
assert_equals(true,  $got['datab'] ?? null,      "前缀名 datab 值得扫描");
assert_equals(true,  $got['  datab  '] ?? null,  "首尾空白被忽略");
assert_equals(false, $got['sos.report.plugins.kafka'] ?? null,
    "dotted 全路径不扫描（线上 86.9% 的 pydoc 404 是这一类）");
assert_equals(false, $got['django.db.backends.mysql.introspection'] ?? null, "dotted 全路径不扫描");
assert_equals(false, $got['a.b'] ?? null, "最短的 dotted 也不扫描");

echo "\n--- #252：兜底无匹配时要说人话，不能只剩标题 ---\n";

// 空兜底以前渲染成一个光秃秃的标题（markdown 45 字节）或**完全空**的响应体
// （json 0 字节），看起来像坏了而不是「没找到」。
$probe = 'require ' . var_export(__DIR__ . '/../../src/util.php', true) . ';'   // h()
       . 'require ' . var_export(__DIR__ . '/../../src/source_pydoc.php', true) . ';'
       . '$r = [];'
       . 'foreach (["markdown","html","json","mcp"] as $f) { $r[$f] = pydocNoMatchNotice("JSONDecoder", $f); }'
       . 'echo json_encode($r);';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
$notice = json_decode(implode("\n", $out), true) ?: [];

assert_equals(true, strpos($notice['markdown'] ?? '', '> ') === 0,
    "markdown 是一个引用块，不是空串");
assert_equals(true, strpos($notice['html'] ?? '', '<p>') === 0,
    "html 是一个段落");
assert_equals(false, strpos($notice['markdown'] ?? '', 'JSONDecoder') === false,
    "正文里带上被搜的名字，读的人才知道搜的是什么");

$json = json_decode($notice['json'] ?? '', true);
assert_equals(true, is_array($json), "json 仍然是合法 JSON，不是散文");
assert_equals([], $json['results'] ?? null, "…且 results 是空数组（机器可读的「没匹配」）");
assert_equals('pydoc', $json['mode'] ?? null, "…信封字段没丢");
assert_equals('JSONDecoder', $json['parameter'] ?? null, "…parameter 也在");
assert_equals(false, empty($json['note'] ?? ''), "…并附上说明");

$mcp = json_decode($notice['mcp'] ?? '', true);
assert_equals(true, isset($mcp['content'][0]['text']), "mcp 保持它自己的信封");
assert_equals([], $mcp['structuredContent']['results'] ?? null, "…structuredContent 里 results 仍是空数组");

// 说明必须点出「为什么类名搜不到」——那正是 #252 里被误判的那件事。
// #282 之后页面兜底只比对索引里的模块名（不再有 pydoc3 -k 的摘要匹配），
// 所以文案必须如实这么说（#294）。
assert_contains('indexed module names only', $notice['markdown'] ?? '',
    "说明里点出只比对索引里的模块名");
assert_not_contains('one-line summaries', $notice['markdown'] ?? '',
    "…不再声称比对了「一句话摘要」（#282 已移除扫描）");

// ri 的那半：共用 noMatchNotice()，但 mode 字段必须是 ri。
$probe = 'require ' . var_export(__DIR__ . '/../../src/util.php', true) . ';'
       . 'require ' . var_export(__DIR__ . '/../../src/source_ri.php', true) . ';'
       . '$r = [];'
       . 'foreach (["markdown","html","json"] as $f) { $r[$f] = riNoMatchNotice("NoSuchClass", $f); }'
       . 'echo json_encode($r);';
$out = [];
$exit = 0;
exec('php -r ' . escapeshellarg($probe) . ' 2>&1', $out, $exit);
$riNotice = json_decode(implode("\n", $out), true) ?: [];

assert_equals(true, strpos($riNotice['markdown'] ?? '', '> ') === 0, "ri 的 markdown 也是引用块，不是空串");
assert_equals(true, strpos($riNotice['html'] ?? '', '<p>') === 0, "ri 的 html 也是段落");
$riJson = json_decode($riNotice['json'] ?? '', true);
assert_equals('ri', $riJson['mode'] ?? null, "ri 的 json 信封 mode 是 ri，不是 pydoc");
assert_equals([], $riJson['results'] ?? null, "…results 仍是空数组");
assert_equals('NoSuchClass', $riJson['parameter'] ?? null, "…parameter 也在");
assert_equals(false, empty($riJson['note'] ?? ''), "…并附上说明");

exit(test_summary());
