<?php
// Contact form (contact.html, sent by js/contact.js): validates and saves the message for the admin panel.
// js/contact.js treats the exact reply "success" as OK and anything else as an error.
require dirname(__DIR__) . '/inc/store.php';
security_headers();
header('Content-Type: text/plain; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed'); }
if (field('website') !== '') exit('success'); // hidden honeypot field: bots fill it, people never see it

$m = array(
    'name'    => field('name', 100),
    'email'   => field('email', 150),
    'phone'   => field('phone', 30),
    'subject' => field('subject', 60),
    'message' => field('message', 4000),
);
if ($m['name'] === '' || !filter_var($m['email'], FILTER_VALIDATE_EMAIL)
    || !preg_match('/^[0-9+()\-\s]{7,20}$/', $m['phone']) || mb_strlen($m['message'], 'UTF-8') < 10) {
    http_response_code(422);
    exit('Please fill in all fields correctly.');
}
if (rate_limited('contact', 10, 3600)) { http_response_code(429); exit('Too many messages, please try again later.'); }

try {
    store('messages', function ($d) use ($m) {
        array_unshift($d, $m + array('id' => new_id(), 'created' => time(), 'status' => 'new'));
        return $d;
    });
} catch (Exception $e) {
    http_response_code(500);
    exit('Could not save your message, please email us instead.');
}
echo 'success';
