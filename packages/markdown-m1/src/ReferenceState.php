<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/**
 * Immutable point-in-time snapshot of known source identities and lifecycles.
 *
 * Purity rules:
 * - Never calls WordPress DB, options, HTTP, home_url(), admin_url(), or
 *   ConstructionOperations::read().
 * - Timeline transitions (create, edit, replace, delete) return a NEW instance
 *   so later operations can never retroactively mutate an earlier evaluation.
 */
final class ReferenceState {
    /**
     * @param string $sourceUrl Canonical source origin (e.g. https://example.invalid)
     * @param array<string,array<string,string>> $media [id => ['image-url:full' => url, ...]]
     * @param array<string,array<string,mixed>> $links [canonicalUrl => ['type'=>'post-url','id'=>int,...]]
     * @param array<string,array<string,mixed>> $navigation [adminUrl => ['type'=>'wordpress-url','id'=>'admin']]
     * @param array<string,int> $formHashes [cf7Hash => formId]
     * @param array<int,bool> $deletedMedia [attachmentId => true]
     */
    public function __construct(
        public readonly string $sourceUrl,
        public readonly array $media = [],
        public readonly array $links = [],
        public readonly array $navigation = [],
        public readonly array $formHashes = [],
        public readonly array $deletedMedia = [],
    ) {}

    public static function fromInitial(
        string $sourceUrl,
        array $initial,
        array $extraLinks = [],
        array $navigation = [],
    ): self {
        $links = ($initial['links'] ?? []) + $extraLinks;
        $nav = ($initial['navigation'] ?? []) + $navigation;
        return new self(
            sourceUrl: $sourceUrl,
            media: is_array($initial['media'] ?? null) ? $initial['media'] : [],
            links: $links,
            navigation: $nav,
            formHashes: is_array($initial['form_hashes'] ?? null) ? $initial['form_hashes'] : [],
            deletedMedia: [],
        );
    }

    /**
     * Single timeline fold rule: apply ONE confirmed operation to advance
     * the known world from time (t - 1) to time t.
     *
     * Operations evaluated at time t MUST receive the state BEFORE applyOperation($op_t).
     */
    public function applyOperation(array $entry): self {
        if (($entry['state'] ?? '') !== 'registered') {
            return $this;
        }
        $media = $this->media;
        $links = $this->links;
        $deletedMedia = $this->deletedMedia;
        $changed = false;

        $endpoint = $entry['contract']['endpoint'] ?? '';
        $response = $entry['result']['response'] ?? [];
        $refValues = $entry['result']['reference_values'] ?? [];

        // Media creation / edit: record returned attachment ID and generated image URLs.
        $responseId = isset($response['id']) && is_numeric($response['id']) ? (int)$response['id'] : 0;
        if ($responseId > 0 && is_array($refValues)) {
            foreach ($refValues as $type => $value) {
                if (is_string($type) && str_starts_with($type, 'image-url:') && is_string($value) && $value !== '') {
                    $media[(string)$responseId][$type] = $value;
                    unset($deletedMedia[$responseId]);
                    $changed = true;
                }
            }
        }

        // Permanent media deletion: mark target attachment deleted ONLY for subsequent operations.
        if ($endpoint === 'wordpress.media-delete' && !empty($response['deleted'])) {
            $targetId = (int)($entry['contract']['target']['id'] ?? 0);
            if ($targetId > 0) {
                $deletedMedia[$targetId] = true;
                $changed = true;
            }
        }

        // Post / page permalink recorded on registration.
        if (is_array($refValues) && isset($refValues['post-url']) && is_string($refValues['post-url'])) {
            $outputs = is_array($entry['outputs'] ?? null) ? $entry['outputs'] : [];
            $postOutputs = array_values(array_filter($outputs, static fn($o) => ($o['type'] ?? '') === 'post'));
            $postId = $responseId > 0 ? $responseId : (count($postOutputs) === 1 ? (int)$postOutputs[0]['id'] : 0);
            if ($postId > 0) {
                $links[$refValues['post-url']] = ['type' => 'post-url', 'id' => $postId];
                $changed = true;
            }
        }

        if (!$changed) {
            return $this;
        }
        return new self(
            sourceUrl: $this->sourceUrl,
            media: $media,
            links: $links,
            navigation: $this->navigation,
            formHashes: $this->formHashes,
            deletedMedia: $deletedMedia,
        );
    }

