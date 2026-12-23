import { expect, test } from '@playwright/test';
import { checkPage, chooseDay, enterCode, fillContacts, login, newPerson, publish, randomPhone, register, slot } from './helpers';

test('весь путь: настройка, запись в группу, webhook, отмена @mobile', async ({ page, browser }) => {
    const adminPhone = await register(page, 'Студия «Окна»');

    // К обычной рабочей неделе добавляем вечернюю группу и копируем её на все дни.
    const monday = page.locator('[data-weekday="1"]');
    await monday.getByRole('button', { name: 'Добавить интервал' }).click();
    const evening = monday.getByRole('group', { name: /интервал/ }).nth(1);
    await evening.getByText('Группа').click();
    await evening.getByLabel('Максимум участников').fill('2');
    await monday.getByRole('button', { name: 'Так же во все рабочие дни' }).click();
    await expect(page.getByTestId('times').first()).toContainText('11 записей');
    const link = await publish(page);

    const client = await newPerson(browser);
    await client.goto(link);
    await expect(client.getByRole('heading', { name: 'Студия «Окна»' })).toBeVisible();
    await chooseDay(client);
    await expect(slot(client, '10:00')).toContainText('Индивидуально');
    await expect(slot(client, '19:00')).toContainText('Группа, 2 места');
    await slot(client, '19:00').click();
    await fillContacts(client, randomPhone());
    await enterCode(client);
    await expect(client.getByTestId('booked')).toContainText('19:00–20:00');

    // Повторно на то же время записаться нельзя, свободное место осталось одно.
    await client.getByRole('link', { name: 'Записаться ещё' }).click();
    await chooseDay(client);
    await expect(slot(client, '19:00')).toBeDisabled();
    const guest = await newPerson(browser);
    await guest.goto(link);
    await chooseDay(guest);
    await expect(slot(guest, '19:00')).toContainText('Группа, 1 место');

    await page.goto('/admin');
    await expect(page.getByText('Группа, 1 из 2')).toBeVisible();
    await expect(page.getByText('Мария Кузнецова')).toBeVisible();

    await page.goto('/admin/webhook');
    const journal = page.getByTestId('journal');
    await expect(journal).toContainText('Подпись верна, событие принято', { timeout: 15_000 });

    await client.goto('/my');
    await client.getByRole('button', { name: 'Отменить' }).click();
    await client.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }).click();
    await expect(client.getByText('Предстоящих записей нет')).toBeVisible();
    await expect(client.getByTestId('history')).toContainText('Вы отменили');

    await guest.reload();
    await chooseDay(guest);
    await expect(slot(guest, '19:00')).toContainText('Группа, 2 места');

    await page.reload();
    await expect(journal).toContainText('Отмена клиентом');

    // Администратор возвращается по номеру телефона.
    await page.getByRole('button', { name: 'Выйти' }).click();
    await login(page, adminPhone);
    await expect(page).toHaveURL(/\/admin$/);
});

test('двое выбрали одно время: второй узнаёт об этом и записывается на другое без нового кода', async ({ page, browser }) => {
    await register(page);
    const link = await publish(page);

    const [first, second] = [await newPerson(browser), await newPerson(browser)];

    for (const person of [first, second]) {
        await person.goto(link);
        await expect(person.getByRole('heading', { name: 'Анна Смирнова' })).toBeVisible();
        await chooseDay(person);
        await slot(person, '12:00').click();
        await fillContacts(person, randomPhone());
    }

    await enterCode(first);
    await expect(first.getByTestId('booked')).toBeVisible();

    await enterCode(second);
    await expect(second.getByRole('alert')).toContainText('Это время только что заняли');
    await expect(slot(second, '12:00')).toContainText('Мест нет');

    await slot(second, '13:00').click();
    await expect(second.getByTestId('me')).toContainText('Мария Кузнецова');
    await second.getByRole('button', { name: 'Записаться' }).click();
    await expect(second.getByTestId('booked')).toContainText('13:00–14:00');
});

