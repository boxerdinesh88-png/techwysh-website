<?php
// Hardened sessions + CSRF tokens, shared by admin/ and employee/.
require_once __DIR__ . '/store.php';

function is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

/** Starts a session whose cookie only works in this folder, over HTTPS when available, never readable by JavaScript. */
function secure_session_start($name)
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name($name);
    session_set_cookie_params(0, rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/', '', is_https(), true);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = new_id() . new_id();
    security_headers("default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; "
        . "frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'");
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}

function check_csrf()
{
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(400);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}

/** Short fingerprint of a password hash, kept in the session: changing the password ends every other session. */
function pw_fingerprint($hash) { return substr(hash('sha256', 'session:' . $hash), 0, 24); }

function csrf_field() { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
