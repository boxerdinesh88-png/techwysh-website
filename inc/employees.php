<?php
// Employee Personnel Information ("master") form: accounts, encrypted storage, documents, Word export, ZIP folders.
// Personal data (form answers) and every uploaded document are encrypted at rest with a key in data/secret.php.
require_once __DIR__ . '/store.php';

define('EMP_DOC_DIR', DATA_DIR . '/employees');
define('EMP_DOC_MAX', 5 * 1024 * 1024);     // per file
define('EMP_DOC_LIMIT', 25);                // files per employee
define('EMP_DOC_TOTAL', 50 * 1024 * 1024);  // all files per employee (keeps the ZIP within memory limits)

function emp_statuses()
{
    return array('pending' => 'Not started', 'draft' => 'In progress', 'submitted' => 'Submitted', 'verified' => 'Verified');
}

/** The form, section by section, mirroring the paper master form. field => array(label, type, required, options) */
function emp_sections()
{
    $yn = array('Yes', 'No');
    return array(
        'A' => array('Personal Details', array(
            'full_name' => array('Full Name (As per Aadhaar)', 'text', 1),
            'gender' => array('Gender', 'select', 1, array('Male', 'Female', 'Other')),
            'marital_status' => array('Marital Status', 'select', 1, array('Single', 'Married', 'Divorced', 'Widowed')),
            'dob' => array('Date of Birth', 'date', 1),
            'father_name' => array("Father's Name", 'text', 1),
            'mother_name' => array("Mother's Name", 'text', 1),
            'spouse_name' => array('Spouse Name (if applicable)', 'text', 0),
            'nationality' => array('Nationality', 'text', 1),
            'blood_group' => array('Blood Group', 'select', 0, array('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-')),
            'id_mark' => array('Identification Mark (Visible)', 'text', 0),
        )),
        'B' => array('Contact Details', array(
            'present_address' => array('Present / Communication Address', 'textarea', 1),
            'present_city' => array('City', 'text', 1),
            'present_state' => array('State', 'text', 1),
            'present_pin' => array('PIN', 'pin', 1),
            'perm_address' => array('Permanent Address', 'textarea', 1),
            'perm_city' => array('City', 'text', 1),
            'perm_state' => array('State', 'text', 1),
            'perm_pin' => array('PIN', 'pin', 1),
            'mobile' => array('Mobile No.', 'mobile', 1),
            'alt_mobile' => array('Alternate Mobile No.', 'mobile', 0),
            'email' => array('Email ID', 'email', 1),
        )),
        'C' => array('Identity & Statutory Details', array(
            'aadhaar' => array('Aadhaar Number', 'aadhaar', 1),
            'pan' => array('PAN Number', 'pan', 1),
            'uan' => array('UAN Number (if available)', 'text', 0),
            'esic' => array('ESIC Number (if applicable)', 'text', 0),
            'passport' => array('Passport Number (if available)', 'text', 0),
            'driving_licence' => array('Driving Licence No. (if applicable)', 'text', 0),
        )),
        'D' => array('Bank Details', array(
            'bank_name' => array('Bank Name', 'text', 1),
            'account_holder' => array('Account Holder Name', 'text', 1),
            'account_number' => array('Account Number', 'account', 1),
            'ifsc' => array('IFSC Code', 'ifsc', 1),
            'branch' => array('Branch', 'text', 1),
        )),
        'E' => array('Educational Qualification', array(
            'qualification' => array('Highest Qualification', 'text', 1),
            'board' => array('Board / University', 'text', 1),
            'pass_year' => array('Year of Passing', 'year', 1),
        )),
        'F' => array('Employment Details', array(
            'prev_employer' => array('Previous Employer', 'text', 0),
            'total_experience' => array('Total Experience', 'text', 0),
            'prev_designation' => array('Previous Designation', 'text', 0),
        )),
        'G' => array('Emergency Contact', array(
            'ec_name' => array('Contact Person Name', 'text', 1),
            'ec_relation' => array('Relationship', 'text', 1),
            'ec_mobile' => array('Mobile Number', 'mobile', 1),
            'ec_alt' => array('Alternate Contact Number', 'mobile', 0),
        )),
        'H' => array('Site / Operational Details (if applicable)', array(
            'rail_station' => array('Nearest Railway Station', 'text', 0),
            'airport' => array('Nearest Airport', 'text', 0),
            'coverall_size' => array('Coverall Size', 'select', 0, array('S', 'M', 'L', 'XL', 'XXL', 'XXXL')),
            'shoe_size' => array('Safety Shoe Size', 'text', 0),
            'pcc' => array('Police Clearance Certificate (PCC) Available', 'select', 0, $yn),
        )),
    );
}

/** Section I checklist: type => array(label, required, hidden). Hidden types are kept by HR only (not in the checklist). */
function emp_doc_types()
{
    return array(
        'master_form' => array('Original Master Form', 0, 1),
        'aadhaar' => array('Aadhaar Card', 1),
        'pan' => array('PAN Card', 1),
        'bank' => array('Bank Passbook / Cancelled Cheque', 1),
        'education' => array('Educational Certificates', 1),
        'experience' => array('Previous Experience Certificate', 0),
        'passport' => array('Passport', 0),
        'uan' => array('UAN Details', 0),
        'esic' => array('ESIC Details', 0),
        'photo' => array('Passport Size Photograph', 1),
        'pcc' => array('Police Clearance Certificate', 0),
    );
}

/** Reads the form fields from POST, tidied (PAN/IFSC upper-case, spaces removed from numbers). */
function emp_form_from_post()
{
    $out = array();
    foreach (emp_sections() as $sec) {
        foreach ($sec[1] as $key => $f) {
            $v = field($key, $f[1] === 'textarea' ? 500 : 120);
            if (in_array($f[1], array('pan', 'ifsc'), true)) $v = strtoupper(str_replace(' ', '', $v));
            if (in_array($f[1], array('aadhaar', 'account'), true)) $v = preg_replace('/[\s-]+/', '', $v);
            $out[$key] = $v;
        }
    }
    return $out;
}

/** field => message. $strict also requires every mandatory field (final submit). */
function emp_validate($form, $strict)
{
    $errors = array();
    foreach (emp_sections() as $sec) {
        foreach ($sec[1] as $key => $f) {
            $v = isset($form[$key]) ? $form[$key] : '';
            if ($v === '') { if ($strict && $f[2]) $errors[$key] = $f[0] . ' is required.'; continue; }
            $ok = true;
            switch ($f[1]) {
                case 'select': $ok = in_array($v, $f[3], true); break;
                case 'date':
                    $d = DateTime::createFromFormat('Y-m-d', $v);
                    $ok = $d && $d->format('Y-m-d') === $v && $v < date('Y-m-d') && $v > '1930-01-01';
                    break;
                case 'pin': $ok = (bool)preg_match('/^\d{6}$/', $v); break;
                case 'mobile': $ok = (bool)preg_match('/^\+?[0-9][0-9\s-]{8,14}$/', $v); break;
                case 'email': $ok = (bool)filter_var($v, FILTER_VALIDATE_EMAIL); break;
                case 'aadhaar': $ok = (bool)preg_match('/^[2-9]\d{11}$/', $v) && emp_verhoeff_ok($v); break;
                case 'pan': $ok = (bool)preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $v); break;
                case 'ifsc': $ok = (bool)preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $v); break;
                case 'account': $ok = (bool)preg_match('/^\d{6,18}$/', $v); break;
                case 'year': $ok = (bool)preg_match('/^\d{4}$/', $v) && $v >= 1950 && $v <= date('Y'); break;
            }
            if (!$ok) $errors[$key] = $f[0] . ' is not valid.';
        }
    }
    return $errors;
}