test('клиент видит записи ко всем администраторам, администратор может отменить запись', async ({ page, browser }) => {
    const phone = randomPhone();
    const client = await newPerson(browser);
    const names = ['Первый бизнес', 'Второй бизнес'];

    for (const name of names) {
        const admin = await newPerson(browser);
        await register(admin, name);
        await client.goto(await publish(admin));
        await chooseDay(client);
        await slot(client, name === names[0] ? '10:00' : '15:00').click();

        if (name === names[0]) {
            await fillContacts(client, phone);
            await enterCode(client);
        } else {
            await client.getByRole('button', { name: 'Записаться' }).click();
        }

        await expect(client.getByTestId('booked')).toContainText(name);

        if (name === names[1]) {
            await admin.goto('/admin');
            await admin.getByRole('button', { name: /Отменить запись: Мария/ }).click();
            await admin.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }).click();
            await expect(admin.getByText('Предстоящих записей нет')).toBeVisible();
            await admin.getByRole('link', { name: 'Отменённые' }).click();
            await expect(admin.getByText('Отменили вы')).toBeVisible();
        }
    }

    // Тот же клиент с другого устройства.
    await login(page, phone);
    await expect(page.getByTestId('upcoming')).toContainText('Первый бизнес');
    await expect(page.getByTestId('dropped')).toContainText('Второй бизнес');
    await page.getByTestId('dropped').getByRole('link', { name: 'Выбрать другое время' }).click();
    await expect(page.getByRole('heading', { name: 'Второй бизнес' })).toBeVisible();
});

test('нерабочая дата закрывает день, несохранённые правки не теряются молча', async ({ page, browser }) => {
    await register(page);
    const link = await publish(page);

    const guest = await newPerson(browser);
    await guest.goto(link);
    const date = (await guest.locator('[data-date]:enabled').nth(1).getAttribute('data-date')) ?? '';

    await page.getByLabel('Нерабочая дата').fill(date);
    await page.getByRole('button', { name: 'Закрыть дату' }).click();

    page.once('dialog', (dialog) => dialog.dismiss());
    await page.getByRole('link', { name: 'Записи', exact: true }).click();
    await expect(page).toHaveURL(/schedule/);

    await page.getByRole('button', { name: 'Сохранить' }).click();
    await expect(page.getByText('Расписание сохранено.')).toBeVisible();

    await guest.reload();
    await expect(guest.locator(`[data-date="${date}"]`)).toBeDisabled();
});

test('ошибки объясняются рядом с полем', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Телефон').fill('+7 900');
    await page.getByRole('button', { name: 'Получить код' }).click();
    await expect(page.getByRole('alert')).toContainText('Проверьте номер');

    await page.getByLabel('Телефон').fill(randomPhone());
    await page.getByRole('button', { name: 'Получить код' }).click();
    // Две одинаковые ошибки подряд: поле каждый раз очищается и принимает новый код.
    for (const wrong of ['1234', '4321']) {
        await expect(page.getByLabel('Код из сообщения')).toBeFocused();
        await page.keyboard.type(wrong);
        await expect(page.getByRole('alert')).toContainText('Неверный код');
        await expect(page.getByLabel('Код из сообщения')).toHaveValue('');
    }
    await enterCode(page);
    await expect(page.getByRole('heading', { name: 'Записей пока нет' })).toBeVisible();

    await page.goto('/admin');
    await expect(page).toHaveURL(/login/);
    await page.goto('/c/no-such-calendar');
    await expect(page.getByRole('heading', { name: 'Страница не найдена' })).toBeVisible();
});

test('номер телефона приводится к одному виду при вводе', async ({ page }) => {
    await page.goto('/login');
    const phone = page.getByLabel('Телефон');

    for (const typed of ['89001234567', '9001234567', '+79001234567', '8 (900) 123-45-67']) {
        await phone.fill('');
        await phone.pressSequentially(typed);
        await expect(phone).toHaveValue('+7 900 123-45-67');
    }

    // Правка в середине не отбрасывает курсор.
    await phone.press('Home');
    for (let i = 0; i < 6; i++) await phone.press('ArrowRight');
    await phone.press('Backspace');
    await phone.pressSequentially('5');
    await expect(phone).toHaveValue('+7 905 123-45-67');

    await phone.fill('+4915112345678');
    await expect(phone).toHaveValue('+4915112345678');
});

