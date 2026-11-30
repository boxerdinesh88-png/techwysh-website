<?php
// Blog: blog.php lists published posts, blog.php?p=<slug> shows one post.
require __DIR__ . '/inc/store.php';
security_headers();

$posts = array_values(array_filter(store('posts'), function ($p) { return !empty($p['published']); }));
$post = null;
if (isset($_GET['p'])) {
    foreach ($posts as $p) if ($p['slug'] === (string)$_GET['p']) $post = $p;
    if (!$post) http_response_code(404);
}

if ($post) {
    $page_title = $post['title'];
    $page_heading = 'Blog';
    $page_desc = $post['excerpt'] !== '' ? $post['excerpt'] : 'News and insights from Techwysh Energy Pvt. Ltd.';
    $page_crumbs = array(array('Blog', 'blog.php'), array($post['title'], null));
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
                    <span class="eyebrow"><?= fmt_date($post['created']) ?></span>
                    <h1 class="post-title"><?= h($post['title']) ?></h1>
                    <?php if ($post['image'] !== ''): ?><figure class="post-cover"><img src="<?= h($post['image']) ?>" alt=""></figure><?php endif; ?>
                    <div class="post-body"><?= rich_text($post['body']) ?></div>
                    <a href="blog.php" class="post-back"><i class="fa fa-arrow-left" aria-hidden="true"></i> All posts</a>
                </div>
            </article>
<?php else: ?>
            <section class="svc blog">
                <div class="container">
                    <span class="eyebrow">Insights</span>
                    <div class="prod-head"><h2><?= isset($_GET['p']) ? 'That post could not be found' : 'News &amp; insights' ?></h2></div>
<?php if (!$posts): ?>
                    <p class="svc-lead">New articles are on their way. Please check back soon.</p>
<?php else: ?>
                    <div class="blog-grid">
<?php foreach ($posts as $p): ?>
                        <article class="blog-card">
                            <a href="blog.php?p=<?= h($p['slug']) ?>" class="blog-media">
                                <?php if ($p['image'] !== ''): ?><img src="<?= h($p['image']) ?>" alt="" loading="lazy"><?php else: ?><span class="blog-media-empty"><img src="images/logo.png" alt=""></span><?php endif; ?>
                            </a>
                            <div class="blog-text">
                                <time datetime="<?= date('Y-m-d', $p['created']) ?>"><?= fmt_date($p['created']) ?></time>
                                <h3><a href="blog.php?p=<?= h($p['slug']) ?>"><?= h($p['title']) ?></a></h3>
                                <?php if ($p['excerpt'] !== ''): ?><p><?= h($p['excerpt']) ?></p><?php endif; ?>
                                <span class="blog-more">Read more <i class="fa fa-arrow-right" aria-hidden="true"></i></span>
                            </div>
                        </article>
<?php endforeach; ?>
                    </div>
<?php endif; ?>
                </div>
            </section>
<?php endif; ?>
<?php include __DIR__ . '/inc/footer.php'; ?>
