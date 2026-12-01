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
            'cairn_induction' => array('Cairn Induction Completed', 'select', 0, $yn),
            'cairn_card' => array('Cairn Access Card No.', 'text', 0),
            'pcc' => array('Police Clearance Certificate (PCC) Available', 'select', 0, $yn),
        )),
    );
}

/** Section I checklist: type => array(label, required) */
function emp_doc_types()
{
    return array(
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
        'cairn' => array('Cairn Induction Documents', 0),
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
                case 'aadhaar': $ok = (bool)preg_match('/^\d{12}$/', $v); break;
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
    return $missing;
}

// ---------- Documents ----------

function emp_dir($e) { return EMP_DOC_DIR . '/' . $e['id']; }

/** Validates and stores one uploaded document, encrypted. Returns '' on success or an error message. */
function emp_add_doc($e, $type, $file)
{
    $types = emp_doc_types();
    if (!isset($types[$type])) return 'Unknown document type.';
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
    if (!is_dir(emp_dir($e))) mkdir(emp_dir($e), 0755, true);
    if (file_put_contents(emp_dir($e) . '/' . $doc['id'] . '.bin', emp_encrypt($data), LOCK_EX) === false) return 'Could not save the file, please try again.';
    emp_update($e['id'], function ($r) use ($doc) {
        $r['docs'][] = $doc;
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
        $seen[$d['type']] = isset($seen[$d['type']]) ? $seen[$d['type']] + 1 : 1;
        $label = preg_replace('/[^A-Za-z0-9 ()-]+/', '', str_replace('/', '-', $types[$d['type']][0]));
        $names[$d['id']] = $label . ($seen[$d['type']] > 1 ? ' ' . $seen[$d['type']] : '') . '.' . $d['ext'];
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
        $html .= '<tr><td class="l">' . h($t[0]) . '</td><td>' . (empty($have[$type]) ? '&mdash;' : 'Yes (' . $have[$type] . ' file' . ($have[$type] > 1 ? 's' : '') . ')') . '</td></tr>';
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