/** Aadhaar numbers end in a Verhoeff check digit, so most typing mistakes (one wrong or two swapped digits) are caught. */
function emp_verhoeff_ok($num)
{
    static $d = array(array(0,1,2,3,4,5,6,7,8,9), array(1,2,3,4,0,6,7,8,9,5), array(2,3,4,0,1,7,8,9,5,6), array(3,4,0,1,2,8,9,5,6,7),
        array(4,0,1,2,3,9,5,6,7,8), array(5,9,8,7,6,0,4,3,2,1), array(6,5,9,8,7,1,0,4,3,2), array(7,6,5,9,8,2,1,0,4,3),
        array(8,7,6,5,9,3,2,1,0,4), array(9,8,7,6,5,4,3,2,1,0));
    static $p = array(array(0,1,2,3,4,5,6,7,8,9), array(1,5,7,6,2,8,3,0,9,4), array(5,8,0,3,7,9,6,1,4,2), array(8,9,1,6,0,4,3,5,2,7),
        array(9,4,5,3,1,2,6,8,7,0), array(4,2,8,6,5,7,3,9,0,1), array(2,7,9,3,8,0,6,4,1,5), array(7,0,4,6,9,1,3,2,5,8));
    $c = 0;
    foreach (array_reverse(str_split($num)) as $i => $digit) $c = $d[$c][$p[$i % 8][(int)$digit]];
    return $c === 0;
}

// ---------- Encryption at rest ----------

function emp_random($n) { return function_exists('random_bytes') ? random_bytes($n) : openssl_random_pseudo_bytes($n); }

/** 32-byte key kept in data/secret.php: a PHP file, so even a misconfigured server runs it instead of showing it. */
function emp_key()
{
    static $key = null;
    if ($key !== null) return $key;
    $file = DATA_DIR . '/secret.php';
    if (!is_file($file)) {
        if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);
        $fp = @fopen($file, 'x'); // 'x' fails if another request created it first, so the key is never replaced
        if ($fp) {
            fwrite($fp, "<?php // Encryption key for employee data. Never delete, change or share this file: data cannot be read without it.\nreturn '"
                . bin2hex(emp_random(32)) . "';\n");
            fclose($fp);
        }
    }
    $hex = include $file;
    if (!is_string($hex) || !preg_match('/^[a-f0-9]{64}$/', $hex)) throw new RuntimeException('Encryption key data/secret.php is missing or damaged.');
    return $key = hex2bin($hex);
}

function emp_encrypt($plain)
{
    $k = emp_key();
    $iv = emp_random(16);
    $ct = openssl_encrypt($plain, 'aes-256-cbc', hash_hmac('sha256', 'enc', $k, true), OPENSSL_RAW_DATA, $iv);
    return $iv . hash_hmac('sha256', $iv . $ct, hash_hmac('sha256', 'mac', $k, true), true) . $ct;
}

function emp_decrypt($blob)
{
    $k = emp_key();
    $iv = substr($blob, 0, 16);
    $ct = substr($blob, 48);
    $mac = hash_hmac('sha256', $iv . $ct, hash_hmac('sha256', 'mac', $k, true), true);
    if (strlen($blob) < 64 || !hash_equals($mac, substr($blob, 16, 32))) throw new RuntimeException('Encrypted data failed its integrity check.');
    $plain = openssl_decrypt($ct, 'aes-256-cbc', hash_hmac('sha256', 'enc', $k, true), OPENSSL_RAW_DATA, $iv);
    if ($plain === false) throw new RuntimeException('Could not decrypt data.');
    return $plain;
}

// ---------- Records ----------

function emp_all() { return store('employees'); }

function emp_find($id)
{
    foreach (emp_all() as $e) if ($e['id'] === $id) return $e;
    return null;
}

/**
 * firstname.lastname, like usual logins: "Aamir Ghazali" -> "aamir.ghazali", "Rahul K. Sharma" -> "rahul.sharma",
 * "Md Ghalib Khan" -> "ghalib.khan". Same rule as the live preview in admin/admin.js.
 */
function emp_username_base($name)
{
    $titles = array('mr', 'mrs', 'ms', 'miss', 'dr', 'shri', 'smt', 'md', 'mohd');
    $words = array();
    foreach (preg_split('/\s+/', strtolower($name)) as $w) {
        $w = preg_replace('/[^a-z0-9]/', '', $w);
        if ($w !== '') $words[] = $w;
    }
    $main = array_values(array_filter($words, function ($w) use ($titles) { return strlen($w) > 1 && !in_array($w, $titles, true); }));
    if (!$main) $main = $words;
    $base = !$main ? 'employee' : $main[0] . (count($main) > 1 ? '.' . $main[count($main) - 1] : '');
    $base = substr($base, 0, 26);
    return strlen($base) < 3 ? $base . '.emp' : $base; // usernames need 3+ characters
}

/** $base, or $base2, $base3... if already taken. */
function emp_unique_username($base)
{
    $taken = array();
    foreach (emp_all() as $e) $taken[$e['username']] = true;
    $username = $base; $k = 2;
    while (isset($taken[$username])) $username = $base . $k++;
    return $username;
}

function emp_find_user($username)
{
    foreach (emp_all() as $e) if ($e['username'] === $username) return $e;
    return null;
}

/** Applies $change to one employee record under the file lock. Returns the updated record or null. */
function emp_update($id, $change)
{
    $out = null;
    store('employees', function ($d) use ($id, $change, &$out) {
        foreach ($d as $i => $e) if ($e['id'] === $id) { $d[$i] = $out = $change($e); }
        return $d;
    });
    return $out;
}

function emp_form($e) { return !empty($e['form']) ? json_decode(emp_decrypt(base64_decode($e['form'])), true) : array(); }

function emp_pack_form($form) { return base64_encode(emp_encrypt(json_encode($form))); }

/** Name shown everywhere: the name from the form, else the one HR typed when creating the login. */
function emp_name($e, $form = null)
{
    if ($form === null) $form = emp_form($e);
    return !empty($form['full_name']) ? $form['full_name'] : $e['name'];
}

