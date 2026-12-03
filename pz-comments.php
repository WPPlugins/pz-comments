<?php defined( 'ABSPATH' ) || exit;
/*
Plugin Name:	Pz-Comments
Plugin URI:		http://popozure.info
Description:	Adds Markdown support, speech bubble layouts, and image attachments to comments.
Version:		1.0.0
Requires at least:	6.9
Requires PHP:	8.3
Author:			Poporon
Author URI:		https://popozure.info/about
Text Domain:	pz-comments
Domain Path:	/languages
License:		GPLv2 or later
License URI:	https://www.gnu.org/licenses/gpl-2.0.html
*/

require_once __DIR__ . '/lib/md2html.php';

function pz_comments_add_inline_code($code) {
    wp_register_script('pz-comments-inline', false, array(), '1.0.0', true);
    wp_enqueue_script('pz-comments-inline');
    wp_add_inline_script('pz-comments-inline', 'if(document.readyState === "loading"){document.addEventListener("DOMContentLoaded",function(){' . $code . '
});}else{(function(){' . $code . '
})();}');
}

function pz_comments_enqueue_styles($hook = '') {
    if (is_admin()) {
        if ($hook === 'settings_page_pz-comments') {
            wp_enqueue_script('pz-comments-settings', plugins_url('js/pz-comments-settings.js', __FILE__), array(), filemtime(__DIR__ . '/js/pz-comments-settings.js'), true);
            wp_enqueue_style('pz-comments-settings', plugins_url('css/pz-comments-settings.css', __FILE__), array(), filemtime(__DIR__ . '/css/pz-comments-settings.css'));
        }
        if ($hook === 'comment.php') {
            wp_enqueue_style('pz-comments-viewer', plugins_url('css/pz-comments-viewer.css', __FILE__), array(), filemtime(__DIR__ . '/css/pz-comments-viewer.css'));
        }
    } else {
        if (is_singular()) {
            wp_enqueue_style('pz-comments-viewer', plugins_url('css/pz-comments-viewer.css', __FILE__), array(), filemtime(__DIR__ . '/css/pz-comments-viewer.css'));
            $options = pz_comments_get_settings();
            if (!empty($options['custom_comments']) || !empty($options['markdown_enabled'])) {
                wp_enqueue_style('pz-comments-template', plugins_url('css/pz-comments-template.css', __FILE__), array(), filemtime(__DIR__ . '/css/pz-comments-template.css'));
                wp_add_inline_style('pz-comments-template', '.pz-comments-comments-area{--pz-comments-guest-color:' . sanitize_hex_color($options['guest_background']) . ';--pz-comments-user-color:' . sanitize_hex_color($options['logged_in_background']) . '}');
            }
        }
    }
    if (is_admin_bar_showing() && current_user_can('manage_options') && !empty(pz_comments_get_settings()['admin_bar_menu'])) {
        wp_add_inline_style('admin-bar', '#wpadminbar #wp-admin-bar-pz-com > .ab-item .ab-icon:before,#wpadminbar #wp-admin-bar-pz-com-settings > .ab-item .ab-icon:before{color:inherit}#wpadminbar .quicklinks #wp-admin-bar-pz-com:hover > .ab-item,#wpadminbar .quicklinks #wp-admin-bar-pz-com.hover > .ab-item,#wpadminbar .quicklinks #wp-admin-bar-pz-com > .ab-item:focus{color:#72aee6}');
    }
}
add_action('wp_enqueue_scripts', 'pz_comments_enqueue_styles');
add_action('admin_enqueue_scripts', 'pz_comments_enqueue_styles');


function pz_comments_load_textdomain() {
    $locale = determine_locale();
    $translation_file = __DIR__ . '/languages/pz-comments-' . $locale . '.mo';
    if (!is_readable($translation_file) && false !== strpos($locale, '_')) {
        $translation_file = __DIR__ . '/languages/pz-comments-' . strtok($locale, '_') . '.mo';
    }
    if (is_readable($translation_file)) { load_textdomain('pz-comments', $translation_file); }
}
add_action('init', 'pz_comments_load_textdomain');

function pz_comments_upload_key() {
    $key = get_option('pz_comments_upload_key', '');
    if (is_string($key) && preg_match('/^[A-Za-z0-9]{32}$/D', $key)) { return $key; }
    $key = wp_generate_password(32, false, false);
    if (!add_option('pz_comments_upload_key', $key, '', false)) {
        $saved = get_option('pz_comments_upload_key', '');
        if (is_string($saved) && preg_match('/^[A-Za-z0-9]{32}$/D', $saved)) { return $saved; }
        update_option('pz_comments_upload_key', $key, false);
    }
    return $key;
}

