<?php
/**
 * Unit tests: deploy/release-precheck.sh — 发布前的三条守卫
 * Requirement: docs/08-RELEASE-VERSION-INTEGRITY.md（issue #250）
 *
 * 三条守卫（顺序即脚本的检查顺序，第一个失败就退出）：
 *   1. origin/master 是 HEAD 的祖先 —— 挡住「从落后的 checkout 发布」
 *   2. HEAD 未被 origin 上的任何 tag 指着 —— 挡住重复发布同一提交
 *   3. 部署路径上工作树干净 —— 挡住「部署的字节 ≠ tag 指向的提交」
 *   4. 语料黄金变了就必须 bump RENDERER_VERSION —— 挡住「渲染修复发了但缓存不失效」
 *
 * 每条都造一个真实的临时 git 仓库来测，因为守卫的价值全在「真的能拦住」。
 */
declare(strict_types=1);
require_once __DIR__ . '/../test_helper.php';

echo "=== Unit: Release precheck guards ===\n\n";

/** 造一个临时仓库 + 一个 bare 的 origin，返回 [repoDir, cleanupCallable] */
function make_repo(): array {
    $base = sys_get_temp_dir() . '/precheck-' . bin2hex(random_bytes(6));
    $repo = "$base/repo";
    mkdir($repo, 0777, true);

    $run = function (string $cwd, string $cmd): void {
        $out = [];
        $rc = 0;
        exec('cd ' . escapeshellarg($cwd) . ' && ' . $cmd . ' 2>&1', $out, $rc);
    };

    $run($repo, 'git init -q -b master');
    $run($repo, 'git config user.email t@example.com && git config user.name tester');
    $run($repo, 'echo a > f.txt && git add f.txt && git commit -qm init');
    $run($base, 'git init -q --bare origin.git');
    $run($repo, 'git remote add origin ' . escapeshellarg("$base/origin.git") . ' && git push -q origin master');

    return [$repo, function () use ($base) {
        exec('rm -rf ' . escapeshellarg($base));
    }];
}

/** 在 $repo 里跑 release-precheck.sh，返回 [退出码, stdout+stderr] */
function precheck(string $repo, string $paths = '', string $attempts = '1'): array {
    $script = escapeshellarg(__DIR__ . '/../../deploy/release-precheck.sh');
    // 默认把重试关掉（ATTEMPTS=1）：真实默认是 3 次 + 2s 退避，那会让「连不上」
    // 这类负例每次多花 6 秒。重试路径本身由下面单独一条断言覆盖。
    $env = 'PRECHECK_ATTEMPTS=' . escapeshellarg($attempts) . ' PRECHECK_BACKOFF=0 ';
    $cmd = 'cd ' . escapeshellarg($repo) . " && $env$script" . ($paths === '' ? '' : ' ' . $paths);
    $out = [];
    $rc = 0;
    exec($cmd . ' 2>&1', $out, $rc);
    return [$rc, trim(implode("\n", $out))];
}

/** 在 $repo 里写一个文件（目录不存在就建），供守卫 4 的临时仓库使用 */
function repo_file(string $repo, string $rel, string $body): void {
    $path = $repo . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $body);
}

/** 在 $repo 里跑一条 git 命令；失败直接抛异常，别让夹具半成品跑测试 */
function repo_git(string $repo, string $cmd): void {
    $out = [];
    $rc = 0;
    exec('cd ' . escapeshellarg($repo) . ' && ' . $cmd . ' 2>&1', $out, $rc);
    if ($rc !== 0) {
        throw new RuntimeException("fixture git command failed: {$cmd}\n" . implode("\n", $out));
    }
}

/** src/config.php 的最小内容：守卫 4 只解析这一行的数值 */
function renderer_config(int $version): string {
    return "<?php\ndefine('RENDERER_VERSION', {$version});\n";
}

echo "--- 正例 ---\n";

[$repo, $cleanup] = make_repo();
[$rc, $out] = precheck($repo);
assert_equals(0, $rc, "干净且同步的仓库 → 通过");
assert_empty($out, "通过时不输出任何东西");
$cleanup();