/** Folder name for downloads, e.g. "Aamir Gazali (TW-064)". */
function emp_folder_name($e, $form = null)
{
    $n = emp_name($e, $form) . ($e['emp_code'] !== '' ? ' (' . $e['emp_code'] . ')' : '');
    $n = trim(preg_replace('/[^A-Za-z0-9 ()._-]+/', '', $n));
    return $n !== '' ? $n : 'Employee ' . $e['id'];
}

/** Lower-case text the admin search looks through. */
function emp_search_text($e, $form)
{
    $keys = array('full_name', 'mobile', 'alt_mobile', 'email', 'aadhaar', 'pan', 'present_city', 'perm_city', 'present_state', 'qualification');
    $parts = array($e['name'], $e['username'], $e['emp_code'], $e['department'], $e['designation']);
    foreach ($keys as $k) if (!empty($form[$k])) $parts[] = $form[$k];
    return strtolower(implode(' ', $parts));
}

/** Required fields and documents still missing before the form can be submitted. */
function emp_missing($e, $form)
{
    $missing = array();
    foreach (emp_validate($form, true) as $msg) $missing[] = $msg;
    $have = array();
    foreach ($e['docs'] as $d) $have[$d['type']] = true;
    foreach (emp_doc_types() as $type => $t) if ($t[1] && empty($have[$type])) $missing[] = $t[0] . ' (document) is required.';
    foreach (emp_open_requests($e) as $req) $missing[] = 'Requested by HR: ' . emp_request_label($req) . '.';
    $aadhaar = emp_aadhaar_result($e, $form);
    foreach ($aadhaar['issues'] as $msg) $missing[] = 'Aadhaar check: ' . $msg;
    return $missing;
}

// ---------- Document requests (HR asks one employee for a specific document) ----------

// ---------- Aadhaar QR check ----------
// The phone reads the QR on the Aadhaar card (js: BarcodeDetector) and sends its content with the upload:
// "B64:<bytes>" for the secure QR (gzip, fields split by byte 255) or "XML:<text>" for the old QR.
// This is a comparison with the card's own data, not an online UIDAI verification.

/** Card data from the QR, or null if it cannot be read or looks wrong. */
function emp_parse_aadhaar_qr($payload)
{
    $q = null;
    if (strpos($payload, 'XML:') === 0) {
        if (!preg_match_all('/(\w+)="([^"]*)"/', substr($payload, 4), $m)) return null; // attributes only, no XML parser
        $a = array();
        foreach ($m[1] as $i => $k) $a[strtolower($k)] = html_entity_decode($m[2][$i], ENT_QUOTES, 'UTF-8');
        $get = function ($k) use ($a) { return isset($a[$k]) ? trim($a[$k]) : ''; };
        $uid = preg_replace('/\D/', '', $get('uid'));
        $q = array('name' => $get('name'), 'dob' => $get('dob') !== '' ? $get('dob') : $get('yob'), 'gender' => $get('gender'),
                   'careof' => $get('co'), 'vtc' => $get('vtc'), 'district' => $get('dist'), 'state' => $get('state'),
                   'pin' => $get('pc'), 'last4' => strlen($uid) >= 4 ? substr($uid, -4) : '');
    } elseif (strpos($payload, 'B64:') === 0) {
        $bin = base64_decode(substr($payload, 4), true);
        if ($bin === false || $bin === '') return null;
        $raw = @gzdecode($bin);
        if ($raw === false) $raw = @gzinflate($bin);
        if ($raw === false) $raw = @gzuncompress($bin);
        if (!$raw) return null;
        $p = explode("\xFF", $raw);
        $o = preg_match('/^V\d+$/', $p[0]) ? 1 : 0; // newer cards start with a version field
        if (count($p) < $o + 16) return null;
        $t = function ($i) use ($p, $o) { return trim(mb_convert_encoding($p[$o + $i], 'UTF-8', 'ISO-8859-1')); };
        // order of fields in UIDAI's secure QR: indicator, reference id (starts with the last 4 Aadhaar digits), name, DOB,
        // gender, care of, district, landmark, house, location, PIN, post office, state, street, sub-district, village/town
        $q = array('name' => $t(2), 'dob' => $t(3), 'gender' => $t(4), 'careof' => $t(5), 'district' => $t(6), 'pin' => $t(10),
                   'state' => $t(12), 'vtc' => $t(15), 'last4' => substr($t(1), 0, 4));
    }
    if (!$q || $q['name'] === '') return null;
    // sanity checks: if the layout is not what we expect, report "could not read" rather than a false mismatch
    if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $q['dob'], $d)) $q['dob'] = "$d[3]-$d[2]-$d[1]";
    elseif (!preg_match('/^\d{4}$/', $q['dob'])) return null;
    $g = array('M' => 'Male', 'F' => 'Female', 'T' => 'Other', 'MALE' => 'Male', 'FEMALE' => 'Female');
    if (!isset($g[strtoupper($q['gender'])])) return null;
    $q['gender'] = $g[strtoupper($q['gender'])];
    if ($q['pin'] !== '' && !preg_match('/^\d{6}$/', $q['pin'])) return null;
    if ($q['last4'] !== '' && !preg_match('/^\d{4}$/', $q['last4'])) $q['last4'] = '';
    return $q;
}

/** Saves what the phone read from an uploaded Aadhaar. Returns read / unreadable / unsupported. */
function emp_aadhaar_scan_save($emp_id, $doc_id, $payload, $supported)
{
    $data = $payload !== '' ? emp_parse_aadhaar_qr($payload) : null;
    $status = $data ? 'read' : ($supported ? 'unreadable' : 'unsupported');
    emp_update($emp_id, function ($r) use ($data, $status, $doc_id) {
        // keep a good scan when another Aadhaar file without a QR (e.g. the front side) is added
        if ($status !== 'read' && !empty($r['aadhaar_scan']) && $r['aadhaar_scan']['status'] === 'read') return $r;
        $r['aadhaar_scan'] = array('status' => $status, 'doc' => $doc_id, 'time' => time());
        if ($data) $r['aadhaar_scan']['data'] = base64_encode(emp_encrypt(json_encode($data)));
        return $r;
    });
    return $status;
}

