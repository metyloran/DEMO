// scripts/main.js
document.addEventListener('DOMContentLoaded', () => {
    const slides = document.querySelectorAll('.slide');
    const dots = document.querySelectorAll('.dot');
    const prevBtn = document.querySelector('.slider-prev');
    const nextBtn = document.querySelector('.slider-next');

    if (slides.length === 0) return;

    let currentIndex = 0;
    let autoSlideInterval;

    function goToSlide(index) {
        slides[currentIndex].classList.remove('active');
        dots[currentIndex].classList.remove('active');

        currentIndex = (index + slides.length) % slides.length;

        slides[currentIndex].classList.add('active');
        dots[currentIndex].classList.add('active');
    }

    function nextSlide() {
        goToSlide(currentIndex + 1);
    }

    function prevSlide() {
        goToSlide(currentIndex - 1);
    }

    function startAutoSlide() {
        autoSlideInterval = setInterval(nextSlide, 4000);
    }

    function resetAutoSlide() {
        clearInterval(autoSlideInterval);
        startAutoSlide();
    }

    // Кнопки
    if (nextBtn) nextBtn.addEventListener('click', () => { nextSlide(); resetAutoSlide(); });
    if (prevBtn) prevBtn.addEventListener('click', () => { prevSlide(); resetAutoSlide(); });

    // Точки
    dots.forEach((dot, i) => {
        dot.addEventListener('click', () => {
            goToSlide(i);
            resetAutoSlide();
        });
    });

    // Автопрокрутка
    startAutoSlide();
});


document.addEventListener('DOMContentLoaded', function() {
    const forms = document.querySelectorAll('.ajax-status-form');

    forms.forEach(form => {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();

            const appId = this.dataset.appId;
            const select = this.querySelector('.ajax-status-select');
            const submitBtn = this.querySelector('.ajax-submit-btn');
            const btnText = this.querySelector('.btn-text');
            const btnLoader = this.querySelector('.btn-loader');
            const messageBox = this.querySelector('.ajax-message');
            const row = this.closest('tr');

            // Если чего-то нет — выходим, чтобы не было ошибок
            if (!appId || !select || !submitBtn) {
                console.error('Не найдены обязательные элементы формы', this);
                return;
            }

            const newStatus = select.value;

            // 1. Включаем загрузку (проверяем, есть ли элементы)
            submitBtn.disabled = true;
            if (btnText) btnText.style.display = 'none';
            if (btnLoader) btnLoader.style.display = 'inline';
            if (messageBox) {
                messageBox.textContent = 'Обработка...';
                messageBox.style.color = '#666';
            }

            const payload = { app_id: appId, new_status: newStatus };

            try {
                const response = await fetch('../api/change_status.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });

                const rawText = await response.text();
                console.log("Ответ сервера:", rawText);

                let result;
                try {
                    result = JSON.parse(rawText);
                } catch (parseError) {
                    throw new Error("Сервер вернул не JSON: " + rawText.substring(0, 100));
                }

                if (response.ok && result.success) {
                    if (messageBox) {
                        messageBox.textContent = result.message;
                        messageBox.style.color = '#28a745';
                    }
                    
                    if (row) {
                        const badge = row.querySelector('.badge');
                        if (badge) {
                            badge.textContent = result.new_status_name;
                            badge.className = 'badge';
                            if (result.new_status_id == 2) badge.classList.add('badge-success');
                            else if (result.new_status_id == 3) badge.classList.add('badge-danger');
                            else badge.classList.add('badge-warning');
                        }
                    }
                } else {
                    throw new Error(result.message || 'Неизвестная ошибка');
                }

            } catch (error) {
                console.error("AJAX Error:", error);
                if (messageBox) {
                    messageBox.textContent = 'Ошибка: ' + error.message;
                    messageBox.style.color = '#dc3545';
                } else {
                    alert('Ошибка: ' + error.message);
                }
            } finally {
                submitBtn.disabled = false;
                if (btnText) btnText.style.display = 'inline';
                if (btnLoader) btnLoader.style.display = 'none';
            }
        });
    });
});
