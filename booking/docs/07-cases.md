# Все случаи: что бывает и как ведёт себя сервис

Обычные и нештатные ситуации, поведение сервиса и проверка. 🎬 — показано в видео: **А** — [администратору](../public/help-media/admin.mp4), **К** — [клиенту](../public/help-media/client.mp4), **И** — [когда всё идёт не по плану](../public/help-media/cases.mp4). Тесты лежат в `tests/Feature` и `e2e`.

## Вход и регистрация

| Случай | Что происходит | 🎬 | Проверка |
| --- | --- | :---: | --- |
| Регистрация по имени и телефону | Создан календарь, открыто расписание | А | `test_first_name_is_enough` |
| Не заполнено имя, неверный номер | Подсказка у поля, код не отправлен | И | `test_registration_requires_valid_fields` |
| Номер введён как `8 900…`, `+7…`, с пробелами | Это один и тот же номер | | e2e «номер телефона приводится к одному виду» |
| Неверный код | «Неверный код», поле очищено | И | e2e «ошибки объясняются рядом с полем» |
| Пять неверных кодов | Код сгорел, нужен новый | И | `test_wrong_code_is_rejected_and_attempts_are_limited` |
| Код просрочен или уже использован | Не подходит, нужен новый | | `test_code_works_once_and_expires` |
| Коды запрашивают слишком часто | «Попробуйте через N мин.» | | `test_code_requests_are_throttled_per_phone` |
| Коды запрашивают с множества номеров | Общий дневной лимит, запись в лог | | `test_daily_limit_protects_the_sms_budget` |
| Провайдер SMS не отвечает | «Не получилось отправить код. Попробуйте ещё раз через минуту» | | `test_sms_gateway_receives_the_code_and_its_failure_is_explained` |
| Вход с незнакомым номером | «Записей пока нет» и два пути: ссылка или свой календарь. Второй код не нужен | И | `test_phone_confirmed_at_login_is_not_confirmed_again` |
| Клиент заводит свой календарь | Тот же аккаунт, код не нужен | | `test_logged_in_client_opens_a_calendar_without_a_code` |
| «Назад» на шаге с кодом | Возврат к форме, введённое цело | | e2e «„Назад“ при входе возвращает к номеру» |
| Повторная регистрация администратора | Просто вход, данные не меняются | | `test_repeated_registration_does_not_overwrite_the_calendar` |
| Удаление аккаунта клиентом | Записи отменены, внешние системы извещены, данные стёрты | | `test_client_deletes_the_account_and_external_systems_learn_about_it` |
| Удаление аккаунта, к которому записаны люди | Отказ: сначала отмените записи | | `test_administrator_cannot_leave_clients_with_a_booking_to_nobody` |

## Расписание

| Случай | Что происходит | 🎬 | Проверка |
| --- | --- | :---: | --- |
| Индивидуально утром, группа вечером | Формат свой у каждого интервала | А | `test_each_interval_has_its_own_format` |
| Интервалы пересеклись, короче часа | Подсказка до сохранения и отказ сервера | И | `test_invalid_intervals_are_rejected` |
| Отпуск или праздник | Дата закрыта, неделя не меняется | А | `test_closed_date_hides_slots_but_keeps_the_week` |
| Закрыт день, на который есть записи | Записи остаются, администратор предупреждён | И | `test_changing_schedule_keeps_bookings_and_reports_them` |
| Мест стало меньше, чем записано людей | Записи остаются, администратор предупреждён | | `test_fewer_places_than_booked_is_reported` |
| Уход со страницы без сохранения | Вопрос, прежде чем потерять правки | | e2e «несохранённые правки не теряются молча» |
| Смена часового пояса | Записи на тот же момент, предупреждение о выпавших | | `test_changing_the_timezone_warns_about_bookings_outside_the_schedule` |
| Перевод часов | Несуществующий час не предлагается | | `test_nonexistent_hour_is_skipped_when_clocks_change` |

## Запись клиента

