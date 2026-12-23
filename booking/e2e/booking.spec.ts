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
    await expect(journal).toContainText('Отмена записи');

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
    await expect(second.getByRole('alert')).toContainText('Последнее место только что заняли');
    await expect(slot(second, '12:00')).toContainText('Мест нет');

    await slot(second, '13:00').click();
    await expect(second.getByLabel('Имя')).toHaveValue('Мария');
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
    await expect(page.getByTestId('history')).toContainText('Второй бизнес');
    await expect(page.getByTestId('history')).toContainText('Отменил администратор');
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
    await enterCode(page, '1234');
    await expect(page.getByRole('alert')).toContainText('Неверный код');
    await enterCode(page);
    await expect(page.getByRole('alert')).toContainText('ещё нет аккаунта');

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
