<?php
/**
 * CAP-015/020: result_modifier.php для шаблона news.detail — wiki UI by wiki.bambulab.com.
 * CAP-020: Правый сайдбар с PAGE CONTENTS, TAGS, LAST EDITED BY, Share/Print.
 *          Очистка Vuetify HTML из DETAIL_TEXT.
 *          Применение размеров плейсхолдеров из JSON.
 *
 * Помещается в:
 *   bitrix/templates/aspro-premier/components/bitrix/news.detail/news/result_modifier.php
 *
 * Фичи:
 *   1. Wiki → HTML конвертация
 *   2. Очистка Vuetify обёртки из scraped HTML
 *   3. TOC (оглавление) — парсит h2-h4, генерирует массив для правого сайдбара
 *   4. Добавление id-анкоров в заголовки
 *   5. TAGS — извлечение тегов из DETAIL_TEXT (&#182; [#tag])
 *   6. LAST EDITED BY — данные последнего изменения
 *   7. Back-link к родительскому разделу
 *   8. Секционная навигация (подразделы)
 *   9. Размеры плейсхолдеров из /tmp/wiki_image_sizes.json
 */

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$iblockId = isset($arResult['IBLOCK_ID']) ? (int)$arResult['IBLOCK_ID'] : 0;
if ($iblockId !== 60) {
    return;
}

$docRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/');
$libPath = $docRoot . '/agent_scripts/wiki_to_html.php';
$libLoaded = false;
if (is_file($libPath)) {
    require_once $libPath;
    $libLoaded = true;
}

// ——— 1. Wiki → HTML —————
$detailText = isset($arResult['DETAIL_TEXT']) ? (string)$arResult['DETAIL_TEXT'] : '';
if ($detailText !== '' && $libLoaded && function_exists('bambuPrepareDetailText')) {
    $prepared = bambuPrepareDetailText($detailText);
    if ($prepared !== $detailText) {
        $arResult['DETAIL_TEXT'] = $prepared;
        $arResult['DETAIL_TEXT_TYPE'] = 'html';
    }
    $detailText = $arResult['DETAIL_TEXT'];
}

$previewText = isset($arResult['PREVIEW_TEXT']) ? (string)$arResult['PREVIEW_TEXT'] : '';
if ($previewText !== '' && $libLoaded && function_exists('bambuPrepareDetailText')) {
    $preparedPrev = bambuPrepareDetailText($previewText);
    if ($preparedPrev !== $previewText) {
        $arResult['PREVIEW_TEXT'] = $preparedPrev;
        $arResult['PREVIEW_TEXT_TYPE'] = 'html';
    }
}

// ——— CAP-020: Очистка Vuetify обёртки из DETAIL_TEXT —————
function cleanVuetifyWrapper($rawHtml) {
    // Удаляем source-комментарий
    $rawHtml = preg_replace('/<!--\s*source:.*?-->\s*/i', '', $rawHtml);
    
    // Удаляем пустые wiki-content и page-edit-shortcuts с их лишними закрывающими div'ами
    $rawHtml = preg_replace(
        '#<div\s+class="wiki-content">\s*<div\s+class="page-edit-shortcuts">\s*</div>\s*(?:</div>\s*){3,5}#i',
        '',
        $rawHtml,
        1
    );
    
    // Удаляем Vuetify: <div class="container pl-5 pt-4 ...>
    $rawHtml = preg_replace(
        '#<div\s+class="container\s+pl-5[^>]*>\s*<div>\s*<div\s+class="flex[^>]*>\s*<div>#i',
        '',
        $rawHtml,
        1
    );
    
    // Удаляем закрывающие vuetify-контейнеры в конце
    $rawHtml = rtrim($rawHtml);
    for ($i = 0; $i < 12; $i++) {
        if (preg_match('#^(.*)</div>\s*</div>\s*</div>\s*$#s', $rawHtml, $m)) {
            $rawHtml = rtrim($m[1]);
        } elseif (preg_match('#^(.*)</div>\s*</div>\s*$#s', $rawHtml, $m)) {
            $rawHtml = rtrim($m[1]);
        } else {
            break;
        }
    }
    
    // Удаляем Artalk (atk-*) блоки если остались
    $rawHtml = preg_replace('#<div[^>]*class="atk-(?:list-footer|loading)"[^>]*>.*?</div>\s*</div>\s*</div>\s*</div>\s*</div>\s*</div>#is', '', $rawHtml);
    
    return $rawHtml;
}

