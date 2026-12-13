<?php
// Read-only checks using the real WordPress parser/KSES and recording contract.
use OzekiResilience\M1\{ConstructionContract as C,ConstructionSafety as S};
$opaque='[owr_unlisted_document ref="A-27"]';
$missing=home_url('/wp-content/uploads/owr-missing-review-image.png');
foreach ([
    [$opaque, null],
    ['[owr_execution_probe]', null],
    ['&#91;owr_execution_probe]', null],
    ['<!-- wp:latest-posts /-->', 'No source block contract: latest-posts'],
    [$opaque.' <img src="'.$missing.'">', 'Unresolved source image: '.$missing],
] as [$source,$reason]) {
    $input=['actor'=>get_current_user_id(),'route'=>'/wp/v2/pages','body'=>['content'=>$source]];
    $contract=C::describe('rest',$input);
    if ($contract['arguments']['content']!==$source) throw new RuntimeException('Recorded source changed');
    if ($reason===null) {
        if ($contract['coverage']!=='complete' || $contract['spans']) throw new RuntimeException('Opaque source held or rebound');
    } elseif ($contract['coverage']!=='incomplete' || !in_array($reason,$contract['reasons'],true)) {
        throw new RuntimeException('Missing expected diagnostic: '.$reason);
    }
}
foreach(['<script>window.OWR_PROBE=1</script>','<img src="x" onerror="alert(1)">','<a href="javascript:alert(1)">x</a>'] as $text){$input=['form'=>$text];$before=serialize($input);if(!S::form($input)||serialize($input)!==$before)throw new RuntimeException('Unsafe form accepted/original changed');}
$plan=['tail'=>[]];foreach(['tablepress.import','members.profile','flamingo.add','acf.import','markdown.import'] as $entry)$plan['tail'][]=['sequence'=>count($plan['tail'])+1,'state'=>'registered','contract'=>['coverage'=>'complete','endpoint'=>$entry,'arguments'=>['value'=>'<PLC> 001 C:\\manual\\42']]];
$before=serialize($plan);if(S::inspect($plan)||serialize($plan)!==$before)throw new RuntimeException('Structured values transformed');
echo wp_json_encode(['opaque_shortcode_preserved'=>true,'encoded_source_preserved'=>true,'unresolved_local_image_reported'=>true,'dynamic_block_held'=>true,'unsafe_cf7_html_held'=>true,'structured_values_unchanged'=>true,'real_wordpress_parsers'=>true]);
