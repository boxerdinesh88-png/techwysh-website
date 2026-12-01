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
        'excerpt' => post_summary($p),
        'image'   => $p['image'],
        'day'     => date('d', $p['created']),
        'month'   => date('M Y', $p['created']),
        'read'    => reading_time($p['body']) . ' min read',
    );
    if (count($out) === 3) break;
}
echo json_encode($out);
