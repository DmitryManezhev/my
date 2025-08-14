<?php
/**
 * Простой компонент тарифов без классов
 * /local/components/custom/tariffs.simple/component.php
 */
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

// Подключаем модули
if (!CModule::IncludeModule("iblock")) {
    ShowError("Модуль информационных блоков не установлен");
    return;
}

if (!CModule::IncludeModule("catalog")) {
    ShowError("Модуль каталога не установлен");
    return;
}

if (!CModule::IncludeModule("sale")) {
    ShowError("Модуль интернет-магазина не установлен");
    return;
}

// Подготавливаем параметры
$arParams["IBLOCK_ID"] = intval($arParams["IBLOCK_ID"]);
$arParams["ELEMENT_COUNT"] = intval($arParams["ELEMENT_COUNT"]) > 0 ? intval($arParams["ELEMENT_COUNT"]) : 20;
$arParams["CACHE_TIME"] = intval($arParams["CACHE_TIME"]) > 0 ? intval($arParams["CACHE_TIME"]) : 3600;

if ($arParams["IBLOCK_ID"] <= 0) {
    ShowError("Не указан инфоблок");
    return;
}

// Проверяем действия с корзиной
if (!empty($_REQUEST["action"]) && in_array($_REQUEST["action"], ["ADD_TO_BASKET", "UPDATE_BASKET", "REMOVE_FROM_BASKET"])) {
    
    // Отладочная информация
    if ($_REQUEST["ajax"] == "Y") {
        error_log("AJAX Request: " . print_r($_REQUEST, true));
    }
    
    if (!Bitrix\Main\Loader::includeModule("sale") || !Bitrix\Main\Loader::includeModule("catalog")) {
        $errorMessage = "Необходимые модули не установлены";
        
        if ($_REQUEST["ajax"] == "Y") {
            echo CUtil::PhpToJSObject(array(
                "status" => "error",
                "message" => $errorMessage
            ));
            die();
        } else {
            ShowError($errorMessage);
            return;
        }
    }
    
    $productID = intval($_REQUEST["id"]);
    $quantity = intval($_REQUEST["quantity"]) > 0 ? intval($_REQUEST["quantity"]) : 1;
    $action = $_REQUEST["action"];
    
    if ($productID <= 0) {
        $errorMessage = "Неверный ID товара: " . $_REQUEST["id"];
        
        if ($_REQUEST["ajax"] == "Y") {
            echo CUtil::PhpToJSObject(array(
                "status" => "error",
                "message" => $errorMessage
            ));
            die();
        } else {
            ShowError($errorMessage);
            return;
        }
    }
    
    // Проверяем товар
    $rsElement = CIBlockElement::GetByID($productID);
    if ($arElement = $rsElement->GetNext()) {
        if ($arElement["IBLOCK_ID"] == $arParams["IBLOCK_ID"]) {
            
            try {
                // Получаем корзину текущего пользователя
                $basket = \Bitrix\Sale\Basket::loadItemsForFUser(
                    \Bitrix\Sale\Fuser::getId(),
                    \Bitrix\Main\Context::getCurrent()->getSite()
                );
                
                $item = $basket->getExistsItem('catalog', $productID);
                
                switch ($action) {
                    case "ADD_TO_BASKET":
                        if ($item) {
                            // Товар уже есть в корзине, увеличиваем количество
                            $item->setField('QUANTITY', $item->getQuantity() + $quantity);
                        } else {
                            // Создаём новый товар в корзине
                            $item = $basket->createItem('catalog', $productID);
                            $item->setFields(array(
                                'QUANTITY' => $quantity,
                                'CURRENCY' => \Bitrix\Currency\CurrencyManager::getBaseCurrency(),
                                'LID' => \Bitrix\Main\Context::getCurrent()->getSite(),
                                'PRODUCT_PROVIDER_CLASS' => 'CCatalogProductProvider',
                            ));
                        }
                        break;
                        
                    case "UPDATE_BASKET":
                        if ($item) {
                            if ($quantity > 0) {
                                $item->setField('QUANTITY', $quantity);
                            } else {
                                // Если количество 0, удаляем товар
                                $item->delete();
                                $item = null;
                            }
                        } else {
                            throw new Exception("Товар не найден в корзине для обновления");
                        }
                        break;
                        
                    case "REMOVE_FROM_BASKET":
                        if ($item) {
                            $item->delete();
                            $item = null;
                        } else {
                            throw new Exception("Товар не найден в корзине для удаления");
                        }
                        break;
                }
                
                // Сохраняем корзину
                $result = $basket->save();
                
                if ($result->isSuccess()) {
                    $responseData = array(
                        "status" => "success",
                        "action" => $action,
                        "product_id" => $productID
                    );
                    
                    if ($item && !$item->isDeleted()) {
                        $responseData["quantity"] = $item->getQuantity();
                        $responseData["price"] = $item->getPrice();
                        $responseData["sum"] = $item->getFinalPrice();
                        $responseData["message"] = "Корзина обновлена";
                    } else {
                        $responseData["quantity"] = 0;
                        $responseData["message"] = "Товар удален из корзины";
                    }
                    
                    // Получаем общее количество товаров в корзине
                    $basketCount = 0;
                    foreach ($basket->getBasketItems() as $basketItem) {
                        $basketCount += $basketItem->getQuantity();
                    }
                    $responseData["basket_count"] = $basketCount;
                    
                    if ($_REQUEST["ajax"] == "Y") {
                        echo CUtil::PhpToJSObject($responseData);
                        die();
                    } else {
                        LocalRedirect($APPLICATION->GetCurPageParam("success=Y", array("action", "id", "quantity")));
                    }
                } else {
                    $errors = $result->getErrorMessages();
                    $errorMessage = "Ошибка сохранения корзины: " . (!empty($errors) ? implode('; ', $errors) : "неизвестная ошибка");
                    
                    if ($_REQUEST["ajax"] == "Y") {
                        echo CUtil::PhpToJSObject(array(
                            "status" => "error",
                            "message" => $errorMessage,
                            "errors" => $errors
                        ));
                        die();
                    } else {
                        ShowError($errorMessage);
                    }
                }
                
            } catch (Exception $e) {
                $errorMessage = "Ошибка при работе с корзиной: " . $e->getMessage();
                error_log("Basket error: " . $errorMessage . " | Trace: " . $e->getTraceAsString());
                
                if ($_REQUEST["ajax"] == "Y") {
                    echo CUtil::PhpToJSObject(array(
                        "status" => "error",
                        "message" => $errorMessage,
                        "trace" => $e->getTraceAsString()
                    ));
                    die();
                } else {
                    ShowError($errorMessage);
                }
            }
        } else {
            $errorMessage = "Товар не принадлежит инфоблоку " . $arParams["IBLOCK_ID"] . " (текущий: " . $arElement["IBLOCK_ID"] . ")";
            
            if ($_REQUEST["ajax"] == "Y") {
                echo CUtil::PhpToJSObject(array(
                    "status" => "error",
                    "message" => $errorMessage
                ));
                die();
            } else {
                ShowError($errorMessage);
            }
        }
    } else {
        $errorMessage = "Товар с ID " . $productID . " не найден";
        
        if ($_REQUEST["ajax"] == "Y") {
            echo CUtil::PhpToJSObject(array(
                "status" => "error",
                "message" => $errorMessage
            ));
            die();
        } else {
            ShowError($errorMessage);
        }
    }
}

