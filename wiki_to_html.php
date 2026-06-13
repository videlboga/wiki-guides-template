<?php
/**
 * CAP-010 / CAP-010C / BAMBUWIKI-002 / BAMBUWIKI-003: Bambu Lab Wiki → HTML конвертер.
 *
 * Многофазный парсер для вложенных списков, сложных таблиц и заметок.
 *
 * Архитектура:
 *   Phase 1 — Токенизация: разбивка текста на строки, классификация блоков
 *   Phase 2 — Парсинг блоков: списки (стек вложенности), таблицы с thead/tbody,
 *             заметки (div с классами), заголовки, параграфы
 *   Phase 3 — Inline: **bold**, *italic*, `code`, wiki-ссылки, markdown-ссылки
 *   Phase 4 — Сборка: объединение блоков в финальный HTML
 *
 * Типы разметки:
 *   **bold**          → <strong>bold</strong>
 *   *italic*          → <em>italic</em>
 *   ## heading        → <h2>heading</h2>
 *   ### heading       → <h3>heading</h3>
 *   - item            → <li>item</li> (с поддержкой вложенности по отступам)
 *     - sub           → вложенный <ul>
 *   [/en/path]        → <a href="/guides/path">path</a> (с маппингом)
 *   [/en/path text]   → <a href="/guides/path">text</a> (с маппингом)
 *   | col1 | col2 |   → <table><thead>/<tbody>
 *   |-- H1 | H2 |     → заголовок таблицы (в <thead>)
 *   ¶ [#tag]          → <div class="bambu-note ...">...</div>
 *   [text](url)       → <a href="url">text</a>
 *   `code`            → <code>code</code>
 *   https://url       → <a href="url">url</a>
 *
 * BAMBUWIKI-002: Резолвинг кросс-ссылок wiki.bambulab.com → SEF URL 1-sloy.ru.
 *   - При конвертации [/en/path] → /guides/path/ через wiki_link_map.json
 *   - Пост-процессор bambuResolveCrossLinks() — заменяет уже существующие
 *     <a href="https://wiki.bambulab.com/en/..."> на SEF URL
 *   - Fallback: если пути нет в маппинге → ссылка остаётся на wiki.bambulab.com
 */

// ═══════════════════════════════════════════════════════════════
// BAMBUWIKI-002: Загрузка маппинга wiki-путей → SEF URL
// ═══════════════════════════════════════════════════════════════

/**
 * Загрузить wiki_link_map.json (маппинг wiki-путей → SEF URL 1-sloy.ru).
 *
 * Маппинг строится скриптом build_wiki_link_map.php:
 *   {"en/x1/maintenance/foo": "/guides/x1/maintenance/foo/", ...}
 *
 * Результат кешируется в статической переменной на время запроса.
 *
 * @return array|null  Ассоциативный массив {wiki_path → sef_url} или null если файла нет
 */
function _bambuLoadLinkMap(): ?array {
    static $map = null;
    static $loaded = false;
    if ($loaded) return $map;

    $mapPath = $_SERVER['DOCUMENT_ROOT'] . '/agent_data/wiki_link_map.json';
    if (!is_file($mapPath)) {
        $loaded = true;
        $map = null;
        return null;
    }
    $raw = file_get_contents($mapPath);
    $data = json_decode($raw, true);
    $map = is_array($data) ? $data : null;
    $loaded = true;
    return $map;
}

/**
 * BAMBUWIKI-002: Разрешить wiki-путь в SEF URL.
 *
 * @param string $wikiPath  Путь вида "en/x1/maintenance/foo"
 * @return string|null  SEF URL "/guides/x1/maintenance/foo/" или null если не найден
 */
function _bambuResolveWikiPath(string $wikiPath): ?string {
    $map = _bambuLoadLinkMap();
    if ($map === null) return null;
    return $map[$wikiPath] ?? null;
}

/**
 * BAMBUWIKI-002: Пост-процессор — заменяет ссылки вида
 *   <a href="https://wiki.bambulab.com/en/..."> на SEF URL 1-sloy.ru
 *
 * Для уже существующего HTML (после конвертации или в БД).
 * Fallback: если пути нет в маппинге — ссылка остаётся оригинальной.
 *
 * @param string $html HTML-текст для обработки
 * @return string Обработанный HTML
 */
