<?php
// pages/index.php

// 1. Задаем заголовок вкладки браузера
$page_title = 'Главная — Портал «Стипендия»';

// 2. Начинаем "запоминать" (буферизировать) весь HTML-код ниже
ob_start(); 
?>

<!-- Слайдер -->
<section class="slider-section">
    <div class="slider-container">
        <div class="slider-wrapper">
            <div class="slide active">
                <img src="/stependia/top/media/photo_5217456860674335099_y.jpg" alt="Слайд 1">
            </div>
            <div class="slide">
                <img src="/stependia/top/media/photo_5395384522385332940_y.jpg" alt="Слайд 2">
            </div>
            <div class="slide">
                <img src="/stependia/top/media/photo_5217456860674335099_y.jpg" alt="Слайд 3">
            </div>
            <div class="slide">
                <img src="/stependia/top/media/photo_5451985422478150467_y.jpg" alt="Слайд 4">
            </div>
        </div>

        <!-- Индикаторы (4 точки) -->
        <div class="slider-dots">
            <span class="dot active" data-index="0"></span>
            <span class="dot" data-index="1"></span>
            <span class="dot" data-index="2"></span>
            <span class="dot" data-index="3"></span>
        </div>

        <!-- Кнопки навигации -->
        <button class="slider-btn slider-prev">&#10094;</button>
        <button class="slider-btn slider-next">&#10095;</button>
    </div>
</section>

<!-- Описание портала -->
<section class="description-section">
    <div class="description-content">
        <p>
            Академия TOP - крупная образовательная экосистема в сфере ИТ и цифровых технологий, работающая очно и онлайн.
        </p>
    </div>
</section>

<?php 
// 3. Сохраняем весь "запомненный" HTML в переменную $page_content
$page_content = ob_get_clean(); 

// 4. Подключаем единый layout, который выведет шапку, наш контент и подвал
require_once __DIR__ . '/layout.php'; 
?>