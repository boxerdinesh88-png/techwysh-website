<?php
// Employee portal: sign in with the login HR created, fill the master form, upload documents, submit.
require dirname(__DIR__) . '/inc/session.php';
require dirname(__DIR__) . '/inc/employees.php';
secure_session_start('tw_emp');

const EMP_IDLE = 3600; // a long form: allow an hour without activity

function back($step, $msg = '', $type = 'ok')
{
    if ($msg !== '') $_SESSION['flash'] = array($type, $msg);
    header('Location: index.php?step=' . urlencode($step));
    exit;
}

// ---------- Who is signed in ----------
$me = null;
if (!empty($_SESSION['emp']) && isset($_SESSION['last']) && time() - $_SESSION['last'] < EMP_IDLE) {
    $me = emp_find($_SESSION['emp']);
    if ($me && empty($me['active'])) $me = null; // HR disabled the account
    if ($me && (!isset($_SESSION['pw']) || !hash_equals(pw_fingerprint($me['hash']), $_SESSION['pw']))) $me = null; // password changed by HR
}
if (!$me && !empty($_SESSION['emp'])) {
    $_SESSION = array('csrf' => $_SESSION['csrf'], 'flash' => array('err', 'You were signed out. Please sign in again.'));
}
if ($me) $_SESSION['last'] = time();

$login_error = '';
if (!$me && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (rate_limited('emp_login', 6, 900, false)) {
        $login_error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $u = emp_find_user(strtolower(field('user', 40)));
        if ($u && password_verify(isset($_POST['pass']) ? (string)$_POST['pass'] : '', $u['hash'])) {
            if (empty($u['active'])) {
                $login_error = 'Your account is disabled. Please contact HR.';
            } else {
                clear_rate_limit('emp_login');
                session_regenerate_id(true);
                $_SESSION['emp'] = $u['id'];
                $_SESSION['pw'] = pw_fingerprint($u['hash']);
                $_SESSION['last'] = time();
                $_SESSION['csrf'] = new_id() . new_id();
                emp_update($u['id'], function ($r) { $r['last_login'] = time(); return $r; });
                back('form');
            }
        } else {
            rate_limited('emp_login', 6, 900, true);
            sleep(1);
            $login_error = 'Incorrect username or password.';
        }
    }
}

if (!$me) {
    $flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null; unset($_SESSION['flash']);
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Employee Portal | Techwysh Energy</title>
<link rel="icon" type="image/png" href="../favicon.png"><link rel="stylesheet" href="../fonts/font-awesome/css/font-awesome.min.css">
<link rel="stylesheet" href="../admin/admin.css"></head>
<body class="auth">
<main class="auth-card">
    <img src="../images/logo.png" alt="Techwysh Energy" class="auth-logo">
    <h1>Employee Portal</h1>
    <p class="muted">Sign in with the username and password given to you by HR to fill your Personnel Information Form.</p>
    <?php if ($flash): ?><div class="note note-<?= h($flash[0]) ?>"><?= h($flash[1]) ?></div><?php endif; ?>
    <?php if ($login_error): ?><div class="note note-err" role="alert"><?= h($login_error) ?></div><?php endif; ?>
    <form method="post" action="index.php">
        <?= csrf_field() ?>
        <label>Username<input name="user" required maxlength="40" autocomplete="username" autofocus value="<?= h(field('user', 40)) ?>"></label>
        <label>Password<input type="password" name="pass" required autocomplete="current-password"></label>
        <button class="btn btn-primary btn-block" type="submit"><i class="fa fa-lock"></i> Sign in</button>
    </form>
    <p class="auth-help"><i class="fa fa-shield"></i> Your details and documents are encrypted and visible only to Techwysh HR.</p>
    <a class="auth-back" href="../index.html"><i class="fa fa-arrow-left"></i> Back to website</a>
</main>
<script src="../admin/admin.js"></script>
</body></html><?php
    exit;
}

// ---------- Signed in ----------
$locked = in_array($me['status'], array('submitted', 'verified'), true);

