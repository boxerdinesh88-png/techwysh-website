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

// Employee master form: encryption and validation
require __DIR__ . '/employees.php';
$secret = "Aadhaar 1234 5678 9012 \x00\xFF binary";
$blob = emp_encrypt($secret);
ok(strpos($blob, 'Aadhaar') === false && emp_decrypt($blob) === $secret, 'encrypt/decrypt round trip, ciphertext unreadable');
ok(emp_encrypt($secret) !== $blob, 'same input encrypts differently each time');
$tampered = $blob; $tampered[60] = chr(ord($tampered[60]) ^ 1);
try { emp_decrypt($tampered); ok(false, 'tampered data must be rejected'); } catch (RuntimeException $e) { ok(true, 'tampered data rejected'); }
$good = array('aadhaar' => '123456789012', 'pan' => 'ABCDE1234F', 'ifsc' => 'SBIN0001234', 'present_pin' => '344001',
              'mobile' => '+91 98100 00000', 'email' => 'a@b.co', 'dob' => '1990-05-17', 'pass_year' => '2012', 'gender' => 'Male');
ok(emp_validate($good, false) === array(), 'valid answers pass');
$bad = array('aadhaar' => '1234', 'pan' => 'ABC123', 'ifsc' => 'SBIN1234567', 'present_pin' => '34400', 'dob' => '2999-01-01', 'gender' => 'X');
ok(count(emp_validate($bad, false)) === 6, 'invalid answers are each reported');
ok(isset(emp_validate(array(), true)['full_name']) && !emp_validate(array(), false), 'required fields only enforced on submit');
echo "all passed\n";
