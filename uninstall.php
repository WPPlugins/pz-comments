<?php
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

$pz_comments_options = get_option('pz_comments_options', array());
$pz_comments_delete_images = !is_array($pz_comments_options) || !array_key_exists('delete_images_on_uninstall', $pz_comments_options) || !empty($pz_comments_options['delete_images_on_uninstall']);
if ($pz_comments_delete_images) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    $pz_comments_filesystem = new WP_Filesystem_Direct(null);
    $pz_comments_upload = wp_upload_dir();
    $pz_comments_base = empty($pz_comments_upload['error']) ? realpath($pz_comments_upload['basedir']) : false;
    if ($pz_comments_base !== false) {
        $pz_comments_root = $pz_comments_base . DIRECTORY_SEPARATOR . 'pz-comments';
        // Only remove this plugin's storage directory; never follow directory links.
        if (!is_link($pz_comments_root) && is_dir($pz_comments_root) && realpath($pz_comments_root) === $pz_comments_root) {
            $pz_comments_remove_directory = function ($directory) use (&$pz_comments_remove_directory, $pz_comments_root, $pz_comments_filesystem) {
                $resolved = realpath($directory);
                if (is_link($directory) || $resolved === false || ($resolved !== $pz_comments_root && strpos($resolved, $pz_comments_root . DIRECTORY_SEPARATOR) !== 0)) { return false; }
                $entries = scandir($directory);
                if ($entries === false) { return false; }
                $success = true;
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') { continue; }
                    $path = $directory . DIRECTORY_SEPARATOR . $entry;
                    if (is_dir($path) && !is_link($path)) {
                        if (!$pz_comments_remove_directory($path)) { $success = false; }
                    } else {
                        wp_delete_file($path);
                        if (file_exists($path) || is_link($path)) { $success = false; }
                    }
                }
                return $success && $pz_comments_filesystem->rmdir($directory);
            };
            $pz_comments_remove_directory($pz_comments_root);
        }
    }
}

delete_option('pz_comments_options');
delete_option('pz_comments_upload_key');
delete_metadata('comment', 0, '_pz_comments_file', '', true);