function pz_comments_upload_directory() {
    $upload = wp_upload_dir();
    if (!empty($upload['error'])) { return ''; }
    $root = trailingslashit($upload['basedir']) . 'pz-comments';
    $directory = $root . '/' . pz_comments_upload_key();
    if (!wp_mkdir_p($directory)) { return ''; }
    foreach (array($root, $directory) as $path) {
        if (!file_exists($path . '/index.php')) { file_put_contents($path . '/index.php', "<?php\n// Silence is golden.\n"); }
        if (!file_exists($path . '/.htaccess')) { file_put_contents($path . '/.htaccess', "Options -Indexes\nRequire all denied\nDeny from all\n"); }
        if (!file_exists($path . '/web.config')) { file_put_contents($path . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><remove users="*" roles="" verbs=""/><add accessType="Deny" users="*"/></authorization></system.webServer></configuration>'); }
    }
    return $directory;
}

function pz_comments_file_url($comment_id, $number) {
    return add_query_arg(array('pz_comments_image' => absint($comment_id), 'pz_comments_attach' => absint($number)), home_url('/'));
}

function pz_comments_activate() {
    pz_comments_upload_directory();
}
register_activation_hook(__FILE__, 'pz_comments_activate');

function pz_comments_add_settings_page() {
    add_options_page(__('[Pz] Comments Settings', 'pz-comments'), __('[Pz] Comments Settings', 'pz-comments'), 'manage_options', 'pz-comments', 'pz_comments_render_settings_page');
}
add_action('admin_menu', 'pz_comments_add_settings_page');

function pz_comments_add_admin_bar_menu() {
    global $wp_admin_bar;
    if (!current_user_can('manage_options') || empty(pz_comments_get_settings()['admin_bar_menu'])) { return; }
    if (!$wp_admin_bar->get_node('pz')) {
        $wp_admin_bar->add_node(array('id' => 'pz', 'title' => '<span class="ab-icon dashicons dashicons-open-folder" aria-hidden="true"></span>Pz', 'href' => '#'));
    }
    $wp_admin_bar->add_node(array(
        'id' => 'pz-com',
        'parent' => 'pz',
        'title' => '<span class="ab-icon dashicons dashicons-admin-comments" aria-hidden="true" style="width:20px;font-size:16px;margin-right:4px;color:inherit"></span>' . esc_html__('[Pz] Comments', 'pz-comments'),
    ));
    $wp_admin_bar->add_node(array(
        'id' => 'pz-com-settings',
        'parent' => 'pz-com',
        'title' => '<span class="ab-icon dashicons dashicons-admin-generic" aria-hidden="true" style="font-size:16px;margin-right:4px;color:inherit"></span>' . esc_html__('Settings', 'pz-comments'),
        'href' => admin_url('options-general.php?page=pz-comments'),
    ));
}
add_action('wp_before_admin_bar_render', 'pz_comments_add_admin_bar_menu', 100);

function pz_comments_add_plugin_action_link($links) {
    $settings_link = '<a href="' . esc_url(admin_url('options-general.php?page=pz-comments')) . '">' . esc_html__('Settings', 'pz-comments') . '</a>';
    $links[] = $settings_link;
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'pz_comments_add_plugin_action_link');

function pz_comments_register_settings() {
    register_setting('pz_comments_settings', 'pz_comments_options', array(
        'type' => 'array',
        'sanitize_callback' => 'pz_comments_sanitize_settings',
        'default' => pz_comments_default_settings(),
    ));
}
add_action('admin_init', 'pz_comments_register_settings');

function pz_comments_sanitize_settings($input) {
    $input = is_array($input) ? $input : array();
    return array(
        'max_size_mb' => max(1, min(100, absint($input['max_size_mb'] ?? 2))),
        'image_display_size' => max(24, min(320, absint($input['image_display_size'] ?? 144))),
        'smooth_image_resize' => empty($input['smooth_image_resize']) ? 0 : 1,
        'max_files' => max(0, min(10, (int) ($input['max_files'] ?? 4))),
        'delete_images_on_uninstall' => empty($input['delete_images_on_uninstall']) ? 0 : 1,
        'moderate_image_comments' => empty($input['moderate_image_comments']) ? 0 : 1,
        'file_access' => ($input['file_access'] ?? 'everyone') === 'admin' ? 'admin' : 'everyone',
        'custom_comments' => empty($input['custom_comments']) ? 0 : 1,
        'markdown_enabled' => empty($input['markdown_enabled']) ? 0 : 1,
        'preview_mode' => ($input['preview_mode'] ?? pz_comments_get_settings()['preview_mode']) === 'toggle' ? 'toggle' : 'always',
        'confirm_cancel' => empty($input['confirm_cancel']) ? 0 : 1,
        'guest_background' => sanitize_hex_color($input['guest_background'] ?? '') ?: '#ffffff',
        'logged_in_background' => sanitize_hex_color($input['logged_in_background'] ?? '') ?: '#ddeeff',
        'admin_bar_menu' => empty($input['admin_bar_menu']) ? 0 : 1,
    );
}

function pz_comments_default_settings() {
    return array('max_size_mb' => 2, 'image_display_size' => 144, 'smooth_image_resize' => 0, 'moderate_image_comments' => 1, 'delete_images_on_uninstall' => 1, 'max_files' => 4, 'file_access' => 'everyone', 'custom_comments' => 1, 'markdown_enabled' => 1, 'preview_mode' => 'always', 'confirm_cancel' => 1, 'guest_background' => '#ffffff', 'logged_in_background' => '#ddeeff', 'admin_bar_menu' => 1);
}

function pz_comments_get_settings() {
    $options = get_option('pz_comments_options', array());
    return wp_parse_args(is_array($options) ? $options : array(), pz_comments_default_settings());
}

function pz_comments_reset_settings() {
    if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to reset these settings.', 'pz-comments'), '', array('response' => 403)); }
    check_admin_referer('pz-comments-reset-settings');
    update_option('pz_comments_options', pz_comments_default_settings());
    add_settings_error('pz_comments_settings', 'settings_reset', __('Settings restored to defaults.', 'pz-comments'), 'success');
    set_transient('settings_errors', get_settings_errors(), 30);
    wp_safe_redirect(admin_url('options-general.php?page=pz-comments&settings-updated=true'));
    exit;
}
add_action('admin_post_pz_comments_reset_settings', 'pz_comments_reset_settings');

function pz_comments_render_settings_page() {
    if (!current_user_can('manage_options')) { return; }
    $options = pz_comments_get_settings();
    $plugin_info = get_file_data(__FILE__, array('Version' => 'Version', 'Description' => 'Description'));
    ?>
    <div class="wrap">
        <h1 class="pz-comments-settings-title">Pz-Comments ver.<?php echo esc_html($plugin_info['Version']); ?> - <?php esc_html_e('Settings', 'pz-comments'); ?></h1>
        <hr class="wp-header-end">
        <form action="options.php" method="post">
            <?php settings_fields('pz_comments_settings'); ?>
            <div class="pz-comments-settings-save-anchor"><div class="pz-comments-settings-save"><?php submit_button(__('Save Changes', 'pz-comments'), 'primary', 'pz-comments-save-top', false); ?><small class="pz-comments-settings-shortcut">ALT+S</small></div></div>
            <p><?php echo esc_html($plugin_info['Description']); ?></p>
            <h2 class="pz-comments-settings-heading"><?php esc_html_e('Comments', 'pz-comments'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="pz-comments-max-files"><?php esc_html_e('Maximum number of images', 'pz-comments'); ?></label></th>
                    <td><input id="pz-comments-max-files" name="pz_comments_options[max_files]" type="number" min="0" max="10" value="<?php echo esc_attr($options['max_files']); ?>" class="small-text"> <?php esc_html_e('files (0 to 10)', 'pz-comments'); ?></td>
                </tr>
                <tr>
                    <th scope="row"><label for="pz-comments-max-size"><?php esc_html_e('Maximum file size', 'pz-comments'); ?></label></th>
                    <td><input id="pz-comments-max-size" name="pz_comments_options[max_size_mb]" type="number" min="1" max="100" value="<?php echo esc_attr($options['max_size_mb']); ?>" class="small-text"> <?php esc_html_e('MB (1 to 100)', 'pz-comments'); ?></td>
                </tr>
                <tr><th scope="row"><label for="pz-comments-image-display-size"><?php esc_html_e('Image display size', 'pz-comments'); ?></label></th><td><input id="pz-comments-image-display-size" name="pz_comments_options[image_display_size]" type="number" min="24" max="320" value="<?php echo esc_attr($options['image_display_size']); ?>" class="small-text"> px <?php esc_html_e('(24–320)', 'pz-comments'); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Image resizing', 'pz-comments'); ?></th><td><label><input type="checkbox" name="pz_comments_options[smooth_image_resize]" value="1" <?php checked($options['smooth_image_resize'], 1); ?>> <?php esc_html_e('Use high-quality image resizing', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Who can view images', 'pz-comments'); ?></th><td><label><input type="radio" name="pz_comments_options[file_access]" value="everyone" <?php checked($options['file_access'], 'everyone'); ?>> <?php esc_html_e('Everyone', 'pz-comments'); ?></label>　<label><input type="radio" name="pz_comments_options[file_access]" value="admin" <?php checked($options['file_access'], 'admin'); ?>> <?php esc_html_e('Administrators only', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Comment moderation', 'pz-comments'); ?></th><td><label><input type="checkbox" name="pz_comments_options[moderate_image_comments]" value="1" <?php checked($options['moderate_image_comments'], 1); ?>> <?php esc_html_e('Hold comments with images for moderation.', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Comment layout', 'pz-comments'); ?></th><td><label><input type="checkbox" name="pz_comments_options[custom_comments]" value="1" <?php checked($options['custom_comments'], 1); ?>> <?php esc_html_e('Use speech bubbles for comments', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Markdown', 'pz-comments'); ?></th><td><label><input id="pz-comments-markdown-enabled" type="checkbox" name="pz_comments_options[markdown_enabled]" value="1" <?php checked($options['markdown_enabled'], 1); ?>> <?php esc_html_e('Enable Markdown formatting', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Preview mode', 'pz-comments'); ?></th><td><fieldset id="pz-comments-preview-mode" <?php disabled(empty($options['markdown_enabled'])); ?>><label><input type="radio" name="pz_comments_options[preview_mode]" value="always" <?php checked($options['preview_mode'], 'always'); ?>> <?php esc_html_e('Always show preview', 'pz-comments'); ?></label>　<label><input type="radio" name="pz_comments_options[preview_mode]" value="toggle" <?php checked($options['preview_mode'], 'toggle'); ?>> <?php esc_html_e('Switch between editor and preview', 'pz-comments'); ?></label></fieldset></td></tr>
                <tr><th scope="row"><?php esc_html_e('Unsaved changes', 'pz-comments'); ?></th><td><label><input type="checkbox" name="pz_comments_options[confirm_cancel]" value="1" <?php checked($options['confirm_cancel'], 1); ?>> <?php esc_html_e('Warn before leaving the page with an unsubmitted comment.', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Logged-in user', 'pz-comments'); ?></th><td><?php esc_html_e('Background color', 'pz-comments'); ?> <input type="color" name="pz_comments_options[logged_in_background]" value="<?php echo esc_attr($options['logged_in_background']); ?>"><span style="display:inline-block;margin-left:24px"><?php esc_html_e('Placement:', 'pz-comments'); ?> <?php esc_html_e('Right aligned', 'pz-comments'); ?>　　<?php esc_html_e('Icon:', 'pz-comments'); ?> <a href="https://ga.gravatar.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Gravatar', 'pz-comments'); ?></a></span></td></tr>
                <tr><th scope="row"><?php esc_html_e('Guest', 'pz-comments'); ?></th><td><?php esc_html_e('Background color', 'pz-comments'); ?> <input type="color" name="pz_comments_options[guest_background]" value="<?php echo esc_attr($options['guest_background']); ?>"><span style="display:inline-block;margin-left:24px"><?php esc_html_e('Placement:', 'pz-comments'); ?> <?php esc_html_e('Left aligned', 'pz-comments'); ?>　　<?php esc_html_e('Icon:', 'pz-comments'); ?> <a href="https://ga.gravatar.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Gravatar', 'pz-comments'); ?></a></span></td></tr>
            </table>

            <h2 class="pz-comments-settings-heading"><?php esc_html_e('System', 'pz-comments'); ?></h2>
            <table class="form-table" role="presentation">
                <tr><th scope="row"><?php esc_html_e('Uninstall settings', 'pz-comments'); ?></th><td><label><input type="checkbox" name="pz_comments_options[delete_images_on_uninstall]" value="1" <?php checked($options['delete_images_on_uninstall'], 1); ?>> <?php esc_html_e('Delete all image files when uninstalling the plugin.', 'pz-comments'); ?></label></td></tr>
                <tr><th scope="row"><?php esc_html_e('Upload key', 'pz-comments'); ?></th><td><button type="button" class="button" id="pz-comments-show-upload-key" aria-controls="pz-comments-upload-key" aria-expanded="false"><?php esc_html_e('Show upload key', 'pz-comments'); ?></button> <span id="pz-comments-upload-key" hidden><code><?php echo esc_html(pz_comments_upload_key()); ?></code></span></td></tr>
            </table>

            <h2 class="pz-comments-settings-heading"><?php esc_html_e('Advanced (Debug)', 'pz-comments'); ?></h2>
            <table class="form-table" role="presentation">
                <tr><th scope="row"><?php esc_html_e('Admin bar', 'pz-comments'); ?></th><td><label><input type="checkbox" name="pz_comments_options[admin_bar_menu]" value="1" <?php checked($options['admin_bar_menu'], 1); ?>> <?php esc_html_e('Show the menu in the admin bar.', 'pz-comments'); ?></label></td></tr>
            </table>
            <?php submit_button(__('Save Changes', 'pz-comments')); ?>
            <h2 class="pz-comments-settings-heading"><?php esc_html_e('About the author', 'pz-comments'); ?></h2>
            <table class="form-table" role="presentation">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e("Author's site", 'pz-comments'); ?></th>
                    <td><?php echo esc_html__('Popozure.', 'pz-comments') . ' (' . esc_html__("Poporon's PC daily diary", 'pz-comments') . ')'; ?><br><a href="https://popozure.info" target="_blank" rel="noopener noreferrer">https://popozure.info</a></td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e("Author's Twitter account", 'pz-comments'); ?></th>
                    <td><a href="https://twitter.com/popozure" target="_blank" rel="noopener noreferrer">https://twitter.com/popozure</a></td>
                </tr>
                <tr valign="top" style="display:none">
                    <th scope="row"><?php esc_html_e('Donation', 'pz-comments'); ?></th>
                    <td>https://www.amazon.co.jp/gp/registry/wishlist/2KIBQLC1VLA9X</td>
                </tr>
            </table>
        </form>
        <form id="pz-comments-reset-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;justify-content:flex-end;margin-top:24px">
            <input type="hidden" name="action" value="pz_comments_reset_settings">
            <?php wp_nonce_field('pz-comments-reset-settings'); ?>
            <?php submit_button(__('Restore default settings', 'pz-comments'), 'secondary', 'pz-comments-reset', false); ?>
        </form>
        <?php ob_start(); ?>
        document.getElementById('pz-comments-reset-form').addEventListener('submit',function(event){
            if(!window.confirm(<?php echo wp_json_encode(__('Restore all settings to their defaults?', 'pz-comments')); ?>))event.preventDefault();
        });
        <?php pz_comments_add_inline_code(ob_get_clean()); ?>
    </div>
    <?php
}

function pz_comments_enqueue_gallery_assets() {
    wp_enqueue_style('pz-comments-gallery', plugins_url('css/pz-comments-gallery.css', __FILE__), array(), md5_file(__DIR__ . '/css/pz-comments-gallery.css'));
    wp_enqueue_script('pz-comments-gallery', plugins_url('js/pz-comments-gallery.js', __FILE__), array(), md5_file(__DIR__ . '/js/pz-comments-gallery.js'), true);
}

function pz_comments_enqueue_paste_script() {
    if (!is_singular() || post_password_required() || (!comments_open() && !get_comments_number())) { return; }
    pz_comments_enqueue_gallery_assets();
    wp_enqueue_style('pz-comments-attachments', plugins_url('css/pz-comments-attachments.css', __FILE__), array('pz-comments-gallery'), filemtime(__DIR__ . '/css/pz-comments-attachments.css'));
    $image_display_size = max(24, min(320, absint(pz_comments_get_settings()['image_display_size'])));
    wp_add_inline_style('pz-comments-attachments', ':root{--pz-comments-image-size:' . $image_display_size . 'px}');
    $options = pz_comments_get_settings();
    if (!empty($options['markdown_enabled']) && is_singular() && !post_password_required()) {
        wp_enqueue_script('pz-comments-caret', plugins_url('js/pz-comments-caret.js', __FILE__), array(), filemtime(__DIR__ . '/js/pz-comments-caret.js'), true);
    }
    wp_enqueue_script('pz-comments-paste', plugins_url('js/pz-comments-paste.js', __FILE__), array('pz-comments-gallery'), filemtime(__DIR__ . '/js/pz-comments-paste.js'), true);
    wp_add_inline_script('pz-comments-paste', 'window.pzCommentsImageSettings = ' . wp_json_encode(array('smoothResize' => !empty(pz_comments_get_settings()['smooth_image_resize']))) . ';', 'before');
}
add_action('wp_enqueue_scripts', 'pz_comments_enqueue_paste_script');

function pz_comments_form_field($submit_field) {
    $options = pz_comments_get_settings();
    $max_size = (int) $options['max_size_mb'] * 1048576;
    $max_files = (int) $options['max_files'];
    if ($max_files <= 0) { return $submit_field; }
    $field = '<p class="comment-form-image" data-duplicate-error="' . esc_attr__('You cannot attach multiple files with the same name.', 'pz-comments') . '">';
    /* translators: 1: Maximum file size in MB, 2: Maximum number of images. */
    $field .= '<button type="button" class="pz-comments-select-images">' . esc_html__('Select images', 'pz-comments') . '</button> <span>' . esc_html(sprintf(__('Maximum file size: %1$d MB. Maximum number of images: %2$d.', 'pz-comments'), $options['max_size_mb'], $max_files)) . '</span>';
    for ($index = 1; $index <= $max_files; $index++) {
        /* translators: %d: Maximum file size in MB. */
        $field .= '<input class="pz-comments-file" id="pz-comments-file-' . $index . '" name="pz_comments_file[]" type="file" accept="image/*" data-max-size="' . esc_attr($max_size) . '" data-size-error="' . esc_attr(sprintf(__('The image file is too large. (Maximum: %d MB)', 'pz-comments'), $options['max_size_mb'])) . '" hidden>';
    }
    $field .= '</p>';
    return $field . $submit_field;
}
add_filter('comment_form_submit_field', 'pz_comments_form_field', 10, 1);

function pz_comments_form_enctype() {
    pz_comments_add_inline_code("document.querySelectorAll(\"form.comment-form,form#commentform\").forEach(function(form){form.setAttribute(\"enctype\",\"multipart/form-data\");form.setAttribute(\"encoding\",\"multipart/form-data\");});");
}
add_action('comment_form_before', 'pz_comments_form_enctype');

function pz_comments_confirm_cancel() {
    if (empty(pz_comments_get_settings()['confirm_cancel'])) { return; }
    wp_enqueue_script('pz-comments-confirm', plugins_url('js/pz-comments-confirm.js', __FILE__), array(), filemtime(__DIR__ . '/js/pz-comments-confirm.js'), true);
}
add_action('comment_form_after', 'pz_comments_confirm_cancel');
function pz_comments_frontend_markdown_preview() {
    $options = pz_comments_get_settings();
    if (empty($options['markdown_enabled'])) { return; }
    require_once __DIR__ . '/lib/pz-comments-preview.php';
    pz_comments_render_markdown_preview($options, 'form.comment-form, form#commentform', 'textarea#comment, textarea[name="comment"]');
}
add_action('comment_form_after', 'pz_comments_frontend_markdown_preview');

// Guest comments follow core's nonce-free flow; admin callers verify nonce and capability.
function pz_comments_uploaded_files($field) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate upload fields below; keep temporary paths intact for is_uploaded_file().
    $raw = $_FILES[$field] ?? array();
    $files = array('name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());
    if (!is_array($raw) || !isset($raw['name']) || !is_array($raw['name'])) { return $files; }
    foreach ($raw['name'] as $index => $name) {
        $file = array();
        foreach (array('name', 'type', 'tmp_name', 'error', 'size') as $key) {
            if (!isset($raw[$key]) || !is_array($raw[$key]) || !array_key_exists($index, $raw[$key]) || !is_scalar($raw[$key][$index])) { continue 2; }
            $file[$key] = $raw[$key][$index];
        }
        if (!is_string($file['name']) || !is_string($file['type']) || !is_string($file['tmp_name']) || !is_numeric($file['error']) || !is_numeric($file['size'])) { continue; }
        if ((int) $file['error'] !== UPLOAD_ERR_OK || (float) $file['size'] < 0 || !is_uploaded_file($file['tmp_name'])) { continue; }
        $files['name'][$index] = sanitize_text_field(wp_basename($file['name']));
        $files['type'][$index] = sanitize_mime_type($file['type']);
        $files['tmp_name'][$index] = $file['tmp_name'];
        $files['error'][$index] = UPLOAD_ERR_OK;
        $files['size'][$index] = (int) $file['size'];
    }
    return $files;
}

function pz_comments_moderate_image_comments($approved, $commentdata) {
    // Preserve pending, spam, trash and error results from WordPress and other plugins.
    if (!in_array($approved, array(1, '1'), true)) { return $approved; }
    if (is_user_logged_in() && current_user_can('manage_options')) { return $approved; }
    $options = pz_comments_get_settings();
    if (empty($options['moderate_image_comments']) || empty($options['max_files'])) { return $approved; }
    if (!empty($commentdata['comment_type']) && $commentdata['comment_type'] !== 'comment') { return $approved; }
    // Public comment submission follows WordPress core's nonce-free guest flow.
    // Keep upload paths intact; validate them with is_uploaded_file and image checks below.
    $files = pz_comments_uploaded_files('pz_comments_file');
    if (empty($files['name']) || !is_array($files['name'])) { return $approved; }
    $allowed = array('image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff');
    $max_size = (int) $options['max_size_mb'] * 1048576;
    foreach (array_slice(array_keys($files['name']), 0, (int) $options['max_files']) as $index) {
        $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        $path = $files['tmp_name'][$index] ?? '';
        if ((int) $error !== UPLOAD_ERR_OK || (int) ($files['size'][$index] ?? 0) > $max_size || !$path || !is_uploaded_file($path)) { continue; }
        $checked = wp_check_filetype_and_ext($path, $files['name'][$index]);
        $image = getimagesize($path);
        if (!empty($checked['type']) && in_array($checked['type'], $allowed, true) && false !== $image && !empty($image['mime']) && in_array($image['mime'], $allowed, true)) { return 0; }
    }
    return $approved;
}
add_filter('pre_comment_approved', 'pz_comments_moderate_image_comments', 99, 2);

// Attachments use local storage without interactive filesystem credentials.
function pz_comments_local_filesystem() {
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    return new WP_Filesystem_Direct(null);
}

function pz_comments_store_uploaded_image($file, $directory, $filename) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    if (file_exists(trailingslashit($directory) . $filename)) { return false; }
    $upload_directory = static function ($uploads) use ($directory) {
        $uploads['path'] = $directory;
        $uploads['subdir'] = '';
        $uploads['error'] = false;
        return $uploads;
    };
    add_filter('upload_dir', $upload_directory);
    try {
        $result = wp_handle_upload($file, array(
            'test_form' => false,
            'unique_filename_callback' => static function () use ($filename) { return $filename; },
        ));
    } finally {
        remove_filter('upload_dir', $upload_directory);
    }
    return empty($result['error']) && !empty($result['file']);
}

function pz_comments_save_upload($comment_id) {
    // Called after WordPress accepts the comment; uploads are validated before storage.
    $files = pz_comments_uploaded_files('pz_comments_file');
    if (empty($files['name'])) { return; }
    $upload = wp_upload_dir();
    if (!empty($upload['error'])) { return; }
    $private = pz_comments_upload_directory();
    if (!$private) { return; }
    $directory = trailingslashit($private) . absint($comment_id);
    $allowed = array('image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff');
    $options = pz_comments_get_settings();
    $max_size = (int) $options['max_size_mb'] * 1048576;
    foreach (array_slice(array_keys($files['name']), 0, (int) $options['max_files']) as $index) {
        if (UPLOAD_ERR_NO_FILE === (int) $files['error'][$index]) { continue; }
        if (UPLOAD_ERR_OK !== (int) $files['error'][$index] || (int) $files['size'][$index] > $max_size || empty($files['tmp_name'][$index]) || !is_uploaded_file($files['tmp_name'][$index])) { continue; }
        $checked = wp_check_filetype_and_ext($files['tmp_name'][$index], $files['name'][$index]);
        $image = getimagesize($files['tmp_name'][$index]);
        if (empty($checked['type']) || !in_array($checked['type'], $allowed, true) || false === $image || empty($image['mime']) || !in_array($image['mime'], $allowed, true)) { continue; }
        if (!wp_mkdir_p($directory)) { continue; }
        $extension = strtolower(pathinfo($files['name'][$index], PATHINFO_EXTENSION));
        $file_hash = hash_file('sha256', $files['tmp_name'][$index]);
        if (!$extension || false === $file_hash) { continue; }
        $filename = $file_hash . '.' . $extension;
        if (!pz_comments_store_uploaded_image(array('name' => $files['name'][$index], 'type' => $checked['type'], 'tmp_name' => $files['tmp_name'][$index], 'error' => $files['error'][$index], 'size' => $files['size'][$index]), $directory, $filename)) { continue; }
        $original_name = sanitize_text_field(wp_basename($files['name'][$index]));
        $access_rules = trailingslashit($directory) . '.htaccess';
        if (!file_exists($access_rules)) { file_put_contents($access_rules, "Require all denied\nDeny from all\n"); }
        $web_config = trailingslashit($directory) . 'web.config';
        if (!file_exists($web_config)) { file_put_contents($web_config, '<?xml version="1.0"?><configuration><system.webServer><authorization><remove users="*" roles="" verbs=""/><add accessType="Deny" users="*"/></authorization></system.webServer></configuration>'); }
        $url = pz_comments_file_url($comment_id, $index + 1);
        add_comment_meta($comment_id, '_pz_comments_file', array('storage' => 'keyed-v1', 'number' => $index + 1, 'hash' => $file_hash, 'filename' => $filename, 'original_name' => $original_name, 'url' => esc_url_raw($url)), false);
    }
}
add_action('comment_post', 'pz_comments_save_upload', 10, 1);

function pz_comments_add_comment_image_box() {
    add_meta_box('pz-comments-images', __('Attached images', 'pz-comments'), 'pz_comments_render_comment_image_box', 'comment', 'normal', 'default');
}
add_action('add_meta_boxes_comment', 'pz_comments_add_comment_image_box');

function pz_comments_render_comment_image_box($comment) {
    $records = get_comment_meta($comment->comment_ID, '_pz_comments_file', false);
    usort($records, 'pz_comments_compare_image_order');
    $options = pz_comments_get_settings();
    $size = max(24, min(320, absint($options['image_display_size'])));
    wp_nonce_field('pz_comments_edit_images_' . $comment->comment_ID, 'pz_comments_edit_images_nonce');
    ?>
    <div class="pz-comments-admin-images" style="--pz-comments-image-size:<?php echo esc_attr($size); ?>px" data-max-files="<?php echo esc_attr($options['max_files']); ?>" data-max-bytes="<?php echo esc_attr((int) $options['max_size_mb'] * 1048576); ?>">
        <p><?php esc_html_e('Drag to scroll horizontally. Hold an image for 0.5 seconds to reorder it. Changes are saved when you update the comment.', 'pz-comments'); ?></p>
        <div class="pz-comments-admin-image-track">
        <?php foreach ($records as $record) :
            if (!is_array($record) || empty($record['hash']) || ($record['storage'] ?? '') !== 'keyed-v1') { continue; }
            $name = $record['original_name'] ?? $record['filename'];
            ?>
            <div class="pz-comments-admin-image-card" draggable="false" data-image-id="existing:<?php echo esc_attr($record['hash']); ?>">
                <img src="<?php echo esc_url(pz_comments_file_url($comment->comment_ID, $record['number'] ?? 0)); ?>" alt="<?php echo esc_attr($name); ?>" draggable="false">
                <div class="pz-comments-admin-image-name" title="<?php echo esc_attr($name); ?>"><?php echo esc_html($name); ?></div>
                <input type="hidden" name="pz_comments_remove[]" value="<?php echo esc_attr($record['hash']); ?>" disabled>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="pz-comments-admin-removed" hidden></div>
        <input type="hidden" name="pz_comments_image_order" value="">
        <input type="file" name="pz_comments_add[]" accept="image/*" multiple hidden>
        <p class="description"><button type="button" class="button pz-comments-admin-select-images"><?php esc_html_e('Select images', 'pz-comments'); ?></button> <?php /* translators: 1: Maximum file size in MB, 2: Maximum number of images. */ echo esc_html(sprintf(__('Maximum file size: %1$d MB. Maximum number of images: %2$d.', 'pz-comments'), $options['max_size_mb'], $options['max_files'])); ?></p>
        <p class="pz-comments-admin-image-message" role="status"></p>
    </div>
    <?php
}

function pz_comments_compare_image_order($a, $b) {
    return (int) ($a['order'] ?? $a['number'] ?? 0) <=> (int) ($b['order'] ?? $b['number'] ?? 0);
}

function pz_comments_reorder_comment_images($comment_id, $added) {
    if (empty($_POST['pz_comments_edit_images_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pz_comments_edit_images_nonce'])), 'pz_comments_edit_images_' . $comment_id) || !current_user_can('edit_comment', $comment_id)) { return; }
    if (empty($_POST['pz_comments_image_order']) || !is_string($_POST['pz_comments_image_order'])) { return; }
    $order = json_decode(sanitize_text_field(wp_unslash($_POST['pz_comments_image_order'])), true);
    if (!is_array($order)) { return; }
    $records = get_comment_meta($comment_id, '_pz_comments_file', false);
    usort($records, 'pz_comments_compare_image_order');
    $by_id = array();
    foreach ($records as $index => $record) {
        if (!is_array($record) || empty($record['hash']) || ($record['storage'] ?? '') !== 'keyed-v1') { continue; }
        $by_id['existing:' . $record['hash']] = $index;
    }
    foreach ($added as $upload_index => $hash) {
        if (isset($by_id['existing:' . $hash])) { $by_id[is_int($upload_index) ? 'new:' . $upload_index : $upload_index] = $by_id['existing:' . $hash]; }
    }
    $indices = array();
    foreach ($order as $id) {
        if (is_string($id) && isset($by_id[$id]) && !in_array($by_id[$id], $indices, true)) { $indices[] = $by_id[$id]; }
    }
    foreach ($records as $index => $record) {
        if (!in_array($index, $indices, true)) { $indices[] = $index; }
    }
    foreach ($indices as $position => $index) {
        $record = $records[$index];
        if (!is_array($record) || ($record['storage'] ?? '') !== 'keyed-v1') { continue; }
        $updated = $record;
        $updated['order'] = $position + 1;
        if ($updated !== $record) { update_comment_meta($comment_id, '_pz_comments_file', $updated, $record); }
    }
}

