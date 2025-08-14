<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();
/** @var array $arResult */

$this->addExternalCss(SITE_TEMPLATE_PATH . "/css/style.css");
?>

<div class="tariffs-list-container">
    <div class="tariffs-grid">
        <?php foreach ($arResult['ITEMS'] as $arItem): ?>
            <div class="tariff-card">
                <div class="tariff-header">
                    <h3 class="tariff-title">
                        <a href="<?= $arItem['DETAIL_PAGE_URL'] ?>">
                            <?= htmlspecialchars($arItem['NAME']) ?>
                        </a>
                    </h3>
                    
                    <?php if ($arItem['PRICE'] > 0): ?>
                        <div class="tariff-price"><?= $arItem['PRICE_FORMATTED'] ?></div>
                    <?php else: ?>
                        <div class="tariff-price">По договорённости</div>
                    <?php endif; ?>
                </div>

                <?php if ($arItem['PREVIEW_PIC']): ?>
                    <div class="tariff-image">
                        <img src="<?= $arItem['PREVIEW_PIC'] ?>" alt="<?= htmlspecialchars($arItem['NAME']) ?>" />
                    </div>
                <?php endif; ?>

                <?php if ($arItem['PREVIEW_TEXT']): ?>
                    <div class="tariff-description">
                        <?= htmlspecialchars($arItem['PREVIEW_TEXT']) ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($arItem['PROPERTIES'])): ?>
                    <div class="tariff-features">
                        <ul>
                            <?php foreach ($arItem['PROPERTIES'] as $code => $prop): ?>
                                <?php if (!empty($prop['VALUE'])): ?>
                                    <li>
                                        <strong><?= htmlspecialchars($prop['NAME']) ?>:</strong>
                                        <?php if (is_array($prop['VALUE'])): ?>
                                            <?= implode(', ', array_map('htmlspecialchars', $prop['VALUE'])) ?>
                                        <?php else: ?>
                                            <?= htmlspecialchars($prop['VALUE']) ?>
                                        <?php endif; ?>
                                    </li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="tariff-actions">
                    <a href="<?= $arItem['DETAIL_PAGE_URL'] ?>" class="btn btn-secondary">
                        <?= $arParams['MESS_BTN_DETAIL'] ?>
                    </a>
                    
                    <?php if ($arItem['CAN_BUY']): ?>
                        <?php if ($arItem['IN_BASKET']): ?>
                            <!-- Товар в корзине - показываем регулировку количества -->
                            <div class="quantity-controls" id="quantity-controls-<?= $arItem['ID'] ?>">
                                <button class="quantity-btn quantity-minus" onclick="updateQuantity(<?= $arItem['ID'] ?>, -1)">−</button>
                                <span class="quantity-value" id="quantity-<?= $arItem['ID'] ?>"><?= $arItem['BASKET_QUANTITY'] ?></span>
                                <button class="quantity-btn quantity-plus" onclick="updateQuantity(<?= $arItem['ID'] ?>, 1)">+</button>
                                <button class="btn btn-remove" onclick="removeFromBasket(<?= $arItem['ID'] ?>)" title="Удалить из корзины">×</button>
                            </div>
                        <?php else: ?>
                            <!-- Товар не в корзине - показываем кнопку добавления -->
                            <button onclick="addToBasket(<?= $arItem['ID'] ?>)" class="btn btn-primary" id="add-btn-<?= $arItem['ID'] ?>">
                                <?= $arParams['MESS_BTN_ADD_TO_BASKET'] ?>
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <button class="btn btn-disabled" disabled>
                            Нет в наличии
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
function addToBasket(productId) {
    sendBasketRequest('ADD_TO_BASKET', productId, 1);
}

function updateQuantity(productId, change) {
    var currentQuantity = parseInt(document.getElementById('quantity-' + productId).textContent);
    var newQuantity = currentQuantity + change;
    
    if (newQuantity <= 0) {
        removeFromBasket(productId);
        return;
    }
    
    sendBasketRequest('UPDATE_BASKET', productId, newQuantity);
}

function removeFromBasket(productId) {
    if (confirm('Удалить товар из корзины?')) {
        sendBasketRequest('REMOVE_FROM_BASKET', productId, 0);
    }
}

function sendBasketRequest(action, productId, quantity) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '/local/ajax/basket_handler.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    
    // Блокируем интерфейс
    setLoadingState(productId, true);
    
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            setLoadingState(productId, false);
            
            if (xhr.status === 200) {
                try {
                    var response = JSON.parse(xhr.responseText);
                    if (response.status === 'success') {
                        updateProductInterface(productId, response);
                        
                        // Обновляем счетчик корзины если есть
                        if (window.JItemActionBasket && typeof window.JItemActionBasket.reload === 'function') {
                            window.JItemActionBasket.reload();
                        }
                    } else {
                        alert('Ошибка: ' + response.message);
                        console.error('Server error:', response);
                    }
                } catch (e) {
                    console.error('Parse error:', e);
                    console.log('Response text:', xhr.responseText);
                    alert('Ошибка обработки ответа сервера');
                }
            } else {
                console.error('HTTP Error:', xhr.status, xhr.statusText);
                console.log('Response:', xhr.responseText);
                alert('Ошибка сервера (код: ' + xhr.status + '). Проверьте консоль для деталей.');
            }
        }
    };
    
    xhr.onerror = function() {
        setLoadingState(productId, false);
        console.error('Network error occurred');
        alert('Ошибка соединения с сервером');
    };
    
    var postData = 'action=' + encodeURIComponent(action) + 
                   '&id=' + encodeURIComponent(productId) + 
                   '&quantity=' + encodeURIComponent(quantity) + 
                   '&iblock_id=44' +
                   '&ajax=Y';
                   
    console.log('Sending request to: /local/ajax/basket_handler.php');
    console.log('Post data:', postData);
    
    xhr.send(postData);
}

