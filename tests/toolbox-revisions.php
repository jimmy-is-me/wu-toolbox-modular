<?php
/** Run only on a disposable WP-CLI site with the revision module set to 10 for posts. */
if (!defined('WP_CLI') || !WP_CLI) exit;
require_once ABSPATH.'wp-admin/includes/post.php';
if (!get_current_user_id() || !class_exists('WU_Revision_Manager')) throw new RuntimeException('Use --user with revision manager enabled.');
$id = wp_insert_post(['post_title'=>'Toolbox revision fixture','post_status'=>'draft','post_type'=>'post','post_content'=>'initial']);
if (!$id) throw new RuntimeException('Cannot create fixture.');
$ordinary = static function () use ($id) {
    return array_values(array_filter(wp_get_post_revisions($id,['order'=>'ASC']), static function ($row) {
        return !wp_is_post_autosave($row);
    }));
};
try {
    if (wp_revisions_to_keep(get_post($id)) !== 10) throw new RuntimeException('Test requires a limit of 10.');
    for ($i=1; $i<=16; $i++) wp_update_post(['ID'=>$id,'post_content'=>'version '.$i]);
    wp_create_post_autosave(['post_ID'=>$id,'post_type'=>'post','post_title'=>'autosave','post_content'=>'draft copy']);
    wp_update_post(['ID'=>$id,'post_content'=>'latest']);
    $rows = $ordinary();
    if (count($rows)!==10 || !wp_get_post_autosave($id)) throw new RuntimeException('Autosave changed the ordinary limit.');
    $source = $rows[0];
    wp_restore_post_revision($source->ID);
    clean_post_cache($id);
    if (!get_post($source->ID) || count($ordinary())!==10 || get_post($id)->post_content!==$source->post_content) {
        throw new RuntimeException('Restore failed or deleted its source.');
    }
    $before = wp_list_pluck($ordinary(),'ID');
    wp_update_post(['ID'=>$id,'post_content'=>$source->post_content]);
    if ($before!==wp_list_pluck($ordinary(),'ID')) throw new RuntimeException('Duplicate save.');
    WP_CLI::success('Revision limits, autosave, restore and duplicate suppression passed.');
} finally {
    wp_delete_post($id,true);
}
