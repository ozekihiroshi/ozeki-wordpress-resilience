<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/**
 * Classifies one item in one operation. No request, storage or journal access.
 * The caller binds observations to the same operation, object and field.
 * Before/after contain [event, accepted value] pairs in observation order.
 * Same-value evidence is a list of [previous, candidate] pairs observed at
 * the owner's no-change decision, never a later read or a candidate alone.
 * A field outcome cannot by itself authorize completion of an operation.
 */
final class SaveOutcome {
    public static function evaluate(
        bool $selected,
        array $before,
        array $after,
        array $sameEvidence = []
    ): string {
        if (!$selected) return 'not_selected';
        if ($before === [] && $after === []) {
            if (!self::singlePair($sameEvidence)) return 'unknown';
            [$old, $candidate] = $sameEvidence[0];
            return $old === $candidate ? 'unchanged' : 'unknown';
        }
        if ($sameEvidence !== [] || !self::singlePair($before) || $before !== $after) {
            return 'unknown';
        }
        return match ($before[0][0]) {
            'add' => 'created',
            'update' => 'updated',
            'delete' => 'deleted',
            default => 'unknown',
        };
    }

    private static function singlePair(array $items): bool {
        return array_keys($items) === [0] && is_array($items[0])
            && array_keys($items[0]) === [0, 1];
    }
}