/** Compares the form with the scanned card. status: none, unsupported, unreadable, match or mismatch. */
function emp_aadhaar_result($e, $form)
{
    if (empty($e['aadhaar_scan'])) return array('status' => 'none', 'issues' => array(), 'warnings' => array(), 'qr' => null);
    $s = $e['aadhaar_scan'];
    if ($s['status'] !== 'read') return array('status' => $s['status'], 'issues' => array(), 'warnings' => array(), 'qr' => null);
    $q = json_decode(emp_decrypt(base64_decode($s['data'])), true);
    $norm = function ($v) { return trim(preg_replace('/[^a-z]+/', ' ', strtolower($v))); };
    $issues = array(); $warnings = array();
    if (!empty($form['full_name']) && $norm($form['full_name']) !== $norm($q['name'])) {
        $issues['full_name'] = 'Name does not match your Aadhaar card, which says "' . $q['name'] . '".';
    }
    if (!empty($form['dob'])) {
        $ok = strlen($q['dob']) === 4 ? substr($form['dob'], 0, 4) === $q['dob'] : $form['dob'] === $q['dob'];
        if (!$ok) $issues['dob'] = 'Date of birth does not match your Aadhaar card ('
            . (strlen($q['dob']) === 4 ? 'year ' . $q['dob'] : date('d-m-Y', strtotime($q['dob']))) . ').';
    }
    if (!empty($form['gender']) && $form['gender'] !== $q['gender']) $issues['gender'] = 'Gender does not match your Aadhaar card (' . $q['gender'] . ').';
    if (!empty($form['aadhaar']) && $q['last4'] !== '' && substr($form['aadhaar'], -4) !== $q['last4']) {
        $issues['aadhaar'] = 'Aadhaar number does not match the card (the card number ends in ' . $q['last4'] . ').';
    }
    if ($q['pin'] !== '' && (!empty($form['present_pin']) || !empty($form['perm_pin']))
        && $q['pin'] !== (isset($form['present_pin']) ? $form['present_pin'] : '') && $q['pin'] !== (isset($form['perm_pin']) ? $form['perm_pin'] : '')) {
        $warnings['perm_pin'] = 'PIN on the Aadhaar card is ' . $q['pin'] . ' (your address may have changed; HR will check).';
    }
    return array('status' => $issues ? 'mismatch' : 'match', 'issues' => $issues, 'warnings' => $warnings, 'qr' => $q);
}

/** HR's name for the document: a checklist item, or the name HR typed for "other". */
function emp_request_label($req)
{
    $types = emp_doc_types();
    return $req['type'] === 'other' ? $req['label'] : $types[$req['type']][0];
}

/** Requests from the admin's tick boxes (req_types[]), the "Other" name (req_other) and one note (req_note). */
function emp_requests_from_post()
{
    $types = emp_doc_types();
    $note = field('req_note', 300);
    $out = array();
    $ticked = isset($_POST['req_types']) && is_array($_POST['req_types']) ? $_POST['req_types'] : array();
    foreach ($ticked as $t) {
        if (is_string($t) && isset($types[$t]) && empty($types[$t][2])) {
            $out[$t] = array('id' => new_id(), 'type' => $t, 'label' => '', 'note' => $note, 'status' => 'open', 'created' => time());
        }
    }
    $other = field('req_other', 80);
    if ($other !== '') $out[] = array('id' => new_id(), 'type' => 'other', 'label' => $other, 'note' => $note, 'status' => 'open', 'created' => time());
    return array_values($out);
}

/** Adds requests to a record, skipping a checklist document that is already being asked for. */
function emp_merge_requests($e, $reqs)
{
    $open = array();
    foreach (emp_open_requests($e) as $r) if ($r['type'] !== 'other') $open[$r['type']] = true;
    foreach ($reqs as $r) if ($r['type'] === 'other' || empty($open[$r['type']])) $e['requests'][] = $r;
    return $e;
}

function emp_open_requests($e)
{
    $open = array();
    if (!empty($e['requests'])) foreach ($e['requests'] as $r) if ($r['status'] === 'open') $open[] = $r;
    return $open;
}

// ---------- Documents ----------

function emp_dir($e) { return EMP_DOC_DIR . '/' . $e['id']; }

/** Validates and stores one uploaded document, encrypted. Returns '' on success or an error message. */
function emp_add_doc($e, $type, $file, $req_id = '', &$added = null)
{
    $types = emp_doc_types();
    $req = null;
    if ($req_id !== '') { // upload for something HR requested: the request decides the type
        foreach (emp_open_requests($e) as $r) if ($r['id'] === $req_id) $req = $r;
        if (!$req) return 'This request is no longer open.';
        $type = $req['type'];
    } elseif (!isset($types[$type]) || !empty($types[$type][2])) {
        return 'Unknown document type.';
    } else { // uploading a checklist document HR asked for (e.g. Passport) also answers that request
        foreach (emp_open_requests($e) as $r) if ($r['type'] === $type && !$req) $req = $r;
    }
    $problem = upload_problem($file, EMP_DOC_MAX);
    if ($problem === 'none') return 'Please choose a file to upload.';
    if ($problem !== '') return $problem;
    if (count($e['docs']) >= EMP_DOC_LIMIT) return 'You can upload at most ' . EMP_DOC_LIMIT . ' files.';
    $total = 0;
    foreach ($e['docs'] as $d) $total += $d['size'];
    if ($total + $file['size'] > EMP_DOC_TOTAL) return 'Your documents are over the ' . (EMP_DOC_TOTAL / 1048576) . ' MB total limit. Please upload smaller scans.';

    $data = file_get_contents($file['tmp_name']);
    if (strpos($data, '%PDF') === 0) $ext = 'pdf';
    elseif (strpos($data, "\xFF\xD8\xFF") === 0) $ext = 'jpg';
    elseif (strpos($data, "\x89PNG") === 0) $ext = 'png';
    else return 'Only PDF, JPG or PNG files are accepted.';

    $doc = array('id' => new_id(), 'type' => $type, 'ext' => $ext, 'size' => strlen($data), 'uploaded' => time(),
                 'name' => substr(preg_replace('/[^A-Za-z0-9._ -]+/', '_', pathinfo($file['name'], PATHINFO_FILENAME)), 0, 60) . '.' . $ext);
    if ($req) { $doc['req'] = $req['id']; $doc['label'] = emp_request_label($req); }
    $added = $doc;
    if (!is_dir(emp_dir($e))) mkdir(emp_dir($e), 0755, true);
    if (file_put_contents(emp_dir($e) . '/' . $doc['id'] . '.bin', emp_encrypt($data), LOCK_EX) === false) return 'Could not save the file, please try again.';
    emp_update($e['id'], function ($r) use ($doc) {
        $r['docs'][] = $doc;
        if (!empty($doc['req'])) {
            foreach ($r['requests'] as $i => $q) if ($q['id'] === $doc['req']) { $r['requests'][$i]['status'] = 'done'; $r['requests'][$i]['done'] = time(); }
        }
        if ($r['status'] === 'pending') $r['status'] = 'draft';
        $r['updated'] = time();
        return $r;
    });
    return '';
}

function emp_doc_path($e, $doc)
{
    if (!preg_match('/^[a-f0-9]{16}$/', $doc['id'])) throw new RuntimeException('Bad document id.');
    return emp_dir($e) . '/' . $doc['id'] . '.bin';
}

function emp_read_doc($e, $doc) { return emp_decrypt(file_get_contents(emp_doc_path($e, $doc))); }

