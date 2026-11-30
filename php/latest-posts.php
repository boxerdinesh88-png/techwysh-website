<?php
// Latest 3 published blog posts as JSON, for the home page section (js/pro.js renders them).
require dirname(__DIR__) . '/inc/store.php';
security_headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache'); // a newly published post shows on the next page load

$out = array();
foreach (store('posts') as $p) { // newest first, as the admin saves them
    if (empty($p['published'])) continue;
    $out[] = array(
        'title'   => $p['title'],
        'url'     => 'blog.php?p=' . rawurlencode($p['slug']),
        'excerpt' => $p['excerpt'],
        'image'   => $p['image'],
        'date'    => fmt_date($p['created']),
        'iso'     => date('Y-m-d', $p['created']),
    );
    if (count($out) === 3) break;
}
echo json_encode($out);