function updateProductInterface(productId, response) {
    var addBtn = document.getElementById('add-btn-' + productId);
    var quantityControls = document.getElementById('quantity-controls-' + productId);
    var quantityValue = document.getElementById('quantity-' + productId);
    
    if (response.quantity > 0) {
        // Товар в корзине - показываем регулировку
        if (addBtn) {
            // Заменяем кнопку добавления на регулировку количества
            addBtn.style.display = 'none';
            
            if (!quantityControls) {
                var controls = document.createElement('div');
                controls.className = 'quantity-controls';
                controls.id = 'quantity-controls-' + productId;
                controls.innerHTML = 
                    '<button class="quantity-btn quantity-minus" onclick="updateQuantity(' + productId + ', -1)">−</button>' +
                    '<span class="quantity-value" id="quantity-' + productId + '">' + response.quantity + '</span>' +
                    '<button class="quantity-btn quantity-plus" onclick="updateQuantity(' + productId + ', 1)">+</button>' +
                    '<button class="btn btn-remove" onclick="removeFromBasket(' + productId + ')" title="Удалить из корзины">×</button>';
                
                addBtn.parentNode.appendChild(controls);
            } else {
                quantityControls.style.display = 'flex';
            }
        }
        
        if (quantityValue) {
            quantityValue.textContent = response.quantity;
        }
    } else {
        // Товар удален из корзины - показываем кнопку добавления
        if (quantityControls) {
            quantityControls.style.display = 'none';
        }
        
        if (addBtn) {
            addBtn.style.display = 'inline-block';
        }
    }
}

function setLoadingState(productId, isLoading) {
    var addBtn = document.getElementById('add-btn-' + productId);
    var quantityControls = document.getElementById('quantity-controls-' + productId);
    
    if (isLoading) {
        if (addBtn) {
            addBtn.disabled = true;
            addBtn.textContent = 'Обработка...';
        }
        if (quantityControls) {
            var buttons = quantityControls.querySelectorAll('button');
            buttons.forEach(function(btn) {
                btn.disabled = true;
            });
        }
    } else {
        if (addBtn) {
            addBtn.disabled = false;
            addBtn.textContent = '<?= $arParams['MESS_BTN_ADD_TO_BASKET'] ?>';
        }
        if (quantityControls) {
            var buttons = quantityControls.querySelectorAll('button');
            buttons.forEach(function(btn) {
                btn.disabled = false;
            });
        }
    }
}
</script>

<style>
.tariffs-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin: 20px 0;
}

.tariff-card {
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    background: #fff;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.tariff-header {
    margin-bottom: 15px;
    border-bottom: 1px solid #eee;
    padding-bottom: 15px;
}

.tariff-title {
    margin: 0 0 10px 0;
    font-size: 18px;
}

.tariff-title a {
    text-decoration: none;
    color: #333;
}

.tariff-title a:hover {
    color: #007bff;
}

.tariff-price {
    font-size: 20px;
    font-weight: bold;
    color: #007bff;
}

.tariff-image img {
    max-width: 100%;
    height: auto;
    border-radius: 4px;
}

.tariff-description {
    margin: 15px 0;
    color: #666;
}

.tariff-features ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.tariff-features li {
    padding: 5px 0;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
}

.tariff-actions {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.btn {
    padding: 10px 15px;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
    flex: 1;
    text-align: center;
}

.btn-primary {
    background: #007bff;
    color: white;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-disabled {
    background: #ccc;
    color: #666;
    cursor: not-allowed;
}

/* Стили для регулировки количества */
.quantity-controls {
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
}

.quantity-btn {
    width: 30px;
    height: 30px;
    border: 1px solid #ddd;
    background: #f8f9fa;
    border-radius: 4px;
    cursor: pointer;
    font-size: 16px;
    font-weight: bold;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
}

.quantity-btn:hover {
    background: #e9ecef;
    border-color: #adb5bd;
}

.quantity-btn:active {
    transform: scale(0.95);
}

.quantity-value {
    min-width: 30px;
    text-align: center;
    font-weight: bold;
    font-size: 14px;
    padding: 5px;
    border: 1px solid #ddd;
    border-radius: 4px;
    background: #fff;
}

.btn-remove {
    width: 30px;
    height: 30px;
    background: #dc3545;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 16px;
    font-weight: bold;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-left: 5px;
    transition: all 0.2s ease;
}

.btn-remove:hover {
    background: #c82333;
}

@media (max-width: 768px) {
    .tariff-actions {
        flex-direction: column;
        gap: 10px;
    }
    
    .quantity-controls {
        justify-content: center;
        width: 100%;
    }
}
</style>