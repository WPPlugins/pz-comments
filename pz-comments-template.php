<?php
if (!defined('ABSPATH')) { exit; }
if (post_password_required()) { return; }
$pz_comments_options = pz_comments_get_settings();
$pz_comments_comments = get_comments(array(
    'post_id' => get_the_ID(),
    'status' => 'approve',
    'orderby' => 'comment_date_gmt',
    'order' => 'ASC',
));
$pz_comments_by_id = array();
foreach ($pz_comments_comments as $pz_comments_comment) { $pz_comments_by_id[$pz_comments_comment->comment_ID] = $pz_comments_comment; }
$pz_comments_threads = array();
$pz_comments_latest = array();
foreach ($pz_comments_comments as $pz_comments_comment) {
    $pz_comments_root_id = (int) $pz_comments_comment->comment_ID;
    $pz_comments_parent_id = (int) $pz_comments_comment->comment_parent;
    while ($pz_comments_parent_id && isset($pz_comments_by_id[$pz_comments_parent_id])) {
        $pz_comments_root_id = $pz_comments_parent_id;
        $pz_comments_parent_id = (int) $pz_comments_by_id[$pz_comments_parent_id]->comment_parent;
    }
    if (!isset($pz_comments_threads[$pz_comments_root_id])) { $pz_comments_threads[$pz_comments_root_id] = array(); }
    $pz_comments_threads[$pz_comments_root_id][] = $pz_comments_comment;
    $pz_comments_stamp = strtotime($pz_comments_comment->comment_date_gmt . ' UTC');
    $pz_comments_latest[$pz_comments_root_id] = max($pz_comments_latest[$pz_comments_root_id] ?? 0, $pz_comments_stamp ?: 0);
}
uksort($pz_comments_threads, function ($left, $right) use ($pz_comments_latest) {
    return ($pz_comments_latest[$right] ?? 0) <=> ($pz_comments_latest[$left] ?? 0);
});
$pz_comments_comments = array();
$pz_comments_thread_last = array();
$pz_comments_thread_root_ids = array();
foreach ($pz_comments_threads as $pz_comments_root_id => $pz_comments_thread) {
    usort($pz_comments_thread, function ($left, $right) {
        return strcmp($left->comment_date_gmt, $right->comment_date_gmt) ?: ((int) $left->comment_ID <=> (int) $right->comment_ID);
    });
    $pz_comments_comments = array_merge($pz_comments_comments, $pz_comments_thread);
    $pz_comments_last_comment = end($pz_comments_thread);
    $pz_comments_thread_last[$pz_comments_root_id] = (int) $pz_comments_last_comment->comment_ID;
    $pz_comments_thread_root_ids[$pz_comments_root_id] = (int) $pz_comments_root_id;
}
?>
<section id="comments" class="pz-comments-comments-area">
    <?php if (!empty($pz_comments_comments)) : ?>
        <h2 class="comments-title"><?php comments_number(); ?></h2>
        <ol class="comment-list">
            <?php
            wp_list_comments(array(
                'style' => 'ol',
                'max_depth' => (int) get_option('thread_comments_depth', 5),
                'avatar_size' => 48,
                'reverse_top_level' => false,
                'reverse_children' => false,
                'callback' => function ($comment, $args, $depth) use ($pz_comments_by_id, $pz_comments_thread_last, $pz_comments_thread_root_ids) {
                    $is_user = (int) $comment->user_id > 0;
                    $class = $is_user ? 'pz-comments-user' : 'pz-comments-guest';
                    $avatar = get_avatar($is_user ? $comment->user_id : $comment->comment_author_email, 48);
                    ?>
                    <li <?php comment_class(); ?> id="comment-<?php comment_ID(); ?>">
                        <article class="comment-body <?php echo esc_attr($class); ?>">
                            <?php echo $avatar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <div class="comment-content">
                                <div class="comment-meta"><span class="comment-meta-info"><strong><?php comment_author_link(); ?></strong> <time datetime="<?php comment_time('c'); ?>"><?php comment_date(); ?> <?php comment_time(); ?></time></span><?php edit_comment_link(__('Edit', 'pz-comments')); ?></div>
                                <?php comment_text(); ?>
                            </div>
                        </article>
                        <?php
                        $thread_root = (int) $comment->comment_ID;
                        $pz_comments_parent_id = (int) $comment->comment_parent;
                        while ($pz_comments_parent_id && isset($pz_comments_by_id[$pz_comments_parent_id])) {
                            $thread_root = $pz_comments_parent_id;
                            $pz_comments_parent_id = (int) $pz_comments_by_id[$pz_comments_parent_id]->comment_parent;
                        }
                        if (($pz_comments_thread_last[$thread_root] ?? 0) === (int) $comment->comment_ID) :
                            ?>
                            <div class="pz-comments-thread-reply"><?php
                                $root_comment = $pz_comments_by_id[$pz_comments_thread_root_ids[$thread_root]] ?? $comment;
                                $GLOBALS['comment'] = $root_comment;
                                comment_reply_link(array_merge($args, array('depth' => 1, 'max_depth' => $args['max_depth'], 'reply_text' => __('Reply to this thread', 'pz-comments'))));
                                $GLOBALS['comment'] = $comment;
                            ?></div>
                        <?php endif; ?>
                    <?php
                },
            ), $pz_comments_comments);
            ?>
        </ol>
    <?php endif; ?>
    <?php if (comments_open()) { comment_form(array('comment_notes_after' => !empty($pz_comments_options['markdown_enabled']) ? '<p class="comment-notes pz-comments-markdown-help">' . esc_html__('Markdown formatting is supported: **bold**, *italic*, `code`, headings, lists, and quotes.', 'pz-comments') . '</p>' : '')); } ?>

</section>
