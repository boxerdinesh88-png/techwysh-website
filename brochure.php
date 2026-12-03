<?php
// Company brochure behind a short form (name, phone, email). The form opens as a popup from any page (js/pro.js
// loads it with ?fragment=1). Posting it saves the lead and unlocks the PDF for this browser session for two hours.
// The PDF lives in inc/ (denied to visitors) and is only served through ?file=view|download once unlocked.
require __DIR__ . '/inc/store.php';
security_headers();

define('BROCHURE_FILE', __DIR__ . '/inc/company-profile-2026.pdf');
define('BROCHURE_NAME', 'Techwysh-Energy-Company-Profile-2026.pdf');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('tw_brochure');
session_set_cookie_params(0, rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/', '', is_https(), true);
session_start();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

$unlocked = isset($_SESSION['brochure_until']) && $_SESSION['brochure_until'] > time();

// ---------- the PDF ----------
if (isset($_GET['file'])) {
    if (!$unlocked || !is_file(BROCHURE_FILE)) { header('Location: brochure.php'); exit; }
    $inline = $_GET['file'] === 'view';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . BROCHURE_NAME . '"');
    header('Content-Length: ' . filesize(BROCHURE_FILE));
    readfile(BROCHURE_FILE);
    exit;
}

// ---------- the form ----------
$ajax = !empty($_POST['ajax']);
$errors = array();
$old = array('name' => '', 'phone' => '', 'email' => '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (field('website') !== '') { // honeypot: bots fill it, people never see it
        if ($ajax) { header('Content-Type: application/json; charset=utf-8'); echo '{"ok":false}'; exit; }
        header('Location: brochure.php'); exit;
    }
    foreach ($old as $k => $v) $old[$k] = field($k, $k === 'email' ? 150 : 100);
    if ($old['name'] === '') $errors[] = 'Please enter your name.';
    if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $old['phone'])) $errors[] = 'Please enter a valid phone number.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (!$errors && rate_limited('brochure', 10, 3600)) $errors[] = 'Too many requests from your connection. Please try again later.';

    if (!$errors) {
        try {
            store('brochure', function ($d) use ($old) {
                array_unshift($d, $old + array('id' => new_id(), 'created' => time(), 'status' => 'new'));
                return $d;
            });
            session_regenerate_id(true);
            $_SESSION['brochure_until'] = time() + 2 * 3600;
            $_SESSION['brochure_name'] = $old['name'];
            $unlocked = true;
        } catch (Exception $e) {
            $errors[] = 'Something went wrong. Please try again or email info@techwysh.com.';
        }
    }

    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        if (!$unlocked) http_response_code(422);
        echo json_encode($unlocked ? array('ok' => true) : array('ok' => false, 'error' => implode(' ', $errors)));
        exit;
    }
    if ($unlocked) { header('Location: brochure.php'); exit; }
    // no JavaScript and invalid: fall through and show the form with the messages
}

// ---------- page or popup body ----------
function brochure_first_name()
{
    $n = isset($_SESSION['brochure_name']) ? trim($_SESSION['brochure_name']) : '';
    $parts = preg_split('/\s+/', $n);
    return $parts && $parts[0] !== '' ? $parts[0] : '';
}

function brochure_body($unlocked, $errors, $old)
{
    ob_start();
    if ($unlocked) { ?>
        <div class="brochure-ready">
            <div class="brochure-ready-head">
                <div>
                    <span class="eyebrow">Company profile 2026</span>
                    <h2 id="brochure-title">Thank you<?= brochure_first_name() !== '' ? ', ' . h(brochure_first_name()) : '' ?></h2>
                    <p>Read the brochure below, or download a copy to share.</p>
                </div>
                <div class="brochure-actions">
                    <a class="btn btn-primary" href="brochure.php?file=download"><i class="fa fa-download" aria-hidden="true"></i> Download PDF</a>
                    <a class="btn btn-default" href="brochure.php?file=view" target="_blank" rel="noopener"><i class="fa fa-external-link" aria-hidden="true"></i> Open in new tab</a>
                </div>
            </div>
            <iframe class="brochure-view" src="brochure.php?file=view#view=FitH" title="Techwysh Energy company profile"></iframe>
        </div>
    <?php } else { ?>
        <div class="brochure-form">
            <span class="eyebrow">Company profile 2026</span>
            <h2 id="brochure-title">Download our brochure</h2>
            <p>Share a few details and the 24-page company profile opens right away.</p>
            <?php if ($errors): ?><div class="alert alert-danger" role="alert"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="brochure.php" class="apply-form" data-brochure-form>
                <input type="hidden" name="ajax" value="1">
                <label>Full name *<input class="form-control" name="name" required maxlength="100" value="<?= h($old['name']) ?>" autocomplete="name"></label>
                <label>Phone *<input class="form-control" type="tel" name="phone" required maxlength="20" value="<?= h($old['phone']) ?>" autocomplete="tel"></label>
                <label>Email *<input class="form-control" type="email" name="email" required maxlength="150" value="<?= h($old['email']) ?>" autocomplete="email"></label>
                <div class="hp-field" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> Get the brochure</button>
                <p class="msg-privacy"><i class="fa fa-lock" aria-hidden="true"></i> Your details are used only to follow up on your interest.</p>
            </form>
        </div>
    <?php }
    return ob_get_clean();
}

// Popup: just the body, for js/pro.js to place inside the dialog.
if (isset($_GET['fragment'])) {
    echo brochure_body($unlocked, array(), $old);
    exit;
}

// Full page (no JavaScript, or opened directly).
$page_title = 'Company Brochure';
$page_heading = 'Company Brochure';
$page_desc = 'Download the Techwysh Energy Pvt. Ltd. company profile: our oil & gas services, capabilities and experience.';
$page_crumbs = array(array('Brochure', null));
include __DIR__ . '/inc/header.php';
?>
            <section class="apply brochure-page">
                <div class="container">
                    <div class="brochure-card">
                        <?= brochure_body($unlocked, $errors, $old) ?>
                    </div>
                </div>
            </section>
<?php include __DIR__ . '/inc/footer.php'; ?>
