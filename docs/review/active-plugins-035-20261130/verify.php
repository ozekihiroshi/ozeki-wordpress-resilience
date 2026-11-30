<?php
// Read-only check. WP-CLI evaluates this file in a method scope; avoid globals.
$before=['tablepress/tablepress.php','advanced-custom-fields/acf.php','contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php','ozeki-markdown-documents/ozeki-markdown-documents.php','ozeki-resilience/ozeki-wordpress-resilience.php','wp-members/wp-members.php'];
$baseline='b3a5a0759e0c65754ff2c648b159a4e467468b40dfd2551f12013bff952771f3';
$hash=static fn($v)=>hash('sha256',wp_json_encode(serialize($v)));
if($hash($before)!==$baseline)throw new RuntimeException('Recorded baseline hash mismatch');
$current=get_option('active_plugins');$sorted=$before;sort($sorted);
if($current!==$sorted)throw new RuntimeException('Current plugin list differs from standard sorted baseline');
$source=file_get_contents(ABSPATH.'wp-admin/includes/plugin.php');
$sorting=str_contains($source,'sort( $current );');
if(!$sorting)throw new RuntimeException('Inspect WordPress activation ordering');
echo wp_json_encode(['baseline_hash'=>$baseline,'current_hash'=>$hash($current),'before'=>$before,'after'=>$current,'same_plugins'=>true,'standard_activation_sort_present'=>$sorting,'no_plugin_added_or_removed'=>true],JSON_PRETTY_PRINT);