function pz_comments_admin_editor_settings($settings, $editor_id) {
    if (!is_admin() || !function_exists('get_current_screen')) { return $settings; }
    $screen = get_current_screen();
    if ($editor_id === 'content' && $screen && $screen->id === 'comment' && !empty(pz_comments_get_settings()['markdown_enabled'])) {
        $settings['quicktags'] = false;
    }
    return $settings;
}
add_filter('wp_editor_settings', 'pz_comments_admin_editor_settings', 10, 2);

function pz_comments_admin_editor_assets($hook) {
    if ($hook !== 'comment.php') { return; }
    pz_comments_enqueue_gallery_assets();
    wp_enqueue_style('pz-comments-admin-editor', plugins_url('css/pz-comments-admin-editor.css', __FILE__), array(), filemtime(__DIR__ . '/css/pz-comments-admin-editor.css'));
    wp_enqueue_style('pz-comments-admin-images', plugins_url('css/pz-comments-admin-images.css', __FILE__), array('pz-comments-gallery'), md5_file(__DIR__ . '/css/pz-comments-admin-images.css'));
    wp_enqueue_script('pz-comments-admin-images', plugins_url('js/pz-comments-admin-images.js', __FILE__), array('pz-comments-gallery'), md5_file(__DIR__ . '/js/pz-comments-admin-images.js'), true);
    wp_localize_script('pz-comments-admin-images', 'pzCommentsAdminImages', array(
        'add' => __('Add images', 'pz-comments'),
        'insert' => __('Insert images before this image', 'pz-comments'),
        'remove' => __('Remove image', 'pz-comments'),
        'scrollLeft' => __('Scroll left', 'pz-comments'),
        'scrollRight' => __('Scroll right', 'pz-comments'),
        'previous' => __('Move image left', 'pz-comments'),
        'next' => __('Move image right', 'pz-comments'),
        'limit' => __('The maximum number of images has been reached.', 'pz-comments'),
        /* translators: %d: Maximum file size in MB. */
        'size' => sprintf(__('The image file is too large. (Maximum: %d MB)', 'pz-comments'), pz_comments_get_settings()['max_size_mb']),
        'type' => __('Please select an image file.', 'pz-comments'),
    ));
}
add_action('admin_enqueue_scripts', 'pz_comments_admin_editor_assets');