function bambuResolveCrossLinks(string $html): string {
    if ($html === '' || $html === null) return $html;

    $map = _bambuLoadLinkMap();
    if ($map === null) return $html; // нет маппинга — ничего не меняем

    // Заменяем <a href="https://wiki.bambulab.com/en/...">... на SEF URL
    $html = preg_replace_callback(
        '#<a\s+href="https://wiki\.bambulab\.com/(en/[^"]+)"([^>]*)>(.*?)</a>#i',
        function ($m) use ($map) {
            $wikiPath = $m[1]; // "en/x1/maintenance/foo"
            $sefUrl = $map[$wikiPath] ?? null;
            if ($sefUrl === null) {
                // Fallback: оставляем как есть (на wiki.bambulab.com)
                return $m[0];
            }
            $attrs = $m[2] ?? '';
            $text = $m[3];
            return '<a href="' . htmlspecialchars($sefUrl, ENT_QUOTES, 'UTF-8') . '"' . $attrs . '>' . $text . '</a>';
        },
        $html
    );

    return $html;
}

// ═══════════════════════════════════════════════════════════════
// Phase 1: Токенизация
// ═══════════════════════════════════════════════════════════════

/**
 * Классифицировать каждую строку текста.
 * Возвращает массив токенов:
 *   ['type' => string, 'text' => string, 'indent' => int, ...]
 *
 * Типы: 'empty', 'heading', 'note', 'table', 'table_header', 'list', 'text'
 */
function _bambuTokenize(array $lines): array {
    $tokens = [];
    foreach ($lines as $rawLine) {
        $trimmed = trim($rawLine);

        // Пустая строка
        if ($trimmed === '') {
            $tokens[] = ['type' => 'empty', 'text' => '', 'raw' => $rawLine, 'indent' => 0];
            continue;
        }

        // Вычисляем отступ (количество начальных пробелов)
        $spaces = 0;
        $len = strlen($rawLine);
        for ($i = 0; $i < $len; $i++) {
            if ($rawLine[$i] === ' ') $spaces++;
            else break;
        }
        // 2 пробела = 1 уровень вложенности
        $indent = (int) floor($spaces / 2);

        // ¶ [#tag] — заметка
        if (preg_match('/^¶\s*\[#([^\]]+)\]\s*(.*)$/u', $trimmed, $m)) {
            $tokens[] = [
                'type' => 'note',
                'tag' => $m[1],
                'text' => $m[2],
                'full' => $trimmed,
                'indent' => $indent,
            ];
            continue;
        }

        // ## heading — заголовок
        if (preg_match('/^(#{1,6})\s+(.+)$/', $trimmed, $m)) {
            $tokens[] = [
                'type' => 'heading',
                'level' => strlen($m[1]),
                'text' => $m[2],
                'indent' => $indent,
            ];
            continue;
        }

        // | table row | — строка таблицы
        if (preg_match('/^\|.+\|$/', $trimmed)) {
            // |-- H1 | H2 | — явный заголовок таблицы
            if (preg_match('/^\|--\s+(.+)$/', $trimmed, $m)) {
                $tokens[] = [
                    'type' => 'table_header',
                    'cells' => _bambuSplitTableRow($m[1]),
                    'indent' => $indent,
                ];
            } else {
                // Обычная строка или разделитель |---|---|
                $inner = trim(substr($trimmed, 1, -1));
                $cells = _bambuSplitTableRow($inner);

                // Разделитель |---|: все ячейки содержат только ---, :---, ---:
                $isDelimiter = true;
                foreach ($cells as $c) {
                    if (!preg_match('/^:?-{3,}:?$/', trim($c))) {
                        $isDelimiter = false;
                        break;
                    }
                }
                if ($isDelimiter && count($cells) > 0) {
                    continue; // пропускаем разделитель
                }

                $tokens[] = [
                    'type' => 'table',
                    'cells' => $cells,
                    'indent' => $indent,
                ];
            }
            continue;
        }

        // - list item / * list item — элемент списка
        if (preg_match('/^[\-\*]\s+(.+)$/', $trimmed, $m)) {
            $tokens[] = [
                'type' => 'list',
                'text' => $m[1],
                'indent' => $indent,
            ];
            continue;
        }

        // Всё остальное — текст (параграф)
        $tokens[] = [
            'type' => 'text',
            'text' => $rawLine,
            'indent' => $indent,
        ];
    }
    return $tokens;
}