test('страницы доступны и помещаются на экран @mobile', async ({ page }) => {
    for (const path of ['/', '/login', '/register', '/c/ritm-demo', '/c/unknown']) {
        await page.goto(path);
        await checkPage(page);
    }

    await page.goto('/c/ritm-demo');
    await chooseDay(page);
    await page.getByTestId('slots').locator('button:enabled').first().click();
    await checkPage(page);

    await login(page, test.info().project.name === 'mobile' ? '+79000000002' : '+79000000001');

    for (const path of ['/admin', '/admin/schedule', '/admin/webhook', '/admin/settings', '/my']) {
        await page.goto(path);
        await checkPage(page);
    }
});

test('сервис работает по обычному HTTP: например, с телефона по адресу ноутбука', async ({ playwright, baseURL }) => {
    // localhost браузер считает безопасным, а произвольный адрес без HTTPS — нет: там недоступны Web Crypto и буфер обмена.
    const browser = await playwright.chromium.launch({ args: ['--host-resolver-rules=MAP demo.test 127.0.0.1'], executablePath: process.env.PW_CHROMIUM || undefined });
    const page = await browser.newPage({ baseURL: baseURL?.replace('127.0.0.1', 'demo.test') });

    await register(page);
    await publish(page);
    await page.getByRole('button', { name: 'Скопировать' }).click();
    await expect(page.getByText('Скопировано')).toBeVisible();
    await page.getByRole('button', { name: 'Выйти' }).click();
    await expect(page.getByRole('link', { name: 'Создать календарь' })).toBeVisible();

    await browser.close();
});

test('кнопка «Назад» возвращает на шаг, а не закрывает календарь @mobile', async ({ page }) => {
    await page.goto('/');
    await page.goto('/c/lebedev-demo');
    await chooseDay(page);
    await page.getByTestId('slots').locator('button:enabled').first().click();
    await fillContacts(page, randomPhone());
    await expect(page.getByLabel('Код из сообщения')).toBeFocused();

    await page.goBack();
    await expect(page.getByLabel('Имя')).toHaveValue('Мария');
    await page.goBack();
    await expect(page.getByTestId('slots')).toBeVisible();
    await page.goForward();
    await expect(page.getByLabel('Фамилия')).toHaveValue('Кузнецова');

    // Кнопки на экране и в браузере ходят по одной истории.
    await page.getByRole('button', { name: 'Другое время' }).click();
    await expect(page.getByTestId('slots')).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(/\/$/);
});

test('забытая в поле дата сохраняется, правки не теряются по кнопке «Назад»', async ({ page }) => {
    await register(page);
    await publish(page);
    await page.getByRole('link', { name: 'Записи', exact: true }).click();
    await expect(page).toHaveURL(/\/admin$/);
    await page.getByRole('link', { name: 'Расписание' }).click();
    await expect(page).toHaveURL(/schedule/);

    await page.locator('[data-weekday="6"]').getByRole('switch').click({ force: true });
    page.once('dialog', (dialog) => dialog.dismiss());
    await page.goBack();
    await expect(page.locator('[data-weekday="6"]').getByRole('switch')).toBeChecked();
    await expect(page).toHaveURL(/schedule/);

    const date = new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10);
    await page.getByLabel('Нерабочая дата').fill(date);
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await expect(page.getByText('Расписание сохранено.')).toBeVisible();
    await page.reload();
    await expect(page.locator(`[data-closed="${date}"]`)).toBeVisible();
});

test('клиент из другого пояса видит своё время', async ({ browser }) => {
    const context = await browser.newContext({ timezoneId: 'Asia/Vladivostok' });
    const page = await context.newPage();
    await page.goto('/c/lebedev-demo');
    await expect(page.getByText('У вас на часах на 7 часов больше.')).toBeVisible();
    await chooseDay(page);
    await page.getByTestId('slots').getByRole('button', { name: '09:00' }).or(page.getByTestId('slots').locator('button:enabled')).first().click();
    await expect(page.getByText(/, у вас \d\d:00/)).toBeVisible();
});