function emp_remove_doc($e, $doc_id)
{
    $removed = null;
    emp_update($e['id'], function ($r) use ($doc_id, &$removed) {
        foreach ($r['docs'] as $i => $d) if ($d['id'] === $doc_id) { $removed = $d; unset($r['docs'][$i]); }
        $r['docs'] = array_values($r['docs']);
        if ($removed && !empty($r['aadhaar_scan']) && $r['aadhaar_scan']['doc'] === $removed['id']) unset($r['aadhaar_scan']);
        if ($removed && !empty($removed['req'])) { // the request is open again once none of its files are left
            $left = false;
            foreach ($r['docs'] as $d) if (!empty($d['req']) && $d['req'] === $removed['req']) $left = true;
            if (!$left && !empty($r['requests'])) {
                foreach ($r['requests'] as $i => $q) if ($q['id'] === $removed['req']) { $r['requests'][$i]['status'] = 'open'; unset($r['requests'][$i]['done']); }
            }
        }
        $r['updated'] = time();
        return $r;
    });
    if ($removed && is_file(emp_doc_path($e, $removed))) unlink(emp_doc_path($e, $removed));
    return $removed !== null;
}

function emp_delete_all_files($e)
{
    foreach ($e['docs'] as $d) if (is_file(emp_doc_path($e, $d))) unlink(emp_doc_path($e, $d));
    if (is_dir(emp_dir($e))) @rmdir(emp_dir($e));
}

/** Readable file names inside the folder: "Aadhaar Card.jpg", "Educational Certificates 2.pdf". */
function emp_doc_filenames($e)
{
    $types = emp_doc_types();
    $seen = array();
    $names = array();
    foreach ($e['docs'] as $d) {
        $label = preg_replace('/[^A-Za-z0-9 ()-]+/', '', str_replace('/', '-', !empty($d['label']) ? $d['label'] : $types[$d['type']][0]));
        $seen[$label] = isset($seen[$label]) ? $seen[$label] + 1 : 1;
        $names[$d['id']] = $label . ($seen[$label] > 1 ? ' ' . $seen[$label] : '') . '.' . $d['ext'];
    }
    return $names;
}

// ---------- Master form (Word) and ZIP folder ----------

function emp_value_text($form, $key)
{
    if (empty($form[$key])) return '';
    return $form[$key];
}

/** Section tables in the same order and wording as the paper form. */
function emp_form_tables($e, $form)
{
    $s = emp_sections();
    $row = function ($label, $value) { return '<tr><td class="l">' . h($label) . '</td><td>' . nl2br(h($value)) . '</td></tr>'; };
    $date = function ($v) { return $v ? date('d M Y', strtotime($v)) : ''; };
    $html = '';
    foreach ($s as $letter => $sec) {
        $html .= '<h2>' . $letter . '. ' . h(strtoupper($sec[0])) . '</h2>';
        if ($letter === 'E') {
            $html .= '<table><tr><th>Qualification</th><th>Board / University</th><th>Year of Passing</th></tr><tr><td>'
                . h(emp_value_text($form, 'qualification')) . '</td><td>' . h(emp_value_text($form, 'board')) . '</td><td>'
                . h(emp_value_text($form, 'pass_year')) . '</td></tr></table>';
            continue;
        }
        $html .= '<table>';
        if ($letter === 'A') {
            $html .= $row('Employee ID (Office Use)', $e['emp_code']) . $row('Date of Joining', $date($e['doj']))
                . $row('Department', $e['department']) . $row('Designation', $e['designation']);
        }
        if ($letter === 'B') {
            $addr = function ($p) use ($form) {
                return trim(emp_value_text($form, $p . '_address') . "\nCity: " . emp_value_text($form, $p . '_city')
                    . '   State: ' . emp_value_text($form, $p . '_state') . '   PIN: ' . emp_value_text($form, $p . '_pin'));
            };
            $html .= $row('Present / Communication Address', $addr('present')) . $row('Permanent Address', $addr('perm'))
                . $row('Mobile No.', emp_value_text($form, 'mobile')) . $row('Alternate Mobile No.', emp_value_text($form, 'alt_mobile'))
                . $row('Email ID', emp_value_text($form, 'email')) . '</table>';
            continue;
        }
        foreach ($sec[1] as $key => $f) {
            $v = emp_value_text($form, $key);
            $html .= $row($f[0], $f[1] === 'date' ? $date($v) : $v);
        }
        $html .= '</table>';
    }
    $have = array();
    foreach ($e['docs'] as $d) $have[$d['type']] = isset($have[$d['type']]) ? $have[$d['type']] + 1 : 1;
    $html .= '<h2>I. DOCUMENT CHECKLIST</h2><table><tr><th>Document</th><th>Attached</th></tr>';
    foreach (emp_doc_types() as $type => $t) {
        if (!empty($t[2])) continue;
        $html .= '<tr><td class="l">' . h($t[0]) . '</td><td>' . (empty($have[$type]) ? '&mdash;' : 'Yes (' . $have[$type] . ' file' . ($have[$type] > 1 ? 's' : '') . ')') . '</td></tr>';
    }
    if (!empty($e['requests'])) foreach ($e['requests'] as $r) {
        $html .= '<tr><td class="l">Requested by HR: ' . h(emp_request_label($r)) . '</td><td>'
            . ($r['status'] === 'done' ? 'Received ' . fmt_date($r['done']) : 'Pending (asked ' . fmt_date($r['created']) . ')') . '</td></tr>';
    }
    return $html . '</table>';
}

/** Complete master form as a Word document (Word opens this HTML format as .doc). */
function emp_master_doc($e)
{
    $form = emp_form($e);
    $submitted = !empty($e['submitted']) ? date('d M Y', $e['submitted']) : '';
    $verified = !empty($e['verified']) ? date('d M Y', $e['verified']) : '';
    $line = function ($label, $value) { return '<p class="line"><b>' . h($label) . ':</b> ' . ($value !== '' ? h($value) : '____________________') . '</p>'; };
    return '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">'
        . '<head><meta charset="utf-8"><title>Master Form - ' . h(emp_name($e, $form)) . '</title>'
        . '<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument></xml><![endif]-->'
        . '<style>@page{size:21cm 29.7cm;margin:1.8cm 1.8cm 1.8cm 1.8cm}body{font-family:Calibri,Arial,sans-serif;font-size:10.5pt;color:#1c2333}'
        . '.co{font-size:15pt;font-weight:bold;color:#093eb6;margin:0;text-align:center}.sub{text-align:center;color:#555;margin:2pt 0 14pt}'
        . 'h1{font-size:13pt;text-align:center;margin:0 0 4pt;letter-spacing:1pt}'
        . 'h2{font-size:10.5pt;background:#093eb6;color:#fff;padding:4pt 6pt;margin:14pt 0 0}'
        . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #9aa3b5;padding:4pt 6pt;vertical-align:top;font-size:10pt}'
        . 'th{background:#e8edf7;text-align:left}td.l{width:42%;background:#f4f6fa;font-weight:bold}p.line{margin:5pt 0}'
        . '.decl{border:1px solid #9aa3b5;padding:8pt;margin-top:14pt}.hr{border:2px solid #093eb6;padding:8pt;margin-top:14pt}</style></head><body>'
        . '<p class="co">TECHWYSH ENERGY PVT. LTD.</p><h1>EMPLOYEE PERSONNEL INFORMATION FORM</h1>'
        . '<p class="sub">Folder: ' . h(emp_folder_name($e, $form)) . '</p>'
        . emp_form_tables($e, $form)
        . '<div class="decl"><h1>EMPLOYEE DECLARATION</h1>'
        . '<p>I hereby declare that the information furnished above is true, complete, and correct to the best of my knowledge. I understand that any false information or suppression of facts may lead to disciplinary action, including termination of employment, in accordance with company policy and applicable laws.</p>'
        . '<p>I also undertake to inform the Company immediately of any change in the above information.</p>'
        . $line('Employee Signature', $submitted ? 'Declared online by ' . emp_name($e, $form) . ' on ' . $submitted : '')
        . $line('Name', emp_name($e, $form)) . $line('Date', $submitted) . $line('Place', isset($e['place']) ? $e['place'] : '') . '</div>'
        . '<div class="hr"><h1>FOR HR USE ONLY</h1>'
        . $line('Employee ID', $e['emp_code']) . $line('Department', $e['department'])
        . $line('Documents Verified By', isset($e['verified_by']) ? $e['verified_by'] : '') . $line('HR Signature', '') . $line('Date', $verified)
        . '</div></body></html>';
}