/**
 * Разбить строку таблицы на ячейки по |.
 */
function _bambuSplitTableRow(string $row): array {
    // Убрать ведущий и замыкающий | если есть, потом split
    $row = trim($row);
    $row = trim($row, '|');
    $cells = explode('|', $row);
    $result = [];
    foreach ($cells as $cell) {
        $result[] = trim($cell);
    }
    return $result;
}

// ═══════════════════════════════════════════════════════════════
// Phase 2: Парсинг блоков
// ═══════════════════════════════════════════════════════════════

/**
 * Парсинг токенов в HTML-блоки.
 * Управляет стеком вложенных списков, накоплением таблиц, параграфами.
 */
function _bambuParseBlocks(array $tokens): array {
    $out = [];

    // Стек для вложенных списков: [['type'=>'ul', 'indent'=>int, 'opened'=>bool], ...]
    $listStack = [];

    // Накопление таблицы
    $tableCells = [];
    $tableHasHeader = false;
    $tableHeadDone = false;

    // Флаг открытого параграфа с уже-HTML содержимым
    $openRawPara = false;

    foreach ($tokens as $tok) {
        $type = $tok['type'];

        // ── Пустая строка: закрыть списки, таблицы, параграфы ──
        if ($type === 'empty') {
            _bambuCloseAllLists($out, $listStack);
            _bambuFlushTable($out, $tableCells, $tableHasHeader, $tableHeadDone);
            $tableCells = [];
            $tableHasHeader = false;
            $tableHeadDone = false;
            if ($openRawPara) {
                $out[] = '</p>';
                $openRawPara = false;
            }
            continue;
        }

        // ── Заголовок ──
        if ($type === 'heading') {
            _bambuCloseAllLists($out, $listStack);
            _bambuFlushTable($out, $tableCells, $tableHasHeader, $tableHeadDone);
            $tableCells = [];
            $tableHasHeader = false;
            $tableHeadDone = false;
            if ($openRawPara) {
                $out[] = '</p>';
                $openRawPara = false;
            }
            $level = min(6, max(1, $tok['level']));
            $out[] = '<h' . $level . '>' . _bambuInline($tok['text']) . '</h' . $level . '>';
            continue;
        }

        // ── Заметка ¶ [#tag] ──
        if ($type === 'note') {
            _bambuCloseAllLists($out, $listStack);
            _bambuFlushTable($out, $tableCells, $tableHasHeader, $tableHeadDone);
            $tableCells = [];
            $tableHasHeader = false;
            $tableHeadDone = false;
            if ($openRawPara) {
                $out[] = '</p>';
                $openRawPara = false;
            }
            $cls = 'bambu-note';
            $tag = $tok['tag'];
            if (stripos($tag, 'safety') !== false || stripos($tag, 'warning') !== false) {
                $cls .= ' bambu-note--warning';
            } elseif (stripos($tag, 'end') !== false) {
                $cls .= ' bambu-note--endnotes';
            } elseif (stripos($tag, 'tip') !== false) {
                $cls .= ' bambu-note--tip';
            } elseif (stripos($tag, 'info') !== false || stripos($tag, 'note') !== false) {
                $cls .= ' bambu-note--info';
            }
            $out[] = '<div class="' . $cls . '">' . _bambuInline($tok['text']) . '</div>';
            continue;
        }

        // ── Таблица ──
        if ($type === 'table' || $type === 'table_header') {
            _bambuCloseAllLists($out, $listStack);
            if ($openRawPara) {
                $out[] = '</p>';
                $openRawPara = false;
            }
            if ($type === 'table_header') {
                $tableHasHeader = true;
            }
            $tableCells[] = $tok['cells'];
            continue;
        }

        // ── Список ──
        if ($type === 'list') {
            _bambuFlushTable($out, $tableCells, $tableHasHeader, $tableHeadDone);
            $tableCells = [];
            $tableHasHeader = false;
            $tableHeadDone = false;
            if ($openRawPara) {
                $out[] = '</p>';
                $openRawPara = false;
            }

            $currentIndent = $tok['indent'];

            // Если список ещё не открыт — начать с ul
            if (empty($listStack)) {
                $out[] = '<ul>';
                $listStack[] = ['type' => 'ul', 'indent' => $currentIndent, 'opened' => true];
            }

            // Найти в стеке последний элемент с indent <= currentIndent
            $targetIdx = -1;
            for ($i = count($listStack) - 1; $i >= 0; $i--) {
                if ($listStack[$i]['indent'] <= $currentIndent) {
                    $targetIdx = $i;
                    break;
                }
            }

            if ($targetIdx >= 0 && $listStack[$targetIdx]['indent'] === $currentIndent) {
                // Тот же уровень — закрыть более глубокие, добавить li
                while (count($listStack) > $targetIdx + 1) {
                    $out[] = '</li>';
                    $out[] = '</ul>';
                    array_pop($listStack);
                }
                if ($listStack[$targetIdx]['opened']) {
                    // Первый элемент на этом уровне — не закрываем предыдущий li
                    $listStack[$targetIdx]['opened'] = false;
                } else {
                    $out[] = '</li>';
                }
                $out[] = '<li>' . _bambuInline($tok['text']);
            } elseif ($targetIdx >= 0 && $listStack[$targetIdx]['indent'] < $currentIndent) {
                // Углубление — открыть вложенный ul внутри текущего li
                while (count($listStack) > $targetIdx + 1) {
                    $out[] = '</li>';
                    $out[] = '</ul>';
                    array_pop($listStack);
                }
                $out[] = "\n" . '<ul>';
                $out[] = '<li>' . _bambuInline($tok['text']);
                $listStack[] = ['type' => 'ul', 'indent' => $currentIndent, 'opened' => false];
            } else {
                // Нештатная ситуация — сброс
                _bambuCloseAllLists($out, $listStack);
                $out[] = '<ul>';
                $out[] = '<li>' . _bambuInline($tok['text']);
                $listStack[] = ['type' => 'ul', 'indent' => $currentIndent, 'opened' => false];
            }
            continue;
        }

        // ── Текст (параграф) ──
        if ($type === 'text') {
            _bambuCloseAllLists($out, $listStack);
            _bambuFlushTable($out, $tableCells, $tableHasHeader, $tableHeadDone);
            $tableCells = [];
            $tableHasHeader = false;
            $tableHeadDone = false;

            $line = $tok['text'];
            $trimmed = trim($line);
            if ($trimmed !== '' && $trimmed[0] === '<') {
                // Уже HTML — emit as-is
                $out[] = $line;
            } else {
                $out[] = '<p>' . _bambuInline($line) . '</p>';
            }
            continue;
        }
    }

    // Закрыть оставшиеся структуры
    _bambuCloseAllLists($out, $listStack);
    _bambuFlushTable($out, $tableCells, $tableHasHeader, $tableHeadDone);
    if ($openRawPara) {
        $out[] = '</p>';
    }

    return $out;
}