// Определяем тип страницы
$arResult["COMPONENT_PAGE"] = "list";
$elementCode = trim($_REQUEST["ELEMENT_CODE"]);

if (!empty($elementCode)) {
    $arResult["COMPONENT_PAGE"] = "detail";
}

// Получаем информацию о корзине пользователя
$arResult["BASKET_ITEMS"] = array();
try {
    if (Bitrix\Main\Loader::includeModule("sale")) {
        $siteId = \Bitrix\Main\Context::getCurrent()->getSite();
        $fuser = \Bitrix\Sale\Fuser::getId();
        
        $basket = \Bitrix\Sale\Basket::loadItemsForFUser($fuser, $siteId);
        
        foreach ($basket->getBasketItems() as $basketItem) {
            $productId = $basketItem->getProductId();
            $arResult["BASKET_ITEMS"][$productId] = array(
                'ID' => $basketItem->getId(),
                'PRODUCT_ID' => $productId,
                'QUANTITY' => $basketItem->getQuantity(),
                'PRICE' => $basketItem->getPrice(),
                'SUM' => $basketItem->getFinalPrice(),
                'NAME' => $basketItem->getField('NAME')
            );
        }
    }
} catch (Exception $e) {
    // Игнорируем ошибки получения корзины
}

// Получаем элементы для списка
if ($arResult["COMPONENT_PAGE"] == "list") {
    $arResult["ITEMS"] = array();
    
    $arSelect = array("ID", "NAME", "CODE", "PREVIEW_TEXT", "PREVIEW_PICTURE", "DETAIL_PAGE_URL");
    $arFilter = array(
        "IBLOCK_ID" => $arParams["IBLOCK_ID"],
        "ACTIVE" => "Y"
    );
    
    $rsElements = CIBlockElement::GetList(
        array("SORT" => "ASC", "NAME" => "ASC"),
        $arFilter,
        false,
        array("nTopCount" => $arParams["ELEMENT_COUNT"]),
        $arSelect
    );
    
    while ($arElement = $rsElements->GetNext()) {
        // Получаем свойства
        $arElement["PROPERTIES"] = array();
        $rsProps = CIBlockElement::GetProperty($arParams["IBLOCK_ID"], $arElement["ID"]);
        while ($arProp = $rsProps->GetNext()) {
            if (!empty($arProp["VALUE"])) {
                $arElement["PROPERTIES"][$arProp["CODE"]] = $arProp;
            }
        }
        
        // Получаем картинку
        $arElement["PREVIEW_PIC"] = "";
        if ($arElement["PREVIEW_PICTURE"] > 0) {
            $arFile = CFile::GetFileArray($arElement["PREVIEW_PICTURE"]);
            if ($arFile) {
                $arElement["PREVIEW_PIC"] = $arFile["SRC"];
            }
        }
        
        // Получаем цену
        $arElement["PRICE"] = 0;
        $arElement["PRICE_FORMATTED"] = "";
        
        $arPrice = CPrice::GetList(
            array(),
            array(
                "PRODUCT_ID" => $arElement["ID"],
                "CATALOG_GROUP_CODE" => "BASE"
            )
        )->Fetch();
        
        if ($arPrice) {
            $arElement["PRICE"] = floatval($arPrice["PRICE"]);
            $arElement["PRICE_FORMATTED"] = number_format($arElement["PRICE"], 0, ".", " ") . " ₽";
        }
        
        // Получаем количество
        $arProduct = CCatalogProduct::GetByID($arElement["ID"]);
        $arElement["CATALOG_QUANTITY"] = $arProduct ? intval($arProduct["QUANTITY"]) : 0;
        $arElement["CAN_BUY"] = $arProduct && $arElement["PRICE"] > 0;
        
        // URL детальной страницы
        $arElement["DETAIL_PAGE_URL"] = $APPLICATION->GetCurPage() . "?ELEMENT_CODE=" . $arElement["CODE"];
        
        // Информация о товаре в корзине
        if (isset($arResult["BASKET_ITEMS"][$arElement["ID"]])) {
            $arElement["IN_BASKET"] = true;
            $arElement["BASKET_QUANTITY"] = $arResult["BASKET_ITEMS"][$arElement["ID"]]["QUANTITY"];
        } else {
            $arElement["IN_BASKET"] = false;
            $arElement["BASKET_QUANTITY"] = 0;
        }
        
        $arResult["ITEMS"][] = $arElement;
    }
    
    // Устанавливаем заголовок
    if ($arParams["SET_TITLE"] == "Y") {
        $APPLICATION->SetTitle("Тарифы мониторинга");
    }
}

