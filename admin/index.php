<?php
// Techwysh admin dashboard: applications, contact messages, job posts, blog posts, employee master forms, users.
// The owner account is created on the first visit; the owner can add users and choose which sections each one sees.
require dirname(__DIR__) . '/inc/session.php';
require dirname(__DIR__) . '/inc/employees.php';
require dirname(__DIR__) . '/inc/admins.php';
secure_session_start('tw_admin');

const IDLE_LIMIT = 1800; // sign out after 30 minutes without activity
$APP_STATUS = array('new' => 'New', 'reviewed' => 'Reviewed', 'shortlisted' => 'Shortlisted', 'rejected' => 'Rejected');
$MSG_STATUS = array('new' => 'New', 'replied' => 'Replied');

function go($view, $msg = '', $type = 'ok', $extra = '')
{
    if ($msg !== '') $_SESSION['flash'] = array($type, $msg);
    header('Location: index.php?view=' . urlencode($view) . $extra);
    exit;
}
function post_id() { return field('id', 40); }
function delete_blog_image($path)
{
    if (preg_match('#^uploads/blog/[a-f0-9]+\.(jpg|png|webp)$#', $path) && is_file(SITE_DIR . '/' . $path)) unlink(SITE_DIR . '/' . $path);
}

// ---------- Sign-in state ----------
$config = store('config');
$me = null;
if (!empty($_SESSION['admin']) && isset($_SESSION['last'], $_SESSION['uid'], $_SESSION['pw']) && time() - $_SESSION['last'] < IDLE_LIMIT) {
    $me = admin_find($_SESSION['uid'], $config);
    // a disabled or deleted user, or a changed password, ends the session
    if (!$me || empty($me['active']) || !hash_equals(pw_fingerprint($me['hash']), $_SESSION['pw'])) $me = null;
}
$signed_in = $me !== null;
if (!empty($_SESSION['admin']) && !$signed_in) {
    $_SESSION = array('csrf' => $_SESSION['csrf'], 'flash' => array('err', 'You were signed out. Please sign in again.'));
}
if ($signed_in) $_SESSION['last'] = time();
$auth_error = '';

if (!$signed_in && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = field('action', 20);
    if ($action === 'setup' && empty($config['hash'])) {
        $user = field('user', 40);
        $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
        if (!preg_match('/^[A-Za-z0-9._@-]{3,40}$/', $user)) $auth_error = 'Username: 3-40 letters, numbers or . _ @ -';
        elseif (strlen($pass) < 10) $auth_error = 'Password must be at least 10 characters.';
        elseif ($pass !== (isset($_POST['pass2']) ? $_POST['pass2'] : '')) $auth_error = 'The two passwords do not match.';
        else {
            $created = false;
            store('config', function ($c) use ($user, $pass, &$created) {
                if (!empty($c['hash'])) return $c; // someone finished setup a moment earlier
                $created = true;
                return array('user' => $user, 'hash' => password_hash($pass, PASSWORD_DEFAULT));
            });
            if ($created) {
                session_regenerate_id(true);
                $_SESSION['admin'] = true; $_SESSION['last'] = time(); $_SESSION['uid'] = 'owner';
                $_SESSION['pw'] = pw_fingerprint(store('config')['hash']);
                go('overview', 'Admin account created. Welcome!');
            }
            $config = store('config');
        }
    } elseif ($action === 'login' && !empty($config['hash'])) {
        if (rate_limited('login', 5, 900, false)) {
            $auth_error = 'Too many failed attempts. Please wait 15 minutes and try again.';
        } elseif ($u = admin_check_login($config, field('user', 40), isset($_POST['pass']) ? (string)$_POST['pass'] : '')) {
            clear_rate_limit('login');
            session_regenerate_id(true);
            $_SESSION['admin'] = true; $_SESSION['last'] = time(); $_SESSION['uid'] = $u['id']; $_SESSION['pw'] = pw_fingerprint($u['hash']);
            $_SESSION['csrf'] = new_id() . new_id();
            go('overview');
        } else {
            rate_limited('login', 5, 900, true);
            sleep(1);
            $auth_error = 'Incorrect username or password.';
        }
    }
}

if (!$signed_in) {
    $setup = empty($config['hash']);
    $flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null; unset($_SESSION['flash']);
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title><?= $setup ? 'Set up admin' : 'Admin sign in' ?> | Techwysh Energy</title>
<link rel="icon" type="image/png" href="../favicon.png"><link rel="stylesheet" href="../fonts/font-awesome/css/font-awesome.min.css">
<link rel="stylesheet" href="admin.css"></head>
<body class="auth">
<main class="auth-card">
    <img src="../images/logo.png" alt="Techwysh Energy" class="auth-logo">
    <h1><?= $setup ? 'Create your admin account' : 'Admin sign in' ?></h1>
    <p class="muted"><?= $setup ? 'This runs once. Choose a username and a strong password (10+ characters).' : 'Sign in to manage applications, messages, jobs and blog posts.' ?></p>
    <?php if ($flash): ?><div class="note note-<?= h($flash[0]) ?>"><?= h($flash[1]) ?></div><?php endif; ?>
    <?php if ($auth_error): ?><div class="note note-err" role="alert"><?= h($auth_error) ?></div><?php endif; ?>
    <form method="post" action="index.php" autocomplete="on">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $setup ? 'setup' : 'login' ?>">
        <label>Username<input name="user" required maxlength="40" autocomplete="username" autofocus value="<?= h(field('user', 40)) ?>"></label>
        <label>Password<input type="password" name="pass" required autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>"<?= $setup ? ' minlength="10"' : '' ?>></label>
        <?php if ($setup): ?><label>Confirm password<input type="password" name="pass2" required minlength="10" autocomplete="new-password"></label><?php endif; ?>
        <button class="btn btn-primary btn-block" type="submit"><i class="fa fa-lock"></i> <?= $setup ? 'Create account' : 'Sign in' ?></button>
    </form>
    <a class="auth-back" href="../index.html"><i class="fa fa-arrow-left"></i> Back to website</a>
</main>
<script src="admin.js"></script>
</body></html><?php
    exit;
}

/** Stops the request when the signed-in user has no access to $section ('' = anyone, 'owner' = owner only). */
function need($me, $section)
{
    if ($section === '' || ($section === 'owner' ? !empty($me['owner']) : admin_can($me, $section))) return;
    http_response_code(403);
    exit('You do not have access to this. Ask the owner to give you access.');
}