function pz_comments_admin_editor_preview() {
    $screen = get_current_screen();
    $options = pz_comments_get_settings();
    if (!$screen || $screen->id !== 'comment') { return; }
    ob_start(); ?>
    (function(){
        var editor=document.getElementById('postdiv');
        if(!editor)return;
        if(!editor.classList.contains('pz-comments-comment-box')){
            var inside=document.createElement('div');
            inside.className='inside';
            while(editor.firstChild)inside.appendChild(editor.firstChild);
            var heading=document.createElement('h2');
            heading.className='edit-comment-author';
            heading.textContent=<?php echo wp_json_encode(__('Comment', 'pz-comments')); ?>;
            editor.classList.add('stuffbox','pz-comments-comment-box');
            editor.append(heading,inside);
        }
        <?php if (!empty($options['markdown_enabled'])) : ?>
        editor.classList.add('pz-comments-admin-comment-editor');
        <?php endif; ?>
    })();
    <?php pz_comments_add_inline_code(ob_get_clean());
    if (empty($options['markdown_enabled'])) { return; }
    require_once __DIR__ . '/lib/pz-comments-preview.php';
    pz_comments_render_markdown_preview($options, 'form#post', 'textarea#content');
}
add_action('admin_enqueue_scripts', 'pz_comments_admin_editor_preview', 20);