define('EMP_DOCX_TEMPLATE', __DIR__ . '/master-form-template.docx');
define('EMP_DOCX_TYPE', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

/**
 * The HR master form filled in: HR's own Word file (inc/master-form-template.docx, with {{key}} in every blank),
 * so letterhead, layout and wording stay exactly as HR designed them. Returns the .docx bytes.
 */
function emp_master_docx($e)
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Word export needs the PHP zip extension on this server.');
    $form = emp_form($e);
    $date = function ($v) { return $v ? date('d M Y', is_numeric($v) ? (int)$v : strtotime($v)) : ''; };
    $submitted = !empty($e['submitted']) ? $e['submitted'] : 0;
    $v = $form;
    $v['dob'] = $date(isset($form['dob']) ? $form['dob'] : '');
    $v['emp_code'] = $v['hr_emp_code'] = $e['emp_code'];
    $v['department'] = $v['hr_department'] = $e['department'];
    $v['designation'] = $e['designation'];
    $v['doj'] = $date($e['doj']);
    $v['decl_sign'] = $submitted ? 'Declared online by ' . emp_name($e, $form) : '';
    $v['decl_name'] = $submitted ? emp_name($e, $form) : '';
    $v['decl_date'] = $date($submitted);
    $v['place'] = isset($e['place']) ? $e['place'] : '';
    $v['verified_by'] = isset($e['verified_by']) ? $e['verified_by'] : '';
    $v['hr_sign'] = '';
    $v['hr_date'] = $date(isset($e['verified']) ? $e['verified'] : 0);
    $have = array();
    foreach ($e['docs'] as $d) $have[$d['type']] = true;
    foreach (emp_doc_types() as $type => $t) $v['chk_' . $type] = empty($have[$type]) ? "\xE2\x98\x90" : "\xE2\x98\x91"; // empty / ticked box
    // lines that are underscores on paper stay as a blank line to write on when there is no answer
    $lines = array('mobile', 'alt_mobile', 'email', 'prev_employer', 'total_experience', 'prev_designation', 'decl_sign', 'decl_name',
                   'decl_date', 'place', 'hr_emp_code', 'hr_department', 'verified_by', 'hr_sign', 'hr_date',
                   'present_city', 'present_state', 'present_pin', 'perm_city', 'perm_state', 'perm_pin');

    $tmp = tempnam(sys_get_temp_dir(), 'mf');
    copy(EMP_DOCX_TEMPLATE, $tmp);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) { unlink($tmp); throw new RuntimeException('Could not open the master form template.'); }
    $xml = $zip->getFromName('word/document.xml');
    $xml = preg_replace_callback('/\{\{([a-z_]+)\}\}/', function ($m) use ($v, $lines) {
        $val = isset($v[$m[1]]) ? (string)$v[$m[1]] : '';
        if ($val === '' && in_array($m[1], $lines, true)) $val = '________________';
        $val = htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return str_replace(array("\r\n", "\n"), '</w:t><w:br/><w:t xml:space="preserve">', $val);
    }, $xml);
    $zip->addFromString('word/document.xml', $xml);
    $zip->close();
    $out = file_get_contents($tmp);
    unlink($tmp);
    return $out;
}

/** Builds the employee's folder as a ZIP: master form + all documents. Returns the temp file path. */
function emp_build_zip($e)
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('ZIP downloads are not available on this server. Download the files one by one.');
    $folder = emp_folder_name($e);
    $tmp = tempnam(sys_get_temp_dir(), 'emp');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create the ZIP file.');
    $zip->addFromString($folder . '/Master Form - ' . $folder . '.docx', emp_master_docx($e));
    $names = emp_doc_filenames($e);
    foreach ($e['docs'] as $d) $zip->addFromString($folder . '/Documents/' . $names[$d['id']], emp_read_doc($e, $d));
    $zip->close();
    return $tmp;
}

// ---------- Import: read an existing master form (.doc or .docx) ----------

