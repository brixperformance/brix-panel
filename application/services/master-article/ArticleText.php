<?php

declare(strict_types=1);

// The public BRIX template renders HTML only in T slots. Never store client-supplied HTML verbatim.
final class ArticleText
{
    public static function validLink(string $url): bool
    {
        if ($url === '' || preg_match('~[\x00-\x20\x7f\\\\]~', $url)) {
            return false;
        }
        if (preg_match('~^(?:https?://|mailto:|tel:)~i', $url)) {
            return true;
        }
        return !str_starts_with($url, '//') && !preg_match('~^[^/?#]*:~', $url);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function toEditor(string $value): array
    {
        if (!preg_match('~<(?:p|br|div|b|strong|em|i|u|a|span|h[1-6]|blockquote|ul|ol|li)\b~i', $value)) {
            return ['plain' => $value];
        }

        $doc = new DOMDocument();
        $doc->loadHTML('<meta charset="UTF-8"><body>' . $value . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $ops = [];
        $lineOpen = false;
        $append = static function (string $text, array $attributes = []) use (&$ops, &$lineOpen): void
        {
            if ($text === '') {
                return;
            }
            $ops[] = $attributes ? ['insert' => $text, 'attributes' => $attributes] : ['insert' => $text];
            $lineOpen = !str_ends_with($text, "\n");
        };
        $walk = static function (DOMNode $node, array $inline = [], array $line = []) use (&$walk, &$lineOpen, $append, &$ops): void
        {
            if ($node instanceof DOMText) {
                $text = $node->nodeValue;
                if (!$lineOpen && trim($text) === '' && str_contains($text, "\n")) {
                    return;
                }
                $append($text, $inline);
                return;
            }
            if (!$node instanceof DOMElement) {
                return;
            }
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object'], true)) {
                return;
            }
            if ($tag === 'br') {
                $append("\n", $line);
                return;
            }
            $format = ['strong'=>'bold', 'b'=>'bold', 'em'=>'italic', 'i'=>'italic', 'u'=>'underline'][$tag] ?? null;
            if ($format) {
                $inline[$format] = true;
            }
            if ($tag === 'a' && self::validLink($node->getAttribute('href'))) {
                $inline['link'] = $node->getAttribute('href');
            }
            $block = in_array($tag, ['p', 'div', 'li', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true);
            if ($block && $lineOpen) {
                $append("\n");
            }
            if ($tag === 'li') {
                $line = ['list' => $node->parentNode->nodeName === 'ol' ? 'ordered' : 'bullet'];
            }
            if ($tag === 'blockquote') {
                $line = ['blockquote' => true];
            }
            if (preg_match('/^h([1-6])$/', $tag, $m)) {
                $line = ['header' => (int) $m[1]];
            }
            $start = count($ops);
            foreach ($node->childNodes as $child) $walk($child, $inline, $line);
            if ($block && ($lineOpen || count($ops) === $start)) {
                $append("\n", $line);
            }
        };
        $walk($doc->getElementsByTagName('body')->item(0));
        if ($lineOpen || !$ops) {
            $append("\n");
        }
        return ['plain' => substr(implode('', array_column($ops, 'insert')), 0, -1), 'ops' => $ops];
    }

    // Return both representations so simple headings remain H blocks in the public table of contents.
    public static function render(array $block, string $locale): array
    {
        $ops = $block['richText'][$locale] ?? null;
        if ($ops === null) {
            $text = $block['text'][$locale] ?? '';
            if (!is_string($text)) {
                throw new InvalidArgumentException('Invalid article text.');
            }
            $safe = preg_match('/<[a-z][\s\S]*>/i', $text) ? '<p>' . nl2br(self::escape($text), false) . '</p>' : $text;
            return ['plain' => $text, 'html' => $safe, 'simple' => true];
        }
        if (!is_array($ops) || !array_is_list($ops)) {
            throw new InvalidArgumentException('Invalid text operations.');
        }
        $html = $plain = $line = $list = '';
        $simple = true;
        $lines = 0;
        foreach ($ops as $op) {
            $attrs = $op['attributes'] ?? [];
            if (!is_string($op['insert'] ?? null) || !is_array($attrs)) {
                throw new InvalidArgumentException('Invalid article formatting.');
            }
            $plain .= $op['insert'];
            $parts = explode("\n", $op['insert']);
            foreach ($parts as $index => $part) {
                if ($part !== '') {
                    $piece = self::escape($part);
                    foreach (['bold'=>'strong', 'italic'=>'em', 'underline'=>'u'] as $format => $tag) {
                        if (!empty($attrs[$format])) {
                            $simple = false;
                            $piece = "<$tag>$piece</$tag>";
                        }
                    }
                    if (isset($attrs['link'])) {
                        if (!is_string($attrs['link']) || !self::validLink($attrs['link'])) {
                            throw new InvalidArgumentException('Invalid link in article text.');
                        }
                        $simple = false;
                        $piece = '<a href="' . self::escape($attrs['link']) . '" rel="noopener noreferrer">' . $piece . '</a>';
                    }
                    $line .= $piece;
                }
                if ($index === count($parts) - 1) {
                    continue;
                }
                $nextList = match ($attrs['list'] ?? '') {
                    'ordered' => 'ol', 'bullet' => 'ul', default => '',
                };
                if ($nextList !== $list) {
                    if ($list !== '') {
                        $html .= "</$list>";
                    }
                    if ($nextList !== '') {
                        $html .= "<$nextList>";
                    }
                    $list = $nextList;
                }
                $level = $attrs['header'] ?? 0;
                $tag = in_array($level, [1,2,3,4,5,6], true) ? 'h' . $level : 'p';
                if (!empty($attrs['blockquote'])) {
                    $tag = 'blockquote';
                }
                if ($list !== '') {
                    $tag = 'li';
                }
                if ($tag !== 'h1' || $lines > 0) {
                    $simple = false;
                }
                $html .= "<$tag>" . ($line !== '' ? $line : '<br>') . "</$tag>";
                $line = '';
                $lines++;
            }
        }
        if ($list !== '') {
            $html .= "</$list>";
        }
        if (!str_ends_with($plain, "\n")) {
            throw new InvalidArgumentException('Incomplete article paragraph.');
        }
        $plain = substr($plain, 0, -1);
        if (trim($plain) === '') {
            return ['plain'=>'', 'html'=>'', 'simple'=>true];
        }
        return ['plain'=>$plain, 'html'=>$html, 'simple'=>$simple];
    }
}