// ---------- Signed in: file downloads ----------
if (isset($_GET['download'])) {
    need($me, 'applications');
    $app = find_by_id(store('applications'), (string)$_GET['download']);
    if (!$app || !preg_match('/^[a-f0-9]+\.(pdf|docx?)$/', $app['file']) || !is_file(RESUME_DIR . '/' . $app['file'])) {
        http_response_code(404); exit('File not found.');
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $app['file_name']) . '"');
    header('Content-Length: ' . filesize(RESUME_DIR . '/' . $app['file']));
    readfile(RESUME_DIR . '/' . $app['file']);
    exit;
}
if (isset($_GET['export']) && in_array($_GET['export'], array('applications', 'messages'), true)) {
    need($me, $_GET['export']);
    $kind = $_GET['export'];
    $cols = $kind === 'applications'
        ? array('created' => 'Received', 'name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'position' => 'Position',
                'experience' => 'Experience', 'location' => 'Location', 'status' => 'Status', 'message' => 'Cover note')
        : array('created' => 'Received', 'name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'status' => 'Status', 'subject' => 'Subject', 'message' => 'Message');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="techwysh-' . $kind . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // lets Excel open UTF-8 correctly
    fputcsv($out, array_values($cols));
    foreach (store($kind) as $row) {
        $line = array();
        foreach ($cols as $k => $label) {
            $v = $k === 'created' ? date('Y-m-d H:i', $row[$k]) : (isset($row[$k]) ? $row[$k] : '');
            if (preg_match('/^[=+\-@\t\r]/', $v)) $v = "'" . $v; // stop spreadsheet formula injection
            $line[] = $v;
        }
        fputcsv($out, $line);
    }
    exit;
}
if (isset($_GET['export']) && $_GET['export'] === 'employees') {
    need($me, 'employees');
    $q = isset($_GET['q']) ? strtolower(trim((string)$_GET['q'])) : '';
    $sf = isset($_GET['status']) ? (string)$_GET['status'] : '';
    $list = array();
    foreach (emp_all() as $e) {
        if ($sf !== '' && $e['status'] !== $sf) continue;
        if ($q !== '' && strpos(emp_search_text($e, emp_form($e)), $q) === false) continue;
        $list[] = $e;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="techwysh-employees-' . date('Y-m-d') . '.csv"');
    emp_export_csv($list);
    exit;
}
if (isset($_GET['emp']) && (isset($_GET['doc']) || isset($_GET['get']))) {
    need($me, 'employees');
    $emp = emp_find((string)$_GET['emp']);
    if (!$emp) { http_response_code(404); exit('Employee not found.'); }
    try {
        if (isset($_GET['doc'])) {
            $names = emp_doc_filenames($emp);
            foreach ($emp['docs'] as $d) {
                if ($d['id'] === $_GET['doc']) send_download(emp_folder_name($emp) . ' - ' . $names[$d['id']], emp_read_doc($emp, $d));
            }
            http_response_code(404); exit('File not found.');
        }
        if ($_GET['get'] === 'form') send_download('Master Form - ' . emp_folder_name($emp) . '.docx', emp_master_docx($emp), EMP_DOCX_TYPE);
        if ($_GET['get'] === 'print') { header('Content-Type: text/html; charset=utf-8'); echo emp_master_doc($emp); exit; }
        if ($_GET['get'] === 'zip') {
            $tmp = emp_build_zip($emp);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . emp_folder_name($emp) . '.zip"');
            header('Content-Length: ' . filesize($tmp));
            readfile($tmp);
            unlink($tmp);
            exit;
        }
    } catch (RuntimeException $ex) {
        go('employees', $ex->getMessage(), 'err', '&id=' . urlencode($emp['id']));
    }
    http_response_code(404); exit('Not found.');
}

// ---------- Signed in: actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = field('action', 30);
    need($me, admin_action_section($action));
    $id = post_id();
    switch ($action) {
        case 'logout':
            $_SESSION = array();
            session_destroy();
            header('Location: index.php');
            exit;

        case 'app_status':
            $status = field('status', 20);
            if (!isset($APP_STATUS[$status])) go('applications', 'Unknown status.', 'err');
            store('applications', function ($d) use ($id, $status) {
                foreach ($d as $i => $a) if ($a['id'] === $id) $d[$i]['status'] = $status;
                return $d;
            });
            go('applications', 'Status updated.', 'ok', isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '');

        case 'app_delete':
            $removed = null;
            store('applications', function ($d) use ($id, &$removed) {
                foreach ($d as $i => $a) if ($a['id'] === $id) { $removed = $a; unset($d[$i]); }
                return array_values($d);
            });
            if ($removed && preg_match('/^[a-f0-9]+\.(pdf|docx?)$/', $removed['file']) && is_file(RESUME_DIR . '/' . $removed['file'])) {
                unlink(RESUME_DIR . '/' . $removed['file']);
            }
            go('applications', $removed ? 'Application and CV deleted.' : 'Application not found.', $removed ? 'ok' : 'err');

        case 'msg_status':
            $status = field('status', 20);
            if (!isset($MSG_STATUS[$status])) go('messages', 'Unknown status.', 'err');
            store('messages', function ($d) use ($id, $status) {
                foreach ($d as $i => $m) if ($m['id'] === $id) $d[$i]['status'] = $status;
                return $d;
            });
            go('messages', 'Message updated.');

        case 'msg_delete':
            store('messages', function ($d) use ($id) {
                return array_values(array_filter($d, function ($m) use ($id) { return $m['id'] !== $id; }));
            });
            go('messages', 'Message deleted.');

        case 'job_save':
            $job = array('title' => field('title', 150), 'location' => field('location', 100), 'type' => field('type', 50),
                         'experience' => field('experience', 50), 'description' => field('description', 8000), 'open' => !empty($_POST['open']));
            if ($job['title'] === '' || $job['description'] === '') {
                $_SESSION['form'] = $job;
                go('jobs', 'Title and description are required.', 'err', $id ? '&edit=' . urlencode($id) : '');
            }
            store('jobs', function ($d) use ($job, $id) {
                foreach ($d as $i => $j) if ($id && $j['id'] === $id) { $d[$i] = $job + $j; return $d; }
                array_unshift($d, $job + array('id' => new_id(), 'created' => time()));
                return $d;
            });
            go('jobs', $id ? 'Job updated.' : 'Job published.');

        case 'job_toggle':
            store('jobs', function ($d) use ($id) {
                foreach ($d as $i => $j) if ($j['id'] === $id) $d[$i]['open'] = empty($j['open']);
                return $d;
            });
            go('jobs', 'Job status changed.');

        case 'job_delete':
            store('jobs', function ($d) use ($id) {
                return array_values(array_filter($d, function ($j) use ($id) { return $j['id'] !== $id; }));
            });
            go('jobs', 'Job deleted.');

        case 'post_save':
            $post = array('title' => field('title', 160), 'excerpt' => field('excerpt', 300), 'body' => field('body', 30000),
                          'published' => !empty($_POST['published']));
            $back = $id ? '&edit=' . urlencode($id) : '';
            if ($post['title'] === '' || $post['body'] === '') { $_SESSION['form'] = $post; go('blog', 'Title and article text are required.', 'err', $back); }
            $file = isset($_FILES['image']) ? $_FILES['image'] : null;
            $problem = upload_problem($file, IMAGE_MAX);
            $new_image = '';
            if ($problem !== '' && $problem !== 'none') { $_SESSION['form'] = $post; go('blog', $problem, 'err', $back); }
            if ($problem === '') {
                $new_image = save_blog_image($file);
                if ($new_image === '') { $_SESSION['form'] = $post; go('blog', 'Cover image must be a JPG, PNG or WebP picture.', 'err', $back); }
            }
            $remove_image = !empty($_POST['remove_image']);
            $old_image = '';
            store('posts', function ($d) use ($post, $id, $new_image, $remove_image, &$old_image) {
                $taken = array();
                foreach ($d as $p) if ($p['id'] !== $id) $taken[$p['slug']] = true;
                $base = slugify($post['title']); $slug = $base; $n = 2;
                while (isset($taken[$slug])) $slug = $base . '-' . $n++;
                $post['slug'] = $slug;
                foreach ($d as $i => $p) {
                    if ($id && $p['id'] === $id) {
                        $post['image'] = $p['image'];
                        if ($new_image !== '' || $remove_image) { $old_image = $p['image']; $post['image'] = $new_image; }
                        $d[$i] = $post + $p;
                        return $d;
                    }
                }
                array_unshift($d, $post + array('id' => new_id(), 'created' => time(), 'image' => $new_image));
                return $d;
            });
            delete_blog_image($old_image);
            go('blog', $id ? 'Post updated.' : ($post['published'] ? 'Post published.' : 'Draft saved.'));

        case 'post_delete':
            $image = '';
            store('posts', function ($d) use ($id, &$image) {
                foreach ($d as $i => $p) if ($p['id'] === $id) { $image = $p['image']; unset($d[$i]); }
                return array_values($d);
            });
            delete_blog_image($image);
            go('blog', 'Post deleted.');

        case 'emp_create':
            $new = array('name' => field('name', 100), 'username' => strtolower(field('username', 30)), 'emp_code' => field('emp_code', 30),
                         'department' => field('department', 80), 'designation' => field('designation', 80), 'doj' => field('doj', 10));
            $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
            // username made from the name (blank or unchanged): add a number if someone already has it
            if ($new['name'] !== '' && ($new['username'] === '' || $new['username'] === emp_username_base($new['name']))) {
                $new['username'] = emp_unique_username(emp_username_base($new['name']));
            }
            $err = '';
            if ($new['name'] === '') $err = 'Employee name is required.';
            elseif (!preg_match('/^[a-z0-9._-]{3,30}$/', $new['username'])) $err = 'Username: 3-30 lower-case letters, numbers or . _ -';
            elseif (strlen($pass) < 8) $err = 'Password must be at least 8 characters.';
            elseif ($new['doj'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $new['doj'])) $err = 'Date of joining is not valid.';
            if ($err) { $_SESSION['form'] = $new; go('employees', $err, 'err'); }
            $dupe = false;
            $reqs = emp_requests_from_post(); // documents ticked for this person, on top of the standard checklist
            store('employees', function ($d) use ($new, $pass, $reqs, &$dupe) {
                foreach ($d as $e) if ($e['username'] === $new['username']) { $dupe = true; return $d; }
                array_unshift($d, $new + array('id' => new_id(), 'hash' => password_hash($pass, PASSWORD_DEFAULT), 'active' => true,
                    'status' => 'pending', 'form' => '', 'docs' => array(), 'requests' => $reqs, 'created' => time(), 'updated' => time()));
                return $d;
            });
            if ($dupe) { $_SESSION['form'] = $new; go('employees', 'That username is already taken.', 'err'); }
            $_SESSION['new_login'] = array($new['name'], $new['username'], $pass); // shown once, then forgotten
            go('employees', 'Login created for ' . $new['name'] . ($reqs ? ', with ' . count($reqs) . ' document' . (count($reqs) > 1 ? 's' : '') . ' requested' : '') . '.');

        case 'emp_import':
            $f = isset($_FILES['files']) ? $_FILES['files'] : null;
            if (!$f || !is_array($f['name'])) go('employees', 'Choose one or more master form files.', 'err');
            $done = array(); $failed = array();
            foreach (array_slice(array_keys($f['name']), 0, 20) as $i) {
                $one = array('name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]);
                $r = emp_import_file($one);
                if ($r[0]) $done[] = array($r[1], $r[2]); else $failed[] = $r[1];
            }
            $_SESSION['import_report'] = array($done, $failed);
            go('employees', count($done) . ' imported' . ($failed ? ', ' . count($failed) . ' not imported' : '') . '.', $done ? 'ok' : 'err');

        case 'emp_doc_add':
            $emp = emp_find($id);
            if (!$emp) go('employees', 'Employee not found.', 'err');
            $added = null;
            $err = emp_add_doc($emp, field('type', 20), isset($_FILES['file']) ? $_FILES['file'] : null, '', $added);
            if ($err === '' && $added['type'] === 'aadhaar') {
                emp_aadhaar_scan_save($id, $added['id'], field('aadhaar_qr', 20000), field('qr_support', 1) === '1');
                go('employees', 'Aadhaar added. See the Aadhaar check below.', 'ok', '&id=' . urlencode($id) . '#aadhaar-check');
            }
            go('employees', $err !== '' ? $err : 'Document added.', $err !== '' ? 'err' : 'ok', '&id=' . urlencode($id));

        case 'emp_aadhaar_rescan':
            $emp = emp_find($id);
            $doc_id = field('doc', 20);
            $ok = false;
            if ($emp) foreach ($emp['docs'] as $d) if ($d['id'] === $doc_id && $d['type'] === 'aadhaar') $ok = true;
            if (!$ok) go('employees', 'Aadhaar file not found.', 'err', '&id=' . urlencode($id));
            $status = emp_aadhaar_scan_save($id, $doc_id, field('aadhaar_qr', 20000), field('qr_support', 1) === '1');
            go('employees', $status === 'read' ? 'Aadhaar QR read. See the result below.' : 'No Aadhaar QR code could be read from that file.',
               $status === 'read' ? 'ok' : 'err', '&id=' . urlencode($id) . '#aadhaar-check');

        case 'emp_req_add':
            $reqs = emp_requests_from_post();
            if (!$reqs) go('employees', 'Tick at least one document, or type a name under Other.', 'err', '&id=' . urlencode($id));
            $e = emp_update($id, function ($e) use ($reqs) { $e = emp_merge_requests($e, $reqs); $e['updated'] = time(); return $e; });
            $names = implode(', ', array_map('emp_request_label', $reqs));
            go('employees', $e ? 'Requested: ' . $names . '. ' . $e['name'] . ' will see it when they sign in'
                . (empty($e['active']) ? ' (their login is disabled: enable it below)' : '') . '.' : 'Employee not found.', $e ? 'ok' : 'err', '&id=' . urlencode($id));

        case 'emp_req_cancel':
            $rid = field('req', 20);
            emp_update($id, function ($e) use ($rid) {
                if (!empty($e['requests'])) {
                    $e['requests'] = array_values(array_filter($e['requests'], function ($r) use ($rid) { return $r['id'] !== $rid || $r['status'] !== 'open'; }));
                }
                return $e;
            });
            go('employees', 'Request cancelled.', 'ok', '&id=' . urlencode($id));

        case 'emp_doc_del':
            $emp = emp_find($id);
            $ok = $emp && emp_remove_doc($emp, field('doc', 20));
            go('employees', $ok ? 'Document removed.' : 'Document not found.', $ok ? 'ok' : 'err', '&id=' . urlencode($id));

        case 'emp_office':
            $office = array('name' => field('name', 100), 'emp_code' => field('emp_code', 30), 'department' => field('department', 80),
                            'designation' => field('designation', 80), 'doj' => field('doj', 10));
            if ($office['name'] === '' || ($office['doj'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $office['doj']))) {
                go('employees', 'Name is required and the date must be valid.', 'err', '&id=' . urlencode($id));
            }
            emp_update($id, function ($e) use ($office) { return $office + $e; });
            go('employees', 'Office details saved.', 'ok', '&id=' . urlencode($id));

        case 'emp_password':
            $new = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
            if (strlen($new) < 8) go('employees', 'The new password must be at least 8 characters.', 'err', '&id=' . urlencode($id));
            emp_update($id, function ($e) use ($new) { $e['hash'] = password_hash($new, PASSWORD_DEFAULT); return $e; });
            go('employees', 'Password changed. Share it with the employee privately.', 'ok', '&id=' . urlencode($id));

        case 'emp_toggle':
            $e = emp_update($id, function ($e) { $e['active'] = empty($e['active']); return $e; });
            go('employees', $e && $e['active'] ? 'Login enabled.' : 'Login disabled. The employee can no longer sign in.', 'ok', '&id=' . urlencode($id));

        case 'emp_reopen':
            emp_update($id, function ($e) { $e['status'] = 'draft'; unset($e['verified'], $e['verified_by']); return $e; });
            go('employees', 'Form reopened. The employee can edit and submit it again.', 'ok', '&id=' . urlencode($id));

        case 'emp_verify':
            $by = field('verified_by', 80);
            if ($by === '') go('employees', 'Enter who verified the documents.', 'err', '&id=' . urlencode($id));
            emp_update($id, function ($e) use ($by) { $e['status'] = 'verified'; $e['verified'] = time(); $e['verified_by'] = $by; return $e; });
            go('employees', 'Marked as verified.', 'ok', '&id=' . urlencode($id));

        case 'emp_delete':
            $emp = emp_find($id);
            if ($emp) {
                emp_delete_all_files($emp);
                store('employees', function ($d) use ($id) {
                    return array_values(array_filter($d, function ($e) use ($id) { return $e['id'] !== $id; }));
                });
            }
            go('employees', $emp ? 'Employee, form and documents deleted.' : 'Employee not found.', $emp ? 'ok' : 'err');

        case 'password':
            $cur = isset($_POST['current']) ? (string)$_POST['current'] : '';
            $new = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
            if (!password_verify($cur, $me['hash'])) go('settings', 'Your current password is not correct.', 'err');
            if (strlen($new) < 10) go('settings', 'The new password must be at least 10 characters.', 'err');
            if ($new !== (isset($_POST['pass2']) ? $_POST['pass2'] : '')) go('settings', 'The two new passwords do not match.', 'err');
            $hash = password_hash($new, PASSWORD_DEFAULT);
            if (!empty($me['owner'])) store('config', function ($c) use ($hash) { $c['hash'] = $hash; return $c; });
            else store('admins', function ($d) use ($me, $hash) { foreach ($d as $i => $u) if ($u['id'] === $me['id']) $d[$i]['hash'] = $hash; return $d; });
            session_regenerate_id(true);
            $_SESSION['pw'] = pw_fingerprint($hash); // other signed-in sessions of this user end
            go('settings', 'Password changed.');

        case 'user_add':
            $u = array('name' => field('name', 80), 'user' => strtolower(field('username', 30)), 'perms' => admin_perms_from_post());
            $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
            if ($u['name'] !== '' && ($u['user'] === '' || $u['user'] === emp_username_base($u['name']))) { // made from the name
                $base = emp_username_base($u['name']); $u['user'] = $base; $k = 2;
                while (admin_username_taken($config, $u['user'])) $u['user'] = $base . $k++;
            }
            $err = '';
            if ($u['name'] === '') $err = 'Name is required.';
            elseif (!preg_match('/^[a-z0-9._-]{3,30}$/', $u['user'])) $err = 'Username: 3-30 lower-case letters, numbers or . _ -';
            elseif (admin_username_taken($config, $u['user'])) $err = 'That username is already taken.';
            elseif (strlen($pass) < 10) $err = 'Password must be at least 10 characters.';
            elseif (!$u['perms']) $err = 'Tick at least one section this user may open.';
            if ($err) { $_SESSION['form'] = $u; go('settings', $err, 'err'); }
            $u += array('id' => new_id(), 'hash' => password_hash($pass, PASSWORD_DEFAULT), 'active' => true, 'created' => time());
            store('admins', function ($d) use ($u) { $d[] = $u; return $d; });
            $_SESSION['new_login'] = array($u['name'], $u['user'], $pass);
            go('settings', 'User ' . $u['name'] . ' created.');

        case 'user_perms':
            $perms = admin_perms_from_post();
            if (!$perms) go('settings', 'Tick at least one section, or disable the user instead.', 'err');
            store('admins', function ($d) use ($id, $perms) { foreach ($d as $i => $u) if ($u['id'] === $id) $d[$i]['perms'] = $perms; return $d; });
            go('settings', 'Access updated.');

        case 'user_password':
            $new = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
            if (strlen($new) < 10) go('settings', 'The new password must be at least 10 characters.', 'err');
            $name = '';
            store('admins', function ($d) use ($id, $new, &$name) {
                foreach ($d as $i => $u) if ($u['id'] === $id) { $d[$i]['hash'] = password_hash($new, PASSWORD_DEFAULT); $name = $u['name']; }
                return $d;
            });
            go('settings', 'Password changed for ' . $name . '. They are signed out everywhere.');

        case 'user_toggle':
            store('admins', function ($d) use ($id) { foreach ($d as $i => $u) if ($u['id'] === $id) $d[$i]['active'] = empty($u['active']); return $d; });
            go('settings', 'User updated.');

        case 'user_delete':
            store('admins', function ($d) use ($id) { return array_values(array_filter($d, function ($u) use ($id) { return $u['id'] !== $id; })); });
            go('settings', 'User deleted.');
    }
    go('overview', 'Unknown action.', 'err');
}

// ---------- Signed in: pages ----------
$views = array('overview' => array('Dashboard', 'fa-th-large'), 'applications' => array('Applications', 'fa-file-text-o'),
               'messages' => array('Messages', 'fa-envelope-o'), 'jobs' => array('Job posts', 'fa-briefcase'),
               'blog' => array('Blog posts', 'fa-pencil-square-o'), 'employees' => array('Employees', 'fa-users'),
               'settings' => array('Settings', 'fa-cog'));
foreach (array_keys(admin_sections()) as $sec) if (!admin_can($me, $sec)) unset($views[$sec]);
$view = isset($_GET['view']) && isset($views[$_GET['view']]) ? $_GET['view'] : 'overview';
$apps = admin_can($me, 'applications') ? store('applications') : array();
$msgs = admin_can($me, 'messages') ? store('messages') : array();
$jobs = admin_can($me, 'jobs') ? store('jobs') : array();
$posts = admin_can($me, 'blog') ? store('posts') : array();
$emps = admin_can($me, 'employees') ? emp_all() : array();
$count_new = function ($list) { return count(array_filter($list, function ($x) { return $x['status'] === 'new'; })); };
$badges = array('applications' => $count_new($apps), 'messages' => $count_new($msgs),
                'employees' => count(array_filter($emps, function ($e) { return $e['status'] === 'submitted'; }))); // waiting for HR to verify
$flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null; unset($_SESSION['flash']);
$form = isset($_SESSION['form']) ? $_SESSION['form'] : null; unset($_SESSION['form']); // input kept after a failed save
$edit_id = isset($_GET['edit']) ? (string)$_GET['edit'] : '';

/** Tick boxes for the checklist documents + an "Other" name box. Documents already being asked for show ticked and locked. */
function doc_ticks($types, $open)
{
    $asked = array();
    foreach ($open as $r) if ($r['type'] !== 'other') $asked[$r['type']] = true;
    $html = '<div class="doc-ticks">';
    foreach ($types as $k => $t) {
        if (!empty($t[2])) continue;
        $html .= '<label class="check' . (isset($asked[$k]) ? ' is-asked' : '') . '"><input type="checkbox" name="req_types[]" value="' . h($k) . '"'
            . (isset($asked[$k]) ? ' checked disabled' : '') . '> ' . h($t[0])
            . (isset($asked[$k]) ? ' <span class="req-std">requested</span>' : ($t[1] ? ' <span class="req-std">always required</span>' : '')) . '</label>';
    }
    return $html . '</div><label>Other document <span class="muted">(type the name, optional)</span>'
        . '<input name="req_other" maxlength="80" placeholder="e.g. Relieving letter from ABC Company"></label>';
}
function initials($name)
{
    $parts = preg_split('/\s+/', trim($name));
    $i = strtoupper(substr($parts[0], 0, 1) . (count($parts) > 1 ? substr(end($parts), 0, 1) : substr($parts[0], 1, 1)));
    return $i !== '' ? $i : 'A';
}
function status_pill($status, $labels) { return '<span class="pill pill-' . h($status) . '">' . h(isset($labels[$status]) ? $labels[$status] : $status) . '</span>'; }
function action_button($action, $id, $label, $class, $confirm = '', $extra = '')
{
    return '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="id" value="' . h($id) . '">' . $extra
        . '<button type="submit" class="' . h($class) . '">' . $label . '</button></form>';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title><?= h($views[$view][0]) ?> | Techwysh Admin</title>
<link rel="icon" type="image/png" href="../favicon.png"><link rel="stylesheet" href="../fonts/font-awesome/css/font-awesome.min.css">
<link rel="stylesheet" href="admin.css"></head>
<body>
<div class="layout">
    <aside class="side" id="side">
        <a href="index.php" class="brand"><img src="../images/logo.png" alt="Techwysh Energy"><span>Admin</span></a>
        <nav aria-label="Admin sections">
            <?php $groups = array('' => array('overview'), 'Website' => array('applications', 'messages', 'jobs', 'blog'),
                                  'People' => array('employees'), 'Account' => array('settings'));
            foreach ($groups as $label => $keys): $shown = array_values(array_intersect($keys, array_keys($views))); if (!$shown) continue; ?>
            <?php if ($label !== ''): ?><span class="nav-label"><?= $label ?></span><?php endif; ?>
            <?php foreach ($shown as $k): $v = $views[$k]; ?>
            <a href="index.php?view=<?= $k ?>" class="<?= $k === $view ? 'is-active' : '' ?>"<?= $k === $view ? ' aria-current="page"' : '' ?>><i class="fa <?= $v[1] ?>" aria-hidden="true"></i> <?= h($v[0]) ?>
                <?php if (!empty($badges[$k])): ?><span class="badge" title="Needs attention"><?= $badges[$k] ?></span><?php endif; ?></a>
            <?php endforeach; endforeach; ?>
        </nav>
        <div class="side-foot">
            <div class="side-user">
                <span class="avatar"><?= h(initials($me['name'])) ?></span>
                <div><strong><?= h($me['name']) ?></strong><span><?= !empty($me['owner']) ? 'Owner' : 'Admin user' ?></span></div>
            </div>
            <div class="side-links">
                <a href="../index.html" target="_blank" rel="noopener"><i class="fa fa-external-link" aria-hidden="true"></i> Website</a>
                <?= action_button('logout', '', '<i class="fa fa-sign-out" aria-hidden="true"></i> Sign out', 'link-btn') ?>
            </div>
        </div>
    </aside>

    <div class="main">
        <header class="top">
            <button class="menu-btn" type="button" data-toggle-side aria-label="Open menu"><i class="fa fa-bars"></i></button>
            <div class="top-title"><h1><?= h($views[$view][0]) ?></h1><span class="top-sub"><?= date('l, d F Y') ?></span></div>
            <a class="btn btn-light btn-sm top-site" href="../index.html" target="_blank" rel="noopener" title="View website"><i class="fa fa-external-link"></i><span> View website</span></a>
            <span class="who"><span class="avatar sm"><?= h(initials($me['name'])) ?></span><span class="who-name"><?= h($me['name']) ?></span><?= !empty($me['owner']) ? '<span class="role">Owner</span>' : '' ?></span>
        </header>
        <div class="content">
<?php if ($flash): ?>
            <div class="note note-<?= h($flash[0]) ?>" role="status"><?= h($flash[1]) ?></div>
<?php endif; ?>

<?php if ($view === 'overview'):
    $open_jobs = count(array_filter($jobs, function ($j) { return !empty($j['open']); }));
    $live_posts = count(array_filter($posts, function ($p) { return !empty($p['published']); }));
    $days = array();
    for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i day"))] = array(0, 0);
    foreach ($apps as $a) { $d = date('Y-m-d', $a['created']); if (isset($days[$d])) $days[$d][0]++; }
    foreach ($msgs as $m) { $d = date('Y-m-d', $m['created']); if (isset($days[$d])) $days[$d][1]++; }
    $peak = 1; foreach ($days as $c) $peak = max($peak, $c[0], $c[1]);
?>
            <?php $hr = (int)date('G'); $first = preg_split('/\s+/', trim($me['name'])); ?>
            <section class="welcome">
                <div>
                    <h2><?= $hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening') ?>, <?= h($first[0]) ?></h2>
                    <p>Here is what needs your attention today.</p>
                </div>
                <div class="quick">
                    <?php if (isset($views['employees'])): ?><a class="btn btn-quick" href="index.php?view=employees#new-employee"><i class="fa fa-user-plus"></i> New employee</a><?php endif; ?>
                    <?php if (isset($views['jobs'])): ?><a class="btn btn-quick" href="index.php?view=jobs"><i class="fa fa-briefcase"></i> Post a job</a><?php endif; ?>
                    <?php if (isset($views['blog'])): ?><a class="btn btn-quick" href="index.php?view=blog"><i class="fa fa-pencil"></i> Write a post</a><?php endif; ?>
                </div>
            </section>
            <div class="stats">
                <?php if (isset($views['applications'])): ?><a class="stat stat-blue" href="index.php?view=applications"><i class="fa fa-file-text-o"></i><div><strong><?= count($apps) ?></strong><span>Applications</span><em><?= $badges['applications'] ?> new</em></div></a><?php endif; ?>
                <?php if (isset($views['messages'])): ?><a class="stat stat-amber" href="index.php?view=messages"><i class="fa fa-envelope-o"></i><div><strong><?= count($msgs) ?></strong><span>Contact messages</span><em><?= $badges['messages'] ?> new</em></div></a><?php endif; ?>
                <?php if (isset($views['jobs'])): ?><a class="stat stat-green" href="index.php?view=jobs"><i class="fa fa-briefcase"></i><div><strong><?= $open_jobs ?></strong><span>Open jobs</span><em><?= count($jobs) - $open_jobs ?> closed</em></div></a><?php endif; ?>
                <?php if (isset($views['blog'])): ?><a class="stat stat-violet" href="index.php?view=blog"><i class="fa fa-pencil-square-o"></i><div><strong><?= $live_posts ?></strong><span>Published posts</span><em><?= count($posts) - $live_posts ?> drafts</em></div></a><?php endif; ?>
                <?php if (isset($views['employees'])): ?><a class="stat stat-teal" href="index.php?view=employees"><i class="fa fa-users"></i><div><strong><?= count($emps) ?></strong><span>Employees</span><em><?= $badges['employees'] ?> to verify</em></div></a><?php endif; ?>
            </div>

            <?php if (isset($views['applications']) || isset($views['messages'])): ?>
            <section class="card">
                <div class="card-head"><h2>Activity, last 14 days</h2>
                    <span class="legend"><i class="dot dot-a"></i> Applications <i class="dot dot-m"></i> Messages</span></div>
                <?php $activity = 0; foreach ($days as $c) $activity += $c[0] + $c[1]; ?>
                <?php if (!$activity): ?>
                <div class="chart-empty"><i class="fa fa-bar-chart" aria-hidden="true"></i><p>No applications or messages in the last 14 days.</p></div>
                <?php else: ?>
                <div class="chart" role="img" aria-label="Applications and messages per day for the last 14 days">
                    <?php foreach ($days as $d => $c): ?>
                    <div class="chart-col" title="<?= date('d M', strtotime($d)) ?>: <?= $c[0] ?> applications, <?= $c[1] ?> messages">
                        <div class="bars"><span class="bar bar-a" style="height:<?= round($c[0] / $peak * 100) ?>%"></span><span class="bar bar-m" style="height:<?= round($c[1] / $peak * 100) ?>%"></span></div>
                        <small><?= date('d', strtotime($d)) ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <div class="grid-2">
                <?php if (isset($views['applications'])): ?>
                <section class="card">
                    <div class="card-head"><h2>Latest applications</h2><a href="index.php?view=applications">View all</a></div>
                    <?php if (!$apps): ?><p class="empty">No applications yet.</p><?php else: ?>
                    <ul class="mini-list">
                        <?php foreach (array_slice($apps, 0, 6) as $a): ?>
                        <li><div><strong><?= h($a['name']) ?></strong><span><?= h($a['position']) ?> &middot; <?= fmt_date($a['created']) ?></span></div><?= status_pill($a['status'], $APP_STATUS) ?></li>
                        <?php endforeach; ?>
                    </ul><?php endif; ?>
                </section>
                <?php endif; ?>
                <?php if (isset($views['messages'])): ?>
                <section class="card">
                    <div class="card-head"><h2>Latest messages</h2><a href="index.php?view=messages">View all</a></div>
                    <?php if (!$msgs): ?><p class="empty">No messages yet.</p><?php else: ?>
                    <ul class="mini-list">
                        <?php foreach (array_slice($msgs, 0, 6) as $m): ?>
                        <li><div><strong><?= h($m['name']) ?></strong><span><?= h(mb_strimwidth($m['message'], 0, 70, '...', 'UTF-8')) ?></span></div><?= status_pill($m['status'], $MSG_STATUS) ?></li>
                        <?php endforeach; ?>
                    </ul><?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (isset($views['employees'])): $waiting = array_slice(array_values(array_filter($emps, function ($e) { return $e['status'] === 'submitted'; })), 0, 6); ?>
            <section class="card">
                <div class="card-head"><h2>Employees to verify</h2><a href="index.php?view=employees&amp;status=submitted">View all</a></div>
                <?php if (!$waiting): ?><p class="empty">Nothing waiting. Submitted master forms appear here.</p><?php else: ?>
                <ul class="mini-list">
                    <?php foreach ($waiting as $e): $ef = emp_form($e); ?>
                    <li><span class="avatar sm"><?= h(initials(emp_name($e, $ef))) ?></span>
                        <div><strong><a href="index.php?view=employees&amp;id=<?= h($e['id']) ?>"><?= h(emp_name($e, $ef)) ?></a></strong><span><?= h(trim($e['designation'] . ($e['department'] !== '' ? ' · ' . $e['department'] : ''))) ?: 'Submitted ' . fmt_date($e['submitted']) ?></span></div>
                        <span class="pill pill-submitted">Submitted</span></li>
                    <?php endforeach; ?>
                </ul><?php endif; ?>
            </section>
            <?php endif; ?>

<?php elseif ($view === 'applications'):
    $filter = isset($_GET['status']) && isset($APP_STATUS[$_GET['status']]) ? $_GET['status'] : '';
    $list = $filter ? array_filter($apps, function ($a) use ($filter) { return $a['status'] === $filter; }) : $apps;
    $qs = $filter ? '&status=' . $filter : '';
?>
            <section class="card">
                <div class="toolbar">
                    <div class="tabs">
                        <a href="index.php?view=applications" class="<?= $filter === '' ? 'is-active' : '' ?>">All <span><?= count($apps) ?></span></a>
                        <?php foreach ($APP_STATUS as $k => $label): ?>
                        <a href="index.php?view=applications&amp;status=<?= $k ?>" class="<?= $filter === $k ? 'is-active' : '' ?>"><?= $label ?> <span><?= count(array_filter($apps, function ($a) use ($k) { return $a['status'] === $k; })) ?></span></a>
                        <?php endforeach; ?>
                    </div>
                    <div class="tools">
                        <input type="search" class="search" placeholder="Search name, email, position..." data-filter="#app-table" aria-label="Search applications">
                        <a class="btn btn-light" href="index.php?export=applications"><i class="fa fa-download"></i> Export CSV</a>
                    </div>
                </div>
                <?php if (!$list): ?><p class="empty">No applications<?= $filter ? ' with this status' : ' yet' ?>.</p><?php else: ?>
                <div class="table-wrap"><table class="table" id="app-table">
                    <thead><tr><th>Candidate</th><th>Position</th><th>Experience</th><th>Location</th><th>Received</th><th>Status</th><th class="r">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($list as $a): ?>
                        <tr>
                            <td><strong><?= h($a['name']) ?></strong>
                                <div class="sub"><a href="mailto:<?= h($a['email']) ?>"><?= h($a['email']) ?></a> &middot; <a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $a['phone'])) ?>"><?= h($a['phone']) ?></a></div>
                                <?php if ($a['message'] !== ''): ?><details class="note-text"><summary>Cover note</summary><p><?= nl2br(h($a['message'])) ?></p></details><?php endif; ?></td>
                            <td><?= h($a['position']) ?></td>
                            <td><?= h($a['experience']) ?: '&mdash;' ?></td>
                            <td><?= h($a['location']) ?: '&mdash;' ?></td>
                            <td class="nowrap"><?= fmt_date($a['created']) ?><div class="sub"><?= date('h:i A', $a['created']) ?></div></td>
                            <td><form method="post" action="index.php?view=applications<?= h($qs) ?>" class="inline"><?= csrf_field() ?>
                                <input type="hidden" name="action" value="app_status"><input type="hidden" name="id" value="<?= h($a['id']) ?>">
                                <select name="status" class="status-select status-<?= h($a['status']) ?>" data-autosubmit aria-label="Status">
                                    <?php foreach ($APP_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $a['status'] === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                                </select><noscript><button type="submit">Save</button></noscript></form></td>
                            <td class="r nowrap">
                                <a class="icon-btn" href="index.php?download=<?= h($a['id']) ?>" title="Download CV (<?= h($a['file_name']) ?>)"><i class="fa fa-file-text-o"></i> CV</a>
                                <?= action_button('app_delete', $a['id'], '<i class="fa fa-trash-o"></i>', 'icon-btn danger', 'Delete this application and its CV permanently?') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div><?php endif; ?>
            </section>

<?php elseif ($view === 'messages'): ?>
            <section class="card">
                <div class="toolbar">
                    <div class="tabs"><span class="tabs-label"><?= count($msgs) ?> messages &middot; <?= $badges['messages'] ?> new</span></div>
                    <div class="tools">
                        <input type="search" class="search" placeholder="Search messages..." data-filter="#msg-table" aria-label="Search messages">
                        <a class="btn btn-light" href="index.php?export=messages"><i class="fa fa-download"></i> Export CSV</a>
                    </div>
                </div>
                <?php if (!$msgs): ?><p class="empty">No messages yet. Messages sent from the Contact page appear here.</p><?php else: ?>
                <div class="table-wrap"><table class="table" id="msg-table">
                    <thead><tr><th>From</th><th>Message</th><th>Received</th><th>Status</th><th class="r">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($msgs as $m): ?>
                        <tr class="<?= $m['status'] === 'new' ? 'is-new' : '' ?>">
                            <td><strong><?= h($m['name']) ?></strong>
                                <div class="sub"><a href="mailto:<?= h($m['email']) ?>"><?= h($m['email']) ?></a><br><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $m['phone'])) ?>"><?= h($m['phone']) ?></a></div></td>
                            <td class="msg-cell"><?php if (!empty($m['subject'])): ?><span class="msg-subject"><?= h($m['subject']) ?></span><?php endif; ?><?= nl2br(h($m['message'])) ?></td>
                            <td class="nowrap"><?= fmt_date($m['created']) ?><div class="sub"><?= date('h:i A', $m['created']) ?></div></td>
                            <td><?= status_pill($m['status'], $MSG_STATUS) ?></td>
                            <td class="r nowrap">
                                <a class="icon-btn" href="mailto:<?= h($m['email']) ?>?subject=<?= rawurlencode('Re: Your enquiry to Techwysh Energy') ?>" title="Reply by email"><i class="fa fa-reply"></i></a>
                                <?= $m['status'] === 'new'
                                    ? action_button('msg_status', $m['id'], '<i class="fa fa-check"></i>', 'icon-btn', '', '<input type="hidden" name="status" value="replied">')
                                    : action_button('msg_status', $m['id'], '<i class="fa fa-undo"></i>', 'icon-btn', '', '<input type="hidden" name="status" value="new">') ?>
                                <?= action_button('msg_delete', $m['id'], '<i class="fa fa-trash-o"></i>', 'icon-btn danger', 'Delete this message permanently?') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div><?php endif; ?>
            </section>

