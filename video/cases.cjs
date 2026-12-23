/** Видео об исключениях: ошибки в форме, занятые места, отмены, сбои внешней системы. */
const http = require('node:http');
const { run, say, sleep, offstage, desktop, phone, baseUrl } = require('./stage.cjs');

/** Внешняя система, которую можно «сломать»: стоит между очередью и встроенным приёмником. */
const receiver = { isBroken: false };
const [, , , address, , port] = process.argv;
const server = http.createServer((request, response) => {
    if (receiver.isBroken) {
        request.resume();
        response.writeHead(503).end();

        return;
    }
    request.pipe(
        http.request({ host: address, port: 80, path: request.url, method: request.method, headers: request.headers }, (answer) => {
            response.writeHead(answer.statusCode, answer.headers);
            answer.pipe(response);
        }),
    );
});

run({ intro: ['Окошко', 'Когда всё идёт не по плану'], outro: ['Окошко', 'Понятно, что случилось и что делать дальше'] }, async ({ browser, scene }) => {
    server.listen(Number(port), '127.0.0.1').unref();
    const context = async () => (await browser.newContext({ timezoneId: 'Europe/Moscow' })).newPage();

    // --- Вход и регистрация ---
    const admin = await scene('admin', desktop);
    const a = admin.page;
    await a.goto(`${baseUrl}/login`);
    await admin.start();
    await say('phone', async () => {
        await admin.type(a.getByLabel('Телефон'), '900000');
        await admin.click(a.getByRole('button', { name: 'Получить код' }));
        await sleep(1700);
        await admin.click(a.getByLabel('Телефон'));
        await a.keyboard.press('End');
        await a.keyboard.type('0021', { delay: 90 });
        await sleep(500);
        await admin.click(a.getByRole('button', { name: 'Получить код' }));
        await a.getByLabel('Код из сообщения').waitFor();
    });
    const wrong = async (code, pause) => {
        await a.keyboard.type(code, { delay: 70 });
        await a.waitForResponse((response) => response.request().method() === 'POST' || response.url().includes('/login'));
        await sleep(pause);
    };
    await say('wrong', async () => {
        await admin.moveTo(a.getByLabel('Код из сообщения'));
        await wrong('1234', 1200);
    });
    await say('burnt', async () => {
        for (const code of ['1111', '2222', '3333', '4444', '5555']) {
            await wrong(code, 350);
        }
        await a.getByText('Код больше не действует').waitFor();
        await sleep(1200);
        await admin.click(a.getByRole('button', { name: 'Отправить код ещё раз' }));
        await sleep(600);
    });
    await say('unknown', async () => {
        await sleep(500);
        await a.keyboard.type('0000', { delay: 150 });
        await a.getByRole('heading', { name: 'Записей пока нет' }).waitFor();
        await sleep(3200);
        await admin.click(a.getByRole('button', { name: 'Создать календарь' }));
        await admin.type(a.getByLabel('Имя'), 'Анна');
        await admin.type(a.getByLabel('Название бизнеса'), 'Студия танца');
        await admin.click(a.getByRole('button', { name: 'Создать календарь' }));
        await a.getByRole('heading', { name: 'Когда вы принимаете клиентов?' }).waitFor();
    });

    const monday = a.locator('[data-weekday="1"]');
    const interval = (index) => monday.getByRole('group', { name: /интервал/ }).nth(index);
    await say('overlap', async () => {
        await admin.click(monday.getByRole('button', { name: 'Добавить интервал' }));
        await admin.select(interval(1).getByLabel('Начало'), '16:00');
        await admin.moveTo(monday.getByText(/пересека/i).first());
        await sleep(1200);
    });
    admin.stop();

    // Студия работает: утром индивидуально, вечером группа на двоих.
    await a.reload();
    await offstage.week(a, { until: '13:00', places: '2' });
    const link = await offstage.publish(a);

    // --- Запись ---
    const petr = await scene('petr', phone, { label: 'Телефон<br>Петра' });
    const maria = await scene('maria', phone, { label: 'Телефон<br>Марии' });
    const m = maria.page;
    const times = m.getByTestId('slots');
    await offstage.book(m, link, { day: 1, time: '10:00', name: 'Мария', phoneNumber: '9000000022', finish: false });
    await offstage.book(petr.page, link, { day: 1, time: '10:00', name: 'Пётр', phoneNumber: '9000000023', finish: false });
    const group = [await context(), await context()];
    await offstage.book(group[0], link, { day: 1, time: '18:00', name: 'Ольга', phoneNumber: '9000000025' });
    await offstage.book(group[1], link, { day: 1, time: '18:00', name: 'Денис', phoneNumber: '9000000026' });

    await petr.start();
    await say('race', async () => {
        await sleep(3800);
        await petr.type(petr.page.getByLabel('Код из сообщения'), '0000', 200);
        await petr.page.getByTestId('booked').waitFor();
        await sleep(700);
    });
    petr.stop();
    await maria.start();
    await say('race2', async () => {
        await maria.type(m.getByLabel('Код из сообщения'), '0000', 120);
        await m.getByText('Это время только что заняли').waitFor();
        await sleep(1800);
        await maria.click(times.getByRole('button', { name: '11:00' }));
        await sleep(600);
        await maria.click(m.getByRole('button', { name: 'Записаться' }));
        await m.getByTestId('booked').waitFor();
        await sleep(600);
    });
    maria.stop();

    await m.goto(link);
    await m.locator('[data-date]:enabled').nth(1).click();
    await maria.start();
    await say('full', async () => {
        await maria.moveTo(times.getByRole('button', { name: '18:00' }));
    });
    await say('twice', async () => {
        await maria.moveTo(times.getByRole('button', { name: '11:00' }));
    });
    await say('back', async () => {
        await maria.click(times.getByRole('button', { name: '12:00' }));
        await sleep(1300);
        await m.goBack();
        await sleep(1000);
    });
    maria.stop();

    const far = await scene('far', phone, { label: 'Телефон<br>во Владивостоке', timezoneId: 'Asia/Vladivostok' });
    const f = far.page;
    await f.goto(link);
    await far.start();
    await say('zone', async () => {
        await sleep(900);
        await far.click(f.locator('[data-date]:enabled').nth(1));
        await far.click(f.getByTestId('slots').getByRole('button', { name: '12:00' }));
        await sleep(800);
    });
    far.stop();
    await f.goto(`${link}x`);
    await far.start();
    await say('broken');
    far.stop();

    // --- Перемены у администратора ---
    const day = await m.locator('[data-date]:enabled').nth(1).getAttribute('data-date');
    await a.goto(`${baseUrl}/admin/schedule`);
    await a.getByLabel('Нерабочая дата').scrollIntoViewIfNeeded();
    await admin.start();
    await say('moved', async () => {
        await admin.moveTo(a.getByLabel('Нерабочая дата'));
        await a.getByLabel('Нерабочая дата').fill(day);
        await admin.click(a.getByRole('button', { name: 'Закрыть дату' }));
        await admin.click(a.getByRole('button', { name: 'Сохранить', exact: true }));
        await a.getByText(/вне расписания/i).first().waitFor();
        await sleep(1500);
        await admin.click(a.getByRole('link', { name: 'Записи', exact: true }));
        await admin.moveTo(a.getByText('Вне текущего расписания').first());
        await sleep(600);
    });
    await say('drop', async () => {
        await admin.click(a.getByRole('button', { name: /Отменить запись.*Мария/ }));
        await admin.moveTo(a.getByRole('dialog').locator('a[href^="tel:"]'));
        await sleep(2200);
        await admin.click(a.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }));
        await sleep(900);
    });
    admin.stop();
    await m.goto(`${baseUrl}/my`);
    await maria.start();
    await say('dropped', async () => {
        await sleep(1800);
        await maria.click(m.getByRole('link', { name: 'Выбрать другое время' }));
        await m.locator('[data-date]').first().waitFor();
    });
    maria.stop();

    // --- Внешняя система ---
    await sleep(1500);
    receiver.isBroken = true;
    await m.locator('[data-date]:enabled').nth(1).click();
    await times.getByRole('button', { name: '12:00' }).click();
    await m.getByRole('button', { name: 'Записаться' }).click();
    await m.getByTestId('booked').waitFor();
    await a.goto(`${baseUrl}/admin`);
    await admin.start();
    await say('down', async () => {
        await sleep(1500);
        await admin.moveTo(a.getByText('Мария', { exact: true }).first());
        await sleep(1000);
        await admin.click(a.getByRole('link', { name: 'Интеграция' }));
        await a.getByText(/Повторим/).first().waitFor({ timeout: 10000 });
        await admin.moveTo(a.getByText(/Повторим/).first());
        await sleep(600);
    });
    receiver.isBroken = false;
    await say('up', async () => {
        await sleep(1500);
        await admin.click(a.getByRole('button', { name: 'Отправить сейчас' }));
        await a.getByRole('button', { name: 'Отправить сейчас' }).waitFor({ state: 'detached', timeout: 10000 });
        await admin.moveTo(a.getByTestId('journal').getByText('Подпись верна, событие принято').first());
    });
    await say('guard', async () => {
        await admin.click(a.getByText('Своя система'));
        await admin.type(a.getByLabel('Адрес', { exact: true }), 'https://192.168.0.10/hook', 35);
        await admin.click(a.getByRole('button', { name: 'Сохранить' }));
        await sleep(1500);
    });
    admin.stop();
});