function pz_comments_admin_comment_form_enctype() {
    $screen = get_current_screen();
    if (!$screen || 'comment' !== $screen->id) { return; }
    pz_comments_add_inline_code("(function(){function setup(){var form=document.querySelector(\"form#post\");if(form)form.enctype=\"multipart/form-data\";}if(document.readyState===\"loading\"){document.addEventListener(\"DOMContentLoaded\",setup);}else{setup();}})();");
}
add_action('admin_enqueue_scripts', 'pz_comments_admin_comment_form_enctype', 20);

function pz_comments_process_admin_image_upload($comment_id, $file) {
    if (empty($file['name']) || UPLOAD_ERR_OK !== (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) { return false; }
    $options = pz_comments_get_settings();
    if ((int) $file['size'] > (int) $options['max_size_mb'] * 1048576) { return false; }
    $allowed = array('image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff');
    $checked = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
    $image = getimagesize($file['tmp_name']);
    if (empty($checked['type']) || !in_array($checked['type'], $allowed, true) || false === $image || empty($image['mime']) || !in_array($image['mime'], $allowed, true)) { return false; }
    $upload = wp_upload_dir();
    if (!empty($upload['error'])) { return false; }
    $private = pz_comments_upload_directory();
    if (!$private) { return false; }
    $directory = trailingslashit($private) . absint($comment_id);
    if (!wp_mkdir_p($directory)) { return false; }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $hash = hash_file('sha256', $file['tmp_name']);
    if (!$extension || false === $hash) { return false; }
    $filename = $hash . '.' . $extension;
    if (!pz_comments_store_uploaded_image($file, $directory, $filename)) { return false; }
    foreach (array('.htaccess' => "Require all denied\nDeny from all\n", 'index.php' => "<?php\n// Silence is golden.\n") as $name => $contents) {
        if (!file_exists(trailingslashit($directory) . $name)) { file_put_contents(trailingslashit($directory) . $name, $contents); }
    }
    return array('storage' => 'keyed-v1', 'hash' => $hash, 'filename' => $filename, 'original_name' => sanitize_text_field(wp_basename($file['name'])));
}

function pz_comments_existing_comment_directory($comment_id) {
    $id = (string) $comment_id;
    if (!preg_match('/^[1-9][0-9]*$/D', $id)) { return false; }
    $key = get_option('pz_comments_upload_key', '');
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9]{32}$/D', $key)) { return false; }
    $upload = wp_upload_dir();
    if (!empty($upload['error'])) { return false; }
    $base = realpath($upload['basedir']);
    if ($base === false) { return false; }
    $path = $base;
    foreach (array('pz-comments', $key, $id) as $part) {
        $path .= DIRECTORY_SEPARATOR . $part;
        // Never follow directory links outside the plugin's storage tree.
        if (is_link($path)) { return false; }
        if (file_exists($path) && !is_dir($path)) { return false; }
        if (is_dir($path) && realpath($path) !== $path) { return false; }
    }
    return $path;
}

