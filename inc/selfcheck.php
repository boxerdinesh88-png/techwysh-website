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
$good = array('aadhaar' => '499187354022', 'pan' => 'ABCDE1234F', 'ifsc' => 'SBIN0001234', 'present_pin' => '344001',
              'mobile' => '+91 98100 00000', 'email' => 'a@b.co', 'dob' => '1990-05-17', 'pass_year' => '2012', 'gender' => 'Male');
ok(emp_validate($good, false) === array(), 'valid answers pass');
$bad = array('aadhaar' => '1234', 'pan' => 'ABC123', 'ifsc' => 'SBIN1234567', 'present_pin' => '34400', 'dob' => '2999-01-01', 'gender' => 'X');
ok(count(emp_validate($bad, false)) === 6, 'invalid answers are each reported');
ok(isset(emp_validate(array(), true)['full_name']) && !emp_validate(array(), false), 'required fields only enforced on submit');
ok(emp_verhoeff_ok('2363') && !emp_verhoeff_ok('2364'), 'Verhoeff known example');
ok(isset(emp_validate(array('aadhaar' => '499187354023'), false)['aadhaar']), 'Aadhaar with a wrong last digit is rejected');

// Aadhaar QR: new secure QR (gzip, fields split by byte 255) and the old XML QR
$fields = array('V2', '3', '4022' . '20260512345678', 'Rahul Kumar Sharma', '12-04-1991', 'M', 'S/O Suresh Sharma', 'Barmer', '',
                'House 12', 'Ward 5', '344001', 'Barmer', 'Rajasthan', '', 'Barmer', 'Barmer', '1234');
$secure = 'B64:' . base64_encode(gzencode(implode("\xFF", $fields) . "\xFF" . "\x00\x01photo\xFFsig"));
$q = emp_parse_aadhaar_qr($secure);
ok($q && $q['name'] === 'Rahul Kumar Sharma' && $q['dob'] === '1991-04-12' && $q['gender'] === 'Male' && $q['pin'] === '344001'
   && $q['last4'] === '4022' && $q['state'] === 'Rajasthan', 'secure QR fields read');
$v1 = 'B64:' . base64_encode(gzencode(implode("\xFF", array_slice($fields, 1)) . "\xFFphoto"));
ok(($q1 = emp_parse_aadhaar_qr($v1)) && $q1['name'] === 'Rahul Kumar Sharma', 'secure QR without version field read');
$xml = 'XML:<?xml version="1.0"?><PrintLetterBarcodeData uid="xxxxxxxx4022" name="Rahul Kumar Sharma" gender="M" yob="1991" co="S/O Suresh Sharma" vtc="Barmer" dist="Barmer" state="Rajasthan" pc="344001"/>';
ok(($qx = emp_parse_aadhaar_qr($xml)) && $qx['dob'] === '1991' && $qx['last4'] === '4022', 'old XML QR read');
ok(emp_parse_aadhaar_qr('B64:' . base64_encode(gzencode("x\xFFy\xFFz"))) === null, 'unexpected QR layout gives "could not read", not a mismatch');
ok(emp_parse_aadhaar_qr('B64:not-base64!!') === null && emp_parse_aadhaar_qr('') === null, 'garbage QR rejected');

$emp = array('id' => 'x', 'docs' => array(), 'aadhaar_scan' => array('status' => 'read', 'doc' => 'd', 'time' => time(),
             'data' => base64_encode(emp_encrypt(json_encode($q)))));
$right = array('full_name' => 'RAHUL  kumar sharma', 'dob' => '1991-04-12', 'gender' => 'Male', 'aadhaar' => '499187354022', 'present_pin' => '344001');
$r = emp_aadhaar_result($emp, $right);
ok($r['status'] === 'match' && !$r['issues'] && !$r['warnings'], 'matching details pass (case and spaces ignored)');
$wrong = array('full_name' => 'Rahul Sharma', 'dob' => '1991-12-04', 'gender' => 'Female', 'aadhaar' => '499187354039', 'present_pin' => '110001');
$r = emp_aadhaar_result($emp, $wrong);
ok($r['status'] === 'mismatch' && count($r['issues']) === 4 && isset($r['warnings']['perm_pin']), 'name, DOB, gender and Aadhaar mismatches all reported; PIN only warns');
ok(in_array('Aadhaar check: ' . $r['issues']['full_name'], emp_missing($emp, $wrong), true), 'mismatch blocks submitting');
ok(emp_aadhaar_result(array('docs' => array()), $right)['status'] === 'none', 'no scan yet');
// Admin users: which actions need which section
require __DIR__ . '/admins.php';
ok(admin_action_section('emp_req_add') === 'employees' && admin_action_section('app_delete') === 'applications'
   && admin_action_section('msg_status') === 'messages' && admin_action_section('job_save') === 'jobs'
   && admin_action_section('post_delete') === 'blog', 'actions map to their section');
ok(admin_action_section('user_add') === 'owner' && admin_action_section('user_perms') === 'owner', 'user management is owner-only');
ok(admin_action_section('password') === '' && admin_action_section('logout') === '', 'own password and sign-out open to every user');
$hr = array('perms' => array('employees'));
ok(admin_can($hr, 'employees') && !admin_can($hr, 'applications') && admin_can(array('owner' => true, 'perms' => array()), 'blog'), 'section access');
echo "all passed\n";