/**
 * Закрыть все открытые списки (стек).
 */
function _bambuCloseAllLists(array &$out, array &$listStack): void {
    while (!empty($listStack)) {
        $out[] = '</li>';
        $out[] = '</ul>';
        array_pop($listStack);
    }
}

/**
 * Сбросить накопленные строки таблицы в HTML.
 */
function _bambuFlushTable(array &$out, array &$tableCells, bool $hasHeader,
                           bool &$headDone): void {
    if (empty($tableCells) && !$headDone) return;

    $out[] = '<table>';

    // Если есть явный заголовок (|-- строка), первая строка — <thead>
    if ($hasHeader && !empty($tableCells)) {
        $out[] = '<thead><tr>';
        foreach ($tableCells[0] as $cell) {
            $out[] = '<th>' . _bambuInline(trim($cell)) . '</th>';
        }
        $out[] = '</tr></thead>';
        array_shift($tableCells); // удаляем заголовочную строку из данных
        $headDone = true;
    }

    if (!empty($tableCells)) {
        $out[] = '<tbody>';
        foreach ($tableCells as $row) {
            $out[] = '<tr>';
            foreach ($row as $cell) {
                $out[] = '<td>' . _bambuInline(trim($cell)) . '</td>';
            }
            $out[] = '</tr>';
        }
        $out[] = '</tbody>';
    }
    $out[] = '</table>';

    $headDone = false;
}