/** Plain text of a Word file: paragraphs end with \r, table cells with \x07 (as Word itself stores them). */
function emp_word_text($data)
{
    if (strpos($data, "PK\x03\x04") === 0) { // .docx
        if (!class_exists('ZipArchive')) throw new RuntimeException('Reading .docx files needs the PHP zip extension.');
        $tmp = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($tmp, $data);
        $zip = new ZipArchive();
        $xml = $zip->open($tmp) === true ? $zip->getFromName('word/document.xml') : false;
        if ($xml !== false) $zip->close();
        unlink($tmp);
        if ($xml === false) throw new RuntimeException('This is not a Word document.');
        $xml = str_replace(array('</w:p>', '</w:tc>', '<w:tab/>', '<w:br/>'), array("\r", "\x07", "\t", "\r"), $xml);
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
    if (strpos($data, "\xD0\xCF\x11\xE0") === 0) { // old .doc: the body text is one 8-bit block, bounded by zero bytes
        // shortcut: works for normal Word 97-2003 forms; a .doc that cannot be read this way can be saved as .docx in Word
        if (!preg_match_all('/[\x20-\x7e\x0d\x07\x09\x91-\x97\xa0-\xff]{40,}/', $data, $m, PREG_OFFSET_CAPTURE)) return '';
        $best = null;
        foreach ($m[0] as $run) if (!$best || strlen($run[0]) > strlen($best[0])) $best = $run;
        $start = strrpos(substr($data, 0, $best[1]), "\x00");
        $start = $start === false ? 0 : $start + 1;
        $end = strpos($data, "\x00", $best[1] + strlen($best[0]));
        $text = substr($data, $start, ($end === false ? strlen($data) : $end) - $start);
        return preg_replace('/[\x01-\x06\x08\x0c\x0e-\x1f]/', '', mb_convert_encoding($text, 'UTF-8', 'Windows-1252'));
    }
    throw new RuntimeException('Only Word files (.doc or .docx) can be imported.');
}

function emp_norm($s) { return preg_replace('/[^a-z0-9]/', '', strtolower(preg_replace('/^[A-I]\.\s+/', '', trim($s)))); }

/** Label (normalised) => field. Covers this site's form and HR's older "Personnel Master Form". */
function emp_import_labels()
{
    static $map = null;
    if ($map !== null) return $map;
    $map = array();
    foreach (emp_sections() as $sec) foreach ($sec[1] as $key => $f) {
        if (!preg_match('/^(present|perm)_(city|state|pin)$/', $key)) $map[emp_norm($f[0])] = $key;
    }
    $extra = array(
        'Employee ID (Office Use)' => '@emp_code', 'Employee ID' => '@emp_code', 'Date of Joining' => '@doj', 'Date of Joining(Techwysh)' => '@doj',
        'Department' => '@department', 'Designation' => '@designation',
        'Full Name( As per Aadhar Card)' => 'full_name', 'Full Name (As per Aadhar)' => 'full_name', 'Full Name' => 'full_name', 'Name of Employee' => 'full_name',
        'Contact Number' => 'mobile', 'Mobile No.' => 'mobile', 'Mobile Number (Employee)' => 'mobile', 'Alternate Mobile No.' => 'alt_mobile',
        'Email Address' => 'email', 'Email ID' => 'email', 'Email' => 'email',
        'Educational Qualification(Highest)' => 'qualification', 'Educational Qualification' => 'qualification', 'Year of Pass Out' => 'pass_year',
        'Total Work Experience' => 'total_experience', 'Total Oilfield Experience' => '@oilfield', 'Previous Company Name' => 'prev_employer',
        'Address' => 'present_address', 'Present Address' => 'present_address', 'City' => 'present_city', 'State' => 'present_state',
        'PIN' => 'present_pin', 'PIN Code' => 'present_pin', 'Aadhar Number' => 'aadhaar', 'Aadhar No.' => 'aadhaar', 'Aadhaar No.' => 'aadhaar',
        'PAN No.' => 'pan', 'Emergency Contact Number' => 'ec_mobile', 'Emergency Contact Person' => 'ec_name',
        'Spouse Name and Date of Birth' => 'spouse_name', 'Spouse Name' => 'spouse_name', 'Account No.' => 'account_number',
        'Place' => '@place',
    );
    foreach ($extra as $label => $key) $map[emp_norm($label)] = $key;
    // the paper form's own label for the emergency mobile is "Mobile Number" (section G)
    $map[emp_norm('Mobile Number')] = 'ec_mobile';
    return $map;
}

function emp_import_headings()
{
    $h = array('particulars', 'details', 'employeedeclaration', 'forhruseonly', 'documentchecklist', 'employeepersonnelinformationform',
               'personnelmasterform', 'attachselfattestedcopiesofapplicabledocuments', 'qualification', 'boarduniversity', 'yearofpassing');
    foreach (emp_sections() as $sec) $h[] = emp_norm($sec[0]);
    return array_flip($h);
}

/** Tidies one imported answer into the form's format; '' when it cannot be used. */
function emp_import_value($key, $v)
{
    $v = trim(preg_replace('/\s+/u', ' ', $v), " ,\t");
    if ($v === '' || preg_match('/^_+$/', $v) || strtolower($v) === 'yes / no' || $v === '-') return '';
    $all = array();
    foreach (emp_sections() as $sec) $all += $sec[1];
    $type = isset($all[$key]) ? $all[$key][1] : ($key === '@doj' ? 'date' : 'text');
    if ($type === 'date') {
        foreach (array('d-m-Y', 'd/m/Y', 'd.m.Y', 'Y-m-d', 'd M Y', 'd F Y', 'd-M-Y') as $fmt) {
            $d = DateTime::createFromFormat('!' . $fmt, $v);
            if ($d && $d->format($fmt) === $v) return $d->format('Y-m-d');
        }
        return '';
    }
    if ($key === 'marital_status') {
        $l = strtolower($v);
        if ($l === 'yes') return 'Married';
        if ($l === 'no') return 'Single';
        if ($l === 'unmarried') return 'Single';
    }
    if ($key === 'blood_group') $v = strtoupper(str_ireplace(array('ve', ' '), '', $v));
    if ($key === 'spouse_name') $v = trim(preg_replace('/\(.*\)$/', '', $v));
    if ($type === 'select') {
        foreach ($all[$key][3] as $o) if (strtolower($o) === strtolower($v)) return $o;
    }
    if (in_array($type, array('pan', 'ifsc'), true)) $v = strtoupper(str_replace(' ', '', $v));
    if (in_array($type, array('aadhaar', 'account'), true)) $v = preg_replace('/[\s-]+/', '', $v);
    return mb_substr($v, 0, $type === 'textarea' ? 500 : 120, 'UTF-8');
}

/** Reads the answers out of a master form's text. Returns array(form, office, place, notes). */
function emp_parse_master($text)
{
    $labels = emp_import_labels();
    $heads = emp_import_headings();
    $tokens = array();
    foreach (preg_split('/[\r\x07\x0b]/', $text) as $t) {
        $t = trim(preg_replace('/[\s\xC2\xA0]+/u', ' ', $t));
        if ($t !== '') $tokens[] = $t;
    }
    $form = array(); $office = array(); $raw = array(); $place = '';
    $set = function ($key, $value) use (&$raw) { if ($value !== '' && !isset($raw[$key])) $raw[$key] = $value; };
    $isLabel = function ($t) use ($labels, $heads) {
        $n = emp_norm(strpos($t, ':') !== false ? strstr($t, ':', true) : $t);
        return isset($labels[$n]) || isset($heads[$n]) || $n === 'highestqualification' || $n === 'presentcommunicationaddress' || $n === 'permanentaddress';
    };
    $cityFor = 'present';
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        $norm = emp_norm($t);
        if ($norm === 'presentcommunicationaddress' || $norm === 'permanentaddress') {
            $pre = $norm === 'permanentaddress' ? 'perm' : 'present';
            $lines = array();
            while ($i + 1 < $n && stripos($tokens[$i + 1], 'City:') !== 0 && !$isLabel($tokens[$i + 1])) $lines[] = $tokens[++$i];
            $set($pre . '_address', implode("\n", $lines));
            $cityFor = $pre;
            continue;
        }
        if (preg_match('/^City\s*:\s*(.*?)\s*State\s*:\s*(.*?)\s*PIN\s*:\s*(.*)$/i', $t, $m)) {
            $set($cityFor . '_city', $m[1]); $set($cityFor . '_state', $m[2]); $set($cityFor . '_pin', $m[3]);
            $cityFor = 'perm';
            continue;
        }
        if ($norm === 'yearofpassing') { // education table: next row is qualification | board | year
            $cells = array();
            while ($i + 1 < $n && count($cells) < 3 && !isset($heads[emp_norm($tokens[$i + 1])]) && !preg_match('/^[A-I]\.\s/', $tokens[$i + 1])) {
                $c = $tokens[++$i];
                if (emp_norm($c) !== 'highestqualification') $cells[] = $c;
            }
            if (isset($cells[0])) $set('qualification', $cells[0]);
            if (isset($cells[1])) $set('board', $cells[1]);
            if (isset($cells[2])) $set('pass_year', $cells[2]);
            continue;
        }
        if (strpos($t, ':') !== false) { // "Label: value" lines
            $label = emp_norm(strstr($t, ':', true));
            if (isset($labels[$label])) { $set($labels[$label], substr(strstr($t, ':'), 1)); continue; }
        }
        if (isset($labels[$norm]) && $i + 1 < $n && !$isLabel($tokens[$i + 1]) && !preg_match('/^[A-I]\.\s/', $tokens[$i + 1])) {
            $set($labels[$norm], $tokens[++$i]);
        }
    }
    $notes = array();
    foreach ($raw as $key => $value) {
        $clean = emp_import_value($key === '@doj' ? '@doj' : $key, $value);
        if ($key[0] === '@') {
            if ($key === '@place') $place = $clean;
            elseif ($key === '@oilfield') continue;
            elseif ($clean !== '') $office[substr($key, 1)] = $clean;
            continue;
        }
        if ($clean === '') {
            if (!preg_match('/^[\s_\-]*$|^yes ?\/ ?no$/i', $value)) $notes[] = 'Could not read "' . trim($value) . '" for ' . $key . '.';
            continue;
        }
        $form[$key] = $clean;
    }
    if (!empty($raw['@oilfield'])) {
        $form['total_experience'] = trim((isset($form['total_experience']) ? $form['total_experience'] . ' ' : '') . '(oilfield: ' . emp_import_value('x', $raw['@oilfield']) . ')');
    }
    foreach (emp_validate($form, false) as $key => $msg) { $notes[] = $msg . ' (left blank)'; unset($form[$key]); }
    return array($form, $office, $place, $notes);
}

