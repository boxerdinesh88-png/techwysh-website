<?php
// Shared helpers for careers, blog, contact messages and the admin panel.
// Data is kept in JSON files under data/ (no database needed; data/.htaccess blocks web access).
// Written for PHP 5.6+ so it runs on InfinityFree (PHP 8) and older local XAMPP alike.

define('SITE_DIR', dirname(__DIR__));
define('DATA_DIR', SITE_DIR . '/data');
define('RESUME_DIR', DATA_DIR . '/resumes');
define('BLOG_IMG_DIR', SITE_DIR . '/uploads/blog');
define('RESUME_MAX', 5 * 1024 * 1024);
define('IMAGE_MAX', 4 * 1024 * 1024);
date_default_timezone_set('Asia/Kolkata');

/**
 * Read a data file, or change it under an exclusive lock when $change is given.
 * $change receives the current array and returns the new one.
 */
function store($name, $change = null)
{
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);
    $fp = fopen(DATA_DIR . '/' . $name . '.json', 'c+');
    if (!$fp) throw new RuntimeException("Cannot open data file '$name'. Check that data/ is writable.");
    flock($fp, $change ? LOCK_EX : LOCK_SH);
    $raw = stream_get_contents($fp);
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        if (trim($raw) !== '') { // never overwrite a file we could not read
            flock($fp, LOCK_UN); fclose($fp);
            throw new RuntimeException("Data file '$name' is damaged; it was left untouched.");
        }
        $data = array();
    }
    if ($change) {
        $data = $change($data);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) { flock($fp, LOCK_UN); fclose($fp); throw new RuntimeException('Could not save data.'); }
        ftruncate($fp, 0); rewind($fp); fwrite($fp, $json); fflush($fp);
    }
    flock($fp, LOCK_UN); fclose($fp);
    return $data;
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function security_headers($csp = null)
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if ($csp) header('Content-Security-Policy: ' . $csp);
}

function client_ip() { return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0'; }

/**
 * Counts one attempt for this visitor in $bucket and says whether they are over $max per $window seconds.
 * Pass $count = false to only check (e.g. before a login), true to record.
 */
function rate_limited($bucket, $max, $window, $count = true)
{
    $key = $bucket . ':' . hash('sha256', client_ip()); // store a hash, not the visitor's IP
    $now = time();
    $over = false;
    store('ratelimit', function ($d) use ($key, $max, $window, $now, $count, &$over) {
        foreach ($d as $k => $hits) { // forget anything older than a day
            $d[$k] = array_values(array_filter($hits, function ($t) use ($now) { return $t > $now - 86400; }));
            if (!$d[$k]) unset($d[$k]);
        }
        $recent = isset($d[$key]) ? array_filter($d[$key], function ($t) use ($now, $window) { return $t > $now - $window; }) : array();
        $over = count($recent) >= $max;
        if ($count && !$over) $d[$key][] = $now;
        return $d;
    });
    return $over;
}

function clear_rate_limit($bucket)
{
    $key = $bucket . ':' . hash('sha256', client_ip());
    store('ratelimit', function ($d) use ($key) { unset($d[$key]); return $d; });
}

function new_id() { return bin2hex(function_exists('random_bytes') ? random_bytes(8) : openssl_random_pseudo_bytes(8)); }

/** Trimmed POST value, cut to $max characters, invalid UTF-8 dropped. */
function field($key, $max = 200)
{
    if (!isset($_POST[$key]) || !is_string($_POST[$key])) return '';
    $v = mb_convert_encoding($_POST[$key], 'UTF-8', 'UTF-8');
    return trim(mb_substr($v, 0, $max, 'UTF-8'));
}

function find_by_id($list, $id)
{
    foreach ($list as $item) if ($item['id'] === $id) return $item;
    return null;
}

function fmt_date($ts) { return date('d M Y', $ts); }

/** Plain text to HTML: blank line = new paragraph, "## " line = sub-heading, "- " lines = bullet list. */
function rich_text($text)
{
    $out = '';
    foreach (preg_split('/\R\s*\R/u', trim($text)) as $block) {
        $block = trim($block);
        if ($block === '') continue;
        if (strpos($block, '## ') === 0) { $out .= '<h3>' . h(substr($block, 3)) . "</h3>\n"; continue; }
        $lines = preg_split('/\R/u', $block);
        $bullets = count(array_filter($lines, function ($l) { return strpos(ltrim($l), '- ') === 0; }));
        if ($bullets === count($lines)) {
            $out .= '<ul>';
            foreach ($lines as $l) $out .= '<li>' . h(substr(ltrim($l), 2)) . '</li>';
            $out .= "</ul>\n";
        } else {
            $out .= '<p>' . nl2br(h($block)) . "</p>\n";
        }
    }
    return $out;
}

/** Card summary: the post's own excerpt, or the start of the article text. */
function post_summary($p, $len = 150)
{
    if ($p['excerpt'] !== '') return $p['excerpt'];
    $text = trim(preg_replace('/\s+/u', ' ', preg_replace('/^(## |- )/mu', '', $p['body'])));
    return mb_strimwidth($text, 0, $len, '...', 'UTF-8');
}

function reading_time($body) { return max(1, (int)round(str_word_count(strip_tags($body)) / 200)); }

function slugify($s)
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? substr($s, 0, 80) : 'post';
}

/** '' when the upload is fine, 'none' when no file was chosen, otherwise a message for the visitor. */
function upload_problem($f, $max)
{
    if (!$f || !isset($f['error']) || is_array($f['error'])) return 'none';
    if ($f['error'] === UPLOAD_ERR_NO_FILE) return 'none';
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > $max)
        return 'The file is too large (maximum ' . round($max / 1048576) . ' MB).';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The upload failed, please try again.';
    return '';
}

/** Real file type of an uploaded CV from its first bytes (the name alone can lie). */
function resume_type($path)
{
    $head = (string)file_get_contents($path, false, null, 0, 8);
    if (strpos($head, '%PDF') === 0) return 'pdf';
    if (strpos($head, "PK\x03\x04") === 0) return 'docx';
    if (strpos($head, "\xD0\xCF\x11\xE0") === 0) return 'doc';
    return '';
}

/** Saves an uploaded image under uploads/blog/, returns its web path or '' if it is not a JPG/PNG/WebP. */
function save_blog_image($f)
{
    $info = @getimagesize($f['tmp_name']);
    $types = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png');
    if (defined('IMAGETYPE_WEBP')) $types[IMAGETYPE_WEBP] = 'webp';
    if (!$info || !isset($types[$info[2]])) return '';
    if (!is_dir(BLOG_IMG_DIR)) mkdir(BLOG_IMG_DIR, 0755, true);
    $name = new_id() . '.' . $types[$info[2]];
    return move_uploaded_file($f['tmp_name'], BLOG_IMG_DIR . '/' . $name) ? 'uploads/blog/' . $name : '';
}