// ═══════════════════════════════════════════════════════════════
// Phase 3 + 4: Inline formatting + сборка
// ═══════════════════════════════════════════════════════════════

/**
 * Основная точка входа — многофазный wiki → HTML конвертер.
 *
 * Phase 1: _bambuTokenize()
 * Phase 2: _bambuParseBlocks()
 * Phase 3: _bambuInline() (вызывается внутри Phase 2)
 * Phase 4: implode()
 *
 * Идемпотентен: если текст уже HTML, возвращает как есть.
 */
function bambuWikiToHtml($text) {
    if (empty($text)) return '';

    if (bambuLooksLikeHtml($text)) {
        return $text;
    }

    $lines = explode("\n", $text);
    $tokens = _bambuTokenize($lines);       // Phase 1
    $htmlBlocks = _bambuParseBlocks($tokens); // Phase 2 (вызывает _bambuInline)
    return implode("\n", $htmlBlocks);       // Phase 4
}

function _bambuInline($text) {
    // Условное HTML-decode
    if (preg_match('/&[a-z]+;/i', $text)) {
        $text = htmlspecialchars_decode($text, ENT_QUOTES);
    }

    // 1. Markdown-ссылки [text](url) — ДО wiki-ссылок
    $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function($m) {
        $url = trim($m[2]);
        if (!preg_match('#^https?://#i', $url) && $url !== '') {
            $url = '/guides/' . ltrim($url, '/');
        }
        return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
             . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</a>';
    }, $text);

    // 2. Wiki-ссылки с текстом [/en/path display text]
    // BAMBUWIKI-002: резолвинг через wiki_link_map.json → SEF URL 1-sloy.ru
    $text = preg_replace_callback('/\[\/([a-z]{2}\/[^\]]+\s+[^\]]+)\]/', function($m) {
        $parts = explode(' ', trim($m[1]), 2);
        $wikiPath = $parts[0];
        $title = $parts[1] ?? $wikiPath;

        // Пробуем SEF URL из маппинга
        $sefUrl = _bambuResolveWikiPath($wikiPath);
        if ($sefUrl !== null) {
            return '<a href="' . htmlspecialchars($sefUrl, ENT_QUOTES, 'UTF-8') . '">'
                 . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</a>';
        }

        // Fallback: wiki.bambulab.com
        return '<a href="https://wiki.bambulab.com/' . htmlspecialchars($wikiPath, ENT_QUOTES, 'UTF-8') . '">'
             . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</a>';
    }, $text);

    // 2b. CAP-020-FIX: Wiki-ссылки [./path] (относительные, без языкового префикса)
    // [./h2/manual/h2d-intro] → <a href="/guides/h2/manual/h2d-intro/">
    $text = preg_replace_callback('/\[\.\/([^\]]+)\]/', function($m) {
        $path = trim($m[1]);
        $display = $path;
        return '<a href="/guides/' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '/">'
             . htmlspecialchars($display, ENT_QUOTES, 'UTF-8') . '</a>';
    }, $text);

    // 3. Wiki-ссылки без текста [/en/path]
    // BAMBUWIKI-002: резолвинг через wiki_link_map.json → SEF URL 1-sloy.ru
    $text = preg_replace_callback('/\[\/([a-z]{2}\/[^\]]+)\]/', function($m) {
        $wikiPath = $m[1];
        $parts = explode('/', $wikiPath, 2);
        $displayPath = $parts[1] ?? $parts[0];

        // Пробуем SEF URL из маппинга
        $sefUrl = _bambuResolveWikiPath($wikiPath);
        if ($sefUrl !== null) {
            return '<a href="' . htmlspecialchars($sefUrl, ENT_QUOTES, 'UTF-8') . '">'
                 . htmlspecialchars($displayPath, ENT_QUOTES, 'UTF-8') . '</a>';
        }

        // Fallback: wiki.bambulab.com
        return '<a href="https://wiki.bambulab.com/' . htmlspecialchars($wikiPath, ENT_QUOTES, 'UTF-8') . '">'
             . htmlspecialchars($displayPath, ENT_QUOTES, 'UTF-8') . '</a>';
    }, $text);

    // 4. **bold**
    $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
    // 5. *italic* — только если не часть **
    $text = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $text);
    // 6. `code`
    $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
    // 7. http-ссылки (lookbehind — не внутри href="")
    $text = preg_replace_callback('/(?<!["=])(https?:\/\/[^\s<)\">]+)/', function($m) {
        $url = $m[1];
        $url = rtrim($url, ']');
        $url = rtrim($url, '.,;:!?])');
        return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
             . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</a>';
    }, $text);

    // CAP-014: очистка висящих ]
    $text = preg_replace('#</a>\s*\]+#', '</a>', $text);
    $text = preg_replace('#href="([^"]*?)\]"#', 'href="$1"', $text);

    return $text;
}

