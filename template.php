<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    exit;
}
echo "<!-- TEMPLATE_PHP_IS_RUNNING -->";

// CAP-020-FIX: For wiki pages (IBLOCK=60) rendered via wiki-guides template,
// skip all aspro-premier TSolution logic which is not available outside aspro-premier.
$bIsWikiIblock = isset($arResult['IBLOCK_ID']) && (int)$arResult['IBLOCK_ID'] === 60;
if ($bIsWikiIblock) {
    $tocItems    = isset($arResult['CAP_020_TOC']) ? $arResult['CAP_020_TOC'] : [];
    $tags        = isset($arResult['CAP_020_TAGS']) ? $arResult['CAP_020_TAGS'] : [];
    $lastEdited  = isset($arResult['CAP_020_LAST_EDITED']) ? $arResult['CAP_020_LAST_EDITED'] : [];
    $breadcrumbs = isset($arResult['CAP_020_BREADCRUMBS']) ? $arResult['CAP_020_BREADCRUMBS'] : [];
    $elementName = isset($arResult['CAP_020_ELEMENT_NAME']) ? $arResult['CAP_020_ELEMENT_NAME'] : $arResult['NAME'];
    $detailText  = isset($arResult['DETAIL_TEXT']) ? (string)$arResult['DETAIL_TEXT'] : '';
    ?>
    <div class="guides-detail__layout">
        <div class="guides-detail__content">
            <?if (!empty($breadcrumbs)):?>
            <nav class="guides-breadcrumbs" aria-label="Breadcrumb">
                <?foreach ($breadcrumbs as $bc):?>
                    <?if (!empty($bc['URL'])):?>
                        <a href="<?=htmlspecialchars($bc['URL'])?>" class="guides-breadcrumb__link"><?=htmlspecialchars($bc['NAME'])?></a>
                        <span class="guides-breadcrumb__sep">/</span>
                    <?else:?>
                        <span class="guides-breadcrumb__current"><?=htmlspecialchars($bc['NAME'])?></span>
                    <?endif;?>
                <?endforeach;?>
            </nav>
            <?endif;?>
            <div class="content" itemprop="articleBody">
                <?=$detailText?>
            </div>
        </div>
        <aside class="guides-detail__sidebar">
            <?if (!empty($tocItems)):?>
            <div class="guides-sidebar-block">
                <div class="guides-sidebar-block__title">PAGE CONTENTS</div>
                <nav class="guides-sidebar-toc">
                    <?foreach ($tocItems as $item):?>
                        <a href="#<?=$item['anchorId']?>" class="guides-sidebar-toc__item guides-sidebar-toc__item--h<?=$item['level']?>">
                            <?=htmlspecialchars($item['text'], ENT_QUOTES, 'UTF-8')?>
                        </a>
                    <?endforeach;?>
                </nav>
            </div>
            <?endif;?>
            <?if (!empty($tags)):?>
            <div class="guides-sidebar-block">
                <div class="guides-sidebar-block__title">TAGS</div>
                <div class="guides-sidebar-tags">
                    <?foreach ($tags as $tag):?>
                        <a href="/guides/?tags=<?=urlencode($tag)?>" class="guides-sidebar-tag"><?=htmlspecialchars($tag)?></a>
                    <?endforeach;?>
                </div>
            </div>
            <?endif;?>
            <?if (!empty($lastEdited['DISPLAY_DATE'])):?>
            <div class="guides-sidebar-block">
                <div class="guides-sidebar-block__title">LAST EDITED BY</div>
                <div class="guides-sidebar-meta">
                    <div class="guides-sidebar-meta__name"><?=htmlspecialchars($lastEdited['NAME'])?></div>
                    <div class="guides-sidebar-meta__date"><?=htmlspecialchars($lastEdited['DISPLAY_DATE'])?></div>
                </div>
            </div>
            <?endif;?>
            <div class="guides-sidebar-block">
                <div class="guides-sidebar-actions">
                    <button class="guides-sidebar-btn" onclick="navigator.clipboard.writeText(window.location.href);this.textContent='Copied!';setTimeout(()=>this.textContent='Share',2000)">Share</button>
                    <button class="guides-sidebar-btn" onclick="window.print()">Print Format</button>
                </div>
            </div>
        </aside>
    </div>
    <?php
    return;
}

$this->setFrameMode(true);

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

$bOrderButton = $arResult['PROPERTIES']['FORM_ORDER']['VALUE_XML_ID'] == 'YES';
$bAskButton = $arResult['PROPERTIES']['FORM_QUESTION']['VALUE_XML_ID'] == 'YES';
$bTopImg = $bTopSideImg = false;
$basketURL = (strlen(trim($arTheme['ORDER_VIEW']['DEPENDENT_PARAMS']['URL_BASKET_SECTION']['VALUE'])) ? trim($arTheme['ORDER_VIEW']['DEPENDENT_PARAMS']['URL_BASKET_SECTION']['VALUE']) : '');

$bTopDate = $arResult['DISPLAY_ACTIVE_FROM'] || strlen($arResult['DISPLAY_PROPERTIES']['DATA']['VALUE']);
$topDate = strlen($arResult['DISPLAY_PROPERTIES']['DATA']['VALUE'])
    ? CIBlockFormatProperties::DateFormat(
        $arParams['ACTIVE_DATE_FORMAT'],
        MakeTimeStamp($arResult['PROPERTIES']['DATA']['VALUE'], CSite::GetDateFormat())
    )
    : $arResult['DISPLAY_ACTIVE_FROM'];