/**
 * CAP-020-FIX: Генерирует URL-safe slug из текста заголовка.
 * "⚡ Быстрый старт" → "быстрый-старт"
 */
function _cap020_slugify(string $text): string {
    // Транслитерация кириллицы
    $cyr = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'zh','з'=>'z',
        'и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p',
        'р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts','ч'=>'ch',
        'ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
        'А'=>'a','Б'=>'b','В'=>'v','Г'=>'g','Д'=>'d','Е'=>'e','Ё'=>'yo','Ж'=>'zh','З'=>'z',
        'И'=>'i','Й'=>'y','К'=>'k','Л'=>'l','М'=>'m','Н'=>'n','О'=>'o','П'=>'p',
        'Р'=>'r','С'=>'s','Т'=>'t','У'=>'u','Ф'=>'f','Х'=>'h','Ц'=>'ts','Ч'=>'ch',
        'Ш'=>'sh','Щ'=>'sch','Ъ'=>'','Ы'=>'y','Ь'=>'','Э'=>'e','Ю'=>'yu','Я'=>'ya',
    ];
    $slug = strtr($text, $cyr);
    // Удаляем эмодзи и спецсимволы, оставляем буквы/цифры/пробелы/дефисы
    $slug = preg_replace('/[^\p{L}\p{N}\s-]+/u', '', $slug);
    // Пробелы и подчёркивания → дефисы
    $slug = preg_replace('/[\s_]+/', '-', $slug);
    // Схлопываем множественные дефисы
    $slug = preg_replace('/-{2,}/', '-', $slug);
    // Убираем дефисы по краям
    $slug = trim($slug, '-');
    // Нижний регистр
    $slug = mb_strtolower($slug, 'UTF-8');
    // Если пусто — fallback
    if ($slug === '') {
        $slug = 'section';
    }
    return $slug;
}

if ($detailText !== '') {
    $detailText = cleanVuetifyWrapper($detailText);
    $arResult['DETAIL_TEXT'] = $detailText;
}

// ——— 2. PAGE CONTENTS (TOC) + id-анкоры —————
$arResult['CAP_020_TOC'] = [];
$arResult['CAP_020_TAGS'] = [];

if ($detailText !== '') {
    // CAP-020-FIX: Сначала удаляем ¶ [#tag] из заголовков (до TOC-парсинга)
    // Это нужно когда bambuPrepareDetailText не сработал (bambuLooksLikeHtml вернул true)
    $detailText = preg_replace_callback(
        '/<h([2-4])([^>]*)>\s*&#182;\s*\[#[^\]]+\]\s*(.*?)<\/h\1>/is',
        function($m) {
            $level = $m[1];
            $attrs = $m[2];
            $title = trim($m[3]);
            // Извлекаем anchor из [#tag] если есть в исходном заголовке
            $anchorId = '';
            if (preg_match('/&#182;\s*\[#([^\]]+)\]/', $m[0], $tagM)) {
                $anchorId = htmlspecialchars($tagM[1], ENT_QUOTES, 'UTF-8');
            }
            if ($anchorId === '') {
                // Генерируем slug из текста заголовка
                $anchorId = _cap020_slugify($title);
            }
            // Убираем старый id если есть, ставим новый
            $attrs = preg_replace('/\s*id="[^"]*"/i', '', $attrs);
            $attrs .= ' id="' . $anchorId . '"';
            return '<h' . $level . $attrs . '>' . $title . '</h' . $level . '>';
        },
        $detailText
    );

    // Парсим H2-H4 заголовки
    preg_match_all('/<h([2-4])([^>]*)>(.*?)<\/h\1>/is', $detailText, $matches, PREG_SET_ORDER);

    if (!empty($matches)) {
        $tocItems = [];
        $replacements = [];
        $usedIds = [];

        foreach ($matches as $idx => $m) {
            $level = (int)$m[1];
            $text = trim(strip_tags($m[3]));
            if ($text === '') { continue; }
            // Убираем параграф mark из текста заголовка (если ещё остался)
            $text = preg_replace('/^&#182;\s*/', '', $text);
            $text = trim($text);

            // CAP-020-FIX: Генерируем уникальный id из текста заголовка
            $anchorId = _cap020_slugify($text);
            // Гарантируем уникальность
            $baseId = $anchorId;
            $counter = 1;
            while (in_array($anchorId, $usedIds, true)) {
                $anchorId = $baseId . '-' . $counter;
                $counter++;
            }
            $usedIds[] = $anchorId;

            $tocItems[] = [
                'level' => $level,
                'text' => $text,
                'anchorId' => $anchorId,
            ];
            // Заменяем заголовок на версию с уникальным id-анкором
            $replacements[] = [
                'old' => $m[0],
                'new' => '<h' . $level . ' id="' . $anchorId . '">' . $m[3] . '</h' . $level . '>',
            ];
        }

        $arResult['CAP_020_TOC'] = $tocItems;

        // Применяем id-анкоры к заголовкам
        foreach ($replacements as $r) {
            $detailText = str_replace($r['old'], $r['new'], $detailText);
        }

        $arResult['DETAIL_TEXT'] = $detailText;
    }

    // ——— 3. TAGS — извлечение тегов из DETAIL_TEXT —————
    preg_match_all('/&#182;\s*\[#([^\]]+)\]\s*/i', $detailText, $tagMatches);
    if (!empty($tagMatches[1])) {
        $tags = array_unique(array_map('trim', $tagMatches[1]));
        $arResult['CAP_020_TAGS'] = $tags;
        $arResult['DETAIL_TEXT'] = preg_replace('/&#182;\s*\[#[^\]]+\]\s*/i', '', $arResult['DETAIL_TEXT']);
    }
}