<?php elseif ($view === 'jobs'):
    $editing = $edit_id ? find_by_id($jobs, $edit_id) : null;
    $f = $form ? $form : ($editing ? $editing : array('title' => '', 'location' => '', 'type' => 'Full-time', 'experience' => '', 'description' => '', 'open' => true));
?>
            <div class="split">
                <section class="card">
                    <div class="card-head"><h2><?= $editing ? 'Edit job' : 'Post a new job' ?></h2><?php if ($editing): ?><a href="index.php?view=jobs">Cancel</a><?php endif; ?></div>
                    <form method="post" action="index.php?view=jobs" class="form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="job_save"><input type="hidden" name="id" value="<?= h($editing ? $editing['id'] : '') ?>">
                        <label>Job title *<input name="title" required maxlength="150" value="<?= h($f['title']) ?>" placeholder="e.g. Well Test Operator"></label>
                        <div class="row-2">
                            <label>Location<input name="location" maxlength="100" value="<?= h($f['location']) ?>" placeholder="e.g. Barmer, Rajasthan"></label>
                            <label>Job type<input name="type" maxlength="50" value="<?= h($f['type']) ?>" list="job-types"></label>
                        </div>
                        <datalist id="job-types"><option value="Full-time"><option value="Contract"><option value="Rotational (28/28)"><option value="Part-time"></datalist>
                        <label>Experience<input name="experience" maxlength="50" value="<?= h($f['experience']) ?>" placeholder="e.g. 3-5 years"></label>
                        <label>Description *<textarea name="description" rows="9" required maxlength="8000" placeholder="Responsibilities, requirements, qualifications..."><?= h($f['description']) ?></textarea></label>
                        <p class="hint">Blank line = new paragraph &middot; start a line with <code>- </code> for bullet points &middot; <code>## </code> for a sub-heading.</p>
                        <label class="check"><input type="checkbox" name="open" value="1"<?= !empty($f['open']) ? ' checked' : '' ?>> Show on the Careers page (open for applications)</label>
                        <button class="btn btn-primary" type="submit"><i class="fa fa-check"></i> <?= $editing ? 'Save changes' : 'Publish job' ?></button>
                    </form>
                </section>
                <section class="card">
                    <div class="card-head"><h2>All jobs <span class="count"><?= count($jobs) ?></span></h2><a href="../careers.php" target="_blank" rel="noopener">Careers page <i class="fa fa-external-link"></i></a></div>
                    <?php if (!$jobs): ?><p class="empty">No jobs posted yet.</p><?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($jobs as $j): ?>
                        <li class="<?= $edit_id === $j['id'] ? 'is-editing' : '' ?>">
                            <div><strong><?= h($j['title']) ?></strong>
                                <span><?= h(implode(' · ', array_filter(array($j['location'], $j['type'], $j['experience'])))) ?></span>
                                <span>Posted <?= fmt_date($j['created']) ?></span></div>
                            <div class="item-actions">
                                <?= !empty($j['open']) ? '<span class="pill pill-shortlisted">Open</span>' : '<span class="pill pill-rejected">Closed</span>' ?>
                                <a class="icon-btn" href="index.php?view=jobs&amp;edit=<?= h($j['id']) ?>" title="Edit"><i class="fa fa-pencil"></i></a>
                                <?= action_button('job_toggle', $j['id'], '<i class="fa ' . (!empty($j['open']) ? 'fa-eye-slash' : 'fa-eye') . '"></i>', 'icon-btn') ?>
                                <?= action_button('job_delete', $j['id'], '<i class="fa fa-trash-o"></i>', 'icon-btn danger', 'Delete this job post?') ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul><?php endif; ?>
                </section>
            </div>