// preview image
$bIcon = false;
$nImageID = is_array($arResult['FIELDS']['PREVIEW_PICTURE']) ? $arResult['FIELDS']['PREVIEW_PICTURE']['ID'] : $arResult['FIELDS']['PREVIEW_PICTURE'];
if (!$nImageID) {
    if ($nImageID = $arResult['DISPLAY_PROPERTIES']['ICON']['VALUE']) {
        $bIcon = true;
    }
}
$imageSrc = ($nImageID ? CFile::getPath($nImageID) : SITE_TEMPLATE_PATH.'/images/svg/noimage_content.svg');

/* set array props for component_epilog */
$templateData = [
    'ORDER_BTN' => ($bOrderButton || $bAskButton),
    'BANNER_CHAR_PHOTOS' => !empty($arResult['BANNER_CHAR_PHOTOS']),
    'PREVIEW_PICTURE' => $arResult['PREVIEW_PICTURE'],
    'TAGS' => $arResult['TAGS'],
    'SECTIONS' => $arResult['PROPERTIES']['SECTION']['VALUE'],
    'H3_GOODS' => $arResult['PROPERTIES']['H3_GOODS']['VALUE'],
    'FILTER_URL' => $arResult['PROPERTIES']['FILTER_URL']['VALUE'],
    'MAP' => ($arParams['SHOW_MAP'] ?? 'Y') !== 'N' ? $arResult['PROPERTIES']['MAP']['VALUE'] : false,
    'MAP_DOP_INFO' => $arResult['PROPERTIES']['INFO']['~VALUE'],
    'FAQ' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_FAQ']),
    'TIZERS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_TIZERS']),
    'REVIEWS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_REVIEWS']),
    'BRANDS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_BRANDS']),
    'STAFF' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_STAFF']),
    'SALE' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_SALE']),
    'PROJECTS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_PROJECTS']),
    'ARTICLES' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_ARTICLES']),
    'NEWS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_NEWS']),
    'SERVICES' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_SERVICES']),
    'COLLECTIONS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_LANDINGS']),
    'VACANCY' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_VACANCY']),
    'GOODS' => TSolution\Functions::getCrossLinkedItems($arResult, ['LINK_GOODS', 'LINK_GOODS_FILTER']),
];

if (
    !empty($templateData['GOODS']['IBLOCK_ID'])
    && !empty($arResult['PROPERTIES']['PHOTOTAGS']['VALUE'])
    && Loader::includeModule('aspro.phototags')
) {
    $arPhotoTagsProductsIds = Aspro\Phototags\General::getIblockElementPropertyTagsValueProductsIds(
        $arResult['IBLOCK_ID'],
        $arResult['PROPERTIES']['PHOTOTAGS']['ID'],
        $arResult['ID'],
        $arResult['PROPERTIES']['PHOTOTAGS']['~VALUE'],
        $bWithOffersProducts = true
    );

    $templateData['GOODS']['VALUE'] = array_unique(array_merge($templateData['GOODS']['VALUE'], $arPhotoTagsProductsIds));
}

$arSite = CSite::GetById(SITE_ID)->fetch();
?>
<?if ($arResult['DETAIL_PICTURE']):?>
    <meta itemprop="image" content="<?=TSolution\Utils::getAbsolutePath($arResult['DETAIL_PICTURE']['SRC']);?>" />
<?endif;?>
<meta itemprop="headline" content="<?=$arResult['NAME'];?>" />
<meta itemprop="description" content="<?=$arResult['IPROPERTY_VALUES']["ELEMENT_META_DESCRIPTION"] ?: $APPLICATION->GetProperty("description")?>">
<meta itemprop="datePublished" content="<?=TSolution\Utils::getIsoDate($arResult)?>" />
<link itemprop="url" href="<?=TSolution\Utils::getAbsolutePath($arResult['DETAIL_PAGE_URL']);?>" />
<?TSolution\Scheme\Organization::getInstance()->show(itemProp: 'author');?>

<?// top meta setup?>
<?php
$bShowCategory = ($arResult['CATEGORY_ITEM'] && $arParams['SHOW_CATEGORY'] == 'Y');
$bActiveDate = (
    strlen($arResult['DISPLAY_PROPERTIES']['PERIOD']['VALUE'])
    || (
        $arResult['DISPLAY_ACTIVE_FROM']
        && (
            in_array('DATE_ACTIVE_FROM', $arParams['FIELD_CODE'])
            || in_array('ACTIVE_FROM', $arParams['FIELD_CODE'])
        )
    )
);

// discount value
$bSaleNumber = strlen($arResult['DISPLAY_PROPERTIES']['SALE_NUMBER']['VALUE']);

// dicount counter
$bDiscountCounter = ($arResult['ACTIVE_TO'] && in_array('ACTIVE_TO', $arParams['FIELD_CODE']));

$arTopMetaBlocks = [];
?>

<?if ($bShowCategory):?>
    <?ob_start();?>
    <span class="category-separator-sibling category-separator-sibling--inline category-separator-sibling--padding-right">
        <span class="font_14 primary-color"><?=$arResult['CATEGORY_ITEM'];?></span>
    </span>
    <?$arTopMetaBlocks[] = trim(ob_get_clean());?>
<?endif;?>

<?if ($bActiveDate):?>
    <?ob_start();?>
    <span class="category-separator-sibling category-separator-sibling--inline category-separator-sibling--padding-right">
        <span class="font_14 primary-color">
            <?=strlen($arResult['DISPLAY_PROPERTIES']['PERIOD']['VALUE']) ? $arResult['DISPLAY_PROPERTIES']['PERIOD']['VALUE'] : $arResult['DISPLAY_ACTIVE_FROM'];?>
        </span>
    </span>
    <?$arTopMetaBlocks[] = trim(ob_get_clean());?>
<?endif;?>

