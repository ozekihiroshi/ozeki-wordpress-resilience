<?php
declare(strict_types=1);
define('ABSPATH', __DIR__.'/');
require __DIR__.'/../src/SaveOutcome.php';
use OzekiResilience\M1\SaveOutcome;

$raw = "  # 日本語 \\ %20\n[table id=3 /]\n";
$update = [['update', $raw]];
$same = [[$raw, $raw]];
$cases = [
    'not in scope' => ['not_selected', false, [], []],
    'unrelated hook' => ['not_selected', false, $update, $update],
    'new' => ['created', true, [['add','0']], [['add','0']]],
    'raw' => ['updated', true, $update, $update],
    'empty value is not deletion' => ['updated', true, [['update','']], [['update','']]],
    'explicit deletion' => ['deleted', true, [['delete','']], [['delete','']]],
    'same' => ['unchanged', true, [], [], $same],
    'same structured' => ['unchanged', true, [], [], [[['cell'=>'0'],['cell'=>'0']]]],
    'different types' => ['unknown', true, [], [], [[0,'0']]],
    'no observation' => ['unknown', true, [], []],
    'candidate alone' => ['unknown', true, [], [], [[$raw]]],
    'ambiguous same' => ['unknown', true, [], [], array_merge($same,$same)],
    'interrupted' => ['unknown', true, $update, []],
    'after only' => ['unknown', true, [], $update],
    'failed delete' => ['unknown', true, [['delete','']], []],
    'changed value' => ['unknown', true, $update, [['update',trim($raw)]]],
    'wrong kind' => ['unknown', true, $update, [['add',$raw]]],
    'unsupported' => ['unknown', true, [['other',1]], [['other',1]]],
    'multiple writes' => ['unknown', true, array_merge($update,$update), array_merge($update,$update)],
    'contradiction' => ['unknown', true, $update, $update, $same],
    'missing completion with candidate' => ['unknown', true, $update, [], $same],
    'malformed' => ['unknown', true, [['update']], [['update']]],
    'next save' => ['updated', true, $update, $update],
];
foreach ($cases as $label=>$case) {
    $expected = array_shift($case);
    $original = $case;
    foreach ([1,2] as $run) {
        $actual = SaveOutcome::evaluate(...$case);
        if ($actual !== $expected || $case !== $original) {
            throw new RuntimeException("$label expected $expected, got $actual");
        }
    }
}
echo 'PASS '.count($cases)." field outcomes, repeated without state\n";