<?php elseif ($view === 'blog'):
    $editing = $edit_id ? find_by_id($posts, $edit_id) : null;
    $f = $form ? $form : ($editing ? $editing : array('title' => '', 'excerpt' => '', 'body' => '', 'published' => true));
?>
            <div class="split">
                <section class="card">
                    <div class="card-head"><h2><?= $editing ? 'Edit post' : 'Write a new post' ?></h2><?php if ($editing): ?><a href="index.php?view=blog">Cancel</a><?php endif; ?></div>
                    <form method="post" action="index.php?view=blog" class="form" enctype="multipart/form-data">
                        <?= csrf_field() ?><input type="hidden" name="action" value="post_save"><input type="hidden" name="id" value="<?= h($editing ? $editing['id'] : '') ?>">
                        <label>Title *<input name="title" required maxlength="160" value="<?= h($f['title']) ?>"></label>
                        <label>Short summary<textarea name="excerpt" rows="2" maxlength="300" placeholder="One or two lines shown on the blog list and in Google results"><?= h($f['excerpt']) ?></textarea></label>
                        <label>Article *<textarea name="body" rows="14" required maxlength="30000"><?= h($f['body']) ?></textarea></label>
                        <p class="hint">Blank line = new paragraph &middot; <code>- </code> bullet points &middot; <code>## </code> sub-heading.</p>
                        <label>Cover image <span class="muted">(JPG, PNG or WebP, max 4 MB)</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
                        <?php if ($editing && $editing['image'] !== ''): ?>
                        <div class="current-img"><img src="../<?= h($editing['image']) ?>" alt=""><label class="check"><input type="checkbox" name="remove_image" value="1"> Remove current image</label></div>
                        <?php endif; ?>
                        <label class="check"><input type="checkbox" name="published" value="1"<?= !empty($f['published']) ? ' checked' : '' ?>> Published (visible on the website)</label>
                        <button class="btn btn-primary" type="submit"><i class="fa fa-check"></i> <?= $editing ? 'Save changes' : 'Save post' ?></button>
                    </form>
                </section>
                <section class="card">
                    <div class="card-head"><h2>All posts <span class="count"><?= count($posts) ?></span></h2><a href="../blog.php" target="_blank" rel="noopener">Blog page <i class="fa fa-external-link"></i></a></div>
                    <?php if (!$posts): ?><p class="empty">No posts yet.</p><?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($posts as $p): ?>
                        <li class="<?= $edit_id === $p['id'] ? 'is-editing' : '' ?>">
                            <?php if ($p['image'] !== ''): ?><img class="thumb" src="../<?= h($p['image']) ?>" alt=""><?php else: ?><span class="thumb"><i class="fa fa-picture-o"></i></span><?php endif; ?>
                            <div><strong><?= h($p['title']) ?></strong><span><?= fmt_date($p['created']) ?></span></div>
                            <div class="item-actions">
                                <?= !empty($p['published']) ? '<span class="pill pill-shortlisted">Live</span>' : '<span class="pill pill-reviewed">Draft</span>' ?>
                                <?php if (!empty($p['published'])): ?><a class="icon-btn" href="../blog.php?p=<?= h($p['slug']) ?>" target="_blank" rel="noopener" title="View"><i class="fa fa-eye"></i></a><?php endif; ?>
                                <a class="icon-btn" href="index.php?view=blog&amp;edit=<?= h($p['id']) ?>" title="Edit"><i class="fa fa-pencil"></i></a>
                                <?= action_button('post_delete', $p['id'], '<i class="fa fa-trash-o"></i>', 'icon-btn danger', 'Delete this post and its image?') ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul><?php endif; ?>
                </section>
            </div>

