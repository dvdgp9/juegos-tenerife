<?php

declare(strict_types=1);

namespace JuegosTenerife\Services\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Texto con formato del editor del panel. Solo se conservan párrafos, listas, negrita,
 * cursiva, subrayado y enlaces; todo lo demás (estilos, clases, etiquetas pegadas desde Word)
 * se descarta conservando su texto.
 */
final class RichText
{
    private const INLINE = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u'];
    private const LISTS = ['ul', 'ol'];
    /** Etiquetas que se eliminan junto con su contenido. */
    private const DROPPED = [
        'script', 'style', 'img', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math',
        'head', 'title', 'meta', 'link', 'form', 'input', 'textarea', 'select', 'button', 'video', 'audio',
    ];
    /** Contenedores de bloque: si tienen párrafos o listas dentro, se recorren en lugar de convertirse en párrafo. */
    private const BLOCKS = [
        'p', 'div', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'section', 'article',
        'header', 'footer', 'table', 'tbody', 'thead', 'tr', 'td', 'th',
    ];

    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        // libxml quita el prefijo de etiquetas de Word como <o:p>, que acabaría siendo un <p>.
        $html = (string) preg_replace('~</?[a-z]+:[a-z]+\b[^>]*>~i', '', $html);
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body === null ? '' : self::blocks($body);
    }

    /** Acepta tanto HTML del editor como el texto plano guardado antes de existir el editor. */
    public static function normalize(?string $value): string
    {
        $value = (string) $value;
        if (preg_match('~</?(p|div|br|strong|b|em|i|u|ul|ol|li|a|span)\b~iu', $value) === 1) {
            return self::sanitize($value);
        }

        $html = '';
        foreach (preg_split('/\R\s*\R/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $paragraph) {
            $escaped = htmlspecialchars(trim($paragraph), ENT_NOQUOTES, 'UTF-8');
            $html .= '<p>' . preg_replace('/\R/u', '<br>', $escaped) . '</p>';
        }

        return $html;
    }

    /** Texto sin formato, para usos como la meta descripción. */
    public static function plain(?string $html): string
    {
        $spaced = preg_replace('~<(/p|/li|br)~i', ' <$1', self::normalize($html)) ?? '';
        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function blocks(DOMNode $parent): string
    {
        $output = '';
        $inline = '';
        foreach ($parent->childNodes as $node) {
            $name = $node instanceof DOMElement ? strtolower($node->nodeName) : null;
            if ($name === null || !in_array($name, self::BLOCKS, true) && !self::hasBlocks($node)) {
                $inline .= self::inline($node);
                continue;
            }

            $output .= self::paragraph($inline);
            $inline = '';
            if (in_array($name, self::LISTS, true)) {
                $output .= self::list($node, $name);
            } elseif (self::hasBlocks($node)) {
                $output .= self::blocks($node);
            } else {
                $output .= self::paragraph(self::children($node));
            }
        }

        return $output . self::paragraph($inline);
    }

    private static function list(DOMNode $node, string $name): string
    {
        $items = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === 'li') {
                $content = self::trimBreaks(self::children($child));
                if (!self::isEmpty($content)) {
                    $items .= '<li>' . $content . '</li>';
                }
            }
        }

        return $items === '' ? '' : "<$name>$items</$name>";
    }

    private static function inline(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return htmlspecialchars($node->data, ENT_NOQUOTES, 'UTF-8');
        }
        if (!$node instanceof DOMElement) {
            return '';
        }

        $name = strtolower($node->nodeName);
        if (in_array($name, self::DROPPED, true)) {
            return '';
        }
        if ($name === 'br') {
            return '<br>';
        }
        if (in_array($name, self::LISTS, true)) {
            return self::list($node, $name);
        }
        if (isset(self::INLINE[$name])) {
            $tag = self::INLINE[$name];
            $content = self::children($node);

            return $content === '' ? '' : "<$tag>$content</$tag>";
        }
        if ($name === 'a') {
            $href = trim($node->getAttribute('href'));
            $content = self::children($node);
            if (preg_match('~^(https?://|mailto:)~i', $href) !== 1) {
                return $content;
            }

            return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . $content . '</a>';
        }

        return self::children($node);
    }

    private static function children(DOMNode $node): string
    {
        $content = '';
        foreach ($node->childNodes as $child) {
            $content .= self::inline($child);
        }

        return $content;
    }

    private static function hasBlocks(DOMNode $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement
                && (in_array(strtolower($child->nodeName), ['p', 'div', 'ul', 'ol', 'li', 'blockquote', 'table'], true) || self::hasBlocks($child))) {
                return true;
            }
        }

        return false;
    }

    private static function paragraph(string $content): string
    {
        $content = self::trimBreaks($content);

        return self::isEmpty($content) ? '' : '<p>' . $content . '</p>';
    }

    private static function trimBreaks(string $content): string
    {
        return trim((string) preg_replace('~^(\s*<br>)+|(<br>\s*)+$~u', '', $content));
    }

    private static function isEmpty(string $content): bool
    {
        return preg_replace('/[\s\x{00A0}]+/u', '', strip_tags($content)) === '';
    }
}
