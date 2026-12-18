<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Site;

use Dom\HTMLDocument;
use Illuminate\Support\Str;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\ContentRestriction\Restrictions;

/** @internal Public previews are plain text, never fragments of a tag or raw markup. */
final class Preview
{
    public static function enabled(EntryTranslation $translation): bool
    {
        $options = app(Restrictions::class)->preview($translation->entry);

        return in_array($options['preview'] ?? null, ['manual', 'words', 'percent', 'paragraphs', 'divider'], true);
    }

    /** @return list<string> */
    public static function paragraphs(EntryTranslation $translation): array
    {
        $options = app(Restrictions::class)->preview($translation->entry);
        $mode = $options['preview'] ?? 'none';
        if ($mode === 'none') {
            return [];
        }
        $excerpt = $options['excerpt'] ?? '';
        if ($mode === 'manual' && is_string($excerpt) && trim($excerpt) !== '') {
            return [$excerpt];
        }
        $source = $options['source'] ?? 'body';
        if (! is_string($source) || $source === '' || ($mode === 'manual' && $source === 'body')) {
            return [];
        }
        $field = $translation->entry->schema()->field($source);
        $value = $translation->completeData()[$source] ?? null;
        if (! is_string($value) || $value === '' || ! in_array($field?->type, ['rich_text', 'text', 'textarea'], true)) {
            return [];
        }
        if ($field->type === 'rich_text') {
            $body = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$value, LIBXML_NOERROR, 'UTF-8')->body;
            if ($body === null) {
                return [];
            }
            $divider = $body->querySelector('hr[data-paywall]');
            if ($mode === 'divider' && $divider === null) {
                return [];
            }
            // A preview never crosses a divider or includes a conditional block.
            for ($node = $divider; $node !== null && $node !== $body; $node = $node->parentElement) {
                while (($next = $node->nextSibling) !== null) {
                    $node->parentNode?->removeChild($next);
                }
            }
            foreach ($body->querySelectorAll('section[data-audience]') as $section) {
                $section->remove();
            }
            $parts = [];
            foreach ($body->childNodes as $block) {
                if ($mode === 'paragraphs' && $block->nodeName !== 'P') {
                    continue;
                }
                $parts[] = Str::squish($block->textContent ?? '');
            }
        } else {
            if ($mode === 'divider') {
                return [];
            }
            $parts = preg_split('/\R+/u', $value) ?: [];
        }

        $parts = array_values(array_filter($parts, fn (string $part): bool => trim($part) !== ''));
        if ($mode === 'divider' || $mode === 'manual') {
            return $parts;
        }
        $limit = is_string($mode) && is_numeric($options[$mode] ?? null) ? (int) $options[$mode] : 0;
        if ($limit <= 0) {
            return [];
        }
        if ($mode === 'paragraphs') {
            return array_slice($parts, 0, min($limit, 100));
        }
        $text = implode(' ', $parts);
        if (! in_array($mode, ['words', 'percent'], true) || $text === '') {
            return [];
        }
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $separator = ' ';
        if (count($words) === 1 && preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text)) {
            $words = mb_str_split($text);
            $separator = '';
        }
        $count = $mode === 'percent' ? (int) floor(count($words) * min(99, $limit) / 100) : min(5000, $limit);

        return $count === 0 ? [] : [implode($separator, array_slice($words, 0, $count))];
    }
}