// ——— 3b. Плейсхолдеры изображений — проставляем размеры из JSON —————
// Строим page path для поиска размеров
$pagePath = '';
$elementCode = isset($arResult['CODE']) ? $arResult['CODE'] : '';
if ($elementCode) {
    $elemMapFile = '/tmp/elem_to_wiki.json';
    $elemMap = [];
    if (is_file($elemMapFile)) {
        $rawMap = file_get_contents($elemMapFile);
        if ($rawMap) {
            $elemMap = json_decode($rawMap, true) ?: [];
            // Маппинг ID => path, ищем path по CODE через ID
            $elRs = \Bitrix\Iblock\ElementTable::getList([
                'filter' => ['IBLOCK_ID' => $iblockId, '=CODE' => $elementCode],
                'select' => ['ID'],
                'limit' => 1,
            ]);
            if ($elRow = $elRs->fetch()) {
                $elId = (int)$elRow['ID'];
                if (isset($elemMap[(string)$elId])) {
                    $pagePath = $elemMap[(string)$elId];
                }
            }
        }
    }
    // Fallback: строим path из section chain
    if (empty($pagePath) && !empty($arResult['IBLOCK_SECTION_ID'])) {
        $sectionId = (int)$arResult['IBLOCK_SECTION_ID'];
        $pathParts = [];
        $sid = $sectionId;
        while ($sid > 0) {
            $sec = \Bitrix\Iblock\SectionTable::getList([
                'filter' => ['ID' => $sid, 'IBLOCK_ID' => $iblockId],
                'select' => ['ID', 'CODE', 'IBLOCK_SECTION_ID'],
                'limit' => 1,
            ])->fetch();
            if ($sec) {
                $pathParts[] = $sec['CODE'];
                $sid = (int)$sec['IBLOCK_SECTION_ID'];
            } else {
                break;
            }
        }
        $pathParts = array_reverse($pathParts);
        $pathParts[] = $elementCode;
        $pagePath = implode('/', $pathParts);
    }
}

$sizesFile = '/tmp/wiki_image_sizes.json';
$imageSizes = [];
if (is_file($sizesFile)) {
    $rawSizes = file_get_contents($sizesFile);
    if ($rawSizes) {
        $imageSizes = json_decode($rawSizes, true) ?: [];
    }
}

// Размеры для текущей страницы
$currentPageImages = [];
if ($pagePath && isset($imageSizes[$pagePath])) {
    $currentPageImages = $imageSizes[$pagePath];
}