// ═══════════════════════════════════════════════════════════════
// Helpers (CAP-010C, backward compatible)
// ═══════════════════════════════════════════════════════════════

function bambuCleanTitle($title) {
    $title = preg_replace('/\*\*(.+?)\*\*/', '$1', $title);
    $title = preg_replace('/^#+\s*/', '', $title);
    $title = str_replace('¶', '', $title);
    return trim(htmlspecialchars_decode($title, ENT_QUOTES));
}

function bambuLooksLikeHtml($text) {
    if (!is_string($text) || $text === '') return false;

    $hasWikiBold    = (strpos($text, '**') !== false);
    $hasWikiLink    = preg_match('#\[/[a-z]{2}/[^\]]+\]#', $text) === 1;
    $hasWikiPilcrow = preg_match('/¶\s*\[#/', $text) === 1;
    $hasWikiHeader  = preg_match('/#{1,6}\s/', $text) === 1;
    $hasWikiTable   = preg_match('/\|.+\|/', $text) === 1;

    if ($hasWikiBold || $hasWikiLink || $hasWikiPilcrow || $hasWikiHeader || $hasWikiTable) {
        return false;
    }

    $hasHtmlP      = (strpos($text, '<p>') !== false) || (strpos($text, '</p>') !== false);
    $hasHtmlStrong = (strpos($text, '<strong>') !== false);
    $hasHtmlA      = preg_match('#<a\s+href="#i', $text) === 1;
    $hasHtmlH      = preg_match('#<h[1-6][^>]*>#i', $text) === 1;
    $hasHtmlUl     = (strpos($text, '<ul>') !== false);
    $hasHtmlTable  = (strpos($text, '<table') !== false);

    return $hasHtmlP || $hasHtmlStrong || $hasHtmlA || $hasHtmlH || $hasHtmlUl || $hasHtmlTable;
}

/**
 * De-nest: убирает вложенные <p><p>... и <a><a>... после повторных прогонов.
 * BAMBUWIKI-003: исправлен баг с подстановкой текста в href.
 */
function denest_html($html) {
    if ($html === '' || $html === null) return $html;

    $prev = null;
    $iter = 0;
    while ($prev !== $html && $iter < 20) {
        $prev = $html;
        $iter++;
        $before = strlen($html);

        // 1. Схлопнуть подряд идущие <p> и </p>
        $html = preg_replace('#(<p>){2,8}#', '<p>', $html);
        $html = preg_replace('#(</p>){2,8}#', '</p>', $html);

        // 2. Вложенные <a> с одинаковым href
        $html = preg_replace_callback(
            '#<a\s+href="([^"]*)"[^>]*><a\s+href="\1"[^>]*>([^<]*)</a>#',
            function($m) {
                return '<a href="' . $m[1] . '">' . $m[2] . '</a>';
            },
            $html
        );
        // Вложенные <a> с разными href — внешний приоритет
        $html = preg_replace_callback(
            '#<a\s+href="([^"]*)"[^>]*><a\s+href="[^"]*"[^>]*>([^<]*)</a>#',
            function($m) {
                return '<a href="' . $m[1] . '">' . $m[2] . '</a>';
            },
            $html
        );
        $html = preg_replace('#(</a>){2,}#', '</a>', $html);

        // 3. Residue
        $html = preg_replace('#</a>\s*\]+#', '</a>', $html);
        $html = preg_replace('#\[+(<a\s+href="https?://)#', '$1', $html);
        $html = preg_replace('#(href="[^"]*?)\]([^"]*?")#', '$1$2', $html);
        $html = preg_replace('#\]+\s*</a>#', '</a>', $html);

        // 4. Удалить висящие ** без пары
        $stripTmp = '';
        $sOffset = 0;
        $window = 400;
        while (true) {
            $sPos = strpos($html, '**', $sOffset);
            if ($sPos === false) { $stripTmp .= substr($html, $sOffset); break; }
            $stripTmp .= substr($html, $sOffset, $sPos - $sOffset);
            $sNext = strpos($html, '**', $sPos + 2);
            $sPrev = strrpos(substr($html, 0, $sPos), '**');
            $hasNext = $sNext !== false && ($sNext - $sPos - 2) <= $window;
            $hasPrev = $sPrev !== false && ($sPos - $sPrev - 2) <= $window;
            if ($hasNext || $hasPrev) {
                $stripTmp .= '**';
            }
            $sOffset = $sPos + 2;
        }
        $html = $stripTmp;

        if (strlen($html) === $before) break;
    }
    return $html;
}