// Получаем элемент для детальной страницы
if ($arResult["COMPONENT_PAGE"] == "detail") {
    $arSelect = array("ID", "NAME", "CODE", "DETAIL_TEXT", "DETAIL_PICTURE", "PREVIEW_TEXT", "PREVIEW_PICTURE");
    $arFilter = array(
        "IBLOCK_ID" => $arParams["IBLOCK_ID"],
        "CODE" => $elementCode,
        "ACTIVE" => "Y"
    );
    
    $rsElement = CIBlockElement::GetList(array(), $arFilter, false, false, $arSelect);
    
    if ($arElement = $rsElement->GetNext()) {
        // Получаем свойства
        $arElement["PROPERTIES"] = array();
        $rsProps = CIBlockElement::GetProperty($arParams["IBLOCK_ID"], $arElement["ID"]);
        while ($arProp = $rsProps->GetNext()) {
            if (!empty($arProp["VALUE"])) {
                $arElement["PROPERTIES"][$arProp["CODE"]] = $arProp;
            }
        }
        
        // Получаем картинки
        $arElement["PREVIEW_PIC"] = "";
        $arElement["DETAIL_PIC"] = "";
        
        if ($arElement["PREVIEW_PICTURE"] > 0) {
            $arFile = CFile::GetFileArray($arElement["PREVIEW_PICTURE"]);
            if ($arFile) {
                $arElement["PREVIEW_PIC"] = $arFile["SRC"];
            }
        }
        
        if ($arElement["DETAIL_PICTURE"] > 0) {
            $arFile = CFile::GetFileArray($arElement["DETAIL_PICTURE"]);
            if ($arFile) {
                $arElement["DETAIL_PIC"] = $arFile["SRC"];
            }
        }
        
        // Получаем цену
        $arElement["PRICE"] = 0;
        $arElement["PRICE_FORMATTED"] = "";
        
        $arPrice = CPrice::GetList(
            array(),
            array(
                "PRODUCT_ID" => $arElement["ID"],
                "CATALOG_GROUP_CODE" => "BASE"
            )
        )->Fetch();
        
        if ($arPrice) {
            $arElement["PRICE"] = floatval($arPrice["PRICE"]);
            $arElement["PRICE_FORMATTED"] = number_format($arElement["PRICE"], 0, ".", " ") . " ₽";
        }
        
        // Получаем количество
        $arProduct = CCatalogProduct::GetByID($arElement["ID"]);
        $arElement["CATALOG_QUANTITY"] = $arProduct ? intval($arProduct["QUANTITY"]) : 0;
        $arElement["CAN_BUY"] = $arProduct && $arElement["PRICE"] > 0;
        
        // Информация о товаре в корзине
        if (isset($arResult["BASKET_ITEMS"][$arElement["ID"]])) {
            $arElement["IN_BASKET"] = true;
            $arElement["BASKET_QUANTITY"] = $arResult["BASKET_ITEMS"][$arElement["ID"]]["QUANTITY"];
        } else {
            $arElement["IN_BASKET"] = false;
            $arElement["BASKET_QUANTITY"] = 0;
        }
        
        $arResult["ITEM"] = $arElement;
        
        // Устанавливаем заголовок
        if ($arParams["SET_TITLE"] == "Y") {
            $APPLICATION->SetTitle($arElement["NAME"]);
        }
        
        // Цепочка навигации
        if ($arParams["ADD_SECTIONS_CHAIN"] == "Y") {
            $APPLICATION->AddChainItem("Тарифы", $APPLICATION->GetCurPageParam("", array("ELEMENT_CODE")));
            $APPLICATION->AddChainItem($arElement["NAME"]);
        }
    } else {
        // Элемент не найден
        CHTTP::SetStatus("404 Not Found");
        @define("ERROR_404", "Y");
        return;
    }
}

// Подключаем шаблон
$this->IncludeComponentTemplate($arResult["COMPONENT_PAGE"]);
?>