if (isset($_GET['download']) && $_GET['download'] === 'form') {
    send_download('Master Form - ' . emp_folder_name($me) . '.docx', emp_master_docx($me), EMP_DOCX_TYPE);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = field('action', 20);
    if ($action === 'logout') {
        $_SESSION = array();
        session_destroy();
        header('Location: index.php');
        exit;
    }
    // after submitting, only documents HR has asked for can still be uploaded
    if ($locked && !($action === 'upload_doc' && field('req', 20) !== '')) {
        back('done', 'Your form is already submitted. Contact HR if something needs to change.', 'err');
    }

    switch ($action) {
        case 'save_form':
            $form = emp_form_from_post();
            $errors = emp_validate($form, false);
            emp_update($me['id'], function ($r) use ($form, $errors) {
                // save what is valid so nothing typed is lost; invalid answers are kept only on screen
                $keep = emp_form($r);
                foreach ($form as $k => $v) if (!isset($errors[$k])) $keep[$k] = $v;
                $r['form'] = emp_pack_form($keep);
                if ($r['status'] === 'pending') $r['status'] = 'draft';
                $r['updated'] = time();
                return $r;
            });
            if ($errors) {
                $_SESSION['form_input'] = $form;
                $_SESSION['form_errors'] = $errors;
                back('form', 'Some answers need correcting. Everything else was saved.', 'err');
            }
            back(isset($_POST['next']) ? 'docs' : 'form', 'Your details were saved.');

        case 'upload_doc':
            $added = null;
            $err = emp_add_doc($me, field('type', 20), isset($_FILES['file']) ? $_FILES['file'] : null, field('req', 20), $added);
            if ($err !== '') back($locked ? 'done' : 'docs', $err, 'err');
            if ($added['type'] === 'aadhaar') { // compare the card's QR with the form
                $scan = emp_aadhaar_scan_save($me['id'], $added['id'], field('aadhaar_qr', 20000), field('qr_support', 1) === '1');
                $check = emp_aadhaar_result(emp_find($me['id']), emp_form($me));
                if ($check['status'] === 'match') back('docs', 'Aadhaar uploaded and checked: your details match the card.');
                if ($check['status'] === 'mismatch') back('docs', 'Aadhaar uploaded, but some details do not match the card: '
                    . implode(' ', $check['issues']) . ' Please correct them in "Your details".', 'err');
                if ($scan === 'unreadable') back('docs', 'Aadhaar uploaded, but its QR code could not be read. For an automatic check, add a clear photo of the side with the QR code. Otherwise HR will check it.', 'err');
                back('docs', 'Aadhaar uploaded. HR will check it against your details (automatic checking works in Chrome on Android phones).');
            }
            back($locked ? 'done' : 'docs', 'Document uploaded. Thank you!');

        case 'delete_doc':
            back('docs', emp_remove_doc($me, field('doc', 20)) ? 'Document removed.' : 'Document not found.');

        case 'submit':
            $place = field('place', 80);
            if (emp_missing($me, emp_form($me))) back('submit', 'Please complete the missing items first.', 'err');
            if ($place === '' || empty($_POST['agree'])) back('submit', 'Please enter the place and accept the declaration.', 'err');
            emp_update($me['id'], function ($r) use ($place) {
                $r['status'] = 'submitted';
                $r['submitted'] = time();
                $r['place'] = $place;
                $r['updated'] = time();
                return $r;
            });
            back('done', 'Thank you! Your form has been submitted to HR.');
    }
    back('form');
}

