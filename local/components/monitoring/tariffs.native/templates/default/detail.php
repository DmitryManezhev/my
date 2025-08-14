<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();?>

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
    var removeBtn = document.querySelector('.btn-remove-large');
    
    if (response.quantity > 0) {
        // Товар в корзине - показываем регулировку
        if (addBtn) {
            addBtn.style.display = 'none';
            
            if (!quantityControls) {
                var actionsDiv = document.querySelector('.tariff-detail-actions');
                var controls = document.createElement('div');
                controls.className = 'quantity-controls-large';
                controls.id = 'quantity-controls-' + productId;
                controls.innerHTML = 
                    '<button class="quantity-btn-large quantity-minus" onclick="updateQuantity(' + productId + ', -1)">−</button>' +
                    '<span class="quantity-value-large" id="quantity-' + productId + '">' + response.quantity + '</span>' +
                    '<button class="quantity-btn-large quantity-plus" onclick="updateQuantity(' + productId + ', 1)">+</button>';
                
                var removeButton = document.createElement('button');
                removeButton.className = 'btn btn-remove-large';
                removeButton.onclick = function() { removeFromBasket(productId); };
                removeButton.textContent = 'Удалить из корзины';
                
                actionsDiv.insertBefore(controls, actionsDiv.lastElementChild);
                actionsDiv.insertBefore(removeButton, actionsDiv.lastElementChild);
            } else {
                quantityControls.style.display = 'flex';
                if (removeBtn) removeBtn.style.display = 'inline-block';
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
        if (removeBtn) {
            removeBtn.style.display = 'none';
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
</script><?
/** @var array $arResult */

$this->addExternalCss(SITE_TEMPLATE_PATH . "/css/style.css");
$arItem = $arResult['ITEM'];
?>

<div class="tariff-detail">
    <div class="tariff-detail-header">
        <h1><?= htmlspecialchars($arItem['NAME']) ?></h1>
        
        <?php if ($arItem['PREVIEW_TEXT']): ?>
            <p class="tariff-subtitle"><?= htmlspecialchars($arItem['PREVIEW_TEXT']) ?></p>
        <?php endif; ?>
    </div>

    <div class="tariff-detail-content">
        <?php if ($arItem['DETAIL_PIC']): ?>
            <div class="tariff-detail-image">
                <img src="<?= $arItem['DETAIL_PIC'] ?>" alt="<?= htmlspecialchars($arItem['NAME']) ?>" />
            </div>
        <?php endif; ?>

        <div class="tariff-detail-price">
            <?php if ($arItem['PRICE'] > 0): ?>
                <div class="price-value"><?= $arItem['PRICE_FORMATTED'] ?></div>
            <?php else: ?>
                <div class="price-value">По договорённости</div>
            <?php endif; ?>
        </div>

        <?php if ($arItem['DETAIL_TEXT']): ?>
            <div class="tariff-detail-description">
                <?= $arItem['DETAIL_TEXT'] ?>
            </div>
        <?php endif; ?>

        <div class="tariff-detail-actions">
            <?php if ($arItem['CAN_BUY']): ?>
                <?php if ($arItem['IN_BASKET']): ?>
                    <!-- Товар в корзине - показываем регулировку количества -->
                    <div class="quantity-controls-large" id="quantity-controls-<?= $arItem['ID'] ?>">
                        <button class="quantity-btn-large quantity-minus" onclick="updateQuantity(<?= $arItem['ID'] ?>, -1)">−</button>
                        <span class="quantity-value-large" id="quantity-<?= $arItem['ID'] ?>"><?= $arItem['BASKET_QUANTITY'] ?></span>
                        <button class="quantity-btn-large quantity-plus" onclick="updateQuantity(<?= $arItem['ID'] ?>, 1)">+</button>
                    </div>
                    <button class="btn btn-remove-large" onclick="removeFromBasket(<?= $arItem['ID'] ?>)">
                        Удалить из корзины
                    </button>
                <?php else: ?>
                    <!-- Товар не в корзине - показываем кнопку добавления -->
                    <button onclick="addToBasket(<?= $arItem['ID'] ?>)" class="btn btn-primary btn-large" id="add-btn-<?= $arItem['ID'] ?>">
                        <?= $arParams['MESS_BTN_ADD_TO_BASKET'] ?>
                    </button>
                <?php endif; ?>
            <?php else: ?>
                <button class="btn btn-disabled btn-large" disabled>
                    Нет в наличии
                </button>
            <?php endif; ?>
            
            <a href="<?= $APPLICATION->GetCurPageParam('', array('ELEMENT_CODE')) ?>" class="btn btn-secondary">
                ← Вернуться к списку
            </a>
        </div>
    </div>

    <?php if (!empty($arItem['PROPERTIES'])): ?>
        <div class="tariff-detail-features">
            <h3>Характеристики</h3>
            <div class="features-table">
                <?php foreach ($arItem['PROPERTIES'] as $code => $prop): ?>
                    <?php if (!empty($prop['VALUE'])): ?>
                        <div class="feature-row">
                            <div class="feature-name"><?= htmlspecialchars($prop['NAME']) ?>:</div>
                            <div class="feature-value">
                                <?php if (is_array($prop['VALUE'])): ?>
                                    <?= implode(', ', array_map('htmlspecialchars', $prop['VALUE'])) ?>
                                <?php else: ?>
                                    <?= htmlspecialchars($prop['VALUE']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function addToBasket(productId) {
    var btn = event.target;
    var originalText = btn.innerHTML;
    btn.innerHTML = 'Добавляем...';
    btn.disabled = true;
    
    var xhr = new XMLHttpRequest();
    xhr.open('POST', window.location.href, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            if (xhr.status === 200) {
                try {
                    var response = JSON.parse(xhr.responseText);
                    if (response.status === 'success') {
                        btn.innerHTML = 'Добавлено в корзину!';
                        setTimeout(function() {
                            btn.innerHTML = 'В корзине';
                            btn.className = 'btn btn-success btn-large';
                        }, 2000);
                    } else {
                        alert('Ошибка: ' + response.message);
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }
                } catch (e) {
                    btn.innerHTML = 'Добавлено!';
                    setTimeout(function() {
                        btn.innerHTML = 'В корзине';
                        btn.className = 'btn btn-success btn-large';
                    }, 2000);
                }
            } else {
                alert('Ошибка при добавлении товара');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }
    };
    
    xhr.send('action=ADD_TO_BASKET&id=' + productId + '&quantity=1&ajax=Y');
}
</script>

<style>
.tariff-detail {
    max-width: 800px;
    margin: 0 auto;
    padding: 20px;
}

.tariff-detail-header {
    text-align: center;
    margin-bottom: 30px;
}

.tariff-detail-header h1 {
    font-size: 28px;
    margin: 0 0 15px 0;
    color: #333;
}

.tariff-subtitle {
    font-size: 16px;
    color: #666;
    margin: 0;
}

.tariff-detail-image {
    text-align: center;
    margin-bottom: 20px;
}

.tariff-detail-image img {
    max-width: 100%;
    height: auto;
    border-radius: 8px;
}

.tariff-detail-price {
    text-align: center;
    margin-bottom: 20px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 8px;
}

.price-value {
    font-size: 32px;
    font-weight: bold;
    color: #007bff;
}

.tariff-detail-description {
    margin-bottom: 30px;
    line-height: 1.6;
}

.tariff-detail-actions {
    display: flex;
    gap: 15px;
    justify-content: center;
    margin-bottom: 40px;
    flex-wrap: wrap;
}

.btn-large {
    padding: 15px 30px;
    font-size: 16px;
    min-width: 200px;
}

.tariff-detail-features h3 {
    margin-bottom: 20px;
    color: #333;
}

.features-table {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
}

.feature-row {
    display: flex;
    padding: 10px 0;
    border-bottom: 1px solid #e9ecef;
}

.feature-row:last-child {
    border-bottom: none;
}

.feature-name {
    font-weight: bold;
    min-width: 200px;
    color: #333;
}

.feature-value {
    color: #666;
}

/* Стили для регулировки количества на детальной странице */
.quantity-controls-large {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
    justify-content: center;
}

.quantity-btn-large {
    width: 40px;
    height: 40px;
    border: 2px solid #007bff;
    background: #fff;
    color: #007bff;
    border-radius: 6px;
    cursor: pointer;
    font-size: 20px;
    font-weight: bold;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
}

.quantity-btn-large:hover {
    background: #007bff;
    color: white;
}

.quantity-btn-large:active {
    transform: scale(0.95);
}

.quantity-value-large {
    min-width: 60px;
    text-align: center;
    font-weight: bold;
    font-size: 18px;
    padding: 10px 15px;
    border: 2px solid #dee2e6;
    border-radius: 6px;
    background: #fff;
    color: #333;
}

.btn-remove-large {
    background: #dc3545;
    color: white;
    border: none;
    border-radius: 6px;
    padding: 12px 24px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    transition: all 0.2s ease;
    margin-bottom: 15px;
}

.btn-remove-large:hover {
    background: #c82333;
    transform: translateY(-1px);
}

.btn-success {
    background: #28a745;
    color: white;
}

.btn-success:hover {
    background: #218838;
}

@media (max-width: 768px) {
    .tariff-detail-actions {
        flex-direction: column;
        align-items: center;
    }
    
    .quantity-controls-large {
        width: 100%;
        max-width: 300px;
    }
    
    .feature-row {
        flex-direction: column;
        gap: 5px;
    }
    
    .feature-name {
        min-width: auto;
    }
	}</style>