<?ob_start();?>
    <?if (
        $arTopMetaBlocks
        || $bSaleNumber
        || $bDiscountCounter
    ):?>
        <div class="top-meta">
            <div class="line-block line-block--gap line-block--gap-12 line-block--flex-wrap line-block--align-baseline">
                <?if ($bSaleNumber || $bDiscountCounter):?>
                    <div class="line-block__item">
                        <div class="line-block line-block--gap line-block--gap-8 line-block--flex-wrap">
                            <?if ($bSaleNumber):?>
                                <div class="top-meta__discount sale-list__item-sticker-value sticker__item sticker__item--sale rounded-x">
                                    <?=$arResult['DISPLAY_PROPERTIES']['SALE_NUMBER']['VALUE'];?>
                                </div>
                            <?endif;?>
                            <?if ($bDiscountCounter):?>
                                <?$templateData['USE_COUNTDOWN'] = true;?>
                                <?TSolution\Functions::showDiscountCounter([
                                    'WRAPPER' => true,
                                    'WRAPPER_CLASS' => 'line-block__item',
                                    'TYPE' => 'block',
                                    'ITEM' => $arResult,
                                    'ICONS' => true,
                                ]);?>
                            <?endif;?>
                        </div>
                    </div>
                <?endif;?>

                <?if ($arTopMetaBlocks):?>
                    <div class="line-block__item">
                        <?=implode('<span class="category-separator category-separator--no-margin-left"></span>', $arTopMetaBlocks);?>
                    </div>
                <?endif;?>
            </div>
        </div>
    <?endif;?>
<?$topMeta = trim(ob_get_clean());?>

<?// top banner?>
<?$templateData['BANNER_TOP_ON_HEAD'] = false;?>
<?if ($arResult['FIELDS']['DETAIL_PICTURE']):?>
    <?php
    // single detail image
    $templateData['BANNER_TOP_ON_HEAD'] = isset($arResult['PROPERTIES']['PHOTOPOS']) && $arResult['PROPERTIES']['PHOTOPOS']['VALUE_XML_ID'] == 'TOP_ON_HEAD';

    $atrTitle = (strlen($arResult['DETAIL_PICTURE']['DESCRIPTION']) ? $arResult['DETAIL_PICTURE']['DESCRIPTION'] : (strlen($arResult['DETAIL_PICTURE']['TITLE']) ? $arResult['DETAIL_PICTURE']['TITLE'] : $arResult['NAME']));
    $atrAlt = (strlen($arResult['DETAIL_PICTURE']['DESCRIPTION']) ? $arResult['DETAIL_PICTURE']['DESCRIPTION'] : (strlen($arResult['DETAIL_PICTURE']['ALT']) ? $arResult['DETAIL_PICTURE']['ALT'] : $arResult['NAME']));

    $bTopImg = (strpos($arResult['PROPERTIES']['PHOTOPOS']['VALUE_XML_ID'], 'TOP') !== false);
    $templateData['IMG_TOP_SIDE'] = ($arResult['PROPERTIES']['PHOTOPOS']['VALUE_XML_ID'] ?? '') == 'TOP_SIDE';
    ?>

    <?if (!$templateData['IMG_TOP_SIDE'] && !$templateData['IMG_ASIDE']):?>
        <?if ($bTopImg):?>
            <?if ($templateData['BANNER_TOP_ON_HEAD']):?>
                <?$this->SetViewTarget('side-over-title');?>
            <?else:?>
                <?$this->SetViewTarget('top_section_filter_content');?>
            <?endif;?>
        <?endif;?>

        <?TSolution\Functions::showBlockHtml([
            'FILE' => '/images/detail_single.php',
            'PARAMS' => [
                'TYPE' => $arResult['PROPERTIES']['PHOTOPOS']['VALUE_XML_ID'],
                'URL' => $arResult['DETAIL_PICTURE']['SRC'],
                'ALT' => $atrAlt,
                'TITLE' => $atrTitle,
                'TOP_IMG' => $bTopImg,
            ],
        ]);?>

        <?if ($bTopImg):?>
            <?$this->EndViewTarget();?>
        <?endif;?>
    <?endif;?>
<?endif;?>

<?// ask button?>
<?ob_start();?>
    <button type="button" class="btn btn-default btn-wide btn-lg <?=($bOrderButton && $bAskButton) ? 'btn-transparent-bg' : '';?> animate-load"
        data-event="jqm"
        data-param-id="<?=TSolution::getFormID('aspro_'.TSolution::solutionName.'_question');?>"
        data-autoload-need_product="<?=TSolution::formatJsName($arResult['NAME']);?>"
        data-name="question"
    >
        <span><?=htmlspecialcharsbx(TSolution::GetFrontParametrValue('EXPRESSION_FOR_ASK_QUESTION'));?></span>
    </button>
<?$askButtonHtml = ob_get_clean();?>

<?// order button?>
<?ob_start();?>
    <button class="btn btn-default btn-wide btn-lg animate-load"
        data-event="jqm"
        data-param-id="<?=TSolution::getFormID($arParams['FORM_ID_ORDER_SERVISE']);?>"
        data-autoload-need_product="<?=TSolution::formatJsName($arResult['NAME']);?>"
        data-autoload-service="<?=TSolution::formatJsName($arResult['NAME']);?>"
        data-autoload-sale="<?=TSolution::formatJsName($arResult['NAME']);?>"
        data-name="order_project"
    >
        <span><?= strlen($arParams['S_ORDER_SERVISE']) ? $arParams['S_ORDER_SERVISE'] : Loc::getMessage('S_ORDER_SERVISE');?></span>
    </button>
<?$orderButtonHtml = ob_get_clean();?>

