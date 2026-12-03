<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ReferenceState.php';
require_once __DIR__.'/ConstructionBlocks.php';

/**
 * Pure reference classifier for HTML and Markdown content.
 *
 * Purity guarantees:
 * - Reads ONLY the explicit input text and immutable ReferenceState $state.
 * - Never reads static globals, ConstructionOperations::read(), home_url(),
 *   admin_url(), WordPress DB, or HTTP.
 * - Live-only source queries (e.g. url_to_postid, CF7 hash lookup, bounded
 *   301/308 redirect check) are ONLY invoked when a caller explicitly supplies
 *   a $liveLookup callback. Offline/review callers pass null and get a strictly
 *   pure, deterministic evaluation.
 */
final class PureReferenceClassifier {
    /**
     * Classify references in a single text field against $state.
     *
     * @param string $text Original source text (never mutated)
     * @param array<int,string|int> $path Path into the operation arguments
     * @param ReferenceState $state Immutable point-in-time state
     * @param string $format 'html' or 'markdown'
     * @param ?callable $liveLookup Optional live-source fallback: fn(string $kind, string $key): ?array
     * @param array<string,mixed> $contract Initial contract accumulator
     * @return array<string,mixed> Updated contract accumulator
     */
    public static function classify(
        string $text,
        array $path,
        ReferenceState $state,
        string $format = 'html',
        ?callable $liveLookup = null,
        array $contract = ['spans' => [], 'references' => [], 'reasons' => []],
    ): array {
        $rest = $format === 'html'
            ? ConstructionBlocks::captureWithState($text, $path, $contract, $state, $liveLookup)
            : self::markdownLiterals($text);

        if ($format === 'markdown' && (preg_match('/\\\\`/', $rest) || preg_match('/^(?: {4,}|\t).*\]\(/m', $rest))) {
            $contract['reasons'][] = 'Ambiguous indented or escaped Markdown context requires a source syntax contract';
        }

        // Known shortcodes (Markdown Documents, TablePress, Contact Form 7).
        $pattern = '~\[(ozeki_markdown_document|table|contact-form-7)\s+id=(?:"([A-Za-z0-9_-]+)"|\'([A-Za-z0-9_-]+)\'|([A-Za-z0-9_-]+))(?:\s+title="[^"\[\]]*")?\s*/?\]~';
        preg_match_all($pattern, $rest, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $tag = $match[1][0];
            $part = null;
            foreach ([2, 3, 4] as $i) {
                if (isset($match[$i]) && $match[$i][0] !== '') {
                    $part = $match[$i];
                    break;
                }
            }
            [$id, $offset] = $part;
            $type = $tag === 'table' ? 'table' : 'post';

            if ($tag === 'contact-form-7') {
                $formId = $state->findFormHash($id);
                if ($formId === null && $liveLookup !== null) {
                    $lookedUp = $liveLookup('cf7-hash', $id);
                    if (is_array($lookedUp) && isset($lookedUp['id'])) {
                        $formId = (int)$lookedUp['id'];
                    }
                }
                if ($formId !== null) {
                    $contract['spans'][] = [
                        'path' => $path,
                        'offset' => $offset,
                        'length' => strlen($id),
                        'literal' => $id,
                        'type' => 'cf7-hash',
                        'id' => $formId,
                        'source_hash' => $id,
                    ];
                    $rest = substr_replace($rest, str_repeat(' ', strlen($match[0][0])), $match[0][1], strlen($match[0][0]));
                    continue;
                }
            }

            if ($type === 'post' && !ctype_digit($id)) {
                $contract['reasons'][] = 'Non-numeric form/document alias needs a source identity contract';
                continue;
            }
            $contract['spans'][] = [
                'path' => $path,
                'offset' => $offset,
                'length' => strlen($id),
                'literal' => $id,
                'type' => $type,
                'id' => $type === 'post' ? (int)$id : $id,
            ];
            $rest = substr_replace($rest, str_repeat(' ', strlen($match[0][0])), $match[0][1], strlen($match[0][0]));
        }

        // Unsupported shortcode tokens remain opaque original text.
        $rest = preg_replace_callback(
            '~(?<![!\[])\\[/?([A-Za-z_][A-Za-z0-9_-]*)(?=[\\s/\\]])(?:"[^"\\r\\n]*"|\'[^\'\\r\\n]*\'|[^\\]"\'\\r\\n])*\\](?![:(])~',
            static fn($m) => in_array($m[1], ['ozeki_markdown_document', 'table', 'contact-form-7'], true) ? $m[0] : str_repeat(' ', strlen($m[0])),
            $rest,
        );

        // Images (Markdown image syntax or HTML <img>).
        $patterns = $format === 'markdown'
            ? ['~!\[[^\]\r\n]*\]\(([^\s)]+)\)~']
            : ['~<img\b[^>]*?\bsrc="([^"\s]+)"[^>]*>~i', "~<img\\b[^>]*?\\bsrc='([^'\\s]+)'[^>]*>~i"];
        foreach ($patterns as $imgPattern) {
            preg_match_all($imgPattern, $rest, $images, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($images as $image) {
                [$url, $offset] = $image[1];
                $absolute = $state->absoluteUrl($url);
                $ref = $absolute === null ? null : self::resolveImage($absolute, $state, $liveLookup);
                if ($ref !== null) {
                    $contract['spans'][] = ['path' => $path, 'offset' => $offset, 'length' => strlen($url), 'literal' => $url] + $ref;
                } elseif ($absolute === null || $state->isLocalUrl($absolute)) {
                    $contract['reasons'][] = 'Unresolved source image: '.$url;
                } else {
                    $contract['external_urls'][] = $url;
                }

                if (
                    $format === 'html'
                    && preg_match('~\bclass\s*=\s*(["\'])(.*?)\1~', $image[0][0], $classAttr, PREG_OFFSET_CAPTURE)
                    && preg_match_all('~(?:^|\s)wp-image-([1-9][0-9]*)(?=\s|$)~', $classAttr[2][0], $classes, PREG_OFFSET_CAPTURE)
                ) {
                    foreach ($classes[1] as [$id, $position]) {
                        if ($ref === null || (int)$ref['id'] !== (int)$id) {
                            $contract['reasons'][] = 'Image URL and attachment class disagree';
                        } else {
                            $contract['spans'][] = [
                                'path' => $path,
                                'offset' => $image[0][1] + $classAttr[2][1] + $position,
                                'length' => strlen($id),
                                'literal' => $id,
                                'type' => 'post',
                                'id' => (int)$id,
                                'source_state' => $ref['source_state'] ?? $state->imageState((int)$id),
                            ];
                        }
                    }
                }

                $mask = $format === 'markdown' ? $image[0] : $image[1];
                $rest = substr_replace($rest, str_repeat(' ', strlen($mask[0])), $mask[1], strlen($mask[0]));
            }
        }

        // Explicit link syntax only; never rewrite arbitrary plain-text URLs.
        $linkPatterns = $format === 'markdown'
            ? ['~(?<!!)\[[^\]\r\n]*\]\(([^\s)]+)\)~', '~^ {0,3}\[[^\]\r\n]+\]:[ \t]*<?([^\s>]+)>?~m']
            : ['~<a\b[^>]*?\bhref="([^"\s]+)"~i', "~<a\\b[^>]*?\\bhref='([^'\\s]+)'~i"];
        foreach ($linkPatterns as $linkPattern) {
            preg_match_all($linkPattern, $rest, $links, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($links as $link) {
                [$url, $offset] = $link[1];
                if (str_starts_with($url, '#')) {
                    if ($format === 'markdown') {
                        $rest = substr_replace($rest, str_repeat(' ', strlen($link[0][0])), $link[0][1], strlen($link[0][0]));
                    }
                    continue;
                }
                $absolute = $state->absoluteUrl($format === 'html' ? html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $url);
                if ($absolute !== null && !$state->isLocalUrl($absolute)) {
                    $contract['external_urls'][] = $url;
                    if ($format === 'markdown') {
                        $rest = substr_replace($rest, str_repeat(' ', strlen($link[0][0])), $link[0][1], strlen($link[0][0]));
                    }
                    continue;
                }
                if ($absolute === null) {
                    continue;
                }
                $base = explode('#', $absolute, 2)[0];
                $ref = $state->findLink($base);
                if ($ref === null && $liveLookup !== null) {
                    $ref = $liveLookup('link', $base);
                }
                if ($ref !== null) {
                    $literal = explode('#', $url, 2)[0];
                    $span = ['path' => $path, 'offset' => $offset, 'length' => strlen($literal), 'literal' => $literal] + $ref;
                    if ($format === 'html') {
                        $span['url_encoding'] = 'html';
                    }
                    $contract['spans'][] = $span;
                    $mask = $format === 'markdown' ? $link[0] : $link[1];
                    $rest = substr_replace($rest, str_repeat(' ', strlen($mask[0])), $mask[1], strlen($mask[0]));
                }
            }
        }

        // Any remaining local URL outside classified syntax is explicitly held.
        preg_match_all('~https?://[^\s<>"\')]+~', $rest, $urls, PREG_OFFSET_CAPTURE);
        foreach ($urls[0] as [$url, $offset]) {
            if ($state->isLocalUrl($url)) {
                $contract['reasons'][] = 'Unclassified local URL context: '.$url;
            } else {
                $contract['external_urls'][] = $url;
            }
            $rest = substr_replace($rest, str_repeat(' ', strlen($url)), $offset, strlen($url));
        }

        $rest = preg_replace('~\[(?:wpmem_form (?:login|register)|wpmem_profile)\]~', '', $rest);
        $rest = preg_replace('~<!-- /?wp:(?:paragraph|heading|shortcode) -->~', '', $rest);
        if (preg_match('~\[/?(?:ozeki_markdown_document|table|contact-form-7)(?=[\s/\]])|<!--\s*wp:~i', $rest)) {
            $contract['reasons'][] = 'Unclassified content reference or execution syntax';
        }

        return $contract;
    }

    public static function resolveImage(string $absoluteUrl, ReferenceState $state, ?callable $liveLookup = null): ?array {
        $ref = $state->findImageByUrl($absoluteUrl);
        if ($ref === null && $liveLookup !== null) {
            $ref = $liveLookup('image', $absoluteUrl);
        }
        return $ref;
    }

    /** Mask fenced and inline code literals without altering byte offsets. */
    public static function markdownLiterals(string $text): string {
        $fence = null;
        $offset = 0;
        foreach (preg_split('/(?<=\n)/', $text) as $line) {
            if ($fence !== null) {
                $text = substr_replace($text, preg_replace('/[^\r\n]/', ' ', $line), $offset, strlen($line));
                if (preg_match('/^ {0,3}'.preg_quote($fence[0], '/').'{'.$fence[1].',}[ \t]*\r?\n?$/D', $line)) {
                    $fence = null;
                }
            } elseif (preg_match('/^ {0,3}(`{3,}|~{3,})([^\r\n]*)/', $line, $m) && ($m[1][0] !== '`' || !str_contains($m[2], '`'))) {
                $fence = [$m[1][0], strlen($m[1])];
                $text = substr_replace($text, preg_replace('/[^\r\n]/', ' ', $line), $offset, strlen($line));
            }
            $offset += strlen($line);
        }
        return preg_replace_callback(
            '/(?<![`\\\\])(`+)(?!`)(.*?)(?<!`)\\1(?!`)/s',
            static fn($m) => preg_replace('/[^\r\n]/', ' ', $m[0]),
            $text,
        );
    }
}
