<?php
// Blog: blog.php lists published posts, blog.php?p=<slug> shows one post with share links and related posts.
require __DIR__ . '/inc/store.php';
security_headers();

$posts = array_values(array_filter(store('posts'), function ($p) { return !empty($p['published']); }));
$post = null;
if (isset($_GET['p'])) {
    foreach ($posts as $p) if ($p['slug'] === (string)$_GET['p']) $post = $p;
    if (!$post) http_response_code(404);
}

/** Card used on the blog list and in "Related articles" (js/pro.js builds the same markup on the home page). */
function blog_card($p, $featured = false)
{
    $url = h('blog.php?p=' . rawurlencode($p['slug']));
    $media = $p['image'] !== '' ? '<img src="' . h($p['image']) . '" alt="" loading="lazy">'
                                : '<span class="blog-media-empty"><img src="images/logo.png" alt=""></span>';
    return '<article class="blog-card' . ($featured ? ' is-featured' : '') . '">'
        . '<a href="' . $url . '" class="blog-media" tabindex="-1" aria-hidden="true">' . $media
        . '<span class="blog-date"><strong>' . date('d', $p['created']) . '</strong>' . date('M Y', $p['created']) . '</span></a>'
        . '<div class="blog-text"><div class="blog-meta">' . ($featured ? '<span class="blog-tag">Latest</span>' : '')
        . '<span><i class="fa fa-user" aria-hidden="true"></i> Techwysh Energy</span>'
        . '<span><i class="fa fa-clock-o" aria-hidden="true"></i> ' . reading_time($p['body']) . ' min read</span></div>'
        . '<h3><a href="' . $url . '">' . h($p['title']) . '</a></h3>'
        . '<p>' . h(post_summary($p, $featured ? 260 : 150)) . '</p>'
        . '<span class="blog-more">Read article <i class="fa fa-long-arrow-right" aria-hidden="true"></i></span></div></article>';
}

/** Up to $n other posts, most shared title/summary words first, then newest. */
function related_posts($post, $posts, $n = 3)
{
    $stop = array('with', 'from', 'that', 'this', 'your', 'have', 'what', 'about', 'into', 'their', 'techwysh', 'energy', 'more', 'over');
    $words = function ($p) use ($stop) {
        preg_match_all('/[a-z0-9]{4,}/', strtolower($p['title'] . ' ' . $p['excerpt']), $m);
        return array_diff(array_unique($m[0]), $stop);
    };
    $mine = $words($post);
    $scored = array();
    foreach ($posts as $i => $p) {
        if ($p['id'] !== $post['id']) $scored[] = array('score' => count(array_intersect($mine, $words($p))), 'i' => $i, 'post' => $p);
    }
    usort($scored, function ($a, $b) { return $a['score'] !== $b['score'] ? $b['score'] - $a['score'] : $a['i'] - $b['i']; });
    return array_map(function ($s) { return $s['post']; }, array_slice($scored, 0, $n));
}

if ($post) {
    $page_title = $post['title'];
    $page_heading = 'Blog';
    $page_desc = post_summary($post);
    $page_crumbs = array(array('Blog', 'blog.php'), array($post['title'], null));
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $site = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
    $share_url = $site . 'blog.php?p=' . rawurlencode($post['slug']);
    $page_og = array('title' => $post['title'], 'url' => $share_url, 'image' => $post['image'] !== '' ? $site . $post['image'] : '');
    $related = related_posts($post, $posts);
    $u = rawurlencode($share_url);
    $t = rawurlencode($post['title']);
    $shares = array(
        array('LinkedIn', 'fa-linkedin', 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u),
        array('WhatsApp', 'fa-whatsapp', 'https://wa.me/?text=' . $t . '%20' . $u),
        array('Facebook', 'fa-facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u),
        array('X (Twitter)', 'fa-twitter', 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . $t),
        array('Email', 'fa-envelope', 'mailto:?subject=' . $t . '&body=' . $u),
    );
} else {
    $page_title = isset($_GET['p']) ? 'Post not found' : 'Blog';
    $page_heading = 'Blog';
    $page_desc = 'News, project updates and insights on oil & gas field services from Techwysh Energy.';
    $page_crumbs = array(array('Blog', null));
}
include __DIR__ . '/inc/header.php';
?>
<?php if ($post): ?>
            <article class="svc post">
                <div class="container post-wrap">
                    <div class="blog-meta post-meta">
                        <span><i class="fa fa-calendar-o" aria-hidden="true"></i> <?= fmt_date($post['created']) ?></span>
                        <span><i class="fa fa-user" aria-hidden="true"></i> Techwysh Energy</span>
                        <span><i class="fa fa-clock-o" aria-hidden="true"></i> <?= reading_time($post['body']) ?> min read</span>
                    </div>
                    <h1 class="post-title"><?= h($post['title']) ?></h1>
                    <?php if ($post['image'] !== ''): ?><figure class="post-cover"><img src="<?= h($post['image']) ?>" alt=""></figure><?php endif; ?>
                    <div class="post-body"><?= rich_text($post['body']) ?></div>
                    <div class="post-foot">
                        <a href="blog.php" class="post-back"><i class="fa fa-long-arrow-left" aria-hidden="true"></i> All articles</a>
                        <div class="share">
                            <span>Share</span>
                            <?php foreach ($shares as $s): ?>
                            <a href="<?= h($s[2]) ?>" target="_blank" rel="noopener" aria-label="Share on <?= h($s[0]) ?>" title="<?= h($s[0]) ?>"><i class="fa <?= $s[1] ?>" aria-hidden="true"></i></a>
                            <?php endforeach; ?>
                            <button type="button" data-copy="<?= h($share_url) ?>" aria-label="Copy link" title="Copy link"><i class="fa fa-link" aria-hidden="true"></i></button>
                        </div>
                    </div>
                </div>
            </article>
<?php if ($related): ?>
            <section class="related-posts">
                <div class="container">
                    <div class="home-blog-head">
                        <div>
                            <span class="eyebrow">Keep reading</span>
                            <div class="prod-head"><h2>Related articles</h2></div>
                        </div>
                        <a href="blog.php" class="btn btn-primary">View all posts</a>
                    </div>
                    <div class="blog-grid">
                        <?php foreach ($related as $r) echo blog_card($r); ?>
                    </div>
                </div>
            </section>
<?php endif; ?>
<?php else: ?>
            <section class="svc blog">
                <div class="container">
                    <span class="eyebrow">Insights</span>
                    <div class="prod-head"><h2><?= isset($_GET['p']) ? 'That post could not be found' : 'News &amp; insights' ?></h2></div>
<?php if (!$posts): ?>
                    <p class="svc-lead">New articles are on their way. Please check back soon.</p>
<?php else: ?>
                    <div class="blog-grid">
                        <?php foreach ($posts as $i => $p) echo blog_card($p, $i === 0); ?>
                    </div>
<?php endif; ?>
                </div>
            </section>
<?php endif; ?>
<?php include __DIR__ . '/inc/footer.php'; ?>
