<?php
/**
 * Правильный обработчик корзины с D7 API
 * /local/ajax/basket_handler.php
 */
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Sale;
use Bitrix\Main\Loader;

// Отключаем вывод ошибок в response
ini_set('display_errors', 0);
error_reporting(0);

// Функция для логирования
function logBasketError($message, $data = []) {
    $logMessage = "BASKET ERROR: " . $message;
    if (!empty($data)) {
        $logMessage .= " | Data: " . print_r($data, true);
    }
    error_log($logMessage);
}

// Устанавливаем заголовки
header('Content-Type: application/json; charset=UTF-8');

try {
    // Проверяем AJAX
    if (!($_POST["ajax"] == "Y" || $_SERVER['HTTP_X_REQUESTED_WITH'] == 'XMLHttpRequest')) {
        throw new Exception("Только AJAX запросы разрешены");
    }

    // Подключаем модули
    if (!Loader::includeModule("sale") || !Loader::includeModule("catalog") || !Loader::includeModule("iblock")) {
        throw new Exception("Необходимые модули не подключены");
    }

    $action = $_POST["action"];
    $productId = intval($_POST["id"]);
    $quantity = intval($_POST["quantity"]) > 0 ? intval($_POST["quantity"]) : 1;
    $iblockId = intval($_POST["iblock_id"]) > 0 ? intval($_POST["iblock_id"]) : 44;

    logBasketError("Request received", $_POST);

    // Валидация
    if (!in_array($action, ["ADD_TO_BASKET", "UPDATE_BASKET", "REMOVE_FROM_BASKET"])) {
        throw new Exception("Неверное действие: " . $action);
    }

    if ($productId <= 0) {
        throw new Exception("Неверный ID товара: " . $productId);
    }

    // Проверяем товар
    $rsElement = CIBlockElement::GetByID($productId);
    if (!($arElement = $rsElement->GetNext())) {
        throw new Exception("Товар с ID {$productId} не найден");
    }

    if ($arElement["IBLOCK_ID"] != $iblockId) {
        throw new Exception("Товар принадлежит инфоблоку {$arElement["IBLOCK_ID"]}, а ожидается {$iblockId}");
    }

    if ($arElement["ACTIVE"] != "Y") {
        throw new Exception("Товар неактивен");
    }

    // Получаем корзину правильно
    $siteId = \Bitrix\Main\Context::getCurrent()->getSite();
    $fuser = Sale\Fuser::getId();
    
    logBasketError("Loading basket", array('fuser_id' => $fuser, 'site_id' => $siteId));
    
    $basket = Sale\Basket::loadItemsForFUser($fuser, $siteId);

    // Получаем существующий товар в корзине
    $item = $basket->getExistsItem('catalog', $productId);
    
    logBasketError("Item exists before action", array('exists' => ($item !== false), 'action' => $action));
    
    switch ($action) {
        case "ADD_TO_BASKET":
            if ($item) {
                // Товар уже есть - увеличиваем количество
                $oldQuantity = $item->getQuantity();
                $newQuantity = $oldQuantity + $quantity;
                $item->setField('QUANTITY', $newQuantity);
                logBasketError("Updated existing item", array('old_qty' => $oldQuantity, 'new_qty' => $newQuantity));
            } else {
                // Создаем новый товар - используем правильный метод D7
                $currency = \Bitrix\Currency\CurrencyManager::getBaseCurrency();
                $item = $basket->createItem('catalog', $productId);
                $item->setFields(array(
                    'QUANTITY' => $quantity,
                    'CURRENCY' => $currency,
                    'LID' => $siteId,
                    'PRODUCT_PROVIDER_CLASS' => \Bitrix\Catalog\Product\Basket::getDefaultProviderName()
                ));
                logBasketError("Created new item", array('product_id' => $productId, 'quantity' => $quantity));
            }
            break;
            
        case "UPDATE_BASKET":
            if ($item) {
                if ($quantity > 0) {
                    // Обновляем количество существующего товара
                    $item->setField('QUANTITY', $quantity);
                    logBasketError("Updated item quantity", array('new_quantity' => $quantity));
                } else {
                    // Удаляем товар если количество 0
                    $item->delete();
                    $item = null;
                    logBasketError("Deleted item (quantity = 0)");
                }
            } else {
                // Товара нет в корзине - создаем новый если количество > 0
                if ($quantity > 0) {
                    $currency = \Bitrix\Currency\CurrencyManager::getBaseCurrency();
                    $item = $basket->createItem('catalog', $productId);
                    $item->setFields(array(
                        'QUANTITY' => $quantity,
                        'CURRENCY' => $currency,
                        'LID' => $siteId,
                        'PRODUCT_PROVIDER_CLASS' => \Bitrix\Catalog\Product\Basket::getDefaultProviderName()
                    ));
                    logBasketError("Created item from update", array('quantity' => $quantity));
                }
            }
            break;
            
        case "REMOVE_FROM_BASKET":
            if ($item) {
                $item->delete();
                $item = null;
                logBasketError("Deleted item");
            }
            // Не выдаем ошибку если товара нет - это нормально
            break;
    }

    // Сохраняем корзину
    logBasketError("Saving basket");
    $result = $basket->save();
    
    if (!$result->isSuccess()) {
        $errors = $result->getErrorMessages();
        logBasketError("Save failed", array('errors' => $errors));
        throw new Exception("Ошибка сохранения: " . implode('; ', $errors));
    }

    logBasketError("Basket saved successfully");

    // Получаем информацию о корзине после сохранения
    $basketInfo = array();
    $totalCount = 0;
    
    foreach ($basket->getBasketItems() as $basketItem) {
        $basketProductId = $basketItem->getProductId();
        $basketInfo[$basketProductId] = array(
            'quantity' => $basketItem->getQuantity(),
            'price' => $basketItem->getPrice(),
            'sum' => $basketItem->getFinalPrice()
        );
        $totalCount += $basketItem->getQuantity();
    }

    // Формируем ответ
    $response = array(
        "status" => "success",
        "action" => $action,
        "product_id" => $productId,
        "basket_count" => $totalCount
    );

    // Определяем количество конкретного товара
    if (isset($basketInfo[$productId])) {
        $response["quantity"] = $basketInfo[$productId]['quantity'];
        $response["price"] = $basketInfo[$productId]['price'];
        $response["sum"] = $basketInfo[$productId]['sum'];
        $response["message"] = "Корзина обновлена";
    } else {
        $response["quantity"] = 0;
        $response["message"] = "Товар удален из корзины";
    }

    logBasketError("Response prepared", $response);
    echo json_encode($response);

} catch (Exception $e) {
    logBasketError("Exception occurred", array(
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ));
    
    http_response_code(500);
    echo json_encode(array(
        "status" => "error",
        "message" => $e->getMessage()
    ));
}

require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_after.php");
?>