$form = emp_form($me);
$errors = array();
if (isset($_SESSION['form_input'])) { $form = array_merge($form, $_SESSION['form_input']); $errors = $_SESSION['form_errors']; }
unset($_SESSION['form_input'], $_SESSION['form_errors']);
$aadhaar = emp_aadhaar_result($me, emp_form($me));
foreach ($aadhaar['issues'] + $aadhaar['warnings'] as $k => $msg) if (!isset($errors[$k])) $errors[$k] = $msg;
$flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null; unset($_SESSION['flash']);
$missing = emp_missing($me, emp_form($me));
$steps = array('form' => 'Your details', 'docs' => 'Documents', 'submit' => 'Review & submit');
$step = $locked ? 'done' : (isset($_GET['step']) && isset($steps[$_GET['step']]) ? $_GET['step'] : 'form');
$details_done = !emp_validate(emp_form($me), true);
$doc_types = emp_doc_types();
$requests = !empty($me['requests']) ? array_reverse($me['requests']) : array();
$open_requests = emp_open_requests($me);
$hr_asked = array(); // checklist documents HR made required for this person (newest request wins)
foreach ($requests as $r) if ($r['type'] !== 'other' && !isset($hr_asked[$r['type']])) $hr_asked[$r['type']] = $r;
// on the documents step those show inside the checklist; the card lists the rest
$card_reqs = $locked ? $requests : array_values(array_filter($requests, function ($r) { return $r['type'] === 'other'; }));
$card_open = count(array_filter($card_reqs, function ($r) { return $r['status'] === 'open'; }));
$have = array();
foreach ($me['docs'] as $d) $have[$d['type']][] = $d;
$docs_done = true;
foreach ($doc_types as $t => $dt) if ($dt[1] && empty($have[$t])) $docs_done = false;

