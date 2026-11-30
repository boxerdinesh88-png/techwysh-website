<?php
require __DIR__ . '/inc/store.php';
security_headers();

$jobs = array_values(array_filter(store('jobs'), function ($j) { return !empty($j['open']); }));
$errors = array();
$old = array('name' => '', 'email' => '', 'phone' => '', 'position' => '', 'experience' => '', 'location' => '', 'message' => '');
if (isset($_GET['job']) && ($j = find_by_id($jobs, (string)$_GET['job']))) $old['position'] = $j['title'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (field('website') !== '') { header('Location: careers.php?sent=1#apply'); exit; } // honeypot: pretend success to bots
    foreach ($old as $k => $v) $old[$k] = field($k, $k === 'message' ? 3000 : 150);
    if ($old['name'] === '') $errors[] = 'Please enter your full name.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $old['phone'])) $errors[] = 'Please enter a valid phone number.';
    if ($old['position'] === '') $errors[] = 'Please choose the position you are applying for.';

    $file = isset($_FILES['resume']) ? $_FILES['resume'] : null;
    $problem = upload_problem($file, RESUME_MAX);
    $type = '';
    if ($problem === 'none') $errors[] = 'Please attach your resume.';
    elseif ($problem !== '') $errors[] = $problem;
    elseif (!($type = resume_type($file['tmp_name']))) $errors[] = 'Your resume must be a PDF or Word (.doc / .docx) file.';

    if (!$errors && rate_limited('apply', 5, 3600)) $errors[] = 'Too many applications from your connection. Please try again in an hour.';

    if (!$errors) {
        $stored = new_id() . '.' . $type;
        if (!is_dir(RESUME_DIR)) mkdir(RESUME_DIR, 0755, true);
        if (move_uploaded_file($file['tmp_name'], RESUME_DIR . '/' . $stored)) {
            $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $app = $old + array('id' => new_id(), 'file' => $stored, 'file_name' => substr($orig, 0, 60) . '.' . $type,
                                'created' => time(), 'status' => 'new');
            store('applications', function ($d) use ($app) { array_unshift($d, $app); return $d; });
            header('Location: careers.php?sent=1#apply');
            exit;
        }
        $errors[] = 'We could not save your resume. Please try again or email it to info@techwysh.com.';
    }
}

$page_title = 'Careers';
$page_heading = 'Careers';
$page_desc = 'Current openings at Techwysh Energy Pvt. Ltd. Apply online for oil & gas field and office roles.';
$page_crumbs = array(array('Careers', null));
include __DIR__ . '/inc/header.php';
?>
            <section class="svc careers">
                <div class="container">
                    <div class="careers-intro">
                        <div>
                            <span class="eyebrow">Careers</span>
                            <div class="prod-head"><h2>Build your career in oil &amp; gas</h2></div>
                        </div>
                        <p class="svc-lead">We hire engineers, operators and field specialists for well testing, slickline, wellhead maintenance and drilling operations across India and overseas.</p>
                    </div>

                    <div class="jobs">
                        <div class="jobs-head">
                            <h3>Current openings</h3>
                            <span><?= count($jobs) ?> open position<?= count($jobs) === 1 ? '' : 's' ?></span>
                        </div>
<?php if (!$jobs): ?>
                        <div class="jobs-empty">
                            <i class="fa fa-briefcase" aria-hidden="true"></i>
                            <p>There are no open positions right now. You are welcome to send your resume below and we will contact you when a suitable role opens.</p>
                        </div>