<?// meta info?>
<?php
$bTopInfo = false;
if (
    array_key_exists('TASK_PROJECT', $arResult['PROPERTIES'])
    && (
        $bOrderButton
        || $bAskButton
        || $arResult['CHARACTERISTICS']
    )
) {
    $bTopInfo = true;
    $templateData['ORDER_BTN'] = false;
}
?>
<?if (!$bTopInfo):?>
    <?if ($bTopImg && $templateData['BANNER_TOP_ON_HEAD']):?>
        <?$this->setViewTarget('side-under-title');?>
            <div class="maxwidth-theme mb mb--40">
                <?=$topMeta;?>
            </div>
        <?$this->endViewTarget('side-under-title');?>
    <?elseif (!$templateData['BANNER_CHAR_PHOTOS']):?>
        <div class="mb mb--24 pb pb--4">
            <?=$topMeta;?>
        </div>
    <?endif;?>
<?endif;?>

<?// top image block with props?>
<?if ($templateData['IMG_TOP_SIDE']):?>
    <?$this->SetViewTarget('top_section_filter_content');?>
        <div class="maxwidth-theme">
            <div class="top-info">
                <div class="top-info__wrapper flexbox flexbox--direction-row-reverse gap gap--12 mb mb--64">
                    <div class="top-info__picture flex-1 outer-rounded-x overflow-block">
                        <?TSolution\Functions::showBlockHtml([
                            'FILE' => 'images/detail_top_side_gallery_view.php',
                            'PARAMS' => [
                                'ITEMS' => $arResult['TOP_GALLERY'],
                            ],
                        ]);?>
                    </div>

                    <?if ($bTopInfo):?>
                        <div class="top-info__text detail-info flex-1 outer-rounded-x bordered">
                            <div class="detail-info__text-inner p p--40 flexbox flexbox--justify-between height-100 gap gap--20">
                                <?if (
                                    $arResult['CHARACTERISTICS']
                                    || $arResult['DISPLAY_PROPERTIES']['TASK_PROJECT']['~VALUE']['TEXT']
                                ):?>
                                    <div class="detail-info__task flexbox gap gap--20">
                                        <?if ($bTopDate):?>
                                            <div class="detail-info__task-title font_13 secondary-color">
                                                <?=$topDate;?>
                                            </div>
                                        <?endif;?>

                                        <?if ($arResult['DISPLAY_PROPERTIES']['TASK_PROJECT']['~VALUE']['TEXT']):?>
                                            <div class="detail-info__task-value font_18">
                                                <?=$arResult['DISPLAY_PROPERTIES']['TASK_PROJECT']['~VALUE']['TEXT'];?>
                                            </div>
                                        <?endif;?>

                                        <?if ($arResult['CHARACTERISTICS']):?>
                                            <div class="line-block__item flex-1">
                                                <div class="properties list flexbox gap gap--20">
                                                    <?php
                                                    $cntChars = count($arResult['CHARACTERISTICS']);
                                                    $j = 0;
                                                    ?>
                                                    <?foreach($arResult['CHARACTERISTICS'] as $code => $arProp):?>
                                                        <?if ($j < $arParams['VISIBLE_PROP_COUNT']):?>
                                                            <div class="properties__item">
                                                                <div class="properties__title font_13 secondary-color">
                                                                    <?=$arProp['NAME'];?>
                                                                    <?if ($arProp['HINT'] && $arParams['SHOW_HINTS'] == 'Y'):?>
                                                                        <div class="hint hint--down">
                                                                            <span class="hint__icon rounded bg-theme-hover border-theme-hover bordered"><i>?</i></span>
                                                                            <div class="tooltip"><?=$arProp['HINT'];?></div>
                                                                        </div>
                                                                    <?endif;?>
                                                                </div>

                                                                <div class="properties__value mt mt--4">
                                                                    <?if (is_array($arProp['DISPLAY_VALUE']) && count($arProp['DISPLAY_VALUE']) > 1):?>
                                                                        <?=implode(', ', $arProp['DISPLAY_VALUE']);?>
                                                                    <?elseif ($code == 'SITE'):?>
                                                                        <?$valProp = preg_replace('#(http|https)(://)|((\?.*)|(\/\?.*))#', '', $arProp['VALUE']);?>
                                                                        <!--noindex-->
                                                                        <a class="dark_link" href="<?=(strpos($arProp['VALUE'], 'http') === false ? 'http://' : '').$arProp['VALUE'];?>" rel="nofollow" target="_blank">
                                                                            <?=$valProp;?>
                                                                        </a>
                                                                        <!--/noindex-->
                                                                    <?else:?>
                                                                        <?=$arProp['DISPLAY_VALUE'];?>
                                                                    <?endif;?>
                                                                </div>
                                                            </div>
                                                            <?++$j;?>
                                                        <?endif;?>
                                                    <?endforeach;?>
                                                </div>

                                                <?if ($cntChars > $arParams['VISIBLE_PROP_COUNT']):?>
                                                    <div class="more-char-link">
                                                        <span class="choise dotted pointer" data-block="char"><?=Loc::getMessage('MORE_CHAR_BOTTOM');?></span>
                                                    </div>
                                                <?else:?>
                                                    <?$arResult['CHARACTERISTICS'] = [];?>
                                                <?endif;?>
                                            </div>
                                        <?endif;?>
                                    </div>
                                <?endif;?>

                                <?if ($bOrderButton || $bAskButton || $templateData['MAP']):?>
                                    <div class="detail-info__bottom">
                                        <div class="line-block line-block--gap line-block--gap-20 line-block--flex-wrap line-block--justify-between">
                                            <div class="line-block__item">
                                                <div class="detail-info__btns line-block line-block--gap line-block--gap-12 line-block--flex-wrap">
                                                    <?if ($bOrderButton):?>
                                                        <div>
                                                            <?=$orderButtonHtml;?>
                                                        </div>
                                                    <?endif;?>

                                                    <?if ($bAskButton):?>
                                                        <div>
                                                            <?=$askButtonHtml;?>
                                                        </div>
                                                    <?endif;?>
                                                </div>
                                            </div>

                                            <?if ($templateData['MAP']):?>
                                                <div class="line-block__item">
                                                    <button type="button" class="btn--no-btn-appearance font_14 dotted no-decoration-hover choise" data-block="map"><?=$arParams['T_MAP_ANCHOR_TEXT'] ?: Loc::getMessage('T_SHOW_ON_MAP');?></button>
                                                </div>
                                            <?endif;?>
                                        </div>
                                    </div>
                                <?endif;?>
                            </div>
                        </div>
                    <?endif;?>
                </div>
            </div>
        </div>
    <?$this->EndViewTarget();?>
