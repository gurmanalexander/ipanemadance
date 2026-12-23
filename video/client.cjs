/** Видео для клиента: запись к двум администраторам, кабинет, отмена. */
const { run, say, sleep, offstage, phone, baseUrl } = require('./stage.cjs');

run({ intro: ['Окошко', 'Для клиента'], outro: ['Окошко', 'Открыли ссылку, выбрали время, записались'] }, async ({ browser, scene }) => {
    const yoga = await offstage.calendar(browser, {
        name: 'Вера',
        phoneNumber: '9000000021',
        business: 'Йога на крыше',
        setUp: (page) => offstage.week(page, { until: '13:00', places: '8' }),
    });
    const vocal = await offstage.calendar(browser, { name: 'Илья', phoneNumber: '9000000024', business: 'Уроки вокала' });

    const client = await scene('client', phone);
    const c = client.page;
    const times = c.getByTestId('slots');
    await c.goto(yoga.link);
    await client.start();
    await say('open', async () => {
        await sleep(3500);
        await client.moveTo(c.locator('[data-date]:enabled').nth(1));
    });
    await say('pick', async () => {
        await client.click(c.locator('[data-date]:enabled').nth(1));
        await client.scrollTo(times);
        await sleep(1200);
        await client.click(times.getByRole('button', { name: '18:00' }));
    });
    await say('contacts', async () => {
        await client.type(c.getByLabel('Имя'), 'Мария');
        await client.type(c.getByLabel('Телефон'), '9000000022');
        await client.click(c.getByRole('button', { name: 'Получить код' }));
    });
    await say('booked', async () => {
        await client.type(c.getByLabel('Код из сообщения'), '0000', 200);
        await c.getByTestId('booked').waitFor();
    });
    client.stop();

    await c.goto(vocal.link);
    await client.start();
    await say('second', async () => {
        await sleep(1500);
        await client.click(c.locator('[data-date]:enabled').nth(2));
    });
    await say('onetap', async () => {
        await client.click(times.getByRole('button', { name: '12:00' }));
        await sleep(1500);
        await client.click(c.getByRole('button', { name: 'Записаться' }));
        await c.getByTestId('booked').waitFor();
    });
    await say('cabinet', async () => {
        await client.click(c.getByRole('link', { name: 'Мои записи' }).last());
        await c.getByTestId('upcoming').waitFor();
        await sleep(500);
        await client.moveTo(c.getByTestId('upcoming').getByText('Уроки вокала'));
    });
    await say('again', async () => {
        await client.moveTo(c.getByTestId('places').getByRole('link', { name: 'Йога на крыше' }));
    });
    await say('cancel', async () => {
        await client.click(c.getByRole('button', { name: 'Отменить' }).first());
        await sleep(700);
        await client.click(c.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }));
        await c.getByTestId('history').waitFor();
        await sleep(500);
    });
    await say('freed', async () => {
        await client.click(c.getByTestId('places').getByRole('link', { name: 'Йога на крыше' }));
        await client.click(c.locator('[data-date]:enabled').nth(1));
        await client.moveTo(times.getByRole('button', { name: '18:00' }));
    });
    client.stop();

    const other = await scene('other', phone, { label: 'Другой<br>телефон' });
    const o = other.page;
    await o.goto(baseUrl);
    await other.start();
    await say('login', async () => {
        await sleep(2200);
        await other.click(o.getByRole('link', { name: 'Войти' }).first());
        await other.type(o.getByLabel('Телефон'), '9000000022', 35);
        await other.click(o.getByRole('button', { name: 'Получить код' }));
        await other.type(o.getByLabel('Код из сообщения'), '0000', 160);
        await o.getByTestId('upcoming').waitFor();
        await sleep(900);
    });
    other.stop();
});