function input_for($key, $f, $value, $error)
{
    $attr = ' name="' . $key . '" id="f-' . $key . '"' . ($error ? ' aria-invalid="true"' : '');
    $hint = array('aadhaar' => ' inputmode="numeric" maxlength="14" placeholder="12 digits"', 'pan' => ' maxlength="10" placeholder="ABCDE1234F" class="upper"',
                  'ifsc' => ' maxlength="11" placeholder="e.g. SBIN0001234" class="upper"', 'account' => ' inputmode="numeric" maxlength="20"',
                  'pin' => ' inputmode="numeric" maxlength="6"');
    switch ($f[1]) {
        case 'textarea': $in = '<textarea' . $attr . ' rows="3" maxlength="500">' . h($value) . '</textarea>'; break;
        case 'select':
            $in = '<select' . $attr . '><option value="">Select</option>';
            foreach ($f[3] as $o) $in .= '<option' . ($value === $o ? ' selected' : '') . '>' . h($o) . '</option>';
            $in .= '</select>';
            break;
        case 'date': $in = '<input type="date"' . $attr . ' max="' . date('Y-m-d') . '" value="' . h($value) . '">'; break;
        case 'year': // type it, or pick from the year calendar (admin/admin.js); same range emp_validate() accepts
            $in = '<span class="year-field"><input type="text"' . $attr . ' inputmode="numeric" maxlength="4" placeholder="YYYY" autocomplete="off"'
                . ' data-year-picker data-min="1950" data-max="' . date('Y') . '" value="' . h($value) . '">'
                . '<i class="fa fa-calendar" aria-hidden="true"></i></span>';
            break;
        case 'email': $in = '<input type="email"' . $attr . ' maxlength="120" value="' . h($value) . '" autocomplete="email">'; break;
        case 'mobile': $in = '<input type="tel"' . $attr . ' maxlength="16" value="' . h($value) . '">'; break;
        default: $in = '<input type="text"' . $attr . ' maxlength="120" value="' . h($value) . '"' . (isset($hint[$f[1]]) ? $hint[$f[1]] : '') . '>';
    }
    return '<label class="fld' . ($f[1] === 'textarea' ? ' fld-wide' : '') . ($error ? ' has-error' : '') . '"><span>' . h($f[0])
        . ($f[2] ? ' <b class="req">*</b>' : '') . '</span>' . $in . ($error ? '<em>' . h($error) . '</em>' : '') . '</label>';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Personnel Information Form | Techwysh Energy</title>
<link rel="icon" type="image/png" href="../favicon.png"><link rel="stylesheet" href="../fonts/font-awesome/css/font-awesome.min.css">
<link rel="stylesheet" href="../admin/admin.css"></head>
<body class="portal-body">
<header class="portal-top">
    <div class="portal-wrap">
        <img src="../images/logo.png" alt="Techwysh Energy" class="portal-logo">
        <span class="portal-title">Employee Portal</span>
        <span class="who"><i class="fa fa-user"></i> <?= h(emp_name($me, $form)) ?></span>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="logout">
            <button class="btn btn-light btn-sm" type="submit"><i class="fa fa-sign-out"></i> Sign out</button></form>
    </div>
</header>

<main class="portal-wrap portal">
    <div class="portal-head">
        <h1>Employee Personnel Information Form</h1>
        <p class="muted">
            <?php if ($me['emp_code'] !== ''): ?>Employee ID <b><?= h($me['emp_code']) ?></b> &middot; <?php endif; ?>
            <?= h(trim($me['designation'] . ($me['department'] !== '' ? ', ' . $me['department'] : ''), ', ')) ?>
        </p>
    </div>

<?php if ($flash): ?>
    <div class="note note-<?= h($flash[0]) ?>" role="status"><?= h($flash[1]) ?></div>
<?php endif; ?>
<?php if ($open_requests && $step !== 'docs' && $step !== 'done'): ?>
    <div class="note note-warn"><i class="fa fa-bell"></i> HR has requested <?= count($open_requests) ?> document<?= count($open_requests) > 1 ? 's' : '' ?>.
        <a href="index.php?step=docs">Upload now</a></div>
<?php endif; ?>
<?php ob_start(); if ($card_reqs): ?>
    <section class="card req-card">
        <div class="card-head"><h2><i class="fa fa-bell"></i> Requested by HR</h2>
            <?php if ($card_open): ?><span class="pill pill-submitted"><?= $card_open ?> pending</span><?php endif; ?></div>
        <ul class="doc-list">
        <?php foreach ($card_reqs as $r): ?>
            <li class="<?= $r['status'] === 'done' ? 'is-done' : '' ?>">
                <div class="doc-name">
                    <i class="fa <?= $r['status'] === 'done' ? 'fa-check-circle' : 'fa-circle-o' ?>" aria-hidden="true"></i>
                    <div><strong><?= h(emp_request_label($r)) ?></strong>
                        <?= $r['status'] === 'done' ? '<span class="pill pill-verified">Received</span>' : '<span class="pill pill-new">Requested ' . fmt_date($r['created']) . '</span>' ?>
                        <?php if ($r['note'] !== ''): ?><p class="req-note"><?= h($r['note']) ?></p><?php endif; ?>
                    </div>
                </div>
                <?php if ($r['status'] === 'open'): ?>
                <form method="post" action="index.php?step=<?= $locked ? 'done' : 'docs' ?>" enctype="multipart/form-data" class="doc-upload"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_doc"><input type="hidden" name="req" value="<?= h($r['id']) ?>">
                    <label class="btn btn-primary btn-sm file-btn"><i class="fa fa-upload"></i> Upload
                        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" data-autosubmit></label>
                    <noscript><button type="submit" class="btn btn-sm btn-primary">Send</button></noscript>
                </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>
<?php endif; $req_card = ob_get_clean(); if ($step === 'done') echo $req_card; ?>

<?php if ($step === 'done'): ?>
    <section class="card done-card">
        <i class="fa fa-check-circle done-icon" aria-hidden="true"></i>
        <h2><?= $me['status'] === 'verified' ? 'Your form has been verified by HR' : 'Your form has been submitted' ?></h2>
        <p class="muted">Submitted on <?= fmt_date($me['submitted']) ?> with <?= count($me['docs']) ?> document<?= count($me['docs']) === 1 ? '' : 's' ?>.
            The form is now locked. If anything needs to change, please contact HR.</p>
        <a class="btn btn-primary" href="index.php?download=form"><i class="fa fa-file-word-o"></i> Download my form (Word)</a>
    </section>
<?php else: ?>
    <nav class="stepper" aria-label="Form steps">
        <?php $n = 0; foreach ($steps as $k => $label): $n++; $done = ($k === 'form' && $details_done) || ($k === 'docs' && $docs_done); ?>
        <a href="index.php?step=<?= $k ?>" class="<?= $k === $step ? 'is-active' : '' ?><?= $done ? ' is-done' : '' ?>"<?= $k === $step ? ' aria-current="step"' : '' ?>>
            <span class="step-n"><?= $done ? '<i class="fa fa-check"></i>' : $n ?></span> <?= h($label) ?></a>
        <?php endforeach; ?>
    </nav>

<?php if ($step === 'form'): ?>
    <form method="post" action="index.php?step=form" class="emp-form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="save_form">
        <p class="muted small">Fields marked <b class="req">*</b> are required before you can submit. You can save and come back any time.</p>
        <?php foreach (emp_sections() as $letter => $sec): ?>
        <section class="card">
            <div class="card-head"><h2><span class="sec-letter"><?= $letter ?></span> <?= h($sec[0]) ?></h2></div>
            <?php if ($letter === 'A' && ($me['emp_code'] !== '' || $me['doj'] !== '')): ?>
            <div class="office-row">
                <div><span>Employee ID</span><b><?= h($me['emp_code'] ?: '-') ?></b></div>
                <div><span>Date of Joining</span><b><?= $me['doj'] ? h(date('d M Y', strtotime($me['doj']))) : '-' ?></b></div>
                <div><span>Department</span><b><?= h($me['department'] ?: '-') ?></b></div>
                <div><span>Designation</span><b><?= h($me['designation'] ?: '-') ?></b></div>
            </div>
            <?php endif; ?>
            <div class="fld-grid">
            <?php foreach ($sec[1] as $key => $f): ?>
                <?php if ($key === 'perm_address'): ?><label class="check fld-wide"><input type="checkbox" data-same-address> Permanent address is the same as present address</label><?php endif; ?>
                <?= input_for($key, $f, isset($form[$key]) ? $form[$key] : ($key === 'nationality' ? 'Indian' : ''), isset($errors[$key]) ? $errors[$key] : '') ?>
            <?php endforeach; ?>
            </div>
        </section>
        <?php endforeach; ?>
        <div class="form-actions">
            <button class="btn btn-light" type="submit" name="stay" value="1"><i class="fa fa-floppy-o"></i> Save draft</button>
            <button class="btn btn-primary" type="submit" name="next" value="1">Save &amp; continue to documents <i class="fa fa-arrow-right"></i></button>
        </div>
    </form>

<?php elseif ($step === 'docs'): ?>
    <?= $req_card ?>
    <section class="card">
        <div class="card-head"><h2><span class="sec-letter">I</span> Document checklist</h2></div>
        <p class="muted small">Upload a clear scan or photo of each document: PDF, JPG or PNG, up to <?= EMP_DOC_MAX / 1048576 ?> MB each. You can add more than one file for a document (for example, several certificates).</p>
        <ul class="doc-list">
        <?php foreach ($doc_types as $type => $t): if (!empty($t[2])) continue; ?>
            <li class="<?= !empty($have[$type]) ? 'is-done' : '' ?>">
                <div class="doc-name">
                    <i class="fa <?= !empty($have[$type]) ? 'fa-check-circle' : 'fa-circle-o' ?>" aria-hidden="true"></i>
                    <div><strong><?= h($t[0]) ?></strong> <?= $t[1] ? '<span class="pill pill-new">Required</span>' : (isset($hr_asked[$type]) ? '<span class="pill pill-new">Required by HR</span>' : '<span class="pill pill-rejected">If applicable</span>') ?>
                        <?php if (isset($hr_asked[$type]) && $hr_asked[$type]['note'] !== ''): ?><p class="req-note"><?= h($hr_asked[$type]['note']) ?></p><?php endif; ?>
                        <?php if ($type === 'aadhaar'): ?>
                        <p class="aadhaar-check is-<?= h($aadhaar['status']) ?>"><?php
                            $msg = array('none' => '<i class="fa fa-qrcode"></i> Upload a photo of the side with the QR code: your name, date of birth and Aadhaar number are checked against it automatically.',
                                'match' => '<i class="fa fa-check-circle"></i> Checked with the card&rsquo;s QR code: your details match.',
                                'mismatch' => '<i class="fa fa-exclamation-triangle"></i> Does not match the card: ' . h(implode(' ', $aadhaar['issues'])) . ' <a href="index.php?step=form">Correct your details</a>',
                                'unreadable' => '<i class="fa fa-exclamation-circle"></i> The QR code could not be read. Add a clear, straight photo of the side with the QR code, or HR will check it.',
                                'unsupported' => '<i class="fa fa-info-circle"></i> Uploaded. HR will check it (automatic checking works in Chrome on Android phones).');
                            echo $msg[$aadhaar['status']]; ?></p>
                        <?php endif; ?>
                        <?php if (!empty($have[$type])): ?><ul class="doc-files">
                            <?php foreach ($have[$type] as $d): ?>
                            <li><i class="fa <?= $d['ext'] === 'pdf' ? 'fa-file-pdf-o' : 'fa-file-image-o' ?>"></i> <?= h($d['name']) ?> <span class="muted">(<?= max(1, round($d['size'] / 1024)) ?> KB)</span>
                                <form method="post" action="index.php?step=docs" class="inline" data-confirm="Remove this file?"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_doc"><input type="hidden" name="doc" value="<?= h($d['id']) ?>">
                                    <button type="submit" class="link-btn danger-link">Remove</button></form></li>
                            <?php endforeach; ?></ul><?php endif; ?>
                    </div>
                </div>
                <form method="post" action="index.php?step=docs" enctype="multipart/form-data" class="doc-upload"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_doc"><input type="hidden" name="type" value="<?= $type ?>">
                    <?php if ($type === 'aadhaar'): ?><input type="hidden" name="aadhaar_qr" value=""><input type="hidden" name="qr_support" value=""><?php endif; ?>
                    <label class="btn btn-light btn-sm file-btn"><i class="fa fa-upload"></i> <span><?= !empty($have[$type]) ? 'Add another' : 'Upload' ?></span>
                        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" <?= $type === 'aadhaar' ? 'data-aadhaar-scan' : 'data-autosubmit' ?>></label>
                    <noscript><button type="submit" class="btn btn-sm btn-primary">Send</button></noscript>
                </form>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>
    <div class="form-actions">
        <a class="btn btn-light" href="index.php?step=form"><i class="fa fa-arrow-left"></i> Back to details</a>
        <a class="btn btn-primary" href="index.php?step=submit">Review &amp; submit <i class="fa fa-arrow-right"></i></a>
    </div>

<?php else: ?>
    <section class="card">
        <div class="card-head"><h2>Review &amp; submit</h2></div>
        <?php if ($missing): ?>
        <div class="note note-err"><b>Before you can submit, please complete:</b>
            <ul class="missing"><?php foreach ($missing as $m): ?><li><?= h($m) ?></li><?php endforeach; ?></ul>
            <a href="index.php?step=form">Go to your details</a> &middot; <a href="index.php?step=docs">Go to documents</a></div>
        <?php else: ?>
        <div class="note note-ok">All required details and documents are complete.</div>
        <?php endif; ?>
        <div class="declaration">
            <h3>Employee declaration</h3>
            <p>I hereby declare that the information furnished above is true, complete, and correct to the best of my knowledge. I understand that any false information or suppression of facts may lead to disciplinary action, including termination of employment, in accordance with company policy and applicable laws.</p>
            <p>I also undertake to inform the Company immediately of any change in the above information.</p>
        </div>
        <form method="post" action="index.php?step=submit" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="submit">
            <div class="row-2">
                <label>Name<input value="<?= h(emp_name($me, $form)) ?>" disabled></label>
                <label>Place *<input name="place" required maxlength="80" placeholder="e.g. Barmer"></label>
            </div>
            <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to the declaration above. Today's date (<?= date('d M Y') ?>) will be recorded as my signature date.</label>
            <p class="muted small">After submitting, the form is locked and sent to HR.</p>
            <button class="btn btn-primary" type="submit"<?= $missing ? ' disabled' : '' ?>><i class="fa fa-paper-plane"></i> Submit form to HR</button>
        </form>
    </section>
<?php endif; ?>
<?php endif; ?>
</main>
<script src="../admin/admin.js"></script>
</body></html>