$detailText = $arResult['DETAIL_TEXT'] ?? '';
if ($detailText !== '') {
    // ШАГ 1: Конвертируем <img> теги в placeholder-дивы (для свежего контента)
    $imgIndex = 0;
    $detailText = preg_replace_callback(
        "/<img[^>]*src=[\"']([^\"']+)[\"'][^>]*>/i",
        function($m) use ($currentPageImages, &$imgIndex) {
            $srcRaw = $m[1];
            // Картинки с wiki.bambulab.com — оборачиваем в ссылку для лайтбокса/открытия
            if (preg_match('/wiki\.bambulab\.com/i', $srcRaw)) {
                $escapedSrc = htmlspecialchars($srcRaw, ENT_QUOTES, 'UTF-8');
                // Заменяем <img> на <a><img></a> для кликабельности
                return '<a href="' . $escapedSrc . '" class="wiki-image-link" target="_blank" rel="noopener">' . $m[0] . '</a>';
            }
            $src = htmlspecialchars($srcRaw, ENT_QUOTES, 'UTF-8');
            $alt = '';
            if (preg_match('/alt=[\"\']([^\"\']*)[\"\']/i', $m[0], $altMatch)) {
                $alt = htmlspecialchars($altMatch[1], ENT_QUOTES, 'UTF-8');
            }

            $width = null;
            $height = null;

            // Берём размеры для текущей страницы по индексу
            if (isset($currentPageImages[$imgIndex])) {
                $imgData = $currentPageImages[$imgIndex];
                if (isset($imgData['w']) && $imgData['w'] > 0) $width = (int)$imgData['w'];
                if (isset($imgData['h']) && $imgData['h'] > 0) $height = (int)$imgData['h'];
            }

            $imgIndex++;

            $style = '';
            if ($width && $height) {
                $style = "width:{$width}px;height:{$height}px;";
            } else {
                $style = 'min-height:60px;';
            }

            $label = $alt ?: 'image';

            return '<div class="wiki-img-placeholder" style="' . $style . 'background-color:#7FBFB5;display:flex;align-items:center;justify-content:center;border-radius:4px;margin:0.75rem 0;">'
                . '<span class="wiki-img-placeholder__label" style="color:rgba(255,255,255,0.7);font-size:0.85rem;font-weight:500;">' . $label . '</span>'
                . '<span class="wiki-img-placeholder__path" style="display:none">' . $src . '</span>'
                . '</div>';
        },
        $detailText
    );

    // ШАГ 2: Проставляем размеры из JSON в существующие placeholder-дивы
    // Закрывает случаи, когда DETAIL_TEXT уже содержит плейсхолдеры (со скрапа wiki.bambulab.com)
    // без width/height в style.
    $placeholderIndex = 0;
    $detailText = preg_replace_callback(
        '/<div\s+class="wiki-img-placeholder"\s+style="([^"]*)"/i',
        function($m) use ($currentPageImages, &$placeholderIndex) {
            $oldStyle = $m[1];
            $width = null;
            $height = null;

            // Берём размеры из JSON по индексу
            if (isset($currentPageImages[$placeholderIndex])) {
                $imgData = $currentPageImages[$placeholderIndex];
                if (isset($imgData['w']) && $imgData['w'] > 0) $width = (int)$imgData['w'];
                if (isset($imgData['h']) && $imgData['h'] > 0) $height = (int)$imgData['h'];
            }

            $placeholderIndex++;

            if ($width && $height) {
                // Убираем min-height, ставим точные width/height
                $newStyle = preg_replace('/min-height:\d+px;?\s*/i', '', $oldStyle);
                $newStyle = trim($newStyle);
                $newStyle = "width:{$width}px;height:{$height}px" . ($newStyle ? ';' . $newStyle : '');
                $newStyle = rtrim($newStyle, ';');

                return '<div class="wiki-img-placeholder" style="' . $newStyle . '"';
            }

            // Нет данных в JSON — оставляем как есть (min-height:60px как fallback)
            return $m[0];
        },
        $detailText
    );

    // Внешние ссылки на bambulab.com — target=_blank rel=nofollow
    $detailText = preg_replace(
        '/<a\s+href="https?:\/\/([^\"\']+bambulab\.com[^\"\']*)"([^>]*)>/i',
        '<a href="https://$1" target="_blank" rel="nofollow noopener noreferrer">',
        $detailText
    );

    // Внутренние /guides/ ссылки
    $detailText = preg_replace(
        '/<a\s+href="https?:\/\/wiki\.bambulab\.com(\/[^"\']+)"([^>]*)>/i',
        '<a href="$1"$2>',
        $detailText
    );

    // ШАГ 3: Восстанавливаем обёртку для картинок wiki.bambulab.com
    // (после того как шаг замены ссылок срезал https://wiki.bambulab.com и дропнул класс)
    $detailText = preg_replace_callback(
        '/<a\s+href="([^"]*)"([^>]*)>(<img[^>]*src="https:\/\/wiki\.bambulab\.com[^>]*>)<\/a>/i',
        function($m) {
            $imgSrc = '';
            if (preg_match('/src="([^"]+)"/i', $m[3], $srcM)) {
                $imgSrc = htmlspecialchars($srcM[1], ENT_QUOTES, 'UTF-8');
            }
            $attrs = $m[2];
            // Добавляем class и target/rel если их нет
            if (strpos($attrs, 'class=') === false) {
                $attrs = ' class="wiki-image-link"' . $attrs;
            }
            if (strpos($attrs, 'target=') === false) {
                $attrs .= ' target="_blank"';
            }
            if (strpos($attrs, 'rel=') === false) {
                $attrs .= ' rel="noopener"';
            }
            return '<a href="' . $imgSrc . '"' . $attrs . '>' . $m[3] . '</a>';
        },
        $detailText
    );

    // ——— CAP-020-FIX: Пост-обработка для случаев когда bambuPrepareDetailText не сработал —————
    // (bambuLooksLikeHtml вернул true — контент уже HTML, wiki-разметка не обработана)

    // 1. Wiki-ссылки [./path] → <a href="/guides/path/">
    $detailText = preg_replace_callback(
        '/\[\.\/([^\]]+)\]/',
        function($m) {
            $path = trim($m[1]);
            return '<a href="/guides/' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '/">'
                 . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '</a>';
        },
        $detailText
    );

    // 2. Markdown-ссылки [text](url) → <a href="url">text</a>
    $detailText = preg_replace_callback(
        '/\[([^\]]+)\]\(([^)]+)\)/',
        function($m) {
            $text = $m[1];
            $url = trim($m[2]);
            if (!preg_match('#^https?://#i', $url) && $url !== '') {
                $url = '/guides/' . ltrim($url, '/');
            }
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
                 . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</a>';
        },
        $detailText
    );

    // 3. Замена /en/ на /guides/ во внутренних ссылках
    // <a href="/en/..."> → <a href="/guides/...">
    $detailText = preg_replace(
        '/<a\s+href="\/en\/([^"]*)"([^>]*)>/i',
        '<a href="/guides/$1"$2>',
        $detailText
    );

    // 4. Удаление пустых <p>-</p> (замена на <hr>)
    $detailText = preg_replace('/<p>\s*-\s*<\/p>/i', '<hr>', $detailText);
    // Удаление полностью пустых <p></p>
    $detailText = preg_replace('/<p>\s*<\/p>/i', '', $detailText);

    $arResult['DETAIL_TEXT'] = $detailText;
}