/** Creates one employee from an uploaded master form. Returns array(true|false, message). */
function emp_import_file($file)
{
    $problem = upload_problem($file, EMP_DOC_MAX);
    if ($problem !== '') return array(false, $problem === 'none' ? 'No file chosen.' : $problem);
    $data = file_get_contents($file['tmp_name']);
    $label = preg_replace('/[^A-Za-z0-9 ()._-]+/', '_', $file['name']);
    try {
        list($form, $office, $place, $notes) = emp_parse_master(emp_word_text($data));
    } catch (RuntimeException $ex) {
        return array(false, $label . ': ' . $ex->getMessage());
    }
    if (empty($form['full_name'])) return array(false, $label . ': no employee name found. Is this a master form?');

    foreach (emp_all() as $e) { // the same person must not be imported twice
        $f = emp_form($e);
        $same = (!empty($form['aadhaar']) && !empty($f['aadhaar']) && $f['aadhaar'] === $form['aadhaar'])
            || (strtolower(emp_name($e, $f)) === strtolower($form['full_name'])
                && (empty($form['dob']) || empty($f['dob']) || $f['dob'] === $form['dob']));
        if ($same) return array(false, $label . ': ' . emp_name($e, $f) . ' already exists, skipped.');
    }

    $username = emp_unique_username(emp_username_base($form['full_name']));

    $ext = strpos($data, 'PK') === 0 ? 'docx' : 'doc';
    $e = array('id' => new_id(), 'name' => $form['full_name'], 'username' => $username,
        'emp_code' => isset($office['emp_code']) ? $office['emp_code'] : '', 'department' => isset($office['department']) ? $office['department'] : '',
        'designation' => isset($office['designation']) ? $office['designation'] : '', 'doj' => isset($office['doj']) ? $office['doj'] : '',
        'hash' => password_hash(bin2hex(emp_random(16)), PASSWORD_DEFAULT), 'active' => false, // HR sets a password to give access
        'status' => 'submitted', 'submitted' => time(), 'place' => $place, 'imported' => $file['name'],
        'form' => emp_pack_form($form), 'docs' => array(), 'created' => time(), 'updated' => time());
    $doc = array('id' => new_id(), 'type' => 'master_form', 'ext' => $ext, 'size' => strlen($data), 'uploaded' => time(), 'name' => $label);
    if (!is_dir(emp_dir($e))) mkdir(emp_dir($e), 0755, true);
    file_put_contents(emp_doc_path($e, $doc), emp_encrypt($data), LOCK_EX);
    $e['docs'][] = $doc;
    store('employees', function ($d) use ($e) { array_unshift($d, $e); return $d; });
    return array(true, $label . ': ' . $form['full_name'] . ' imported (' . count($form) . ' fields' . ($notes ? '; ' . implode(' ', $notes) : '') . ')', $e['id']);
}

// ---------- Export ----------

/** All employees (as listed) as CSV rows for Excel. */
function emp_export_csv($list)
{
    $cols = array('Folder', 'Status', 'Username', 'Login active', 'Employee ID', 'Date of Joining', 'Department', 'Designation');
    $keys = array();
    foreach (emp_sections() as $letter => $sec) foreach ($sec[1] as $key => $f) {
        $keys[] = $key;
        $cols[] = $letter . '. ' . $f[0] . (preg_match('/^(present|perm)_(city|state|pin)$/', $key) ? ' (' . ($key[1] === 'r' ? 'present' : 'permanent') . ')' : '');
    }
    $cols = array_merge($cols, array('Documents', 'Submitted', 'Place', 'Verified by', 'Verified on'));
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $cols);
    $statuses = emp_statuses();
    foreach ($list as $e) {
        $f = emp_form($e);
        $row = array(emp_folder_name($e, $f), $statuses[$e['status']], $e['username'], empty($e['active']) ? 'No' : 'Yes',
                     $e['emp_code'], $e['doj'], $e['department'], $e['designation']);
        foreach ($keys as $k) $row[] = isset($f[$k]) ? $f[$k] : '';
        $row = array_merge($row, array(count($e['docs']), !empty($e['submitted']) ? date('Y-m-d', $e['submitted']) : '',
            isset($e['place']) ? $e['place'] : '', isset($e['verified_by']) ? $e['verified_by'] : '', !empty($e['verified']) ? date('Y-m-d', $e['verified']) : ''));
        foreach ($row as $i => $v) {
            $v = (string)$v;
            if (preg_match('/^[=+\-@\t\r]/', $v)) $v = "'" . $v; // no spreadsheet formulas
            if (preg_match('/^\d{11,}$/', $v)) $v = "'" . $v;    // keep long numbers (Aadhaar, account) exact in Excel
            $row[$i] = $v;
        }
        fputcsv($out, $row);
    }
    fclose($out);
}

/** Sends a file download with a safe file name. */
function send_download($name, $content, $type = 'application/octet-stream')
{
    $safe = preg_replace('/[^A-Za-z0-9 ()._-]/', '_', $name);
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;
}
