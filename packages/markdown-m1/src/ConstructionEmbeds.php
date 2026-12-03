<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ReferenceState.php';
require_once __DIR__.'/PureReferenceClassifier.php';
require_once __DIR__.'/ConstructionBlocks.php';

/**
 * Live-source adapter and compatibility facade over ReferenceState + PureReferenceClassifier.
 *
 * All syntax classification and point-in-time reference resolution live in the
 * pure layer (ReferenceState + PureReferenceClassifier). This class is ONLY
 * responsible for gathering live WordPress facts (DB/HTTP/current journal) when
 * called during live capture, and adapting legacy $sourceContext callers.
 */
final class ConstructionEmbeds {
    public static function navigation(): array {
        return function_exists('admin_url') ? [admin_url() => ['type' => 'wordpress-url', 'id' => 'admin']] : [];
    }

    private static array $sourceContext = [];
    private static array $redirectObservations = [];

    public static function withSourceContext(array $context, callable $fn): mixed {
        $before = self::$sourceContext;
        self::$sourceContext = $context;
        try {
            return $fn();
        } finally {
            self::$sourceContext = $before;
        }
    }

    public static function observeMedia(): array {
        $media = [];
        if (function_exists('get_posts') && function_exists('wp_get_attachment_metadata')) {
            foreach (get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1, 'fields' => 'ids']) as $id) {
                $values = ['image-url:full' => wp_get_attachment_url($id)];
                $metadata = wp_get_attachment_metadata($id);
                foreach ($metadata['sizes'] ?? [] as $size => $unused) {
                    $r = wp_get_attachment_image_src($id, $size);
                    if ($r) {
                        $values['image-url:'.$size] = $r[0];
                    }
                }
                $media[(string)$id] = $values;
            }
        }
        return $media;
    }

    /**
     * Build an explicit (ReferenceState, ?callable $liveLookup) pair from either
     * the explicit $context array or the live WordPress source.
     *
     * @return array{0:ReferenceState,1:?callable}
     */
    public static function buildEvaluationContext(?array $context = null): array {
        $ctx = $context ?? (self::$sourceContext ?: ['media' => self::observeMedia()]);
        $offline = !empty($ctx['offline']);
        $sourceUrl = is_string($ctx['source_url'] ?? null) && $ctx['source_url'] !== ''
            ? $ctx['source_url']
            : (function_exists('home_url') ? (string)home_url() : '');
        $navigation = $ctx['navigation'] ?? ($offline ? [] : self::navigation());
        $entries = $offline
            ? (is_array($ctx['recorded_operations'] ?? null) ? $ctx['recorded_operations'] : [])
            : []; // Current observations are already current; only a historical baseline is replayed.
        $media=is_array($ctx['media']??null)?$ctx['media']:[];
        $deleted=is_array($ctx['deleted_media']??null)?$ctx['deleted_media']:[];
        // A deleted asset has no current WordPress row. Keep its explicitly
        // recorded tombstone, never historical live URLs over current values.
        if(!$offline&&$context===null&&!self::$sourceContext&&class_exists(ConstructionOperations::class)){
            $past=(new ReferenceState($sourceUrl))->applyOperations(ConstructionOperations::read()['entries']??[]);
            foreach($past->deletedMedia as $id=>$yes)if(!isset($media[$id])){
                $deleted[$id]=true;$media[$id]=$past->media[$id]??[];
            }
        }

        $state = (new ReferenceState(
            sourceUrl: $sourceUrl,
            media: $media,
            links: is_array($ctx['links'] ?? null) ? $ctx['links'] : [],
            navigation: is_array($navigation) ? $navigation : [],
            formHashes: is_array($ctx['form_hashes'] ?? null) ? $ctx['form_hashes'] : [],
            deletedMedia: $deleted,
        ))->applyOperations($entries);

        $liveLookup = self::makeLiveLookup($state, $ctx, $offline);
        return [$state, $liveLookup];
    }

    /** @return array{0:ReferenceState,1:?callable} */
    public static function currentEvaluationContext(): array {
        return self::buildEvaluationContext(null);
    }

    public static function capture(string $text, array $path, array &$contract, string $format = 'html'): void {
        [$state, $liveLookup] = self::buildEvaluationContext(null);
        $contract = PureReferenceClassifier::classify($text, $path, $state, $format, $liveLookup, $contract);
    }

    public static function captureMany(array $texts, array &$contract): void {
        [$state, $liveLookup] = self::buildEvaluationContext(null);
        foreach ($texts as [$text, $path, $format]) {
            $contract = PureReferenceClassifier::classify($text, $path, $state, $format, $liveLookup, $contract);
        }
    }

    public static function imageReference(string $url): ?array {
        [$state, $liveLookup] = self::buildEvaluationContext(null);
        $absolute = $state->absoluteUrl($url);
        if ($absolute === null) {
            return null;
        }
        return PureReferenceClassifier::resolveImage($absolute, $state, $liveLookup);
    }

    public static function imageState(int $id): string {
        [$state] = self::buildEvaluationContext(null);
        return $state->imageState($id);
    }

    private static function makeLiveLookup(ReferenceState $state, array $ctx, bool $offline): ?callable {
        $allowRedirects = !empty($ctx['observe_redirects']);
        if ($offline && !$allowRedirects) {
            return null;
        }
        $allowLiveLinks = !$offline && !array_key_exists('links', $ctx);
        $allowLiveMedia = !$offline && !array_key_exists('media', $ctx);
        $allowLiveCf7 = !$offline;

        if (!$allowRedirects && !$allowLiveLinks && !$allowLiveMedia && !$allowLiveCf7) {
            return null;
        }

        return static function (string $kind, string $key) use ($state, $ctx, $allowRedirects, $allowLiveLinks, $allowLiveMedia, $allowLiveCf7): ?array {
            if ($kind === 'cf7-hash' && $allowLiveCf7 && function_exists('wpcf7_get_contact_form_by_hash')) {
                $form = wpcf7_get_contact_form_by_hash($key);
                if ($form && $form->hash(strlen($key)) === $key) {
                    return ['id' => (int)$form->id()];
                }
                return null;
            }
            if ($kind === 'image' && $allowLiveMedia && function_exists('attachment_url_to_postid')) {
                $id = attachment_url_to_postid($key);
                if ($id && $state->imageState((int)$id) === 'live' && wp_get_attachment_url($id) === $key) {
                    return ['type' => 'image-url:full', 'id' => (int)$id, 'source_state' => 'live'];
                }
                return null;
            }
            if ($kind === 'link') {
                if ($allowLiveLinks && function_exists('url_to_postid') && function_exists('get_permalink')) {
                    $id = url_to_postid($key);
                    if ($id) {
                        $matched = ReferenceState::pageQuery($key, get_permalink($id), ['type' => 'post-url', 'id' => (int)$id]);
                        if ($matched !== null) {
                            return $matched;
                        }
                    }
                }
                if ($allowRedirects) {
                    return self::observeRedirect($key, $state, $ctx);
                }
            }
            return null;
        };
    }

    /** Bounded, source-only observation. No redirects are followed and no target is inferred from a URL number. */
    private static function observeRedirect(string $url, ReferenceState $state, array $ctx): ?array {
        if (!function_exists('wp_safe_remote_head')) {
            return null;
        }
        $home = function_exists('wp_parse_url') ? wp_parse_url($state->sourceUrl) : parse_url($state->sourceUrl);
        $parts = function_exists('wp_parse_url') ? wp_parse_url($url) : parse_url($url);
        $path = rawurldecode($parts['path'] ?? '/');
        if (
            !$state->isLocalUrl($url)
            || ($parts['scheme'] ?? '') !== ($home['scheme'] ?? '')
            || isset($parts['query']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('~(?:wp-admin|wp-login|wp-json|wp-cron|xmlrpc|\.php|[\\\\\x00-\x20])~i', $path)
        ) {
            return null;
        }
        if (array_key_exists($url, self::$redirectObservations)) {
            $observed = self::$redirectObservations[$url];
        } else {
            if (count(self::$redirectObservations) >= 8) {
                return null;
            }
            self::$redirectObservations[$url] = null;
            $response = wp_safe_remote_head($url, ['timeout' => 2, 'redirection' => 0, 'limit_response_size' => 1, 'cookies' => []]);
            if (is_wp_error($response)) {
                return null;
            }
            $status = wp_remote_retrieve_response_code($response);
            $location = wp_remote_retrieve_header($response, 'location');
            if (!in_array($status, [301, 308], true) || !is_string($location)) {
                return null;
            }
            $target = $state->absoluteUrl($location);
            $targetScheme = function_exists('wp_parse_url') ? wp_parse_url($target ?? '', PHP_URL_SCHEME) : parse_url($target ?? '', PHP_URL_SCHEME);
            if ($target === null || !$state->isLocalUrl($target) || $targetScheme !== ($home['scheme'] ?? '') || str_contains($target, '?') || str_contains($target, '#')) {
                return null;
            }
            $observed = ['status' => $status, 'location' => $target];
            self::$redirectObservations[$url] = $observed;
        }
        if (!$observed) {
            return null;
        }
        $target = $observed['location'];
        $ref = $state->links[$target] ?? null;
        if ($ref === null && !array_key_exists('links', $ctx) && function_exists('url_to_postid')) {
            $id = url_to_postid($target);
            if ($id && get_permalink($id) === $target) {
                $ref = ['type' => 'post-url', 'id' => (int)$id];
            }
        }
        return $ref ? ($ref + ['source_redirect' => $observed]) : null;
    }
}