// ——— 4. LAST EDITED BY —————
$arResult['CAP_020_LAST_EDITED'] = [
    'NAME' => $arResult['CREATED_USER_NAME'] ?? $arResult['NAME'] ?? '',
    'DATE' => $arResult['TIMESTAMP_X'] ?? $arResult['DATE_CREATE'] ?? '',
    'DISPLAY_DATE' => '',
];
if (!empty($arResult['TIMESTAMP_X'])) {
    $ts = MakeTimeStamp($arResult['TIMESTAMP_X']);
    if ($ts > 0) {
        $arResult['CAP_020_LAST_EDITED']['DISPLAY_DATE'] = FormatDate('j F Y', $ts);
    }
}

// ——— 5. Breadcrumbs — хлебные крошки для пути к статье —————
$breadcrumbs = [];
if (!empty($arResult['IBLOCK_SECTION_ID'])) {
    $sectionId = (int)$arResult['IBLOCK_SECTION_ID'];
    $sectionRes = CIBlockSection::GetByID($sectionId);
    if ($sectionData = $sectionRes->Fetch()) {
        $sectionChain = [];
        $sid = $sectionData['ID'];
        while ($sid > 0) {
            $sec = CIBlockSection::GetByID($sid)->Fetch();
            if ($sec) {
                array_unshift($sectionChain, [
                    'NAME' => $sec['NAME'],
                    'CODE' => $sec['CODE'],
                    'DEPTH_LEVEL' => (int)$sec['DEPTH_LEVEL'],
                ]);
                $sid = (int)$sec['IBLOCK_SECTION_ID'];
            } else {
                break;
            }
        }
        $pathParts = [];
        foreach ($sectionChain as $sc) {
            $pathParts[] = $sc['CODE'];
            $breadcrumbs[] = [
                'NAME' => $sc['NAME'],
                'URL' => '/guides/' . implode('/', $pathParts) . '/',
            ];
        }
        $breadcrumbs[] = [
            'NAME' => $arResult['NAME'],
            'URL' => '',
        ];
    }
}
$arResult['CAP_020_BREADCRUMBS'] = $breadcrumbs;

