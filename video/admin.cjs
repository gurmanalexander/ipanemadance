/** Видео для администратора: регистрация, расписание, записи, внешняя система. */
const { run, say, sleep, offstage, desktop, baseUrl } = require('./stage.cjs');

run({ intro: ['Окошко', 'Для администратора'], outro: ['Окошко', 'Настроили один раз — клиенты записываются сами'] }, async ({ browser, scene }) => {
    // --- Администратор ---
    const admin = await scene('admin', desktop);
    const a = admin.page;
    await a.goto(baseUrl);
    await admin.start();
    await say('home', async () => {
        await sleep(600);
        await admin.click(a.getByRole('link', { name: 'Создать календарь' }));
        await a.getByLabel('Имя').waitFor();
    });
    await say('register', async () => {
        await admin.type(a.getByLabel('Имя'), 'Вера');
        await admin.type(a.getByLabel('Телефон'), '9000000021');
        await admin.type(a.getByLabel('Название бизнеса'), 'Йога на крыше');
        await admin.click(a.getByRole('button', { name: 'Получить код' }));
    });
    await say('code', async () => {
        await sleep(1800);
        await admin.type(a.getByLabel('Код из сообщения'), '0000', 220);
        await a.getByRole('heading', { name: 'Когда вы принимаете клиентов?' }).waitFor();
    });

    const monday = a.locator('[data-weekday="1"]');
    const interval = (index) => monday.getByRole('group', { name: /интервал/ }).nth(index);
    await say('week', async () => {
        await sleep(1500);
        await admin.scrollTo(a.locator('[data-weekday="5"]'));
        await sleep(1200);
        await admin.scrollTo(monday);
    });
    await say('hours', async () => {
        await sleep(600);
        await admin.select(interval(0).getByLabel('Конец'), '13:00');
        await admin.moveTo(monday.getByTestId('times'));
    });
    await say('group', async () => {
        await admin.click(monday.getByRole('button', { name: 'Добавить интервал' }));
        await admin.select(interval(1).getByLabel('Начало'), '18:00');
        await admin.select(interval(1).getByLabel('Конец'), '20:00');
        await admin.click(interval(1).getByText('Группа'));
        await admin.click(interval(1).getByLabel('Максимум участников'));
        await a.keyboard.press('ControlOrMeta+a');
        await a.keyboard.type('8', { delay: 80 });
    });
    await say('copy', async () => {
        await admin.click(monday.getByRole('button', { name: 'Так же во все рабочие дни' }));
        await admin.scrollTo(a.locator('[data-weekday="3"]'));
        await sleep(700);
    });
    // Закрываем дату через две недели: она не мешает дальнейшему сценарию.
    const holiday = new Date(Date.now() + 14 * 864e5).toISOString().slice(0, 10);
    await say('holiday', async () => {
        const field = a.getByLabel('Нерабочая дата');
        await admin.moveTo(field);
        await field.fill(holiday);
        await sleep(500);
        await admin.click(a.getByRole('button', { name: 'Закрыть дату' }));
    });
    await say('publish', async () => {
        await admin.click(a.getByRole('button', { name: 'Сохранить и получить ссылку' }));
        await a.getByTestId('published').waitFor();
        await sleep(900);
        await admin.click(a.getByTestId('published').getByRole('button', { name: 'Скопировать' }));
    });
    const link = await a.getByTestId('published').getByTestId('public-link').getAttribute('href');
    admin.stop();

    // Клиенты записываются за кадром.
    const people = await Promise.all([1, 2].map(async () => (await browser.newContext({ timezoneId: 'Europe/Moscow' })).newPage()));
    await offstage.book(people[0], link, { day: 1, time: '18:00', name: 'Мария', phoneNumber: '9000000022' });
    await offstage.book(people[1], link, { day: 1, time: '18:00', name: 'Денис', phoneNumber: '9000000023' });

    await a.goto(`${baseUrl}/admin`);
    await admin.start();
    await say('records', async () => {
        await sleep(2600);
        await admin.moveTo(a.getByText('Мария', { exact: true }));
        await sleep(1200);
        await admin.moveTo(a.getByText('Группа, 2 из 8'));
    });
    await say('manage', async () => {
        await sleep(300);
        await admin.moveTo(a.locator('a[href^="tel:"]').first());
        await sleep(900);
        await admin.moveTo(a.getByRole('button', { name: /Отменить запись/ }).first());
        await sleep(1600);
        await admin.moveTo(a.getByRole('link', { name: 'Отменённые' }));
    });
    await say('webhook', async () => {
        await admin.click(a.getByRole('link', { name: 'Интеграция' }));
        await a.getByText('Подпись верна, событие принято').first().waitFor({ timeout: 15000 });
        await sleep(2500);
        await admin.moveTo(a.getByText('Подпись верна, событие принято').first());
    });
    await say('payload', async () => {
        await admin.click(a.getByRole('button', { name: 'Что отправлено' }).last());
        await admin.scrollTo(a.getByLabel('Данные события'));
        await sleep(3000);
    });
    admin.stop();

    await people[0].goto(`${baseUrl}/my`);
    await people[0].getByRole('button', { name: 'Отменить' }).click();
    await people[0].getByRole('dialog').getByRole('button', { name: 'Отменить запись' }).click();
    await people[0].getByText('Предстоящих записей нет').waitFor();
    await a.reload();
    await a.getByText('Отмена клиентом').waitFor();
    await a.getByTestId('journal').getByText('Подпись верна, событие принято').nth(2).waitFor({ timeout: 15000 });

    await admin.start();
    await say('cancelled', async () => {
        await sleep(500);
        await admin.moveTo(a.getByText('Отмена клиентом'));
        await sleep(1200);
        await admin.click(a.getByRole('button', { name: 'Что отправлено' }).first());
        await admin.scrollTo(a.getByLabel('Данные события'));
    });
    await say('custom', async () => {
        await admin.click(a.getByText('Своя система'));
        await admin.type(a.getByLabel('Адрес', { exact: true }), 'https://crm.example.ru/webhook', 30);
    });
    await say('help', async () => {
        await admin.click(a.getByText('Тестовая система'));
        await admin.click(a.getByRole('link', { name: 'Помощь' }));
        await a.getByRole('heading', { name: 'Помощь' }).waitFor();
        await sleep(700);
        await admin.click(a.locator('summary').first());
    });
    admin.stop();
});
