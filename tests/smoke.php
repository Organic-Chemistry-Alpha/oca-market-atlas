<?php
// Run with wp eval-file tests/smoke.php --user=<local-admin> in a disposable development store.
if (!defined('WP_CLI') || !WP_CLI || !in_array(wp_get_environment_type(), ['local','development'], true) || !current_user_can('manage_options')) {
    throw new RuntimeException('An administrator in a local or development WooCommerce store is required.');
}
function atlas_assert($st,$key){if(!$st){throw new RuntimeException($key);} echo 'PASS '.$key."\n";}
foreach(oca_atlas_tabs() as $slug=>$name){$_GET=array('page'=>'oca-market-atlas','tab'=>$slug); ob_start();oca_atlas_admin();$body=ob_get_clean();atlas_assert(strlen($body)>700&&str_contains($body,'<main'),$slug.' panel');}
foreach(['catalog','analytics','fulfillment','trade','backups'] as $s){atlas_assert(has_action('oca_atlas_tab_'.$s)!==false,$s.' hook');}
$old=get_option('oca_atlas_mode','auto');update_option('oca_atlas_mode',$old,false);$new=$old==='auto'?'manual':'auto';update_option('oca_atlas_mode',$new,false);
$record=get_posts(['post_type'=>'oca_atlas_revision','post_status'=>'private','title'=>'oca_atlas_mode','numberposts'=>1,'orderby'=>'ID','order'=>'DESC']);
atlas_assert($record&&oca_atlas_restore_revision($record[0]->ID)&&oca_atlas_mode()===$old,'restore prior setting');
atlas_assert(count(WC()->countries->get_countries())>60,'international country list');