function pz_comments_delete_attachment_file($comment_id, $record) {
    if (($record['storage'] ?? '') !== 'keyed-v1') { return false; }
    $filename = $record['filename'] ?? '';
    if (!is_string($filename) || !preg_match('/^[a-f0-9]{64}\.[a-z0-9]+$/D', $filename)) { return false; }
    $directory = pz_comments_existing_comment_directory($comment_id);
    if ($directory === false) { return false; }
    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!file_exists($path) && !is_link($path)) { return true; }
    if (!is_file($path) && !is_link($path)) { return false; }
    wp_delete_file($path);
    return !file_exists($path) && !is_link($path);
}

function pz_comments_delete_directory_contents($directory, $root) {
    if (is_link($directory)) {
        wp_delete_file($directory);
        return !is_link($directory);
    }
    $resolved = realpath($directory);
    if ($resolved === false || ($resolved !== $root && strpos($resolved, $root . DIRECTORY_SEPARATOR) !== 0)) { return false; }
    $entries = scandir($directory);
    if ($entries === false) { return false; }
    $success = true;
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') { continue; }
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($path) && !is_link($path)) {
            if (!pz_comments_delete_directory_contents($path, $root)) { $success = false; }
        } else {
            wp_delete_file($path);
            if (file_exists($path) || is_link($path)) { $success = false; }
        }
    }
    return $success && pz_comments_local_filesystem()->rmdir($directory);
}

function pz_comments_delete_comment_images($comment_id) {
    $directory = pz_comments_existing_comment_directory($comment_id);
    if ($directory === false || !is_dir($directory)) { return; }
    pz_comments_delete_directory_contents($directory, $directory);
}
add_action('deleted_comment', 'pz_comments_delete_comment_images', 10, 1);

function pz_comments_update_comment_images($comment_id) {
    if (empty($_POST['pz_comments_edit_images_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pz_comments_edit_images_nonce'])), 'pz_comments_edit_images_' . $comment_id) || !current_user_can('edit_comment', $comment_id)) { return; }
    $records = get_comment_meta($comment_id, '_pz_comments_file', false);
    $remove = isset($_POST['pz_comments_remove']) ? array_map('sanitize_text_field', wp_unslash((array) $_POST['pz_comments_remove'])) : array();
    $added = array();
    $replacements = pz_comments_uploaded_files('pz_comments_replace');
    $new_uploads = pz_comments_uploaded_files('pz_comments_add');
    foreach ($records as $record) {
        if (!is_array($record) || empty($record['hash']) || ($record['storage'] ?? '') !== 'keyed-v1') { continue; }
        $replacement = $replacements['name'][$record['hash']] ?? '';
        if (in_array($record['hash'], $remove, true)) {
            if (pz_comments_delete_attachment_file($comment_id, $record)) {
                delete_comment_meta($comment_id, '_pz_comments_file', $record);
            }
            continue;
        }
        if ($replacement !== '') {
            $file = array();
            foreach (array('name', 'type', 'tmp_name', 'error', 'size') as $key) { $file[$key] = $replacements[$key][$record['hash']] ?? ''; }
            $new = pz_comments_process_admin_image_upload($comment_id, $file);
            if ($new) {
                delete_comment_meta($comment_id, '_pz_comments_file', $record);
                $new['number'] = (int) ($record['number'] ?? 1);
                $new['order'] = (int) ($record['order'] ?? $record['number'] ?? 1);
                $added['existing:' . $record['hash']] = $new['hash'];
                add_comment_meta($comment_id, '_pz_comments_file', $new, false);
            }
        }
    }
    $current = get_comment_meta($comment_id, '_pz_comments_file', false);
    $options = pz_comments_get_settings();
    $limit = (int) $options['max_files'];
    $uploads = $new_uploads['name'];
    foreach ((array) $uploads as $index => $name) {
        if (count($current) >= $limit) { break; }
        $file = array();
        foreach (array('name', 'type', 'tmp_name', 'error', 'size') as $key) { $file[$key] = $new_uploads[$key][$index] ?? ''; }
        $new = pz_comments_process_admin_image_upload($comment_id, $file);
        if (!$new) { continue; }
        $numbers = array_map(function ($record) { return (int) ($record['number'] ?? 0); }, $current);
        $new['number'] = $numbers ? max($numbers) + 1 : 1;
        add_comment_meta($comment_id, '_pz_comments_file', $new, false);
        $current[] = $new;
        $added[$index] = $new['hash'];
    }
    pz_comments_reorder_comment_images($comment_id, $added);
}
add_action('edit_comment', 'pz_comments_update_comment_images', 10, 1);