<?elseif ($bTopInfo):?>
    <?if ($bTopImg):?>
        <?$this->SetViewTarget('top_detail_content');?>
    <?endif;?>

        <div class="detail-info-wrapper mb mb--48">
            <?if ($bTopImg):?>
                <div class="maxwidth-theme">
            <?endif;?>

                <div class="bordered outer-rounded-x">
                    <div class="detail-info">
                        <div class="detail-info__text-inner p p--40 flexbox flexbox--direction-row flexbox--column-to-991 flexbox--justify-between height-100 row-gap row-gap--20 column-gap column-gap--80">
                            <?if ($arResult['DISPLAY_PROPERTIES']['TASK_PROJECT']['~VALUE']['TEXT'] || $arResult['CHARACTERISTICS']):?>
                                <div class="detail-info__inner flex-1">
                                    <div class="flexbox gap gap--20">
                                        <?if ($bTopDate):?>
                                            <div class="detail-info__date font_13 secondary-color">
                                                <?=$topDate;?>
                                            </div>
                                        <?endif;?>

                                        <?if ($arResult['DISPLAY_PROPERTIES']['TASK_PROJECT']['~VALUE']['TEXT']):?>
                                            <div class="detail-info__text font_18">
                                                <?=$arResult['DISPLAY_PROPERTIES']['TASK_PROJECT']['~VALUE']['TEXT'];?>
                                            </div>
                                        <?endif;?>

                                        <?if ($arResult['CHARACTERISTICS']):?>
                                            <div class="detail-info__chars">
                                                <div class="properties list detail-info__chars-inner">
                                                    <div class="properties__list grid-list <?=TSolution\Functions::getGridClassByCount(['768', '992'], 3);?>">
                                                        <?php
                                                        $cntChars = count($arResult['CHARACTERISTICS']);
                                                        $j = 0;
                                                        ?>
                                                        <?foreach($arResult['CHARACTERISTICS'] as $code => $arProp):?>
                                                            <?if ($j < $arParams['VISIBLE_PROP_COUNT']):?>
                                                                <div class="properties__item">
                                                                    <div class="properties__title font_13 secondary-color">
                                                                        <?=$arProp['NAME'];?>
                                                                        <?if ($arProp['HINT'] && $arParams['SHOW_HINTS'] == 'Y'):?>
                                                                            <div class="hint hint--down">
                                                                                <span class="hint__icon rounded bg-theme-hover border-theme-hover bordered"><i>?</i></span>
                                                                                <div class="tooltip"><?=$arProp['HINT'];?></div>
                                                                            </div>
                                                                        <?endif;?>
                                                                    </div>

                                                                    <div class="properties__value mt mt--4">
                                                                        <?if (is_array($arProp['DISPLAY_VALUE']) && count($arProp['DISPLAY_VALUE']) > 1):?>
                                                                            <?=implode(', ', $arProp['DISPLAY_VALUE']);?>
                                                                        <?elseif ($code == 'SITE'):?>
                                                                            <?$valProp = preg_replace('#(http|https)(://)|((\?.*)|(\/\?.*))#', '', $arProp['VALUE']);?>
                                                                            <!--noindex-->
                                                                            <a class="dark_link" href="<?=(strpos($arProp['VALUE'], 'http') === false ? 'http://' : '').$arProp['VALUE'];?>" rel="nofollow" target="_blank">
                                                                                <?=$valProp;?>
                                                                            </a>
                                                                            <!--/noindex-->
                                                                        <?else:?>
                                                                            <?=$arProp['DISPLAY_VALUE'];?>
                                                                        <?endif;?>
                                                                    </div>
                                                                </div>
                                                                <?++$j;?>
                                                            <?endif;?>
                                                        <?endforeach;?>
                                                    </div>
                                                </div>

                                                <?if ($cntChars > $arParams['VISIBLE_PROP_COUNT']):?>
                                                    <div class="more-char-link">
                                                        <span class="choise dotted pointer" data-block="char"><?=Loc::getMessage('MORE_CHAR_BOTTOM');?></span>
                                                    </div>
                                                <?else:?>
                                                    <?$arResult['CHARACTERISTICS'] = [];?>
                                                <?endif;?>
                                            </div>
                                        <?endif;?>
                                    </div>
                                </div>
                            <?endif;?>

                            <?if ($bOrderButton || $bAskButton):?>
                                <div class="detail-info__btns buttons-block">
                                    <div class="line-block line-block--gap line-block--gap-8 line-block--flex-wrap">
                                        <?if ($bOrderButton):?>
                                            <div>
                                                <?=$orderButtonHtml;?>
                                            </div>
                                        <?endif;?>
                                        <?if ($bAskButton):?>
                                            <div>
                                                <?=$askButtonHtml;?>
                                            </div>
                                        <?endif;?>
                                    </div>
                                </div>
                            <?endif;?>
                        </div>
                    </div>
                </div>

            <?if ($bTopImg):?>
                </div>
            <?endif;?>
        </div>

    <?if ($bTopImg):?>
        <?$this->EndViewTarget();?>
    <?endif;?>
<?endif;?>