function bambuNormalizeForReConvert($html) {
    $html = preg_replace('#(</(?:p|h[1-6]|li|tr|div|ul|ol|table)>)#i', "$1\n", $html);
    $html = preg_replace("/\n{2,}/", "\n", $html);
    return $html;
}

/**
 * Finalize: догоняет ## заголовки внутри <p>...</p>.
 */
function bambuFinalizeDetailText($text) {
    if (empty($text)) return $text;

    $text = preg_replace('#</a>\s*\]+#', '</a>', $text);
    $text = preg_replace('#href="([^"]*)\]"#', 'href="$1"', $text);
    $text = preg_replace_callback('#https?://[^\s<)\">]+\](?![^<>]*>)#', function($m) {
        return rtrim($m[0], ']');
    }, $text);
    $text = preg_replace('#\[(https?://)#', '$1', $text);

    // CAP-020-FIX: Strip ¶ [#tag] markers BEFORE heading regex.
    // These markers contain '#' which breaks the [^\n<#]+ character class,
    // causing headings to be truncated at the '#' inside [#tag].
    $text = preg_replace('/¶\s*\[#[^\]]+\]\s*/u', '', $text);

    $hasWikiHeaders = preg_match('/#{2,6}\s+\S/u', $text) === 1;
    if (!$hasWikiHeaders) {
        return denest_html($text);
    }

    // CAP-020-FIX: Remove '#' from exclusion class — ¶ [#tag] already stripped above.
    // Was: [^\n<#]+ → Now: [^\n<]+
    $text = preg_replace_callback(
        '/(^|[\s>\-.,;:!?"\'()\[\]{}])#{2,6}\s+([^\n<]+)/um',
        function ($m) {
            $full = $m[0];
            $hashStart = 0;
            if ($full !== '' && $full[0] !== '#') $hashStart = 1;
            $runLen = 0;
            while (($hashStart + $runLen) < strlen($full) && $full[$hashStart + $runLen] === '#') {
                $runLen++;
            }
            $level = max(2, min(6, $runLen));
            return $m[1] . '<h' . $level . '>' . $m[2] . '</h' . $level . '>';
        },
        $text
    );

    // CAP-020-FIX: Remove '#' from exclusion class here too.
    // Was: [^\n<#]+ → Now: [^\n<]+
    $text = preg_replace_callback(
        '/(#{2,6})\s+([^\n<]+)/um',
        function ($m) {
            $level = max(2, min(6, strlen($m[1])));
            return '<h' . $level . '>' . $m[2] . '</h' . $level . '>';
        },
        $text
    );

    return denest_html($text);
}

/**
 * Единая точка входа:
 * 1. Если raw wiki → bambuWikiToHtml()
 * 2. Всегда → bambuFinalizeDetailText()
 * 3. BAMBUWIKI-002: bambuResolveCrossLinks() — резолвинг кросс-ссылок
 * 4. denest_html()
 */
function bambuPrepareDetailText($text) {
    if ($text === '' || $text === null) return $text;

    if (!bambuLooksLikeHtml($text)) {
        $text = bambuWikiToHtml($text);
    }

    $text = bambuFinalizeDetailText($text);

    // BAMBUWIKI-002: заменяем ссылки wiki.bambulab.com → SEF URL 1-sloy.ru
    $text = bambuResolveCrossLinks($text);

    return denest_html($text);
}