<?php elseif ($view === 'employees' && isset($_GET['id']) && ($emp = emp_find((string)$_GET['id']))):
    $ef = emp_form($emp);
    $ES = emp_statuses();
    $names = emp_doc_filenames($emp);
    $types = emp_doc_types();
    $base = 'index.php?emp=' . urlencode($emp['id']);
?>
            <a href="index.php?view=employees" class="back-link"><i class="fa fa-arrow-left"></i> All employees</a>
            <section class="card emp-head">
                <div class="emp-id">
                    <span class="emp-avatar"><?= h(strtoupper(substr(emp_name($emp, $ef), 0, 1))) ?></span>
                    <div>
                        <h2><?= h(emp_name($emp, $ef)) ?> <?= status_pill($emp['status'], $ES) ?><?= empty($emp['active']) ? ' <span class="pill pill-rejected">Login disabled</span>' : '' ?></h2>
                        <p class="sub"><i class="fa fa-folder-o"></i> <?= h(emp_folder_name($emp, $ef)) ?> &middot; Username <b><?= h($emp['username']) ?></b>
                            &middot; <?= !empty($emp['last_login']) ? 'Last sign-in ' . fmt_date($emp['last_login']) : 'Never signed in' ?>
                            <?= !empty($emp['submitted']) ? ' &middot; Submitted ' . fmt_date($emp['submitted']) : '' ?></p>
                    </div>
                </div>
                <div class="emp-actions">
                    <a class="btn btn-primary" href="<?= $base ?>&amp;get=zip"><i class="fa fa-file-archive-o"></i> Download folder (ZIP)</a>
                    <a class="btn btn-light" href="<?= $base ?>&amp;get=form"><i class="fa fa-file-word-o"></i> Master form (Word)</a>
                    <a class="btn btn-light" href="<?= $base ?>&amp;get=print" target="_blank" rel="noopener"><i class="fa fa-print"></i> Print view</a>
                </div>
            </section>

            <div class="emp-grid">
                <section class="card form-tables">
                    <div class="card-head"><h2>Personnel information</h2><?php if (!$ef): ?><span class="muted">Not filled yet</span><?php endif; ?></div>
                    <?= emp_form_tables($emp, $ef) ?>
                </section>
                <div>
                    <section class="card">
                        <div class="card-head"><h2>Documents <span class="count"><?= count($emp['docs']) ?></span></h2></div>
                        <?php if (!$emp['docs']): ?><p class="empty">No documents uploaded yet.</p><?php else: ?>
                        <ul class="item-list">
                            <?php foreach ($emp['docs'] as $d): ?>
                            <li><span class="thumb"><i class="fa <?= $d['ext'] === 'pdf' ? 'fa-file-pdf-o' : 'fa-file-image-o' ?>"></i></span>
                                <div><strong><?= h($names[$d['id']]) ?></strong><span><?= h($d['name']) ?> &middot; <?= max(1, round($d['size'] / 1024)) ?> KB</span></div>
                                <a class="icon-btn" href="<?= $base ?>&amp;doc=<?= h($d['id']) ?>" title="Download"><i class="fa fa-download"></i></a>
                                <?= action_button('emp_doc_del', $emp['id'], '<i class="fa fa-trash-o"></i>', 'icon-btn danger', 'Delete this document permanently?', '<input type="hidden" name="doc" value="' . h($d['id']) . '">') ?></li>
                            <?php endforeach; ?>
                        </ul><?php endif; ?>
                        <form method="post" enctype="multipart/form-data" class="form doc-add" id="add-doc" data-aadhaar-upload><?= csrf_field() ?>
                            <input type="hidden" name="action" value="emp_doc_add"><input type="hidden" name="id" value="<?= h($emp['id']) ?>">
                            <input type="hidden" name="aadhaar_qr" value=""><input type="hidden" name="qr_support" value="">
                            <label>Add a document (PDF, JPG or PNG)
                                <select name="type" required><option value="">Document type</option>
                                    <?php foreach ($types as $tk => $tv): if (!empty($tv[2])) continue; ?><option value="<?= $tk ?>"><?= h($tv[0]) ?></option><?php endforeach; ?>
                                </select></label>
                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required>
                            <button class="btn btn-light" type="submit"><i class="fa fa-upload"></i> Upload</button>
                        </form>
                    </section>

                    <?php $ac = emp_aadhaar_result($emp, $ef);
                    $acLabel = array('none' => array('No Aadhaar scan yet', 'pending'), 'unsupported' => array('Check manually', 'draft'),
                                     'unreadable' => array('QR not readable', 'submitted'), 'match' => array('Matches the card', 'verified'),
                                     'mismatch' => array('Does not match', 'rejected-hard')); ?>
                    <section class="card aadhaar-card" id="aadhaar-check">
                        <div class="card-head"><h2><i class="fa fa-qrcode"></i> Aadhaar check</h2><span class="pill pill-<?= $acLabel[$ac['status']][1] ?>"><?= $acLabel[$ac['status']][0] ?></span></div>
                        <?php if ($ac['qr']): $q = $ac['qr'];
                            $rows = array(array('Name', isset($ef['full_name']) ? $ef['full_name'] : '', $q['name'], 'full_name'),
                                array('Date of birth', !empty($ef['dob']) ? date('d-m-Y', strtotime($ef['dob'])) : '', strlen($q['dob']) === 4 ? $q['dob'] : date('d-m-Y', strtotime($q['dob'])), 'dob'),
                                array('Gender', isset($ef['gender']) ? $ef['gender'] : '', $q['gender'], 'gender'),
                                array('Aadhaar (last 4)', !empty($ef['aadhaar']) ? substr($ef['aadhaar'], -4) : '', $q['last4'], 'aadhaar'),
                                array('PIN', trim((isset($ef['present_pin']) ? $ef['present_pin'] : '') . ' / ' . (isset($ef['perm_pin']) ? $ef['perm_pin'] : ''), ' /'), $q['pin'], 'perm_pin'),
                                array('Care of', !empty($ef['father_name']) ? 'Father: ' . $ef['father_name'] : '', $q['careof'], ''),
                                array('Address', implode(', ', array_filter(array(isset($ef['perm_city']) ? $ef['perm_city'] : '', isset($ef['perm_state']) ? $ef['perm_state'] : ''))),
                                      implode(', ', array_filter(array($q['vtc'], $q['district'], $q['state']))), ''));
                        ?>
                        <table class="check-table"><tr><th></th><th>Form</th><th>Aadhaar QR</th></tr>
                            <?php foreach ($rows as $r): $bad = $r[3] !== '' && isset($ac['issues'][$r[3]]); $warn = $r[3] !== '' && isset($ac['warnings'][$r[3]]); ?>
                            <tr class="<?= $bad ? 'is-bad' : ($warn ? 'is-warn' : '') ?>"><td class="l"><?= h($r[0]) ?></td><td><?= h($r[1]) ?: '&mdash;' ?></td><td><?= h($r[2]) ?: '&mdash;' ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                        <p class="hint">Read from the QR code on the uploaded Aadhaar on <?= fmt_date($emp['aadhaar_scan']['time']) ?>. This compares with the card&rsquo;s own data; it is not an online UIDAI check.</p>
                        <?php elseif ($ac['status'] === 'unsupported' || $ac['status'] === 'unreadable'): ?>
                        <p class="hint">The QR code was not read<?= $ac['status'] === 'unsupported' ? ' (the employee&rsquo;s browser cannot scan QR codes)' : '' ?>. Open the Aadhaar file above and compare it with the details by hand.</p>
                        <?php else: ?>
                        <p class="hint">Upload the Aadhaar photo (side with the QR code) under <a href="#add-doc">Add a document</a>, or the employee uploads it from their phone.
                            The QR code is then compared with the name, date of birth, gender and Aadhaar number.</p>
                        <?php endif; ?>
                        <?php foreach ($emp['docs'] as $d): if ($d['type'] !== 'aadhaar' || $d['ext'] === 'pdf') continue; ?>
                        <form method="post" class="rescan"><?= csrf_field() ?>
                            <input type="hidden" name="action" value="emp_aadhaar_rescan"><input type="hidden" name="id" value="<?= h($emp['id']) ?>">
                            <input type="hidden" name="doc" value="<?= h($d['id']) ?>"><input type="hidden" name="aadhaar_qr" value=""><input type="hidden" name="qr_support" value="">
                            <button type="button" class="btn btn-light btn-sm" data-rescan="<?= $base ?>&amp;doc=<?= h($d['id']) ?>" data-type="image/<?= $d['ext'] === 'png' ? 'png' : 'jpeg' ?>"><i class="fa fa-qrcode"></i> Check again</button>
                            <span class="muted"><?= h($names[$d['id']]) ?></span>
                        </form>
                        <?php endforeach; ?>
                    </section>

                    <section class="card">
                        <div class="card-head"><h2>Request documents</h2><?php $open = emp_open_requests($emp); if ($open): ?><span class="pill pill-submitted"><?= count($open) ?> pending</span><?php endif; ?></div>
                        <?php if (!empty($emp['requests'])): ?>
                        <ul class="item-list req-list">
                            <?php foreach (array_reverse($emp['requests']) as $r): ?>
                            <li><span class="thumb"><i class="fa <?= $r['status'] === 'done' ? 'fa-check-circle' : 'fa-clock-o' ?>"></i></span>
                                <div><strong><?= h(emp_request_label($r)) ?></strong>
                                    <span><?= $r['status'] === 'done' ? 'Received ' . fmt_date($r['done']) : 'Asked ' . fmt_date($r['created']) . ', waiting' ?><?= $r['note'] !== '' ? ' &middot; ' . h($r['note']) : '' ?></span></div>
                                <?php if ($r['status'] === 'open'): ?>
                                <?= action_button('emp_req_cancel', $emp['id'], 'Cancel', 'icon-btn', 'Cancel this request?', '<input type="hidden" name="req" value="' . h($r['id']) . '">') ?>
                                <?php else: ?><span class="pill pill-verified">Received</span><?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                        <form method="post" class="form doc-add"><?= csrf_field() ?>
                            <input type="hidden" name="action" value="emp_req_add"><input type="hidden" name="id" value="<?= h($emp['id']) ?>">
                            <?= doc_ticks($types, emp_open_requests($emp)) ?>
                            <label>Note for the employee <span class="muted">(optional)</span><textarea name="req_note" rows="2" maxlength="300" placeholder="e.g. Please upload clear, self-attested copies"></textarea></label>
                            <button class="btn btn-primary" type="submit"><i class="fa fa-paper-plane"></i> Request ticked documents</button>
                        </form>
                        <p class="hint">The employee sees the request when they sign in and can upload it even after submitting their form.</p>
                    </section>

                    <?php if ($emp['status'] === 'submitted'): ?>
                    <section class="card">
                        <div class="card-head"><h2>Verify documents</h2></div>
                        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="emp_verify"><input type="hidden" name="id" value="<?= h($emp['id']) ?>">
                            <label>Documents verified by<input name="verified_by" required maxlength="80" placeholder="HR name"></label>
                            <button class="btn btn-primary" type="submit"><i class="fa fa-check"></i> Mark as verified</button></form>
                    </section>
                    <?php elseif ($emp['status'] === 'verified'): ?>
                    <div class="note note-ok">Verified by <b><?= h($emp['verified_by']) ?></b> on <?= fmt_date($emp['verified']) ?>.</div>
                    <?php endif; ?>

                    <section class="card">
                        <div class="card-head"><h2>Office details</h2></div>
                        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="emp_office"><input type="hidden" name="id" value="<?= h($emp['id']) ?>">
                            <label>Name (as given to HR)<input name="name" required maxlength="100" value="<?= h($emp['name']) ?>"></label>
                            <div class="row-2">
                                <label>Employee ID<input name="emp_code" maxlength="30" value="<?= h($emp['emp_code']) ?>"></label>
                                <label>Date of joining<input type="date" name="doj" value="<?= h($emp['doj']) ?>"></label>
                            </div>
                            <div class="row-2">
                                <label>Department<input name="department" maxlength="80" value="<?= h($emp['department']) ?>"></label>
                                <label>Designation<input name="designation" maxlength="80" value="<?= h($emp['designation']) ?>"></label>
                            </div>
                            <button class="btn btn-light" type="submit"><i class="fa fa-check"></i> Save office details</button></form>
                    </section>

                    <section class="card">
                        <div class="card-head"><h2>Login &amp; access</h2></div>
                        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="emp_password"><input type="hidden" name="id" value="<?= h($emp['id']) ?>">
                            <label>New password for <?= h($emp['username']) ?>
                                <span class="input-with-btn"><input type="password" name="pass" id="emp-pass" required minlength="8" autocomplete="new-password">
                                <button type="button" class="btn btn-light" data-gen-password="emp-pass">Generate</button></span></label>
                            <button class="btn btn-light" type="submit"><i class="fa fa-key"></i> Change password</button></form>
                        <div class="danger-zone">
                            <?php if (in_array($emp['status'], array('submitted', 'verified'), true)): ?>
                            <?= action_button('emp_reopen', $emp['id'], '<i class="fa fa-unlock"></i> Reopen form for edits', 'btn btn-light', 'Let the employee edit and resubmit the form?') ?>
                            <?php endif; ?>
                            <?= action_button('emp_toggle', $emp['id'], !empty($emp['active']) ? '<i class="fa fa-ban"></i> Disable login' : '<i class="fa fa-check"></i> Enable login', 'btn btn-light') ?>
                            <?= action_button('emp_delete', $emp['id'], '<i class="fa fa-trash-o"></i> Delete employee', 'btn btn-danger', 'Delete this employee, their form and ALL documents permanently? This cannot be undone.') ?>
                        </div>
                    </section>
                </div>
            </div>

