<?php

declare(strict_types=1);

require_once __DIR__ . '/ArticleText.php';
require_once dirname(__DIR__, 2) . '/configs/article_media.php';

final class ArticleBlocks
{
    private const TYPES = [
        'heading'=>'H', 'text'=>'T', 'image'=>'I', 'pair'=>'II', 'grid'=>'IIII',
        'imageText'=>'IT', 'pairText'=>'IIT', 'textImage'=>'TI', 'textPair'=>'TII',
        'links'=>'C', 'list'=>'L', 'groups'=>'LG',
    ];

    public static function fromRows(array $rows, int $ordinal): array
    {
        $blocks = [];
        foreach ($rows as $row) {
            $code = $row['msab_type'];
            $layout = array_search($code, self::TYPES, true);
            if ($layout === false) {
                throw new UnexpectedValueException('Unsupported article layout.');
            }
            $block = ['type' => $layout, 'id' => $row['msab_id']];
            $groups = [];
            foreach ($row['details'] as $detail) {
                $role = $detail['mabd_role'] ?? 'content';
                $text = ['en'=>(string) ($detail['mabd_content_en'] ?? ''), 'id'=>(string) ($detail['mabd_content_id'] ?? '')];
                $file = (string) ($detail['mabd_image'] ?? '');
                if ($file !== '') {
                    $block['images'][] = [
                        'id'=>$file, 'src'=>article_media_public_url($ordinal, $file),
                        'alt'=>['en'=>(string) ($detail['mabd_alt_en'] ?? ''), 'id'=>(string) ($detail['mabd_alt_id'] ?? '')],
                        'ratio'=>$detail['mabd_aspect_ratio'] ?? null,
                    ];
                } elseif ($code === 'H') {
                    if (isset($block['text'])) {
                        throw new UnexpectedValueException('Unexpected extra heading in article layout.');
                    }
                    $block['text'] = $text;
                } elseif (str_contains($code, 'T')) {
                    if (isset($block['text'])) {
                        throw new UnexpectedValueException('Unexpected extra text in article layout.');
                    }
                    foreach ($text as $lang => $value) {
                        $parsed = ArticleText::toEditor($value);
                        $block['text'][$lang] = $parsed['plain'];
                        if (isset($parsed['ops'])) {
                            $block['richText'][$lang] = $parsed['ops'];
                        }
                    }
                } elseif (in_array($role, ['heading','body','footer'], true)) {
                    $block[$role] = $text;
                } elseif ($role === 'link') {
                    $block['items'][] = ['text'=>$text, 'url'=>(string) $detail['mabd_link_url']];
                } elseif ($role === 'item') {
                    $block['items'][] = ['text'=>$text];
                } elseif ($role === 'item_body' || $role === 'item_title') {
                    $groups[(int) $detail['mabd_group_order']][$role === 'item_body' ? 'body' : 'text'] = $text;
                } else {
                    throw new UnexpectedValueException('Unsupported article detail.');
                }
            }
            if ($groups) {
                ksort($groups);
                $block['items'] = array_values($groups);
            }
            $blocks[] = $block;
        }
        return $blocks;
    }

    private static function localized(mixed $value): array
    {
        if (!is_array($value) || !is_string($value['en'] ?? '') || !is_string($value['id'] ?? '')) {
            throw new InvalidArgumentException('Invalid article translation.');
        }
        return ['en'=>trim($value['en'] ?? ''), 'id'=>trim($value['id'] ?? '')];
    }

    // Both preview and persistence consume exactly the same validated BRIX layouts.
    public static function decode(mixed $input, bool $preview = false, array $originals = []): array
    {
        if (!is_string($input) || !str_starts_with(ltrim($input), '[')) {
            throw new InvalidArgumentException('Article body unavailable. Reload the editor before saving.');
        }
        $draft = json_decode($input, true, 64);
        if (!is_array($draft) || !array_is_list($draft)) {
            throw new InvalidArgumentException('Invalid article body.');
        }
        return self::fromEditor($draft, $preview, $originals);
    }

