<?php
// Read-only checks using the real WordPress parser/KSES and recording contract.
use OzekiResilience\M1\{ConstructionContract as C,ConstructionSafety as S};
$cases=['[owr_execution_probe]','&#91;owr_execution_probe]','<!-- wp:latest-posts /-->'];
foreach($cases as $value){$input=['actor'=>get_current_user_id(),'route'=>'/wp/v2/pages','body'=>['content'=>$value]];$before=serialize($input);$c=C::describe('rest',$input);if($c['coverage']==='complete'||serialize($input)!==$before)throw new RuntimeException('Execution syntax accepted or original changed');}
foreach(['<script>window.OWR_PROBE=1</script>','<img src="x" onerror="alert(1)">','<a href="javascript:alert(1)">x</a>'] as $text){$input=['form'=>$text];$before=serialize($input);if(!S::form($input)||serialize($input)!==$before)throw new RuntimeException('Unsafe form accepted/original changed');}
$plan=['tail'=>[]];foreach(['tablepress.import','members.profile','flamingo.add','acf.import','markdown.import'] as $entry)$plan['tail'][]=['sequence'=>count($plan['tail'])+1,'state'=>'registered','contract'=>['coverage'=>'complete','endpoint'=>$entry,'arguments'=>['value'=>'<PLC> 001 C:\\manual\\42']]];
$before=serialize($plan);if(S::inspect($plan)||serialize($plan)!==$before)throw new RuntimeException('Structured values transformed');
echo wp_json_encode(['unknown_shortcode_held'=>true,'encoded_shortcode_held'=>true,'dynamic_block_held'=>true,'unsafe_cf7_html_held'=>true,'structured_values_unchanged'=>true,'real_wordpress_parsers'=>true]);