    public function applyOperations(array $entries): self {
        $state = $this;
        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $state = $state->applyOperation($entry);
            }
        }
        return $state;
    }

    public function withLinks(array $links): self {
        return new self(
            sourceUrl: $this->sourceUrl,
            media: $this->media,
            links: $links,
            navigation: $this->navigation,
            formHashes: $this->formHashes,
            deletedMedia: $this->deletedMedia,
        );
    }

    public function withFormHashes(array $formHashes): self {
        return new self(
            sourceUrl: $this->sourceUrl,
            media: $this->media,
            links: $this->links,
            navigation: $this->navigation,
            formHashes: $formHashes,
            deletedMedia: $this->deletedMedia,
        );
    }

    public function imageState(int $id): string {
        return isset($this->deletedMedia[$id]) ? 'deleted' : 'live';
    }

    /**
     * Resolve an exact image URL against the state at this point in time.
     * Both ID-based imageState() and URL-based findImageByUrl() read the exact
     * same $this->deletedMedia table, so they can never disagree on timeline.
     */
    public function findImageByUrl(string $url): ?array {
        $found = [];
        foreach ($this->media as $id => $values) {
            $intId = (int)$id;
            $lifecycle = $this->imageState($intId);
            foreach ($values as $type => $value) {
                if ($value === $url) {
                    $found[$type.':'.$intId] = [
                        'type' => $type,
                        'id' => $intId,
                        'source_state' => $lifecycle,
                    ];
                }
            }
        }
        if (count($found) > 1) {
            $ids = array_unique(array_column($found, 'id'));
            if (count($ids) === 1 && isset($found['image-url:full:'.reset($ids)])) {
                return $found['image-url:full:'.reset($ids)];
            }
            return null;
        }
        return $found ? reset($found) : null;
    }

    public function findLink(string $baseUrl): ?array {
        if (isset($this->navigation[$baseUrl])) {
            return $this->navigation[$baseUrl];
        }
        if (isset($this->links[$baseUrl])) {
            return $this->links[$baseUrl];
        }
        foreach ($this->links as $canonical => $candidate) {
            if (($candidate['type'] ?? '') === 'post-url') {
                $matched = self::pageQuery($baseUrl, $canonical, $candidate);
                if ($matched !== null) {
                    return $matched;
                }
            }
        }
        return $this->findImageByUrl($baseUrl);
    }

    public function findFormHash(string $hash): ?int {
        return isset($this->formHashes[$hash]) ? (int)$this->formHashes[$hash] : null;
    }

    public function isLocalUrl(string $url): bool {
        $a = self::parseUrl($url);
        $b = self::parseUrl($this->sourceUrl);
        if (!$a || !$b || empty($a['host']) || empty($b['host'])) {
            return false;
        }
        $schemeA = strtolower($a['scheme'] ?? '');
        $schemeB = strtolower($b['scheme'] ?? '');
        if (!in_array($schemeA, ['http', 'https'], true) || $schemeA !== $schemeB) return false;
        $portA = $a['port'] ?? ($schemeA === 'https' ? 443 : 80);
        $portB = $b['port'] ?? ($schemeB === 'https' ? 443 : 80);
        return strtolower($a['host']) === strtolower($b['host']) && $portA === $portB;
    }

    public function absoluteUrl(string $url): ?string {
        if (preg_match('~^https?://~i', $url)) {
            $parsed = self::parseUrl($url);
            return $parsed && !empty($parsed['host']) ? $url : null;
        }
        $base = self::parseUrl($this->sourceUrl);
        if (!$base || !in_array(strtolower($base['scheme'] ?? ''), ['http', 'https'], true) || empty($base['host'])) {
            return null;
        }
        if (str_starts_with($url, '//')) {
            return $base['scheme'].':'.$url;
        }
        if (str_starts_with($url, '/')) {
            return $base['scheme'].'://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '').$url;
        }
        return null; // No guessed page-relative base, directory, or filename.
    }

    /** Pure query-preserving match against a recorded canonical URL. */
    public static function pageQuery(string $url, mixed $canonical, array $ref): ?array {
        if (!is_string($canonical)) {
            return null;
        }
        if ($url === $canonical) {
            return $ref;
        }
        $a = explode('?', $url, 2);
        $b = explode('?', $canonical, 2);
        if ($a[0] !== $b[0]) {
            return null;
        }
        $remaining = isset($a[1]) ? explode('&', $a[1]) : [];
        foreach (isset($b[1]) ? explode('&', $b[1]) : [] as $pair) {
            $key = array_search($pair, $remaining, true);
            if ($key === false) {
                return null;
            }
            unset($remaining[$key]);
        }
        foreach ($remaining as $pair) {
            if (in_array(urldecode(explode('=', $pair, 2)[0]), ['p', 'page_id', 'attachment_id', 'name', 'pagename', 'post_type', 'preview_id'], true)) {
                return null;
            }
        }
        if (!$remaining) {
            return null;
        }
        return $ref + ['url_query' => implode('&', $remaining)];
    }

    private static function parseUrl(string $url): array {
        // PHP 8.1+ is required. Decompose preserved URLs without loading WordPress or consulting runtime policy.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure recorded-state evaluation; native parsing is tested for relative, query, fragment and protocol-relative references.
        $parts = parse_url($url);
        return is_array($parts) ? $parts : [];
    }
}
