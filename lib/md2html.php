<?php
if (!defined('ABSPATH')) { exit; }

function pz_comments_md2html($md) {
    if (!is_string($md)) { return ''; }
    // Oversized input remains readable without expanding Markdown structures.
    if (strlen($md) > 262144) { return '<pre>' . htmlspecialchars($md, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>'; }

    $escape = function ($value) {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    $render_inline = null;
    $render_inline = function ($text) use (&$render_inline, $escape) {
        $token_prefix = 'MD2HTMLTOKEN' . md5(uniqid('', true));
        while (strpos($text, $token_prefix) !== false) {
            $token_prefix .= 'X';
        }

        $tokens = array();
        $token_index = 0;
        $converted = preg_replace_callback(
            '/(`+)(.+?)\1/u',
            function ($matches) use (&$tokens, &$token_index, $token_prefix, $escape) {
                if (!empty($matches[1])) {
                    $html = '<code>' . $escape($matches[2]) . '</code>';
                }

                $token = $token_prefix . $token_index++;
                $tokens[$token] = $html;
                return $token;
            },
            $text
        );
        if ($converted === null) { return $escape($text); }
        $text = $converted;

        $html = $escape($text);
        $html = preg_replace_callback('/\*\*(.+?)\*\*|__(.+?)__|\+\+(.+?)\+\+|~~(.+?)~~|\*(.+?)\*|_(.+?)_/s', function ($matches) {
            if (isset($matches[1]) && $matches[1] !== '') { return '<strong>' . $matches[1] . '</strong>'; }
            if (isset($matches[2]) && $matches[2] !== '') { return '<strong>' . $matches[2] . '</strong>'; }
            if (isset($matches[3]) && $matches[3] !== '') { return '<u>' . $matches[3] . '</u>'; }
            if (isset($matches[4]) && $matches[4] !== '') { return '<del>' . $matches[4] . '</del>'; }
            if (isset($matches[5]) && $matches[5] !== '') { return '<em>' . $matches[5] . '</em>'; }
            return '<em>' . $matches[6] . '</em>';
        }, $html);

        return strtr($html, $tokens);
    };

    $table_cells = function ($line) {
        // Include boundary cells and an overflow cell without allocating an
        // array entry for every pipe in an untrusted line.
        $cells = preg_split('/(?<!\\\\)\|/', trim($line), 67);
        if ($cells[0] === '') { array_shift($cells); }
        if (end($cells) === '') { array_pop($cells); }
        return array_map(function ($cell) { return str_replace('\\|', '|', trim($cell)); }, $cells);
    };

    // Resolve spans within each row group so a cell never crosses thead/tbody.
    $table_rows = function ($rows, $alignments, $tag) use ($render_inline) {
        $width = count($alignments);
        $owners = array();
        $cells = array();
        foreach ($rows as $r => $row) {
            for ($c = 0; $c < $width;) {
                $text = $row[$c] ?? '';
                $above = $r > 0 ? ($owners[$r - 1][$c] ?? null) : null;
                if ($text === '^' && $above !== null && $cells[$above]['column'] === $c) {
                    $span = $cells[$above]['colspan'];
                    $valid = true;
                    for ($k = 0; $k < $span; $k++) {
                        if (($owners[$r - 1][$c + $k] ?? null) !== $above || !in_array($row[$c + $k] ?? '', array('^', '<'), true)) { $valid = false; break; }
                    }
                    if ($valid) {
                        $cells[$above]['rowspan']++;
                        for ($k = 0; $k < $span; $k++) { $owners[$r][$c + $k] = $above; }
                        $c += $span;
                        continue;
                    }
                }
                $span = 1;
                while ($c + $span < $width && ($row[$c + $span] ?? '') === '<') { $span++; }
                $id = count($cells);
                $cells[] = array('row' => $r, 'column' => $c, 'colspan' => $span, 'rowspan' => 1, 'text' => $text);
                for ($k = 0; $k < $span; $k++) { $owners[$r][$c + $k] = $id; }
                $c += $span;
            }
        }
        $html = '';
        foreach ($rows as $r => $row) {
            $html .= '<tr>';
            for ($c = 0; $c < $width; $c++) {
                $cell = $cells[$owners[$r][$c]];
                if ($cell['row'] !== $r || $cell['column'] !== $c) { continue; }
                $attributes = ($cell['colspan'] > 1 ? ' colspan="' . $cell['colspan'] . '"' : '') . ($cell['rowspan'] > 1 ? ' rowspan="' . $cell['rowspan'] . '"' : '');
                $html .= '<' . $tag . $attributes . ' style="text-align:' . $alignments[$c] . '">' . $render_inline($cell['text']) . '</' . $tag . '>';
            }
            $html .= '</tr>';
        }
        return $html;
    };

    $render_blocks = null;
    $remaining_cells = 10000;
    $render_blocks = function ($source, $depth = 0) use (&$render_blocks, &$remaining_cells, $render_inline, $escape, $table_cells, $table_rows) {
        if ($source === '') { return ''; }
        if ($depth >= 16) { return '<pre>' . $escape($source) . '</pre>'; }
        $lines = explode("\n", str_replace(array("\r\n", "\r"), "\n", $source));
        $blocks = array();
        $paragraph = array();
        $count = count($lines);

        $flush_paragraph = function () use (&$paragraph, &$blocks, $render_inline) {
            if (!$paragraph) { return; }
            $blocks[] = '<p>' . implode("<br>\n", array_map($render_inline, $paragraph)) . '</p>';
            $paragraph = array();
        };

        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];

            if (preg_match('/^\s*(`{3,})\s*$/', $line, $fence_match)) {
                $flush_paragraph();
                $code = array();
                $fence = $fence_match[1];
                $i++;
                while ($i < $count && trim($lines[$i]) !== $fence) {
                    $code[] = $lines[$i];
                    $i++;
                }
                if ($i < $count) { $i++; }
                $blocks[] = '<pre><code>' . $escape(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            if (preg_match('/^\s*:::\s*([a-zA-Z0-9_-]*)\s*$/', $line, $container_match)) {
                $flush_paragraph();
                $container = array();
                $i++;
                while ($i < $count && !preg_match('/^\s*:::\s*$/', $lines[$i])) {
                    $container[] = $lines[$i];
                    $i++;
                }
                if ($i < $count) { $i++; }
                $class = !empty($container_match[1]) ? ' class="' . $escape($container_match[1]) . '"' : '';
                $blocks[] = '<div' . $class . '>' . $render_blocks(implode("\n", $container), $depth + 1) . '</div>';
                continue;
            }

            if ($i + 1 < $count && strpos($line, '|') !== false) {
                $headers = $table_cells($line);
                $separators = $table_cells($lines[$i + 1]);
                $alignments = array();
                foreach ($separators as $separator) {
                    if (!preg_match('/^:?-{3,}:?$/', $separator)) { break; }
                    $alignments[] = substr($separator, -1) === ':' ? ($separator[0] === ':' ? 'center' : 'right') : 'left';
                }
                if (count($headers) > 0 && count($headers) <= 64 && count($headers) === count($separators) && count($alignments) === count($headers)) {
                    $flush_paragraph();
                    $rows = array();
                    $i++;
                    while ($i + 1 < $count && trim($lines[$i + 1]) !== '' && strpos($lines[$i + 1], '|') !== false) {
                        if ((count($rows) + 2) * count($headers) > min(2048, $remaining_cells)) {
                            return '<pre>' . $escape($source) . '</pre>';
                        }
                        $rows[] = $table_cells($lines[++$i]);
                    }
                    $cell_count = (count($rows) + 1) * count($headers);
                    if ($cell_count > $remaining_cells) { return '<pre>' . $escape($source) . '</pre>'; }
                    $remaining_cells -= $cell_count;
                    $blocks[] = '<div class="pz-comments-table-wrap"><table><thead>' . $table_rows(array($headers), $alignments, 'th') . '</thead><tbody>' . $table_rows($rows, $alignments, 'td') . '</tbody></table></div>';
                    continue;
                }
            }

            if (trim($line) === '') {
                $flush_paragraph();
                $blocks[] = '<p class="pz-comments-empty-line"><br></p>';
                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $match)) {
                $flush_paragraph();
                $level = strlen($match[1]);
                $blocks[] = '<p class="h' . $level . '">' . $render_inline($match[2]) . '</p>';
                continue;
            }

            if (preg_match('/^\s*(?:-{3,}|_{3,}|\*{3,})\s*$/', $line)) {
                $flush_paragraph();
                $blocks[] = '<hr>';
                continue;
            }

            if (preg_match('/^\s*> ?(.*)$/', $line, $match)) {
                $flush_paragraph();
                $quote = array($match[1]);
                while ($i + 1 < $count && preg_match('/^\s*> ?(.*)$/', $lines[$i + 1], $quote_match)) {
                    $quote[] = $quote_match[1];
                    $i++;
                }
                $blocks[] = '<blockquote>' . $render_blocks(implode("\n", $quote), $depth + 1) . '</blockquote>';
                continue;
            }

            if (preg_match('/^\s*(?:[-+*]|\d+[.)])\s+(.+)$/', $line, $match)) {
                $flush_paragraph();
                $tag = preg_match('/^\s*\d+[.)]\s+/', $line) ? 'ol' : 'ul';
                $items = array($match[1]);
                while ($i + 1 < $count && preg_match('/^\s*(?:[-+*]|\d+[.)])\s+(.+)$/', $lines[$i + 1], $item_match)) {
                    $next_tag = preg_match('/^\s*\d+[.)]\s+/', $lines[$i + 1]) ? 'ol' : 'ul';
                    if ($next_tag !== $tag) { break; }
                    $items[] = $item_match[1];
                    $i++;
                }
                $list = '<' . $tag . '>';
                foreach ($items as $item) {
                    $list .= '<li>' . $render_inline($item) . '</li>';
                }
                $blocks[] = $list . '</' . $tag . '>';
                continue;
            }

            $paragraph[] = $line;
        }

        $flush_paragraph();
        return implode("\n", $blocks);
    };

    return $render_blocks($md);
}