<?php elseif ($view === 'employees'):
    $ES = emp_statuses();
    $q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
    $sf = isset($_GET['status']) && isset($ES[$_GET['status']]) ? $_GET['status'] : '';
    $rows = array();
    foreach ($emps as $e) {
        $ef = emp_form($e);
        if ($sf !== '' && $e['status'] !== $sf) continue;
        if ($q !== '' && strpos(emp_search_text($e, $ef), strtolower($q)) === false) continue;
        $rows[] = array($e, $ef);
    }
    $nf = $form ? $form : array('name' => '', 'username' => '', 'emp_code' => '', 'department' => '', 'designation' => '', 'doj' => '');
    $qs = $q !== '' ? '&amp;q=' . urlencode($q) : '';
?>
            <?php if (!is_https() && !in_array($_SERVER['HTTP_HOST'], array('localhost', '127.0.0.1'), true) && strpos($_SERVER['HTTP_HOST'], 'localhost:') !== 0): ?>
            <div class="note note-err"><b>Turn on HTTPS.</b> Employee details are sensitive. Enable the free SSL certificate in your hosting control panel and open this site with https://</div>
            <?php endif; ?>
            <?php $nl = isset($_SESSION['new_login']) ? $_SESSION['new_login'] : null; unset($_SESSION['new_login']); ?>
            <?php if ($nl): ?>
            <section class="card new-login">
                <div class="card-head"><h2><i class="fa fa-key"></i> Login details for <?= h($nl[0]) ?></h2></div>
                <div class="login-box">
                    <div><span>Website</span><b><?= h((is_https() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\') . '/employee/') ?></b></div>
                    <div><span>Username</span><b><?= h($nl[1]) ?></b></div>
                    <div><span>Password</span><b><?= h($nl[2]) ?></b></div>
                </div>
                <p class="hint">Copy these now and send them to the employee privately. The password is not shown again (you can set a new one on their page).</p>
            </section>
            <?php endif; ?>
            <details class="card add-emp" id="new-employee"<?= (!$emps || $form) ? ' open' : '' ?>>
                <summary><span><i class="fa fa-user-plus"></i> Create employee login</span><span class="muted">Employees sign in at <b>/employee/</b> to fill the master form</span></summary>
                <form method="post" action="index.php?view=employees" class="form emp-create" autocomplete="off">
                    <?= csrf_field() ?><input type="hidden" name="action" value="emp_create">
                    <div class="row-3">
                        <label>Employee name *<input name="name" id="new-emp-name" required maxlength="100" value="<?= h($nf['name']) ?>"></label>
                        <label>Username <span class="muted">(made from the name, you can change it)</span><input name="username" maxlength="30" pattern="[a-z0-9._\-]{3,30}" placeholder="auto: name.surname" data-username-from="new-emp-name" value="<?= h($nf['username']) ?>"></label>
                        <label>Password *<span class="input-with-btn"><input type="password" name="pass" id="new-emp-pass" required minlength="8" autocomplete="new-password">
                            <button type="button" class="btn btn-light" data-gen-password="new-emp-pass">Generate</button></span></label>
                    </div>
                    <div class="row-4">
                        <label>Employee ID<input name="emp_code" maxlength="30" value="<?= h($nf['emp_code']) ?>" placeholder="e.g. TW-064"></label>
                        <label>Department<input name="department" maxlength="80" value="<?= h($nf['department']) ?>"></label>
                        <label>Designation<input name="designation" maxlength="80" value="<?= h($nf['designation']) ?>"></label>
                        <label>Date of joining<input type="date" name="doj" value="<?= h($nf['doj']) ?>"></label>
                    </div>
                    <details class="ask-docs">
                        <summary><i class="fa fa-check-square-o"></i> Ask this person for extra documents <span class="muted">(optional)</span></summary>
                        <p class="hint">Documents marked "always required" are asked from everyone. Tick anything else you need from this person.</p>
                        <?= doc_ticks(emp_doc_types(), array()) ?>
                        <label>Note for the employee <span class="muted">(optional)</span><input name="req_note" maxlength="300"></label>
                    </details>
                    <button class="btn btn-primary" type="submit"><i class="fa fa-check"></i> Create login</button>
                </form>
            </details>

            <?php $report = isset($_SESSION['import_report']) ? $_SESSION['import_report'] : null; unset($_SESSION['import_report']); ?>
            <details class="card add-emp"<?= $report ? ' open' : '' ?>>
                <summary><span><i class="fa fa-upload"></i> Import master forms</span><span class="muted">Word files (.doc / .docx) you already have, up to 20 at a time</span></summary>
                <div class="emp-create">
                    <?php if ($report): ?>
                    <ul class="import-report">
                        <?php foreach ($report[0] as $m): ?><li class="ok"><i class="fa fa-check-circle"></i> <?= h($m[0]) ?>
                            <a href="index.php?view=employees&amp;id=<?= h($m[1]) ?>#add-doc">Add Aadhaar photo to verify &rarr;</a></li><?php endforeach; ?>
                        <?php foreach ($report[1] as $m): ?><li class="err"><i class="fa fa-exclamation-circle"></i> <?= h($m) ?></li><?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                    <form method="post" action="index.php?view=employees" enctype="multipart/form-data" class="form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="emp_import">
                        <input type="file" name="files[]" accept=".doc,.docx" multiple required>
                        <p class="hint">Each form becomes an employee folder with the details filled in and the original form saved in it.
                            Imported employees have no login yet: open them and set a password if they should sign in. Add their documents from their folder page.</p>
                        <button class="btn btn-primary" type="submit"><i class="fa fa-upload"></i> Import</button>
                    </form>
                </div>
            </details>

            <section class="card">
                <div class="toolbar">
                    <div class="tabs">
                        <a href="index.php?view=employees<?= $qs ?>" class="<?= $sf === '' ? 'is-active' : '' ?>">All <span><?= count($emps) ?></span></a>
                        <?php foreach ($ES as $k => $label): ?>
                        <a href="index.php?view=employees&amp;status=<?= $k ?><?= $qs ?>" class="<?= $sf === $k ? 'is-active' : '' ?>"><?= $label ?> <span><?= count(array_filter($emps, function ($e) use ($k) { return $e['status'] === $k; })) ?></span></a>
                        <?php endforeach; ?>
                    </div>
                    <form method="get" action="index.php" class="tools">
                        <input type="hidden" name="view" value="employees"><?php if ($sf !== ''): ?><input type="hidden" name="status" value="<?= h($sf) ?>"><?php endif; ?>
                        <input type="search" name="q" class="search" value="<?= h($q) ?>" placeholder="Name, ID, mobile, Aadhaar, PAN, city..." aria-label="Search employees">
                        <button class="btn btn-light" type="submit"><i class="fa fa-search"></i> Search</button>
                        <a class="btn btn-light" href="index.php?export=employees<?= $sf !== '' ? '&amp;status=' . h($sf) : '' ?><?= $qs ?>" data-confirm-link="This file contains Aadhaar, PAN and bank details. Keep it safe and delete it when done. Download?"><i class="fa fa-file-excel-o"></i> Export to Excel</a>
                    </form>
                </div>
                <?php if (!$rows): ?><p class="empty"><?= $q !== '' ? 'No employee matches "' . h($q) . '".' : 'No employees yet. Create a login above.' ?></p><?php else: ?>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Employee</th><th>Employee ID</th><th>Department / Designation</th><th>Mobile</th><th>Documents</th><th>Status</th><th>Updated</th><th class="r"></th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): list($e, $ef) = $r; ?>
                        <tr class="<?= $e['status'] === 'submitted' ? 'is-new' : '' ?>">
                            <td><a class="row-link" href="index.php?view=employees&amp;id=<?= h($e['id']) ?>"><strong><?= h(emp_name($e, $ef)) ?></strong></a><div class="sub"><i class="fa fa-folder-o"></i> <?= h(emp_folder_name($e, $ef)) ?></div></td>
                            <td><?= h($e['emp_code']) ?: '&mdash;' ?></td>
                            <td><?= h($e['department']) ?: '&mdash;' ?><div class="sub"><?= h($e['designation']) ?></div></td>
                            <td class="nowrap"><?= !empty($ef['mobile']) ? h($ef['mobile']) : '&mdash;' ?></td>
                            <td><?= count($e['docs']) ?><?php $pend = count(emp_open_requests($e)); if ($pend): ?><div class="sub req-pending"><i class="fa fa-clock-o"></i> <?= $pend ?> requested</div><?php endif; ?></td>
                            <td><?= status_pill($e['status'], $ES) ?><?= empty($e['active']) ? '<div class="sub">Login disabled</div>' : '' ?>
                                <?php $acs = emp_aadhaar_result($e, $ef); if ($acs['status'] === 'match'): ?><div class="sub ac-ok"><i class="fa fa-check-circle"></i> Aadhaar matches</div>
                                <?php elseif ($acs['status'] === 'mismatch'): ?><div class="sub ac-bad"><i class="fa fa-exclamation-triangle"></i> Aadhaar mismatch</div><?php endif; ?></td>
                            <td class="nowrap"><?= fmt_date($e['updated']) ?></td>
                            <td class="r nowrap"><a class="icon-btn" href="index.php?view=employees&amp;id=<?= h($e['id']) ?>">Open <i class="fa fa-angle-right"></i></a>
                                <a class="icon-btn" href="index.php?emp=<?= h($e['id']) ?>&amp;get=zip" title="Download folder (ZIP)"><i class="fa fa-download"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div><?php endif; ?>
            </section>

<?php elseif ($view === 'settings'): ?>
            <div class="split">
                <section class="card">
                    <div class="card-head"><h2>Change password</h2></div>
                    <form method="post" action="index.php?view=settings" class="form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="password">
                        <input type="text" name="user" value="<?= h($me['user']) ?>" autocomplete="username" hidden>
                        <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
                        <label>New password<input type="password" name="pass" required minlength="10" autocomplete="new-password"></label>
                        <label>Confirm new password<input type="password" name="pass2" required minlength="10" autocomplete="new-password"></label>
                        <button class="btn btn-primary" type="submit"><i class="fa fa-key"></i> Update password</button>
                    </form>
                </section>
                <section class="card">
                    <div class="card-head"><h2>Security</h2></div>
                    <ul class="checklist">
                        <li><i class="fa fa-check"></i> Passwords are stored only as a secure hash</li>
                        <li><i class="fa fa-check"></i> Sign-in locks for 15 minutes after 5 failed attempts</li>
                        <li><i class="fa fa-check"></i> Automatic sign-out after 30 minutes of inactivity</li>
                        <li><i class="fa fa-check"></i> CVs and data files cannot be opened from the web</li>
                        <li><i class="fa fa-check"></i> Every change is protected against forged requests</li>
                    </ul>
                    <?php if (!empty($me['owner'])): ?>
                    <p class="hint">Forgot your password? In your hosting File Manager delete <code>data/config.json</code>, then open this page to create the account again. Applications, messages and posts are kept.</p>
                    <?php else: ?>
                    <p class="hint">Forgot your password? Ask the owner to set a new one for you.</p>
                    <?php endif; ?>
                </section>
            </div>

            <?php if (!empty($me['owner'])):
                $admins = store('admins');
                $sections = admin_sections();
                $nf = $form ? $form : array('name' => '', 'user' => '', 'perms' => array());
                $nl = isset($_SESSION['new_login']) ? $_SESSION['new_login'] : null; unset($_SESSION['new_login']); ?>
            <?php if ($nl): ?>
            <section class="card new-login">
                <div class="card-head"><h2><i class="fa fa-key"></i> Login details for <?= h($nl[0]) ?></h2></div>
                <div class="login-box">
                    <div><span>Admin page</span><b><?= h((is_https() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/') ?></b></div>
                    <div><span>Username</span><b><?= h($nl[1]) ?></b></div>
                    <div><span>Password</span><b><?= h($nl[2]) ?></b></div>
                </div>
                <p class="hint">Copy these now and give them to the person privately. The password is not shown again.</p>
            </section>
            <?php endif; ?>
            <section class="card">
                <div class="card-head"><h2><i class="fa fa-users"></i> Admin users <span class="count"><?= count($admins) + 1 ?></span></h2></div>
                <ul class="item-list user-list">
                    <li><span class="thumb"><i class="fa fa-star"></i></span>
                        <div><strong><?= h($config['user']) ?> <span class="pill pill-verified">Owner</span></strong><span>All sections, can add and manage users</span></div></li>
                    <?php foreach ($admins as $u): ?>
                    <li class="<?= empty($u['active']) ? 'is-off' : '' ?>">
                        <span class="thumb"><i class="fa fa-user"></i></span>
                        <div><strong><?= h($u['name']) ?> <span class="muted">(<?= h($u['user']) ?>)</span><?= empty($u['active']) ? ' <span class="pill pill-rejected">Disabled</span>' : '' ?></strong>
                            <span><?= h(implode(', ', array_map(function ($p) use ($sections) { return $sections[$p]; }, $u['perms']))) ?></span></div>
                        <details class="user-edit">
                            <summary class="icon-btn" title="Edit"><i class="fa fa-pencil"></i></summary>
                            <div class="user-edit-box">
                                <form method="post" action="index.php?view=settings" class="form"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="user_perms"><input type="hidden" name="id" value="<?= h($u['id']) ?>">
                                    <span class="muted">Can open:</span>
                                    <div class="doc-ticks">
                                        <?php foreach ($sections as $k => $label): ?><label class="check"><input type="checkbox" name="perms[]" value="<?= $k ?>"<?= in_array($k, $u['perms'], true) ? ' checked' : '' ?>> <?= h($label) ?></label><?php endforeach; ?>
                                    </div>
                                    <button class="btn btn-light btn-sm" type="submit"><i class="fa fa-check"></i> Save access</button>
                                </form>
                                <form method="post" action="index.php?view=settings" class="form"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="user_password"><input type="hidden" name="id" value="<?= h($u['id']) ?>">
                                    <label>New password<span class="input-with-btn"><input type="password" name="pass" id="pw-<?= h($u['id']) ?>" required minlength="10" autocomplete="new-password">
                                        <button type="button" class="btn btn-light" data-gen-password="pw-<?= h($u['id']) ?>">Generate</button></span></label>
                                    <button class="btn btn-light btn-sm" type="submit"><i class="fa fa-key"></i> Set password</button>
                                </form>
                                <div class="danger-zone">
                                    <?= action_button('user_toggle', $u['id'], !empty($u['active']) ? '<i class="fa fa-ban"></i> Disable' : '<i class="fa fa-check"></i> Enable', 'btn btn-light btn-sm') ?>
                                    <?= action_button('user_delete', $u['id'], '<i class="fa fa-trash-o"></i> Delete user', 'btn btn-danger btn-sm', 'Delete this admin user? They will be signed out.') ?>
                                </div>
                            </div>
                        </details>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <details class="card add-emp"<?= $form ? ' open' : '' ?>>
                <summary><span><i class="fa fa-user-plus"></i> Add admin user</span><span class="muted">Give someone access to only the sections they need</span></summary>
                <form method="post" action="index.php?view=settings" class="form emp-create" autocomplete="off">
                    <?= csrf_field() ?><input type="hidden" name="action" value="user_add">
                    <div class="row-3">
                        <label>Name *<input name="name" id="new-admin-name" required maxlength="80" value="<?= h($nf['name']) ?>"></label>
                        <label>Username <span class="muted">(made from the name)</span><input name="username" maxlength="30" pattern="[a-z0-9._\-]{3,30}" data-username-from="new-admin-name" value="<?= h($nf['user']) ?>"></label>
                        <label>Password *<span class="input-with-btn"><input type="password" name="pass" id="new-admin-pass" required minlength="10" autocomplete="new-password">
                            <button type="button" class="btn btn-light" data-gen-password="new-admin-pass">Generate</button></span></label>
                    </div>
                    <span class="muted">Can open: *</span>
                    <div class="doc-ticks">
                        <?php foreach ($sections as $k => $label): ?><label class="check"><input type="checkbox" name="perms[]" value="<?= $k ?>"<?= in_array($k, $nf['perms'], true) ? ' checked' : '' ?>> <?= h($label) ?></label><?php endforeach; ?>
                    </div>
                    <p class="hint">Dashboard and their own password are always available. Only you (the owner) can add users or change access.</p>
                    <button class="btn btn-primary" type="submit"><i class="fa fa-check"></i> Create user</button>
                </form>
            </details>
            <?php endif; ?>
<?php endif; ?>
        </div>
    </div>
</div>
<script src="admin.js"></script>
</body></html>