| Случай | Что происходит | 🎬 | Проверка |
| --- | --- | :---: | --- |
| Первая запись | Аккаунт появляется сам | К | `test_guest_books_with_code_and_gets_an_account` |
| Запись ко второму администратору | Одна кнопка, без формы и кода | К | e2e «клиент видит записи ко всем администраторам» |
| Время заняли, пока вводили код | Объяснение и выбор другого времени без нового кода | И | e2e «двое выбрали одно время» |
| 20 человек одновременно на 5 мест | Записаны ровно 5 | | `test_last_places_are_never_oversold` |
| Группа заполнена | «Мест нет», выбрать нельзя | И | `test_group_accepts_exactly_its_capacity` |
| Второй раз на то же время | «Вы записаны», выбрать нельзя | И | `test_client_cannot_book_the_same_time_twice` |
| Двойное нажатие | Одна запись | | `test_double_click_creates_one_booking` |
| Больше 10 предстоящих записей | Отказ: защита от захвата расписания | | `test_client_cannot_occupy_the_whole_calendar` |
| Время уже началось | Не показывается, сервер откажет | | `test_time_outside_the_schedule_is_rejected` |
| «Назад» в браузере | Предыдущий шаг, введённое цело | И | e2e «кнопка „Назад“ возвращает на шаг» |
| Клиент в другом часовом поясе | Время студии и рядом своё | И | e2e «клиент из другого пояса видит своё время» |
| То же время у другого администратора | Напоминание, но запись возможна | | `test_calendar_tells_about_bookings_elsewhere` |
| В соседней вкладке вошёл другой человек | Отказ: «Вы вошли под другим номером» | | `test_booking_is_not_made_for_another_person_from_a_stale_tab` |
| «Назад» после записи | Свежий календарь с отметкой о записи | | e2e «„Назад“ при входе… а после записи показывает свежий календарь» |
| Ошибка в ссылке | Объяснение, что проверить | И | `test_unknown_link_shows_404` |

## Отмена

| Случай | Что происходит | 🎬 | Проверка |
| --- | --- | :---: | --- |
| Отменил клиент | Место свободно, событие ушло | К | `test_cancellation_frees_the_place_and_allows_booking_again` |
| Отменил администратор | Клиенту SMS (в тестовом режиме — напоминание позвонить), отмена на видном месте в кабинете | И | `test_client_gets_an_sms_when_the_administrator_cancels`, `test_client_sees_that_the_administrator_cancelled` |
| Отменили оба сразу | Одна отмена, одно событие, второй узнаёт, что запись уже отменена | | `test_parallel_cancellation_creates_one_event`, `test_late_cancellation_tells_who_was_first` |
| Клиент записался снова после отмены администратором | Напоминание исчезает | | `test_reminder_about_cancellation_disappears_after_a_new_booking` |
| Запись уже началась | Отменить нельзя | | `test_started_booking_cannot_be_cancelled` |
| Попытка отменить чужую запись | Отказ | | `test_only_the_client_and_the_calendar_owner_can_cancel` |

## Внешняя система

| Случай | Что происходит | 🎬 | Проверка |
| --- | --- | :---: | --- |
| Новая запись | `booking.created` | А | `test_booking_and_cancellation_are_sent_with_signature` |
| Отмена клиентом или администратором | `booking.cancelled` с временем и автором отмены | А | `test_cancellation_by_the_administrator_is_sent_too` |
| Система не отвечает | Запись создана, до 6 попыток за 7 часов | И | `test_broken_receiver_does_not_break_booking_and_is_retried` |
| Система заработала | Повтор сам или кнопкой «Отправить сейчас» | И | `test_delivery_fails_after_the_last_attempt_and_can_be_retried_manually` |
| Отмена раньше доставки создания | События идут по порядку | | `test_events_of_one_booking_arrive_in_order` |
| Повтор создания после доставленной отмены | Отмена уходит ещё раз следом: запись не «оживёт» | | `test_retried_creation_is_followed_by_the_cancellation` |
| Клиент отменил, пока отправка выключена | Событие сохраняется, если о создании уже сообщали | | `test_cancellation_is_not_lost_while_the_webhook_is_off` |
| Повтор уже полученного события | Тот же номер события, получатель отсекает дубль | | `test_test_system_checks_signature_and_ignores_duplicates` |
| Адрес внутренней сети или `http://` | Отказ | И | `test_internal_addresses_are_rejected` |
| Сервер упал во время отправки | Событие в базе, отправится снова | | `test_event_left_by_a_crashed_worker_stops_after_the_last_attempt` |

## Работа сервиса

| Случай | Что происходит | Проверка |
| --- | --- | --- |
| Остановилась очередь или планировщик | `/health` отвечает 503 | `test_health_notices_stopped_processes` |
| Выкладка с тестовыми настройками | `app:preflight` её останавливает | `test_preflight_stops_a_release_with_demo_settings` |
| Пропал интернет | «Нет связи. Действие не выполнено», окно отмены не закрывается | e2e «без связи человек узнаёт, что действие не выполнено» |
| Страница открыта слишком давно | «Страница устарела. Повторите действие» | `test_limit_is_reported_as_an_error` (тот же путь) |