// ——— 6. Back-link —————
if (!empty($arResult['IBLOCK_SECTION_ID'])) {
    $sectionId = (int)$arResult['IBLOCK_SECTION_ID'];
    $sectionRes = CIBlockSection::GetByID($sectionId);
    if ($sectionData = $sectionRes->Fetch()) {
        $sectionUrl = '/guides/' . $sectionData['CODE'] . '/';
        $arResult['CAP_015_PARENT_SECTION'] = [
            'NAME' => $sectionData['NAME'],
            'URL' => $sectionUrl,
        ];
    }
}

// ——— 7. Sub-sections navigation —————
if (!empty($arResult['IBLOCK_SECTION_ID'])) {
    $parentId = (int)$arResult['IBLOCK_SECTION_ID'];
    $subSections = [];
    $subRes = CIBlockSection::GetList(
        ['SORT' => 'ASC', 'NAME' => 'ASC'],
        ['IBLOCK_ID' => 60, 'SECTION_ID' => $parentId, 'ACTIVE' => 'Y'],
        false,
        ['ID', 'NAME', 'CODE', 'SECTION_PAGE_URL']
    );
    while ($sub = $subRes->Fetch()) {
        $sub['SECTION_PAGE_URL'] = '/guides/' . $sub['CODE'] . '/';
        $subSections[] = $sub;
    }
    if (!empty($subSections)) {
        $arResult['CAP_015_SUBSECTIONS'] = $subSections;
    }
}

// ——— 8. Scroll-spy JS for right sidebar TOC + hide Olga & subscribe —————
\Bitrix\Main\Page\Asset::getInstance()->addString('<script>
(function() {
    "use strict";
    function hideWidgets() {
        // Hide chat bot (Bitrix24 widget) — основной контейнер
        var bw = document.querySelector(".b24-widget-button-wrapper");
        if (bw) bw.style.display = "none";
        // Hide subscribe block in footer on wiki pages (footer itself untouched)
        var sub = document.querySelector(".footer__subscribe");
        if (sub) sub.style.display = "none";
    }
    // Run immediately
    hideWidgets();
    // Also watch for late-loaded widgets (B24 loads after page ready)
    var obs = new MutationObserver(function() { hideWidgets(); });
    obs.observe(document.body, { childList: true, subtree: true });
    // Stop observing after 10 seconds
    setTimeout(function() { obs.disconnect(); }, 10000);

    // TOC scroll-spy
    var tocLinks = document.querySelectorAll(".guides-sidebar-toc__item");
    if (!tocLinks.length) return;
    var headings = Array.from(tocLinks).map(function(a) {
        var id = a.getAttribute("href").replace("#", "");
        return document.getElementById(id);
    }).filter(Boolean);
    function updateActive() {
        var scrollY = window.scrollY + 130;
        var activeIdx = -1;
        for (var i = 0; i < headings.length; i++) {
            if (headings[i] && headings[i].offsetTop <= scrollY) activeIdx = i;
        }
        for (var j = 0; j < tocLinks.length; j++) {
            if (j === activeIdx) {
                tocLinks[j].classList.add("guides-sidebar-toc__item--active");
            } else {
                tocLinks[j].classList.remove("guides-sidebar-toc__item--active");
            }
        }
    }
    window.addEventListener("scroll", updateActive, {passive: true});
    updateActive();
    for (var k = 0; k < tocLinks.length; k++) {
        tocLinks[k].addEventListener("click", function(e) {
            e.preventDefault();
            var target = document.querySelector(this.getAttribute("href"));
            if (target) {
                target.scrollIntoView({behavior: "smooth", block: "start"});
            }
        });
    }
})();
</script>', true);