function pz_comments_use_custom_comments($template) {
    if (!pz_comments_get_settings()['custom_comments'] || !is_singular()) { return $template; }
    return __DIR__ . '/pz-comments-template.php';
}
add_filter('comments_template', 'pz_comments_use_custom_comments', 99);
function pz_comments_render_comments_block($pre_render, $parsed_block) {
    if (null !== $pre_render || ($parsed_block['blockName'] ?? '') !== 'core/comments' || is_admin() || !is_singular()) { return $pre_render; }
    if (empty(pz_comments_get_settings()['custom_comments']) || (int) get_the_ID() !== (int) get_queried_object_id()) { return $pre_render; }
    ob_start();
    try {
        include __DIR__ . '/pz-comments-template.php';
    } finally {
        $html = ob_get_clean();
    }
    return $html;
}
add_filter('pre_render_block', 'pz_comments_render_comments_block', 10, 2);

function pz_comments_image_query_vars($vars) {
    $vars[] = 'pz_comments_image';
    $vars[] = 'pz_comments_attach';
    return $vars;
}
add_filter('query_vars', 'pz_comments_image_query_vars');

function pz_comments_can_open_files() {
    return pz_comments_get_settings()['file_access'] !== 'admin' || (is_user_logged_in() && current_user_can('manage_options'));
}

function pz_comments_serve_image() {
    $comment_id = absint(get_query_var('pz_comments_image'));
    if (!$comment_id) { return; }
    $number = absint(get_query_var('pz_comments_attach'));
    if (!$number) { status_header(404); exit; }
    nocache_headers();
    if (!pz_comments_can_open_files()) { status_header(403); exit; }
    if (!current_user_can('manage_options')) {
        $comment = get_comment($comment_id);
        if (!$comment || (string) $comment->comment_approved !== '1' || !is_post_publicly_viewable($comment->comment_post_ID) || post_password_required($comment->comment_post_ID)) { status_header(403); exit; }
    }
    $records = get_comment_meta($comment_id, '_pz_comments_file', false);
    foreach ($records as $record) {
        if (!is_array($record) || ($record['storage'] ?? '') !== 'keyed-v1' || (int) ($record['number'] ?? 0) !== $number) { continue; }
        $private = pz_comments_upload_directory();
        if (!$private || empty($record['filename']) || wp_basename($record['filename']) !== $record['filename']) { status_header(404); exit; }
        $path = trailingslashit($private) . $comment_id . '/' . $record['filename'];
        if (!is_file($path)) { status_header(404); exit; }
        $contents = pz_comments_local_filesystem()->get_contents($path);
        if (false === $contents) { status_header(404); exit; }
        $mime = wp_check_filetype($path)['type'] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($contents));
        header('X-Content-Type-Options: nosniff');
        // Binary image data must be sent unchanged.
        echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }
    status_header(404);
    exit;
}
add_action('template_redirect', 'pz_comments_serve_image');