test('длинные имена не ломают страницу @mobile', async ({ page }) => {
    const long = 'Ж'.repeat(60);
    await register(page, 'Щ'.repeat(80));
    await page.goto(await publish(page));
    await chooseDay(page);
    await slot(page, '10:00').click();
    await page.getByRole('button', { name: 'Изменить имя' }).click();
    await page.getByLabel('Имя').fill(long);
    await page.getByLabel('Фамилия').fill(long);
    await checkPage(page);
    await page.getByRole('button', { name: 'Записаться' }).click();
    await expect(page.getByTestId('booked')).toBeVisible();
    await checkPage(page);

    for (const path of ['/my', '/admin', '/admin/webhook']) {
        await page.goto(path);
        await checkPage(page);
    }
});

test('вход с новым номером превращается в регистрацию без второго кода', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Телефон').fill(randomPhone());
    await page.getByRole('button', { name: 'Получить код' }).click();
    await expect(page.getByLabel('Код из сообщения')).toBeVisible();
    await expect(page.getByText('0000')).toHaveCount(0);
    await enterCode(page);

    await expect(page.getByRole('heading', { name: 'Записей пока нет' })).toBeVisible();
    await checkPage(page);
    await page.getByRole('button', { name: 'Создать календарь' }).click();
    await page.getByLabel('Имя').fill('Анна');
    await page.getByRole('button', { name: 'Создать календарь' }).click();
    await expect(page.getByRole('heading', { name: 'Когда вы принимаете клиентов?' })).toBeVisible();
});

test('аккаунт можно удалить из настроек', async ({ page }) => {
    for (const url of ['/privacy', '/help/client', '/help/admin']) {
        await page.goto(url);
        await checkPage(page);
    }
    await register(page);
    await page.getByRole('button', { name: 'Сохранить и получить ссылку' }).click();
    await page.getByRole('link', { name: 'Настройки' }).click();
    await page.getByRole('button', { name: 'Удалить аккаунт' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Удалить' }).click();
    await expect(page.getByText('Аккаунт и данные удалены.')).toBeVisible();
    await page.goto('/admin');
    await expect(page).toHaveURL(/login/);
});

test('без связи человек узнаёт, что действие не выполнено', async ({ page, context }) => {
    await page.goto('/c/lebedev-demo');
    await chooseDay(page);
    await page.getByTestId('slots').locator('button:enabled').last().click();
    await fillContacts(page, randomPhone());
    await enterCode(page);
    await page.getByRole('link', { name: 'Мои записи' }).last().click();

    await page.getByRole('button', { name: 'Отменить' }).click();
    await context.setOffline(true);
    await page.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }).click();
    await expect(page.getByText('Нет связи. Действие не выполнено')).toBeAttached();
    await expect(page.getByRole('dialog')).toBeVisible();

    await context.setOffline(false);
    await page.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }).click();
    await expect(page.getByText('Предстоящих записей нет')).toBeVisible();
});

test('«Назад» при входе возвращает к номеру, а после записи показывает свежий календарь', async ({ page }) => {
    const phone = randomPhone();
    await page.goto('/');
    await page.goto('/login');
    await page.getByLabel('Телефон').fill(phone);
    await page.getByRole('button', { name: 'Получить код' }).click();
    await expect(page.getByLabel('Код из сообщения')).toBeVisible();
    await page.goBack();
    await expect.poll(async () => (await page.getByLabel('Телефон').inputValue()).replace(/\D/g, '')).toBe(phone.replace(/\D/g, ''));

    await page.goto('/c/lebedev-demo');
    await chooseDay(page);
    await page.getByTestId('slots').locator('button:enabled').last().click();
    await fillContacts(page, phone);
    await enterCode(page);
    await expect(page.getByTestId('booked')).toBeVisible();
    await page.goBack();
    await expect(page.getByTestId('mine')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Войти' })).toHaveCount(0);
});