<?php endif; ?>
<?php foreach ($jobs as $j): ?>
                        <details class="job">
                            <summary>
                                <span class="job-title"><?= h($j['title']) ?></span>
                                <span class="job-meta">
                                    <?php if ($j['location'] !== ''): ?><span><i class="fa fa-map-marker" aria-hidden="true"></i> <?= h($j['location']) ?></span><?php endif; ?>
                                    <?php if ($j['type'] !== ''): ?><span><i class="fa fa-clock-o" aria-hidden="true"></i> <?= h($j['type']) ?></span><?php endif; ?>
                                    <?php if ($j['experience'] !== ''): ?><span><i class="fa fa-line-chart" aria-hidden="true"></i> <?= h($j['experience']) ?></span><?php endif; ?>
                                </span>
                                <i class="fa fa-plus job-toggle" aria-hidden="true"></i>
                            </summary>
                            <div class="job-body">
                                <?= rich_text($j['description']) ?>
                                <a class="btn btn-primary" href="careers.php?job=<?= h($j['id']) ?>#apply">Apply for this role</a>
                            </div>
                        </details>
<?php endforeach; ?>
                    </div>
                </div>
            </section>

            <section class="apply" id="apply">
                <div class="container">
                    <div class="apply-grid">
                        <div class="apply-info">
                            <span class="eyebrow">Apply online</span>
                            <div class="prod-head"><h2>Submit your resume</h2></div>
                            <p>Fill in your details and attach your CV. Our HR team reviews every application and will contact shortlisted candidates.</p>
                            <ul class="svc-list">
                                <li>PDF or Word (.doc / .docx), up to 5 MB</li>
                                <li>Mention your total field experience</li>
                                <li>Your details are used only for recruitment</li>
                            </ul>
                        </div>
                        <div class="apply-card">
<?php if (isset($_GET['sent'])): ?>
                            <div class="form-done" role="status">
                                <i class="fa fa-check-circle" aria-hidden="true"></i>
                                <h3>Application received</h3>
                                <p>Thank you for applying to Techwysh Energy. We will get in touch if your profile matches an opening.</p>
                                <a href="careers.php" class="btn btn-default">Back to careers</a>
                            </div>
<?php else: ?>
<?php if ($errors): ?>
                            <div class="alert alert-danger" role="alert"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
                            <form method="post" action="careers.php#apply" enctype="multipart/form-data" class="apply-form">
                                <div class="form-row">
                                    <label>Full name *<input class="form-control" name="name" required maxlength="100" value="<?= h($old['name']) ?>" autocomplete="name"></label>
                                    <label>Email *<input class="form-control" type="email" name="email" required maxlength="150" value="<?= h($old['email']) ?>" autocomplete="email"></label>
                                </div>
                                <div class="form-row">
                                    <label>Phone *<input class="form-control" type="tel" name="phone" required maxlength="20" value="<?= h($old['phone']) ?>" autocomplete="tel"></label>
                                    <label>Position *
                                        <select class="form-control" name="position" required>
                                            <option value="">Select a position</option>
                                            <?php foreach ($jobs as $j): ?><option<?= $old['position'] === $j['title'] ? ' selected' : '' ?>><?= h($j['title']) ?></option><?php endforeach; ?>
                                            <option<?= $old['position'] === 'General application' ? ' selected' : '' ?>>General application</option>
                                        </select>
                                    </label>
                                </div>
                                <div class="form-row">
                                    <label>Total experience<input class="form-control" name="experience" maxlength="30" placeholder="e.g. 6 years" value="<?= h($old['experience']) ?>"></label>
                                    <label>Current location<input class="form-control" name="location" maxlength="100" value="<?= h($old['location']) ?>"></label>
                                </div>
                                <label>Cover note<textarea class="form-control" name="message" rows="4" maxlength="3000"><?= h($old['message']) ?></textarea></label>
                                <label class="file-drop">
                                    <input type="file" name="resume" accept=".pdf,.doc,.docx" required>
                                    <i class="fa fa-cloud-upload" aria-hidden="true"></i>
                                    <span class="file-name">Attach resume (PDF / DOC / DOCX, max 5 MB) *</span>
                                </label>
                                <div class="hp-field" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                                <button type="submit" class="btn btn-primary btn-lg">Submit application</button>
                            </form>
<?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
<?php include __DIR__ . '/inc/footer.php'; ?>