function pz_comments_image_viewer_assets() {
    if (is_admin()) {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'comment') { return; }
    } elseif (empty($GLOBALS['pz_comments_has_viewable_images'])) {
        return;
    }
    ob_start(); ?>
    document.addEventListener('click',function(event){
        var link=event.target.closest('.pz-comments-icons a');
        if(!link)return;
        event.preventDefault();
        var overlay=document.createElement('div');
        overlay.className='pz-comments-viewer';
        overlay.setAttribute('role','dialog');
        overlay.setAttribute('aria-modal','true');
        var stage=document.createElement('div');
        stage.className='pz-comments-viewer-stage';
        var image=document.createElement('img');
        image.alt=link.querySelector('img')?link.querySelector('img').alt:'';
        var close=document.createElement('button');
        close.type='button';
        close.setAttribute('aria-label',<?php echo wp_json_encode(__('Close','pz-comments')); ?>);
        close.textContent='×';
        stage.append(image);
        var zoomBadge=document.createElement('div');
        zoomBadge.className='pz-comments-viewer-zoom';
        zoomBadge.setAttribute('role','status');
        zoomBadge.setAttribute('aria-live','polite');
        overlay.append(stage,close,zoomBadge);
        var pageWasLocked=document.documentElement.classList.contains('pz-comments-viewer-open');
        document.documentElement.classList.add('pz-comments-viewer-open');
        document.body.appendChild(overlay);
        var zoom=1,baseWidth=0,baseHeight=0,zoomTimer,zoomChanged=false,initialZoom=null;
        function showZoom(){
            var scale=image.naturalWidth?baseWidth*zoom/image.naturalWidth:1;
            zoomBadge.textContent=Math.round(scale*100)+'%';
            zoomBadge.classList.add('is-visible');
            clearTimeout(zoomTimer);
            zoomTimer=setTimeout(function(){zoomBadge.classList.remove('is-visible');},900);
        }
        function layout(){
            if(!baseWidth||!baseHeight)return;
            var width=baseWidth*zoom,height=baseHeight*zoom;
            overlay.style.overflow=(width>overlay.clientWidth||height>overlay.clientHeight)?'auto':'hidden';
            var areaWidth=Math.max(0,overlay.clientWidth,width);
            var areaHeight=Math.max(0,overlay.clientHeight,height);
            stage.style.width=areaWidth+'px';
            stage.style.height=areaHeight+'px';
            image.style.width=width+'px';
            image.style.height=height+'px';
            image.style.left=(areaWidth-width)/2+'px';
            image.style.top=(areaHeight-height)/2+'px';
            image.classList.toggle('pz-zoomed',initialZoom!==null&&zoom>initialZoom+.000001);
        }
        function fit(){
            if(!image.naturalWidth||!image.naturalHeight)return;
            var currentScale=baseWidth?baseWidth*zoom/image.naturalWidth:1;
            baseWidth=image.naturalWidth;
            baseHeight=image.naturalHeight;
            if(zoomChanged)zoom=Math.max(.01,Math.min(5,currentScale));
            else zoom=Math.max(.01,Math.min(1,Math.max(1,overlay.clientWidth)/baseWidth,Math.max(1,overlay.clientHeight)/baseHeight));
            layout();
        }
        function setZoom(value,x,y,center){
            if(!baseWidth||!image.naturalWidth)return;
            var before=image.getBoundingClientRect();
            var rx=before.width?(x-before.left)/before.width:.5;
            var ry=before.height?(y-before.top)/before.height:.5;
            var fitScale=baseWidth/image.naturalWidth;
            zoom=Math.max(.01,Math.min(5,value*fitScale))/fitScale;
            zoomChanged=true;
            layout();
            showZoom();
            var after=image.getBoundingClientRect();
            var viewport=overlay.getBoundingClientRect();
            var targetX=center?viewport.left+overlay.clientWidth/2:x;
            var targetY=center?viewport.top+overlay.clientHeight/2:y;
            overlay.scrollLeft+=after.left+rx*after.width-targetX;
            overlay.scrollTop+=after.top+ry*after.height-targetY;
        }
        function dismiss(){
            if(pan)finishPan({pointerId:pan.id});
            clearTimeout(panTimer);
            clearTimeout(zoomTimer);
            overlay.remove();
            if(!pageWasLocked)document.documentElement.classList.remove('pz-comments-viewer-open');
            document.removeEventListener('keydown',onKey);
            window.removeEventListener('resize',fit);
        }
        function onKey(event){
            if(event.key!=='Escape')return;
            event.preventDefault();
            if(initialZoom!==null&&Math.abs(zoom-initialZoom)>.000001){
                var viewport=overlay.getBoundingClientRect();
                setZoom(initialZoom,viewport.left+overlay.clientWidth/2,viewport.top+overlay.clientHeight/2,true);
                return;
            }
            dismiss();
        }
        var pan=null,suppressZoom=false,panTimer;
        image.draggable=false;
        image.style.touchAction='none';
        image.addEventListener('dragstart',function(event){event.preventDefault();});
        image.addEventListener('pointerdown',function(event){
            if(event.button!==0||event.isPrimary===false)return;
            clearTimeout(panTimer);
            suppressZoom=false;
            pan={id:event.pointerId,x:event.clientX,y:event.clientY,left:overlay.scrollLeft,top:overlay.scrollTop,active:false};
            image.setPointerCapture(event.pointerId);
        });
        image.addEventListener('pointermove',function(event){
            if(!pan||pan.id!==event.pointerId)return;
            var dx=event.clientX-pan.x,dy=event.clientY-pan.y;
            if(!pan.active&&Math.hypot(dx,dy)<5)return;
            pan.active=true;
            suppressZoom=true;
            image.classList.add('is-panning');
            event.preventDefault();
            overlay.scrollLeft=pan.left-dx;
            overlay.scrollTop=pan.top-dy;
        });
        function finishPan(event){
            if(!pan||pan.id!==event.pointerId)return;
            var id=pan.id;
            pan=null;
            image.classList.remove('is-panning');
            if(image.hasPointerCapture(id))image.releasePointerCapture(id);
            panTimer=setTimeout(function(){suppressZoom=false;},0);
        }
        image.addEventListener('pointerup',finishPan);
        image.addEventListener('pointercancel',finishPan);
        image.addEventListener('lostpointercapture',finishPan);
        image.addEventListener('load',function(){
            fit();
            initialZoom=zoom;
            var rect=image.getBoundingClientRect();
            var viewport=overlay.getBoundingClientRect();
            overlay.scrollLeft+=rect.left+rect.width/2-(viewport.left+overlay.clientWidth/2);
            overlay.scrollTop+=rect.top+rect.height/2-(viewport.top+overlay.clientHeight/2);
        });
        image.src=link.href;
        image.addEventListener('click',function(event){
            event.stopPropagation();
            if(suppressZoom){event.preventDefault();return;}
            if(initialZoom===null)return;
            var target=zoom>initialZoom+.000001?initialZoom:initialZoom*2;
            setZoom(target,event.clientX,event.clientY,true);
        });
        close.addEventListener('click',dismiss);
        overlay.addEventListener('click',function(event){if(event.target===overlay||event.target===stage)dismiss();});
        overlay.addEventListener('wheel',function(event){
            event.preventDefault();
            if(event.ctrlKey)setZoom(zoom*(event.deltaY<0?1.1:.9),event.clientX,event.clientY);
            else{overlay.scrollTop+=event.deltaY;overlay.scrollLeft+=event.deltaX;}
        },{passive:false});
        document.addEventListener('keydown',onKey);
        window.addEventListener('resize',fit);
    });
    <?php pz_comments_add_inline_code(ob_get_clean());
}
add_action('wp_footer', 'pz_comments_image_viewer_assets', 5);
add_action('admin_enqueue_scripts', 'pz_comments_image_viewer_assets', 20);

function pz_comments_render_markdown($comment_text, $comment = null) {
    if (!is_string($comment_text) || '' === $comment_text) { return $comment_text; }
    if (empty(pz_comments_get_settings()['markdown_enabled'])) { return $comment_text; }
    return pz_comments_md2html($comment_text);
}
add_filter('comment_text', 'pz_comments_render_markdown', 8, 2);

function pz_comments_display_icons($comment_text, $comment = null) {
    if (!$comment instanceof WP_Comment) { $comment = get_comment(); }
    if (!$comment instanceof WP_Comment) { return $comment_text; }
    $image_files = get_comment_meta($comment->comment_ID, '_pz_comments_file', false);
    if (!empty($image_files)) {
        usort($image_files, 'pz_comments_compare_image_order');
        $image_files = array_filter($image_files, function ($file) { return is_array($file) && ($file['storage'] ?? '') === 'keyed-v1'; });
        $image_urls = array_map(function ($file) use ($comment) {
            if (empty($file['hash'])) { return ''; }
            return pz_comments_file_url($comment->comment_ID, $file['number'] ?? 0);
        }, $image_files);
    }
    if (empty($image_urls)) { return $comment_text; }
    $image_display_size = max(24, min(320, absint(pz_comments_get_settings()['image_display_size'])));
    $can_open = pz_comments_can_open_files();
    $admin_only = pz_comments_get_settings()['file_access'] === 'admin';
    $images = '';
    if ($admin_only && !$can_open) {
        $icon_url = plugins_url('img/image.png', __FILE__);
        $images = '<br><span class="pz-comments-icons" aria-label="' . esc_attr__('Attached images', 'pz-comments') . '" style="display:inline-flex;align-items:center;gap:4px;flex-wrap:wrap;">';
        foreach ($image_urls as $index => $image_url) {
            if ($image_url === '') { continue; }
            /* translators: %d: Attachment number. */
            $title = sprintf(__('Attachment %d', 'pz-comments'), $index + 1);
            $icon = '<img src="' . esc_url($icon_url) . '" alt="' . esc_attr($title) . '" title="' . esc_attr($title) . '" width="32" height="32" style="width:32px;height:32px;">';
            $images .= $icon;
        }
        $images .= '</span>';
    } elseif ($can_open) {
        $GLOBALS['pz_comments_has_viewable_images'] = true;
        $images = '<br><span class="pz-comments-saved-gallery"><button type="button" class="pz-comments-gallery-previous" hidden>&lt;</button><span class="pz-comments-icons pz-comments-saved-track" aria-label="' . esc_attr__('Attached images', 'pz-comments') . '">';
        foreach ($image_urls as $index => $image_url) {
            if ($image_url === '') { continue; }
            /* translators: %d: Attachment number. */
            $title = sprintf(__('Attachment %d', 'pz-comments'), $index + 1);
            $images .= '<a href="' . esc_url($image_url) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url($image_url) . '" alt="' . esc_attr($title) . '" width="' . esc_attr($image_display_size) . '" height="' . esc_attr($image_display_size) . '" loading="lazy"></a>';
        }
        $images .= '</span><button type="button" class="pz-comments-gallery-next" hidden>&gt;</button></span>';
    }
    if ($admin_only) { $images .= ($can_open ? '' : '<br>') . '<span class="pz-comments-file-access-note">' . esc_html__('Only administrators can view these images.', 'pz-comments') . '</span>'; }
    return $comment_text . $images;
}
add_filter('comment_text', 'pz_comments_display_icons', 10, 2);
