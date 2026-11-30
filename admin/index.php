<?php
// Techwysh admin dashboard: applications, contact messages, job posts, blog posts, password.
// Single admin account, created on the first visit to this page.
require dirname(__DIR__) . '/inc/store.php';

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('tw_admin');
session_set_cookie_params(0, rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/', '', $https, true);
session_start();

security_headers("default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; "
    . "frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'");
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

const IDLE_LIMIT = 1800; // sign out after 30 minutes without activity
$APP_STATUS = array('new' => 'New', 'reviewed' => 'Reviewed', 'shortlisted' => 'Shortlisted', 'rejected' => 'Rejected');
$MSG_STATUS = array('new' => 'New', 'replied' => 'Replied');

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = new_id() . new_id();

function check_csrf()
{
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(400);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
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
$signed_in = !empty($_SESSION['admin']) && isset($_SESSION['last']) && time() - $_SESSION['last'] < IDLE_LIMIT;
if (!empty($_SESSION['admin']) && !$signed_in) {
    $_SESSION = array('csrf' => $_SESSION['csrf'], 'flash' => array('err', 'You were signed out after 30 minutes of inactivity.'));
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
                $_SESSION['admin'] = true; $_SESSION['last'] = time();
                go('overview', 'Admin account created. Welcome!');
            }
            $config = store('config');
        }
    } elseif ($action === 'login' && !empty($config['hash'])) {
        if (rate_limited('login', 5, 900, false)) {
            $auth_error = 'Too many failed attempts. Please wait 15 minutes and try again.';
        } elseif (hash_equals($config['user'], field('user', 40))
            && password_verify(isset($_POST['pass']) ? (string)$_POST['pass'] : '', $config['hash'])) {
            clear_rate_limit('login');
            session_regenerate_id(true);
            $_SESSION['admin'] = true; $_SESSION['last'] = time();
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
</body></html><?php
    exit;
}

// ---------- Signed in: file downloads ----------
if (isset($_GET['download'])) {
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
    $kind = $_GET['export'];
    $cols = $kind === 'applications'
        ? array('created' => 'Received', 'name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'position' => 'Position',
                'experience' => 'Experience', 'location' => 'Location', 'status' => 'Status', 'message' => 'Cover note')
        : array('created' => 'Received', 'name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'status' => 'Status', 'message' => 'Message');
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

// ---------- Signed in: actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = field('action', 30);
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

        case 'password':
            $cur = isset($_POST['current']) ? (string)$_POST['current'] : '';
            $new = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
            if (!password_verify($cur, $config['hash'])) go('settings', 'Your current password is not correct.', 'err');
            if (strlen($new) < 10) go('settings', 'The new password must be at least 10 characters.', 'err');
            if ($new !== (isset($_POST['pass2']) ? $_POST['pass2'] : '')) go('settings', 'The two new passwords do not match.', 'err');
            store('config', function ($c) use ($new) { $c['hash'] = password_hash($new, PASSWORD_DEFAULT); return $c; });
            session_regenerate_id(true);
            go('settings', 'Password changed.');
    }
    go('overview', 'Unknown action.', 'err');
}

// ---------- Signed in: pages ----------
$views = array('overview' => array('Dashboard', 'fa-th-large'), 'applications' => array('Applications', 'fa-file-text-o'),
               'messages' => array('Messages', 'fa-envelope-o'), 'jobs' => array('Job posts', 'fa-briefcase'),
               'blog' => array('Blog posts', 'fa-pencil-square-o'), 'settings' => array('Settings', 'fa-cog'));
$view = isset($_GET['view']) && isset($views[$_GET['view']]) ? $_GET['view'] : 'overview';
$apps = store('applications'); $msgs = store('messages'); $jobs = store('jobs'); $posts = store('posts');
$count_new = function ($list) { return count(array_filter($list, function ($x) { return $x['status'] === 'new'; })); };
$badges = array('applications' => $count_new($apps), 'messages' => $count_new($msgs));
$flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null; unset($_SESSION['flash']);
$form = isset($_SESSION['form']) ? $_SESSION['form'] : null; unset($_SESSION['form']); // input kept after a failed save
$edit_id = isset($_GET['edit']) ? (string)$_GET['edit'] : '';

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
        <a href="index.php" class="brand"><img src="../images/logo.png" alt="Techwysh Energy"></a>
        <nav>
            <?php foreach ($views as $k => $v): ?>
            <a href="index.php?view=<?= $k ?>" class="<?= $k === $view ? 'is-active' : '' ?>"><i class="fa <?= $v[1] ?>" aria-hidden="true"></i> <?= h($v[0]) ?>
                <?php if (!empty($badges[$k])): ?><span class="badge" title="New"><?= $badges[$k] ?></span><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="side-foot">
            <a href="../index.html" target="_blank" rel="noopener"><i class="fa fa-external-link" aria-hidden="true"></i> View website</a>
            <?= action_button('logout', '', '<i class="fa fa-sign-out" aria-hidden="true"></i> Sign out', 'link-btn') ?>
        </div>
    </aside>

    <div class="main">
        <header class="top">
            <button class="menu-btn" type="button" data-toggle-side aria-label="Open menu"><i class="fa fa-bars"></i></button>
            <h1><?= h($views[$view][0]) ?></h1>
            <span class="who"><i class="fa fa-user" aria-hidden="true"></i> <?= h($config['user']) ?></span>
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
            <div class="stats">
                <a class="stat" href="index.php?view=applications"><i class="fa fa-file-text-o"></i><div><strong><?= count($apps) ?></strong><span>Applications</span><em><?= $badges['applications'] ?> new</em></div></a>
                <a class="stat" href="index.php?view=messages"><i class="fa fa-envelope-o"></i><div><strong><?= count($msgs) ?></strong><span>Contact messages</span><em><?= $badges['messages'] ?> new</em></div></a>
                <a class="stat" href="index.php?view=jobs"><i class="fa fa-briefcase"></i><div><strong><?= $open_jobs ?></strong><span>Open jobs</span><em><?= count($jobs) - $open_jobs ?> closed</em></div></a>
                <a class="stat" href="index.php?view=blog"><i class="fa fa-pencil-square-o"></i><div><strong><?= $live_posts ?></strong><span>Published posts</span><em><?= count($posts) - $live_posts ?> drafts</em></div></a>
            </div>

            <section class="card">
                <div class="card-head"><h2>Activity, last 14 days</h2>
                    <span class="legend"><i class="dot dot-a"></i> Applications <i class="dot dot-m"></i> Messages</span></div>
                <div class="chart" role="img" aria-label="Applications and messages per day for the last 14 days">
                    <?php foreach ($days as $d => $c): ?>
                    <div class="chart-col" title="<?= date('d M', strtotime($d)) ?>: <?= $c[0] ?> applications, <?= $c[1] ?> messages">
                        <div class="bars"><span class="bar bar-a" style="height:<?= round($c[0] / $peak * 100) ?>%"></span><span class="bar bar-m" style="height:<?= round($c[1] / $peak * 100) ?>%"></span></div>
                        <small><?= date('d', strtotime($d)) ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <div class="grid-2">
                <section class="card">
                    <div class="card-head"><h2>Latest applications</h2><a href="index.php?view=applications">View all</a></div>
                    <?php if (!$apps): ?><p class="empty">No applications yet.</p><?php else: ?>
                    <ul class="mini-list">
                        <?php foreach (array_slice($apps, 0, 6) as $a): ?>
                        <li><div><strong><?= h($a['name']) ?></strong><span><?= h($a['position']) ?> &middot; <?= fmt_date($a['created']) ?></span></div><?= status_pill($a['status'], $APP_STATUS) ?></li>
                        <?php endforeach; ?>
                    </ul><?php endif; ?>
                </section>
                <section class="card">
                    <div class="card-head"><h2>Latest messages</h2><a href="index.php?view=messages">View all</a></div>
                    <?php if (!$msgs): ?><p class="empty">No messages yet.</p><?php else: ?>
                    <ul class="mini-list">
                        <?php foreach (array_slice($msgs, 0, 6) as $m): ?>
                        <li><div><strong><?= h($m['name']) ?></strong><span><?= h(mb_strimwidth($m['message'], 0, 70, '...', 'UTF-8')) ?></span></div><?= status_pill($m['status'], $MSG_STATUS) ?></li>
                        <?php endforeach; ?>
                    </ul><?php endif; ?>
                </section>
            </div>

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
                            <td class="msg-cell"><?= nl2br(h($m['message'])) ?></td>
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

<?php elseif ($view === 'settings'): ?>
            <div class="split">
                <section class="card">
                    <div class="card-head"><h2>Change password</h2></div>
                    <form method="post" action="index.php?view=settings" class="form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="password">
                        <input type="text" name="user" value="<?= h($config['user']) ?>" autocomplete="username" hidden>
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
                    <p class="hint">Forgot your password? In your hosting File Manager delete <code>data/config.json</code>, then open this page to create the account again. Applications, messages and posts are kept.</p>
                </section>
            </div>
<?php endif; ?>
        </div>
    </div>
</div>
<script src="admin.js"></script>
</body></html>
