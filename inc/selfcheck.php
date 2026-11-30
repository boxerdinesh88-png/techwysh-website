<?php
// Quick self-check for inc/store.php helpers: php inc/selfcheck.php (inc/ is blocked from the web) (uses a temp copy of data/).
require __DIR__ . '/store.php';
function ok($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } echo "ok - $m\n"; }
ok(h('<a "x">') === '&lt;a &quot;x&quot;&gt;', 'h escapes');
ok(slugify('Well Testing: 2026 Update!') === 'well-testing-2026-update', 'slugify');
ok(slugify('!!!') === 'post', 'slugify fallback');
$r = rich_text("## Duties\n\n- one\n- two <b>\n\nLine1\nLine2");
ok(strpos($r, '<h3>Duties</h3>') !== false && strpos($r, '<li>two &lt;b&gt;</li>') !== false && strpos($r, 'Line1<br />') !== false, 'rich_text');
$t = tempnam(sys_get_temp_dir(), 'cv'); file_put_contents($t, "%PDF-1.7 x"); ok(resume_type($t) === 'pdf', 'pdf magic');
file_put_contents($t, "PK\x03\x04zz"); ok(resume_type($t) === 'docx', 'docx magic');
file_put_contents($t, "<?php evil"); ok(resume_type($t) === '', 'reject php as cv'); unlink($t);
$n = 'selftest_' . getmypid();
store($n, function ($d) { $d[] = 1; return $d; }); store($n, function ($d) { $d[] = 2; return $d; });
ok(store($n) === array(1, 2), 'store append');
file_put_contents(DATA_DIR . "/$n.json", '{broken');
try { store($n, function ($d) { return array(); }); ok(false, 'damaged file must throw'); } catch (RuntimeException $e) { ok(file_get_contents(DATA_DIR . "/$n.json") === '{broken', 'damaged file left untouched'); }
unlink(DATA_DIR . "/$n.json");
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
for ($i = 0; $i < 3; $i++) rate_limited('selftest', 3, 60);
ok(rate_limited('selftest', 3, 60, false) === true, 'rate limit trips'); clear_rate_limit('selftest');
ok(rate_limited('selftest', 3, 60, false) === false, 'rate limit clears');
echo "all passed\n";
