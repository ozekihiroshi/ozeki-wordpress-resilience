<?php
declare(strict_types=1);
/**
 * Proves pure point-in-time reference evaluation:
 * 1. ReferenceState + PureReferenceClassifier run with ZERO WordPress globals
 *    (no home_url, no admin_url, no DB, no HTTP, no ConstructionOperations).
 * 2. Exact Op15(edit -> ID 26) -> Op16(embed ID 26) -> Op20(delete ID 26) ->
 *    Op21(replace with live image) passes ConstructionReferenceReview with
 *    zero false reference_evidence_conflict.
 * 3. Adding later deletions never alters earlier point-in-time evaluations.
 * 4. Post-deletion references report 'deleted' consistently for both ID and URL.
 * 5. Genuine ID/URL conflicts remain strictly rejected.
 */
use OzekiResilience\M1\PureReferenceClassifier;
use OzekiResilience\M1\ReferenceState;

if (!in_array('--part2', $argv ?? [], true)) {
    define('ABSPATH', __DIR__.'/');
}

function pure_check(bool $ok, string $why): void {
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

if (!in_array('--part2', $argv ?? [], true)) {
// --- Part 1: Strict zero-WordPress-globals purity test ---
require_once __DIR__.'/../src/ReferenceState.php';
require_once __DIR__.'/../src/PureReferenceClassifier.php';

pure_check(!function_exists('home_url'), 'Test setup expected no home_url() during purity phase');
pure_check(!class_exists(\OzekiResilience\M1\ConstructionOperations::class, false), 'Test setup expected no ConstructionOperations during purity phase');

$sourceUrl = 'https://pure.invalid';
$baselineUrl = $sourceUrl.'/uploads/base-5.png';
$editedUrl = $sourceUrl.'/uploads/edited-26.png';

$state0 = ReferenceState::fromInitial($sourceUrl, [
    'media' => ['5' => ['image-url:full' => $baselineUrl]],
    'links' => [$sourceUrl.'/about/' => ['type' => 'post-url', 'id' => 10]],
    'navigation' => [$sourceUrl.'/wp-admin/' => ['type' => 'wordpress-url', 'id' => 'admin']],
]);

$opEdit = [
    'sequence' => 15,
    'state' => 'registered',
    'contract' => ['endpoint' => 'wordpress.media-edit', 'target' => ['type' => 'post', 'id' => 5]],
    'result' => [
        'response' => ['id' => 26],
        'reference_values' => ['image-url:full' => $editedUrl],
    ],
    'outputs' => [['type' => 'post', 'id' => 26]],
];

$opDelete26 = [
    'sequence' => 20,
    'state' => 'registered',
    'contract' => ['endpoint' => 'wordpress.media-delete', 'target' => ['type' => 'post', 'id' => 26]],
    'result' => ['response' => ['deleted' => true, 'previous' => ['id' => 26]]],
    'outputs' => [],
];

$opDelete5 = [
    'sequence' => 25,
    'state' => 'registered',
    'contract' => ['endpoint' => 'wordpress.media-delete', 'target' => ['type' => 'post', 'id' => 5]],
    'result' => ['response' => ['deleted' => true, 'previous' => ['id' => 5]]],
    'outputs' => [],
];

$state15 = $state0->applyOperation($opEdit);
$state20 = $state15->applyOperation($opDelete26);
$state25 = $state20->applyOperation($opDelete5);

// Immutability check: later deletions MUST NOT mutate earlier states.
pure_check($state15->imageState(26) === 'live', 'State at Op15 was mutated by Op20 deletion');
pure_check(($state15->findImageByUrl($editedUrl)['source_state'] ?? null) === 'live', 'URL state at Op15 disagreed with ID state');
pure_check($state20->imageState(26) === 'deleted', 'State at Op20 did not mark ID 26 deleted');
pure_check(($state20->findImageByUrl($editedUrl)['source_state'] ?? null) === 'deleted', 'URL state at Op20 disagreed with ID state');
pure_check($state20->imageState(5) === 'live', 'Deleting ID 26 affected baseline ID 5');
pure_check($state25->imageState(5) === 'deleted', 'Baseline image ID 5 deletion not tracked');
pure_check(($state25->findImageByUrl($baselineUrl)['source_state'] ?? null) === 'deleted', 'Baseline image URL did not reflect deletion');

// Pure block + gallery + <img> classification at Op16 (using $state15) vs after Op20 (using $state20).
$embedHtml = '<!-- wp:gallery {"ids":[26],"columns":2} -->'
    .'<!-- wp:image {"id":26,"url":"'.$editedUrl.'"} -->'
    .'<figure class="wp-block-image"><img src="'.$editedUrl.'" class="wp-image-26"/></figure>'
    .'<!-- /wp:image --><!-- /wp:gallery -->'
    .'<a href="/about/#team">About</a>';

$atOp16 = PureReferenceClassifier::classify($embedHtml, ['content'], $state15, 'html', null);
pure_check($atOp16['reasons'] === [], 'Pure Op16 classification had unexpected reasons: '.json_encode($atOp16['reasons']));
foreach ($atOp16['json_spans'] as $span) {
    foreach ($span['references'] as $ref) {
        pure_check(($ref['source_state'] ?? null) === 'live', 'Op16 block/gallery ref was not live: '.json_encode($ref));
    }
}
foreach ($atOp16['spans'] as $span) {
    if ($span['type'] === 'post' || str_starts_with($span['type'], 'image-url:')) {
        pure_check(($span['source_state'] ?? null) === 'live', 'Op16 HTML image ref was not live: '.json_encode($span));
    }
}
// Root-relative link resolved via explicit $state15->sourceUrl (with NO home_url() defined!).
$aboutSpan = array_values(array_filter($atOp16['spans'], static fn($s) => $s['type'] === 'post-url'));
pure_check(count($aboutSpan) === 1 && $aboutSpan[0]['id'] === 10, 'Root-relative link failed without home_url()');

// Same HTML classified AFTER deletion ($state20): EVERY ref (gallery ID, image ID, image URL, img src, wp-image class) is 'deleted'.
$afterDelete = PureReferenceClassifier::classify($embedHtml, ['content'], $state20, 'html', null);
pure_check($afterDelete['reasons'] === [], 'Post-delete classification rejected dangling reference unexpectedly');
foreach ($afterDelete['json_spans'] as $span) {
    foreach ($span['references'] as $ref) {
        pure_check(($ref['source_state'] ?? null) === 'deleted', 'Post-delete block/gallery ref was not deleted: '.json_encode($ref));
    }
}
foreach ($afterDelete['spans'] as $span) {
    if ($span['type'] === 'post' || str_starts_with($span['type'], 'image-url:')) {
        pure_check(($span['source_state'] ?? null) === 'deleted', 'Post-delete HTML image ref was not deleted: '.json_encode($span));
    }
}

// True ID/URL mismatch MUST still be detected.
$mismatchHtml = '<!-- wp:image {"id":26,"url":"'.$baselineUrl.'"} --><img src="'.$baselineUrl.'" class="wp-image-26"/><!-- /wp:image -->';
$mismatch = PureReferenceClassifier::classify($mismatchHtml, ['content'], $state15, 'html', null);
pure_check(in_array('Unresolved/disagreeing block image URL', $mismatch['reasons'], true), 'Block ID/URL mismatch was not rejected');
pure_check(in_array('Image URL and attachment class disagree', $mismatch['reasons'], true), 'HTML class/URL mismatch was not rejected');

echo "PASS Part 1: zero-WP-globals pure ReferenceState + PureReferenceClassifier\n";
}

// --- Part 2: Full ConstructionReferenceReview::run() regression for Op15 -> Op16 -> Op20 -> Op21 ---
// Run in a clean child process so Part 1 has zero WordPress shims and Part 2 loads construction-management.php without ABSPATH redefinition warnings.
if (!in_array('--part2', $argv ?? [], true)) {
    $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --part2';
    passthru($cmd, $code);
    exit($code);
}
function serialize_block_attributes($a) { return json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
require __DIR__.'/construction-management.php';
require_once __DIR__.'/media-observation-fixture.php';
require_once __DIR__.'/../src/ConstructionReferenceReview.php';
require_once __DIR__.'/../src/ConstructionFollow.php';

use OzekiResilience\M1\ConstructionContract as C;
use OzekiResilience\M1\ConstructionFollow as F;
use OzekiResilience\M1\ConstructionInitialReferences as I;
use OzekiResilience\M1\ConstructionOperations as Ops;
use OzekiResilience\M1\ConstructionReferenceReview as R;
use OzekiResilience\M1\ConstructionTransfer as T;
use OzekiResilience\M1\Store as ReviewStore;

$options = [];
$home = home_url();
$origUrl = $home.'/uploads/orig-12.png';
$editUrl = $home.'/uploads/edit-26.png';

$files = [
    'content.json' => wp_json_encode(['tables' => ['posts' => [], 'users' => [['ID' => 7]], 'postmeta' => []]]),
    I::PATH => wp_json_encode(['schema' => 'owr-construction-initial-references-3', 'media' => [], 'links' => [], 'contents' => []]),
];
$packet = Ops::initialSave(static fn() => [['source_url' => $home], $files]);

// Op 1: upload original image 12.
$n1 = Ops::begin('rest', [
    'route' => '/wp/v2/media',
    'body' => [],
    'upload' => ['base64' => base64_encode('orig'), 'content_type' => 'image/png', 'content_disposition' => 'attachment; filename="orig-12.png"'],
]);
Ops::finish($n1, ['response' => ['id' => 12], 'reference_values' => ['image-url:full' => $origUrl]]);

// Op 2 (analogous to Op 15): edit image 12 -> produces new image 26.
$n2 = Ops::begin('rest', [
    'method' => 'POST',
    'route' => '/wp/v2/media/12/edit',
    'body' => ['src' => $origUrl, 'modifiers' => [['type' => 'rotate', 'args' => ['angle' => 90]]]],
]);
Ops::finish($n2, ['response' => ['id' => 26], 'reference_values' => ['image-url:full' => $editUrl]]);

// Op 3 (analogous to Op 16): embed image 26 in page (block + gallery + <img>) while image 26 is LIVE.
$pageWith26 = '<!-- wp:gallery {"ids":[26],"columns":2} -->'
    .'<!-- wp:image {"id":26,"url":"'.$editUrl.'"} -->'
    .'<figure class="wp-block-image"><img src="'.$editUrl.'" class="wp-image-26"/></figure>'
    .'<!-- /wp:image --><!-- /wp:gallery -->';
$n3 = Ops::begin('rest', ['actor' => 7, 'route' => '/wp/v2/pages', 'body' => ['content' => $pageWith26]]);
Ops::finish($n3, ['response' => ['id' => 50], 'reference_values' => ['post-url' => $home.'/page-50/']]);

// Snapshot Op 3's review BEFORE Op 4 (deletion) exists.
$reviewBeforeDelete = R::run($packet, Ops::read());
pure_check($reviewBeforeDelete['state'] === 'complete', 'Review before delete failed: '.json_encode($reviewBeforeDelete['after']));

// Op 4 (analogous to Op 20): permanently delete image 26.
$n4 = Ops::begin('rest', ['method' => 'DELETE', 'route' => '/wp/v2/media/26', 'body' => [], 'query' => ['force' => 'true']]);
Ops::finish($n4, ['response' => ['deleted' => true, 'previous' => ['id' => 26]]]);

// Op 5 (analogous to Op 21): update page 50 replacing image 26 with live image 12.
$pageWith12 = '<!-- wp:image {"id":12,"url":"'.$origUrl.'"} --><figure><img src="'.$origUrl.'" class="wp-image-12"/></figure><!-- /wp:image -->';
$n5 = Ops::begin('rest', ['actor' => 7, 'route' => '/wp/v2/pages/50', 'body' => ['content' => $pageWith12]]);
Ops::finish($n5, ['response' => ['id' => 50]]);

// Run full ConstructionTransfer::flush + load (which executes ConstructionReferenceReview::run over ALL 5 ops).
$journal = Ops::read();
$memory = new ConstructionMemory();
$transfer = new T(new ReviewStore($memory, ['bucket' => 'isolated', 'prefix' => 'pure-sample/']));
$ref = $transfer->flush($packet, $journal);
$kit = $transfer->load($ref);
$reviewAfterDelete = $kit['reference_review'];

pure_check($reviewAfterDelete['state'] === 'complete', 'Op15->Op16->Op20->Op21 falsely failed after deletion: '.json_encode($reviewAfterDelete['after']));
pure_check($reviewAfterDelete['after']['operation:3'] === [], 'Op16 (seq 3) had false conflict: '.json_encode($reviewAfterDelete['after']['operation:3']));
pure_check($reviewAfterDelete['after']['operation:3'] === $reviewBeforeDelete['after']['operation:3'], 'Later deletion altered earlier Op16 evaluation');

// Verify ConstructionFollow can actually replay all 5 operations cleanly in sequence!
$map = ['user:7' => 700];
$tail = $kit['effective_tail'];
// Op 1: upload 12 -> target 112
F::prepare($tail[0], 0, $map);
$map['post:12'] = 112;
$map['image-url:full:12'] = 'https://target.invalid/uploads/orig-112.png';
// Op 2: edit 12 -> target 126
F::prepare($tail[1], 1, $map);
$map['post:26'] = 126;
$map['image-url:full:26'] = 'https://target.invalid/uploads/edit-126.png';
// Op 3: embed 26 (LIVE at Op 3) -> target page 150
$prep3 = F::prepare($tail[2], 2, $map);
pure_check(str_contains($prep3['arguments']['content'], '"ids":[126]') && str_contains($prep3['arguments']['content'], '"id":126'), 'Op16 block/gallery IDs not rebound');
pure_check(str_contains($prep3['arguments']['content'], 'https://target.invalid/uploads/edit-126.png'), 'Op16 image URL not rebound');
$map['post:50'] = 150;
// Op 4: delete 26
$prep4 = F::prepare($tail[3], 3, $map);
pure_check($prep4['target'] === 126, 'Delete target mismatch');
$map = F::accept($tail[3], true, $map);
// Op 5: replace with 12
$prep5 = F::prepare($tail[4], 4, $map);
pure_check($prep5['target'] === 150 && str_contains($prep5['arguments']['content'], '"id":112'), 'Op21 replacement page failed');

echo "PASS Part 2: Op15->Op16->Op20->Op21 full review + sequential ConstructionFollow replay\n";