<?// lookbooks gallery mosaic?>
<?if ($templateData['BANNER_CHAR_PHOTOS']):?>
    <?php
    $bannerCharType = ($arResult['PROPERTIES']['BANNER_CHAR_PHOTOS_TYPE']['VALUE_XML_ID'] ?? 'v2');
    $bModulePhotoTags = Loader::includeModule('aspro.phototags');

    $bUsePhototags = $bModulePhotoTags && !empty($arResult['PROPERTIES']['PHOTOTAGS']['VALUE']);
    if ($bUsePhototags) {
        $fieldId = 'ELEMENT_PROPERTY_'.$arResult['PROPERTIES']['BANNER_CHAR_PHOTOS']['ID'];
    }

    $bBannerCharText = strlen(trim($arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_TEXT']['VALUE'] ?? ''));
    ?>

    <?/* phototags button */?>
    <?ob_start();?>
        <?if (
            isset($arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_BTN_ANCHOR'])
            && $arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_BTN_ANCHOR']['VALUE_XML_ID']
        ):?>
            <button type="button" class="choise btn btn-default mt mt--32"
                data-block="<?=strtolower($arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_BTN_ANCHOR']['VALUE_XML_ID']);?>"
                role="link"
            >
                <?if (
                    isset($arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_BTN_TEXT'])
                    && $arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_BTN_TEXT']['VALUE']
                ):?>
                    <?=$arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_BTN_TEXT']['VALUE'];?>
                <?else:?>
                    <?=Loc::getMessage('BANNER_CHAR_BTN_TEXT_DEFAULT');?>
                <?endif;?>
            </button>
        <?endif;?>
    <?$buttonHTML = trim(ob_get_clean());?>

    <?/* phototags characteristics */?>
    <?ob_start();?>
        <?TSolution\Functions::showBlockHtml([
            'FILE' => '/catalog/props_in_section.php',
            'ITEM' => [
                'PROPS' => $arResult['CHARACTERISTICS'],
            ],
            'PARAMS' => [
                'TEXT_CLASSES' => 'secondary-color',
                'GAP_SIZE' => '0',
                'SHOW_HINTS' => 'Y',
                'HIDE_MOBILE' => false,
            ],
        ]);?>
    <?$charsHTML = trim(ob_get_clean());?>

    <?$this->setViewTarget('BANNER_CHAR_PHOTOS');?>
        <div class="banner-char banner-char--<?=$bannerCharType;?>">
            <?if ($bannerCharType === 'vs'):?>
                <?$templateData['BANNER_CHAR_PHOTOS'] = 'slider';?>
                <div class="grid-list grid-list--items grid-list--items-2-from-768 row-gap row-gap--40 column-gap column-gap--64">
                    <div class="grid-list__item relative min-width-0">
                        <?TSolution\Functions::showBlockHtml([
                            'FILE' => 'tags/slider.php',
                            'ITEMS' => $arResult['BANNER_CHAR_PHOTOS'],
                            'PARAMS' => [
                                'USE_PHOTOTAGS' => $bUsePhototags,
                                'FIELD_ID' => $fieldId,
                            ],
                        ]);?>
                    </div>

                    <?if ($topMeta || $charsHTML || $bBannerCharText || $buttonHTML):?>
                        <div class="grid-list__item">
                            <?if ($topMeta):?>
                                <div class="mb mb--24 pb pb--4"><?=$topMeta;?></div>
                            <?endif;?>

                            <?if ($charsHTML || $bBannerCharText):?>
                                <div class="flexbox gap gap--12">
                                    <?if ($bBannerCharText):?>
                                        <div class="detail-maxwidth detail-maxwidth--no-centered no-margin-p">
                                            <p><?=$arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_TEXT']['VALUE'];?></p>
                                        </div>
                                    <?endif;?>

                                    <?=$charsHTML;?>
                                </div>
                            <?endif;?>

                            <?=$buttonHTML;?>
                        </div>
                    <?endif;?>
                </div>
            <?else:?>
                <?TSolution\Functions::showBlockHtml([
                    'FILE' => 'tags/grid.php',
                    'ITEMS' => $arResult['BANNER_CHAR_PHOTOS'],
                    'PARAMS' => [
                        'USE_PHOTOTAGS' => $bUsePhototags,
                        'FIELD_ID' => $fieldId,
                    ],
                ]);?>

                <?if ($bBannerCharText || $charsHTML || $topMeta):?>
                    <div class="flexbox gap gap--12 mt mt--40">
                        <div class="mb mb--12 pb pb--4"><?=$topMeta;?></div>

                        <?if ($bBannerCharText):?>
                            <div class="detail-maxwidth detail-maxwidth--no-centered no-margin-p">
                                <p><?=$arResult['DISPLAY_PROPERTIES']['BANNER_CHAR_TEXT']['VALUE'];?></p>
                            </div>
                        <?endif;?>

                        <?=$charsHTML;?>
                    </div>
                <?endif;?>

                <?=$buttonHTML;?>
            <?endif;?>
        </div>

        <?if ($bUsePhototags):?>
            <?TSolution\Functions::showBlockHtml([
                'FILE' => '/tags.php',
                'PARAMS' => [
                    'IBLOCK_ID' => $arResult['IBLOCK_ID'],
                    'PROPERTY_ID' => $arResult['PROPERTIES']['PHOTOTAGS']['ID'],
                    'ELEMENT_ID' => $arResult['ID'],
                ],
                'COMPONENT_TEMPLATE' => 'premier',
                'PARENT_COMPONENT' => $this->__component,
            ]);?>
        <?endif;?>
    <?$this->endViewTarget();?>
<?endif;?>

<?// order?>
<?if (($bOrderButton || $bAskButton) && !$bTopInfo):?>
    <?$this->SetViewTarget('PRODUCT_ORDER_SALE_INFO');?>
        <div class="order-info-block" itemprop="offers" itemscope itemtype="http://schema.org/Offer" data-id="<?=$arResult['ID'];?>">
            <div class="line-block line-block--gap line-block--gap-40 line-block--align-normal">
                <div class="line-block__item flex-1">
                    <div>
                        <?$APPLICATION->IncludeComponent(
                            'bitrix:main.include',
                            '',
                            [
                                'AREA_FILE_SHOW' => 'page',
                                'AREA_FILE_SUFFIX' => 'ask',
                                'EDIT_TEMPLATE' => '',
                            ]
                        );?>
                    </div>
                </div>
                <div class="line-block__item order-info-btns flexbox flexbox--align-end flexbox--align-start-to-991">
                    <?php
                    $prices = (new TSolution\Product\Prices(
                        $arResult,
                        $arParams
                    ))->show();
                    ?>
                    <div class="order-info-btn line-block line-block--align-normal line-block--12">
                        <?if ($bOrderButton):?>
                            <?php
                            $arBtnConfig = [
                                'ITEM' => $arResult,
                                'ITEM_ID' => $arResult['ID'],
                                'BASKET_URL' => $basketURL,
                                'BASKET' => false,
                                'ORDER_BTN' => $bOrderButton,
                                'BTN_CLASS' => 'btn-lg btn-wide',
                                'BTN_ORDER_CLASS' => 'btn-lg btn-wide min_width--300',
                                'BTN_IN_CART_CLASS' => 'btn-lg btn-wide',
                                'BTN_CALLBACK_CLASS' => 'btn-transparent-border',
                                'DETAIL_PAGE' => true,
                                'SHOW_COUNTER' => false,
                                'CATALOG_IBLOCK_ID' => $arResult['IBLOCK_ID'],
                                'ORDER_FORM_ID' => $arParams['FORM_ID_ORDER_SERVISE'] ? $arParams['FORM_ID_ORDER_SERVISE'] : 'aspro_premier_order_services',
                                'CONFIG' => array_merge(
                                    TSolution\Product\Basket::getConfig(),
                                    [
                                        'EXPRESSION_ORDER_BUTTON' => $arParams['S_ORDER_SERVISE'] ? $arParams['S_ORDER_SERVISE'] : Loc::getMessage('S_ORDER_SERVISE'),
                                    ],
                                ),
                                'TOTAL_COUNT' => 0,
                                'HAS_PRICE' => $prices->isGreaterThanZero(),
                                'EMPTY_PRICE' => $prices->isEmpty(),
                            ];
                            $arBasketConfig = TSolution\Product\Basket::getOptions($arBtnConfig);
                            ?>
                            <div class="line-block__item ">
                                <?=$arBasketConfig['HTML'];?>
                            </div>
                            <?if ($bAskButton):?>
                                <div class="line-block__item">
                                    <button class="btn btn-default btn-lg btn-transparent-bg animate-load btn-wide"
                                        data-param-id="<?=TSolution::getFormID('aspro_premier_question');?>"
                                        data-name="question"
                                        data-event="jqm"
                                        title="<?=Loc::getMessage('QUESTION_FORM_TITLE');?>"
                                        data-autoload-need_product="<?=TSolution::formatJsName($arResult['NAME']);?>"
                                    >
                                        <span>?</span>
                                    </button>
                                </div>
                            <?endif;?>
                        <?elseif ($bAskButton):?>
                            <div class="line-block__item">
                                <?=$askButtonHtml;?>
                            </div>
                        <?endif;?>
                    </div>
                </div>
            </div>
        </div>
    <?$this->EndViewTarget();?>
<?endif;?>

<?// preview text?>
<?$templateData['PREVIEW_TEXT'] = (bool) strlen($arResult['FIELDS']['PREVIEW_TEXT']);?>
<?if ($templateData['PREVIEW_TEXT']):?>
    <?$this->SetViewTarget('PRODUCT_PREVIEW_TEXT_INFO');?>
        <div class="introtext introtext--no-mb">
            <?if ($arResult['PREVIEW_TEXT_TYPE'] == 'text'):?>
                <p><?=$arResult['FIELDS']['PREVIEW_TEXT'];?></p>
            <?else:?>
                <?=$arResult['FIELDS']['PREVIEW_TEXT'];?>
            <?endif;?>
        </div>
    <?$this->EndViewTarget();?>
<?endif;?>

<?// detail description?>
<?$templateData['DETAIL_TEXT'] = (bool) strlen($arResult['DETAIL_TEXT']);?>
<?if ($templateData['DETAIL_TEXT']):?>
    <?if ($arResult['IBLOCK_ID'] == 60):?>
        <?// CAP-020: Right sidebar with PAGE CONTENTS, TAGS, LAST EDITED BY, Share/Print
        $tocItems = isset($arResult['CAP_020_TOC']) ? $arResult['CAP_020_TOC'] : [];
        $tags = isset($arResult['CAP_020_TAGS']) ? $arResult['CAP_020_TAGS'] : [];
        $lastEdited = isset($arResult['CAP_020_LAST_EDITED']) ? $arResult['CAP_020_LAST_EDITED'] : [];
        $breadcrumbs = isset($arResult['CAP_020_BREADCRUMBS']) ? $arResult['CAP_020_BREADCRUMBS'] : [];
        ?>
        <div class="guides-detail__layout">
            <div class="guides-detail__content">
                <?if (!empty($breadcrumbs)):?>
                <nav class="guides-breadcrumbs" aria-label="Breadcrumb">
                    <?foreach ($breadcrumbs as $bc):?>
                        <?if (!empty($bc['URL'])):?>
                            <a href="<?=htmlspecialchars($bc['URL'])?>" class="guides-breadcrumb__link"><?=htmlspecialchars($bc['NAME'])?></a>
                            <span class="guides-breadcrumb__sep">/</span>
                        <?else:?>
                            <span class="guides-breadcrumb__current"><?=htmlspecialchars($bc['NAME'])?></span>
                        <?endif;?>
                    <?endforeach;?>
                </nav>
                <?endif;?>
                <div class="content" itemprop="articleBody">
                    <?=$arResult['DETAIL_TEXT'];?>
                </div>
            </div>
            <aside class="guides-detail__sidebar">
                <?// PAGE CONTENTS ?>
                <?if (!empty($tocItems)):?>
                <div class="guides-sidebar-block">
                    <div class="guides-sidebar-block__title">PAGE CONTENTS</div>
                    <nav class="guides-sidebar-toc">
                        <?foreach ($tocItems as $item):?>
                            <a href="#<?=$item['anchorId']?>" class="guides-sidebar-toc__item guides-sidebar-toc__item--h<?=$item['level']?>">
                                <?=htmlspecialchars($item['text'], ENT_QUOTES, 'UTF-8')?>
                            </a>
                        <?endforeach;?>
                    </nav>
                </div>
                <?endif;?>
                <?// TAGS ?>
                <?if (!empty($tags)):?>
                <div class="guides-sidebar-block">
                    <div class="guides-sidebar-block__title">TAGS</div>
                    <div class="guides-sidebar-tags">
                        <?foreach ($tags as $tag):?>
                            <a href="/guides/?tags=<?=urlencode($tag)?>" class="guides-sidebar-tag"><?=htmlspecialchars($tag)?></a>
                        <?endforeach;?>
                    </div>
                </div>
                <?endif;?>
                <?// LAST EDITED BY ?>
                <?if (!empty($lastEdited['DISPLAY_DATE'])):?>
                <div class="guides-sidebar-block">
                    <div class="guides-sidebar-block__title">LAST EDITED BY</div>
                    <div class="guides-sidebar-meta">
                        <div class="guides-sidebar-meta__name"><?=htmlspecialchars($lastEdited['NAME'])?></div>
                        <div class="guides-sidebar-meta__date"><?=htmlspecialchars($lastEdited['DISPLAY_DATE'])?></div>
                    </div>
                </div>
                <?endif;?>
                <?// Share / Print Format ?>
                <div class="guides-sidebar-block">
                    <div class="guides-sidebar-actions">
                        <button class="guides-sidebar-btn" onclick="navigator.clipboard.writeText(window.location.href);this.textContent='Copied!';setTimeout(()=>this.textContent='Share',2000)">Share</button>
                        <button class="guides-sidebar-btn" onclick="window.print()">Print Format</button>
                    </div>
                </div>
            </aside>
        </div>
    <?else:?>
        <?$this->SetViewTarget('PRODUCT_DETAIL_TEXT_INFO');?>
            <div class="content" itemprop="articleBody">
                <?=$arResult['DETAIL_TEXT'];?>
            </div>
        <?$this->EndViewTarget();?>
    <?endif;?>
<?endif;?>

<?// props content?>
<?$templateData['SHOW_CHARACTERISTICS'] = boolval($arResult['CHARACTERISTICS']) && !$templateData['BANNER_CHAR_PHOTOS'];?>
<?if ($templateData['SHOW_CHARACTERISTICS']):?>
    <?$this->SetViewTarget('PRODUCT_PROPS_INFO');?>
    <?TSolution\Functions::showBlockHtml([
        'FILE' => '/chars.php',
        'PARENT_COMPONENT' => $this->getComponent(),
        'PARAMS' => [
            'GRUPPER_PROPS' => $arParams['GRUPPER_PROPS'],
            'IBLOCK_ID' => $arResult['IBLOCK_ID'],
            'IBLOCK_TYPE' => $arResult['IBLOCK_TYPE'],
            'CHARACTERISTICS' => $arResult['CHARACTERISTICS'],
            'SKU_IBLOCK_ID' => '',
            'OFFER_PROP' => [],
            'SHOW_HINTS' => $arParams['SHOW_HINTS'],
            'PROPERTIES_DISPLAY_TYPE' => $arParams['PROPERTIES_DISPLAY_TYPE'],
        ],
    ]);?>
    <?$this->EndViewTarget();?>
<?endif;?>

<?// files?>
<?$templateData['DOCUMENTS'] = boolval($arResult['DOCUMENTS']);?>
<?if ($templateData['DOCUMENTS']):?>
    <?$this->SetViewTarget('PRODUCT_FILES_INFO');?>
        <?TSolution\Functions::showBlockHtml([
            'FILE' => '/documents.php',
            'PARAMS' => [
                'ITEMS' => $arResult['DOCUMENTS'],
            ],
        ]);?>
    <?$this->EndViewTarget();?>
<?endif;?>

<?// big gallery?>
<?$templateData['BIG_GALLERY'] = boolval($arResult['BIG_GALLERY']);?>
<?if ($arResult['BIG_GALLERY']):?>
    <?$this->SetViewTarget('PRODUCT_BIG_GALLERY_INFO');?>
        <?TSolution\Functions::showGallery($arResult['BIG_GALLERY'], [
            'CONTAINER_CLASS' => 'gallery-detail font_13',
        ]);?>
    <?$this->EndViewTarget();?>
<?endif;?>

<?// video?>
<?$templateData['VIDEO'] = boolval($arResult['VIDEO']);
$bOneVideo = !empty($arResult['VIDEO']) && count($arResult['VIDEO']) == 1;?>
<?if ($arResult['VIDEO']):?>
    <?$this->SetViewTarget('PRODUCT_VIDEO_INFO');?>
        <?TSolution\Functions::showBlockHtml([
            'FILE' => 'video/detail_video_block.php',
            'PARAMS' => [
                'VIDEO' => $arResult['VIDEO'],
            ],
        ]);?>
    <?$this->EndViewTarget();?>
<?endif;?>

<?TSolution\Template\Page::showCountdown($templateData['USE_COUNTDOWN']);?>
