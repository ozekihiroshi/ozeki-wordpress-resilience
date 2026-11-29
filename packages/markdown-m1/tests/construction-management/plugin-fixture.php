<?php
// Synthetic mail sink and observation only. No replacement registration hooks.
add_action('wpcf7_before_send_mail',function(){update_option('fixture_submission_count',(int)get_option('fixture_submission_count',0)+1,false);});
add_filter('pre_wp_mail',function($result,$mail){$p='/tmp/member-mail.json';$rows=is_file($p)?json_decode(file_get_contents($p),true):[];$rows[]=$mail;file_put_contents($p,wp_json_encode($rows));return true;},10,2);
add_shortcode('owr_execution_probe',fn()=>'OWR_UNEXPECTED_EXECUTION');