    public static function fromEditor(array $draft, bool $preview = false, array $originals = []): array
    {
        $originals = array_column($originals, null, 'msab_id');
        $blocks = [];
        foreach ($draft as $i => $data) {
            $type = $data['type'] ?? null;
            if (!is_string($type) || !isset(self::TYPES[$type])) {
                throw new InvalidArgumentException('Invalid article layout.');
            }
            $code = self::TYPES[$type];
            $block = ['type'=>$code, 'images'=>[], 'items'=>[]];
            if ($code === 'H' || str_contains($code, 'T')) {
                if (!is_array($data['text'] ?? null) || !is_array($data['richText'] ?? [])) {
                    throw new InvalidArgumentException('Incomplete article text.');
                }
                $en = ArticleText::render($data, 'en');
                $id = ArticleText::render($data, 'id');
                if ($code === 'H' && (!$en['simple'] || !$id['simple'])) {
                    $block['type'] = 'T';
                }
                $field = $block['type'] === 'H' ? 'plain' : 'html';
                $block['text'] = ['en'=>$en[$field], 'id'=>$id[$field]];
                if ($code === 'H' && $block['type'] === 'T') {
                    foreach (['en', 'id'] as $language) {
                        if (!isset($data['richText'][$language]) && $block['text'][$language] !== '') {
                            $block['text'][$language] = '<h1>' . htmlspecialchars($data['text'][$language], ENT_QUOTES, 'UTF-8') . '</h1>';
                        }
                    }
                }
                // Preserve legacy markup outside Quill's format set when only the other language changed.
                $original = is_string($data['id'] ?? null) ? ($originals[$data['id']] ?? null) : null;
                if (str_contains($code, 'T') && ($original['msab_type'] ?? null) === $code) {
                    foreach ($original['details'] as $detail) {
                        if (!empty($detail['mabd_image'])) {
                            continue;
                        }
                        foreach (['en', 'id'] as $language) {
                            $stored = (string) ($detail['mabd_content_' . $language] ?? '');
                            $parsed = ArticleText::toEditor($stored);
                            if ($parsed['plain'] === ($data['text'][$language] ?? '') &&
                                ($parsed['ops'] ?? null) === ($data['richText'][$language] ?? null)) {
                                $block['text'][$language] = $stored;
                            }
                        }
                    }
                }
            }
            for ($j = 0; $j < substr_count($code, 'I'); $j++) {
                $image = $data['images'][$j] ?? [];
                $file = $image['id'] ?? '';
                if (!is_string($file) || $file !== basename($file) || preg_match('~[\\\\\x00-\x1f]~', $file) || in_array($file, ['.', '..'], true)) {
                    throw new InvalidArgumentException('Invalid article image.');
                }
                if (!$preview && $file === '') {
                    throw new InvalidArgumentException('Choose all images for block ' . ($i + 1) . ' from Article Assets.');
                }
                $block['images'][] = [
                    'file'=>$file, 'alt'=>self::localized($image['alt'] ?? []),
                    'ratio'=>is_scalar($image['ratio'] ?? null) ? $image['ratio'] : null,
                ];
            }
            if (in_array($code, ['C','L','LG'], true)) {
                foreach (['heading','body','footer'] as $key) $block[$key] = self::localized($data[$key] ?? []);
                if (!is_array($data['items'] ?? null)) {
                    throw new InvalidArgumentException('Invalid article list.');
                }
                foreach ($data['items'] ?? [] as $entry) {
                    if (!is_array($entry)) {
                        throw new InvalidArgumentException('Invalid list item.');
                    }
                    $item = ['text'=>self::localized($entry['text'] ?? []), 'body'=>self::localized($entry['body'] ?? [])];
                    if ($code === 'C') {
                        $item['url'] = is_string($entry['url'] ?? '') ? trim($entry['url'] ?? '') : '';
                        if ($item['url'] === '' && !array_filter($item['text'], 'strlen')) {
                            continue;
                        }
                        if (!ArticleText::validLink($item['url'])) {
                            if ($preview) {
                                continue;
                            }
                            throw new InvalidArgumentException('Check the link in block ' . ($i + 1) . '.');
                        }
                    }
                    $block['items'][] = $item;
                }
            }
            $blocks[] = $block;
        }
        return $blocks;
    }

    public static function details(array $block): array
    {
        $rows = [];
        $code = $block['type'];
        $imageIndex = 0;
        foreach (str_split($code) as $slot) {
            if ($slot === 'T' || $slot === 'H') {
                $rows[] = ['role'=>'content', 'text'=>$block['text']];
            } elseif ($slot === 'I') {
                $rows[] = ['role'=>'content', 'image'=>$block['images'][$imageIndex++]];
            }
        }
        if ($rows) {
            return $rows;
        }
        $add = static function (string $role, array $text, array $extra = []) use (&$rows): void
        {
            if ($text['en'] !== '' || $text['id'] !== '' || isset($extra['url'])) {
                $rows[] = ['role'=>$role, 'text'=>$text] + $extra;
            }
        };
        $add('heading', $block['heading']);
        $add('body', $block['body']);
        foreach ($block['items'] as $i => $item) {
            if ($code === 'C') {
                $add('link', $item['text'], ['url'=>$item['url']]);
            } elseif ($code === 'L') {
                $add('item', $item['text']);
            } else {
                $add('item_title', $item['text'], ['group'=>$i + 1]);
                $add('item_body', $item['body'], ['group'=>$i + 1]);
            }
        }
        $add('footer', $block['footer']);
        return $rows;
    }
}
