# Changelog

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
