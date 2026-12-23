# Сверка с заданием

Каждый пункт [исходного ТЗ](00-task.md), где он реализован и чем проверен. Тесты лежат в `tests/Feature` и `e2e`.

## Функции

| Требование | Готово | Где в продукте | Чем проверено |
| --- | :---: | --- | --- |
| **1.** Имя, фамилия, телефон при регистрации | ✅ | «Создать календарь». Фамилия необязательна — решение заказчика прототипа | `test_administrator_registers_and_starts_with_schedule`, `test_registration_requires_valid_fields` |
| Название бизнеса опционально | ✅ | там же; без него клиенты видят имя | `test_business_name_is_optional` |
| Авторизация по номеру телефона | ✅ | «Войти» | `test_login_sends_administrator_and_client_to_their_pages` |
| Тестовый код 0000 | ✅ | `OTP_DRIVER=test` | `test_wrong_code_is_rejected_and_attempts_are_limited`, `test_test_code_cannot_be_enabled_in_production_by_accident` |
| **2.** Рабочие дни и доступное время | ✅ | «Расписание» | e2e «весь путь», `test_invalid_intervals_are_rejected` |
| Индивидуальный формат: один клиент на время | ✅ | формат интервала | `test_individual_interval_always_has_one_place` |
| Групповой формат с максимумом участников | ✅ | формат интервала, от 2 до 100 | `test_group_accepts_exactly_its_capacity`, `test_each_interval_has_its_own_format` |
| Запись длится 60 минут | ✅ | сетка слотов | `test_adjacent_intervals_and_end_of_day_are_allowed` |
| Уникальная ссылка после настройки | ✅ | `/c/{slug}`, кнопка «Скопировать» | `test_link_appears_after_first_save_and_never_changes` |
| **3.** Клиент видит доступное расписание | ✅ | страница по ссылке | `test_calendar_shows_30_days_and_hides_started_slots` |
| Выбирает дату и время | ✅ | там же | e2e «весь путь» на компьютере и телефоне |
| Записывается с именем, фамилией и телефоном | ✅ | форма записи. Фамилия необязательна | `test_guest_books_with_code_and_gets_an_account` |
| Подтверждение кодом 0000 | ✅ | шаг с кодом | `test_wrong_code_does_not_create_a_booking` |
| Превышение числа участников исключено | ✅ | `BookSlot`, блокировка строки в PostgreSQL | `test_last_places_are_never_oversold`: 20 процессов на 5 мест, записаны ровно 5 |
| **4.** Все записи клиента, в том числе к разным администраторам | ✅ | «Мои записи» | `test_cabinet_shows_bookings_from_all_administrators` |
| Отмена записи | ✅ | там же | `test_only_the_client_and_the_calendar_owner_can_cancel` |
| Место после отмены сразу свободно | ✅ | — | `test_cancellation_frees_the_place_and_allows_booking_again` |
| **5.** Webhook при создании записи | ✅ | «Интеграция» | `test_booking_and_cancellation_are_sent_with_signature` |
| Локальная имитация внешней системы | ✅ | встроенная «Тестовая система» | `test_test_system_checks_signature_and_ignores_duplicates` |

## Главное требование: простота

- Регистрация — имя, телефон и код. Пароля нет.
- Неделя уже заполнена: до ссылки достаточно одного нажатия.
- Клиент не регистрируется отдельно: аккаунт появляется при первой записи.
- Кто уже вошёл, записывается к любому администратору одной кнопкой: без формы и кода.
- Вошли с новым номером — сразу регистрация, второй код не нужен.

## Условия и результат

| Требование | Готово | Где |
| --- | :---: | --- |
| Без платных сервисов | ✅ | SMS заменяет код 0000, внешнюю систему — встроенная |
| Исходный код | ✅ | этот репозиторий |
| Возможность демонстрации | ✅ | `docker compose up --build`, демо-данные, видео [администратору](https://gurmanalexander.github.io/ipanemadance/okoshko/#admin), [клиенту](https://gurmanalexander.github.io/ipanemadance/okoshko/#client) и [о нештатных случаях](https://gurmanalexander.github.io/ipanemadance/okoshko/#cases) |
| Краткая инструкция по запуску | ✅ | [README](../README.md#развёртывание) |
| Инструменты ИИ и время | ✅ | [04-ai-and-time.md](04-ai-and-time.md) |
| Что осталось выполнить | ✅ | [Запуск для настоящих клиентов](08-launch.md) |

## Сделано сверх задания

Список записей у администратора и отмена им, нерабочие даты, webhook при отмене, журнал отправок с повторами, часовые пояса, SMS через SMS.RU, удаление аккаунта, страница «Помощь» с видео, мониторинг и проверка настроек перед выпуском. Почему это понадобилось — в [аудите](01-audit.md).

## Чего здесь нет

- **Проверки с настоящим SMS.** Обмен с SMS.RU и своим шлюзом покрыт тестами на имитации ответов. Перед запуском нужно отправить одно настоящее сообщение.
- **Публичного адреса у сервиса.** Публично доступны только видео. Сам сервис запускается локально: размещение не входило в работу.
- **Юридической проверки** страницы о данных.