// 本地领先（有未推送的提交）是正常发布状态：守卫只要求 origin/master 是祖先
[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && echo b >> f.txt && git commit -qam second');
[$rc, $out] = precheck($repo);
assert_equals(0, $rc, "本地领先（有未推送提交）→ 通过");
$cleanup();

// Review Focus 3：detached HEAD 要有确定结果
[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && git checkout -q --detach HEAD');
[$rc, $out] = precheck($repo);
assert_equals(0, $rc, "detached HEAD 且未落后 → 通过");
$cleanup();

echo "\n--- 守卫 1：origin/master 必须是 HEAD 的祖先 ---\n";

[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && echo b >> f.txt && git commit -qam second && git push -q origin master');
exec('cd ' . escapeshellarg($repo) . ' && git reset -q --hard HEAD~1');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "本地落后 origin/master → 拒绝");
assert_contains("origin/master", $out, "拒绝时点名 origin/master");
$cleanup();

echo "\n--- 守卫 2：HEAD 未被 origin 上的 tag 指着 ---\n";

[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && git tag -a v9.9.9 -m v9.9.9 && git push -q origin v9.9.9');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "HEAD 已作为 v9.9.9 发布过 → 拒绝");
assert_contains("v9.9.9", $out, "拒绝时点名已有的 tag");
$cleanup();

// lightweight tag 也要认（git ls-remote 对它与 annotated tag 的输出形态不同）
[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && git tag v8.8.8 && git push -q origin v8.8.8');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "lightweight tag 指着 HEAD → 也拒绝");
assert_contains("v8.8.8", $out, "拒绝时点名 lightweight tag");
$cleanup();

// 远端有 tag 但不指着 HEAD → 不拦
[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && git tag -a v7.7.7 -m v7.7.7 && git push -q origin v7.7.7 && echo c >> f.txt && git commit -qam third');
[$rc, $out] = precheck($repo);
assert_equals(0, $rc, "远端有 tag 但不指着 HEAD → 通过");
$cleanup();

echo "\n--- 守卫 3：部署路径上工作树干净 ---\n";

[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && mkdir -p src && echo x > src/new.php');
[$rc, $out] = precheck($repo, 'src phpMan.php');
assert_not_equals(0, $rc, "src/ 下有未跟踪文件 → 拒绝（rsync -avz src/ 会把它传上去）");
assert_contains("src/new.php", $out, "拒绝时点名具体文件");
$cleanup();

[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && mkdir -p src && echo x > src/config.php && git add src/config.php && git commit -qm add && echo y >> src/config.php');
[$rc, $out] = precheck($repo, 'src phpMan.php');
assert_not_equals(0, $rc, "src/ 下被跟踪文件有改动 → 拒绝");
assert_contains("src/config.php", $out, "拒绝时点名具体文件");
$cleanup();

// 部署路径**之外**的脏文件不拦：根目录放个草稿笔记不该拦住发布
[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && echo x > scratch-note.txt');
[$rc, $out] = precheck($repo, 'src phpMan.php');
assert_equals(0, $rc, "部署路径之外的脏文件不拦");
$cleanup();

echo "\n--- Review Focus 1：取不到远端必须中止 ---\n";

[$repo, $cleanup] = make_repo();
exec('cd ' . escapeshellarg($repo) . ' && git remote set-url origin ' . escapeshellarg($repo . '/does-not-exist.git'));
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "origin 不可达 → 拒绝（绝不能当成「没落后」放过）");
assert_not_equals("", $out, "origin 不可达时说明原因");

// 重试路径：默认 3 次。这里用 2 次确认它真的重试过（而不是一次就放弃），
// 且最终仍然中止 —— 重试是为了滤掉网络抖动，不是为了把「真的连不上」放过去。
[$rc, $out] = precheck($repo, '', '2');
assert_not_equals(0, $rc, "重试耗尽后仍然拒绝");
assert_contains("重试", $out, "失败时报告它重试过");
$cleanup();

// ──────────────────────────────────────────────
// 不变量：脚本里没有 eval（#276）
// ──────────────────────────────────────────────
echo "\n--- no eval in the guard script (#276) ---";

// `with_retry` used to write its output through `eval "$_var=\$_out"`. That was
// safe as written — `\$` makes eval parse a *variable reference*, and an
// assignment's right-hand side is not re-tokenised — but it was one character
// away from an injection: drop the backslash and a value like `a; touch /tmp/X`
// gets re-split into a command. A backslash looks like a redundant escape, so it
// is exactly what a later cleanup would remove. The function now leaves its
// output in $_out and the caller assigns it, so there is no eval to break.
//
// This assertion is a tripwire, not a style rule: if someone reintroduces eval
// here, the test should fail and point at this comment.
$script = (string)file_get_contents(__DIR__ . '/../../deploy/release-precheck.sh');
// Strip comment lines first — the header explains the removed eval and would
// otherwise match.
$code = implode("\n", array_filter(
    explode("\n", $script),
    fn($line) => !preg_match('/^\s*#/', $line)
));
assert_equals(false, strpos($code, 'eval ') !== false,
    "脚本正文里没有 eval —— with_retry 通过 \$_out 把输出交给调用方");
assert_equals(true, strpos($code, 'REMOTE_TAGS=$_out') !== false,
    "tag 列表确实是由调用方从 \$_out 赋值的（不是靠 eval）");

echo "\n--- renderer-output guard (#255, #288) ---\n";

// 守卫 1–3 都在真实临时仓库里跑；守卫 4 以前只有「脚本正文包含某字符串」的四条
// 断言，实际行为一次都没执行过。下面这些场景真的跑 precheck，因为守卫的价值
// 完全在于它真的会拦（或真的会放行）。

// 场景 1：黄金变了，RENDERER_VERSION 没动 → 必须拒绝。
[$repo, $cleanup] = make_repo();
repo_file($repo, 'src/config.php', renderer_config(7));
repo_git($repo, 'git add src/config.php && git commit -qm config7');
repo_git($repo, 'git tag -a v1.0.0 -m v1.0.0');
repo_file($repo, 'test/corpus/golden/man.tar.expected', "new golden\n");
repo_git($repo, 'git add test/corpus/golden && git commit -qm golden');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "守卫 4：黄金变了但没 bump → 拒绝");
assert_contains('RENDERER_VERSION 没有变', $out, "…并点名要 bump RENDERER_VERSION");
$cleanup();

// 场景 2：黄金变了，RENDERER_VERSION 也 bump → 通过。
[$repo, $cleanup] = make_repo();
repo_file($repo, 'src/config.php', renderer_config(7));
repo_git($repo, 'git add src/config.php && git commit -qm config7');
repo_git($repo, 'git tag -a v1.0.0 -m v1.0.0');
repo_file($repo, 'src/config.php', renderer_config(8));
repo_file($repo, 'test/corpus/golden/man.tar.expected', "new golden\n");
repo_git($repo, 'git add src/config.php test/corpus/golden && git commit -qm bump');
[$rc, $out] = precheck($repo);
assert_equals(0, $rc, "守卫 4：黄金变了且 bump 了 → 通过");
$cleanup();

// 场景 3：上一个 tag 里解析不出基线 → 失败关闭（空基线不能当成「没变」）。
[$repo, $cleanup] = make_repo();
repo_file($repo, 'src/config.php', "<?php\n// RENDERER_VERSION did not exist yet\n");
repo_git($repo, 'git add src/config.php && git commit -qm old-config');
repo_git($repo, 'git tag -a v1.0.0 -m v1.0.0');
repo_file($repo, 'src/config.php', renderer_config(8));
repo_file($repo, 'test/corpus/golden/man.tar.expected', "new golden\n");
repo_git($repo, 'git add src/config.php test/corpus/golden && git commit -qm first-version');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "守卫 4：基线解析不出来 → 失败关闭");
assert_contains('无法从', $out, "…并说明缺的是基线，不是静默放行");
$cleanup();

// 场景 4：没有任何 tag → 首次发布没有比较基准，跳过守卫 4。
[$repo, $cleanup] = make_repo();
repo_file($repo, 'src/config.php', renderer_config(1));
repo_file($repo, 'test/corpus/golden/man.tar.expected', "first golden\n");
repo_git($repo, 'git add src/config.php test/corpus/golden && git commit -qm first');
[$rc, $out] = precheck($repo);
assert_equals(0, $rc, "守卫 4：没有上一个 tag → 跳过（首次发布）");
$cleanup();

// 场景 5：杂 tag 不能冒充上一个发布 tag。仓库里有 `v`、`time`、`phpMan_2`、
// `archive/…` 这些非发布 tag；`time` 指向黄金改动之后、HEAD 之前，若
// `git describe` 不看 --match，比较窗口会从这里开始，黄金变化落在窗口外，
// 守卫会静默放行。`--match 'v[0-9]*'` 必须让它仍然以 v1.0.0 为基线。
[$repo, $cleanup] = make_repo();
repo_file($repo, 'src/config.php', renderer_config(7));
repo_git($repo, 'git add src/config.php && git commit -qm config7');
repo_git($repo, 'git tag -a v1.0.0 -m v1.0.0');
repo_file($repo, 'test/corpus/golden/man.tar.expected', "new golden\n");
repo_git($repo, 'git add test/corpus/golden && git commit -qm golden');
repo_git($repo, 'git tag time');                    // 最近的杂 tag，指向黄金改动
repo_git($repo, 'echo later >> f.txt && git commit -qam later');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "守卫 4：杂 tag `time` 不缩短比较窗口（--match 'v[0-9]*'）");
assert_contains('RENDERER_VERSION 没有变', $out, "…仍然以上一个发布 tag v1.0.0 为基线");
$cleanup();

// 场景 6：RENDERER_VERSION 回退 → 拒绝（相等曾经是唯一的失败条件）。
[$repo, $cleanup] = make_repo();
repo_file($repo, 'src/config.php', renderer_config(8));
repo_git($repo, 'git add src/config.php && git commit -qm config8');
repo_git($repo, 'git tag -a v1.0.0 -m v1.0.0');
repo_file($repo, 'src/config.php', renderer_config(7));
repo_git($repo, 'git add src/config.php && git commit -qm downgrade');
[$rc, $out] = precheck($repo);
assert_not_equals(0, $rc, "守卫 4：RENDERER_VERSION 变小时也拒绝");
assert_contains('回退', $out, "…并说明版本号只能增不能减");
$cleanup();

exit(test_summary());
