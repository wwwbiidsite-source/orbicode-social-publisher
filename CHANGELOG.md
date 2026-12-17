# Changelog

## 0.3.1

- Окремий OAuth для особистого профілю LinkedIn. Перед публікацією плагін звіряє власника токена з обраним профілем.

## 0.3.0

- Обкладинки Meta 1080 × 1350 через PHP GD, адаптивний заголовок, градієнт і логотип OrbiCode. Попередній перегляд без відправлення.
- LinkedIn OAuth для організації, перевірка права публікації та підтримка поновлення токенів.
- Англійські послуги з Polylang, мовні перевірки та лічильник завдань WP-Cron.

## 0.2.2

- Якщо me/accounts не повертає сторінку, застосунок перевіряє відомий Page ID через Graph API та звіряє username, перш ніж запропонувати підключення.

## 0.2.1

- Захист від англомовних заголовків у записах з помилковою мовною позначкою.
- Адаптивні таблиці, посилання для перевірки JPEG і ручне оновлення кешу релізів.

## 0.2.0

- Вибір сторінки Meta, перевірка обох профілів, шифрування секретів, резервування параметрів та контроль терміну доступу.
- Черга від найстарішого запису, обмежені повтори для окремого завдання та статистика WP-Cron.
- Каталог 17 послуг OrbiCode, перевірка JPEG, збереження пропорцій і адреса для копіювання в Instagram.
- Виправлено завантаження SHA-256 у GitHub Actions та додано регресійні тести.

## 0.1.2

- Meta OAuth та імпорт User Token з пошуком конкретної сторінки компанії.
- Автоматичне отримання Page Token і прив’язаного Instagram ID.
- Перевірка власника Page Token перед публікацією; уточнена діагностика 190 та subcode.
- Збережено розклад і історію публікацій.

## 0.1.1
- First blog post is due immediately after enabling a configured account.
- Persistent per-account 5-hour blog deadlines; no reset on settings save.
- First service after 48 hours; recurring rotation, no catch-up bursts.
- Minute cron dispatcher and additional schedule tests.


## 0.1.0

- Initial test version: Facebook, Instagram, LinkedIn, Polylang.
- Blog every five hours, service rotation every 48 hours, manual publishing and journal.
- GitHub Releases update integration and smoke tests.
