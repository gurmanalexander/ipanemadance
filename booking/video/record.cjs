/**
 * Записывает обучающее видео: проходит сценарий в настоящем приложении и сохраняет кадры.
 * Реплики заранее озвучены (audio/<id>.wav), поэтому действия идут в темпе голоса.
 *
 *   node record.cjs <адрес приложения> <рабочая папка>
 */
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const [, , baseUrl, work] = process.argv;
const narration = JSON.parse(fs.readFileSync(path.join(__dirname, 'narration.json'), 'utf8'));
const frames = path.join(work, 'frames');
fs.rmSync(frames, { recursive: true, force: true });
fs.mkdirSync(frames, { recursive: true });

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const duration = (id) => Number(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', path.join(work, 'audio', `${id}.wav`)]).toString()) * 1000;

const timeline = { frames: [], segments: [] };
let clock = 0; // монтажное время: паузы на подготовку сцен в него не входят
let active = null;

const cursorScript = () => {
    const mount = () => {
        if (document.getElementById('demo-cursor')) return;
        const cursor = document.createElement('div');
        cursor.id = 'demo-cursor';
        cursor.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24"><path d="M5 3l14 8-6.2 1.6L9.6 18.5z" fill="#16181d" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>';
        cursor.style.cssText = 'position:fixed;left:0;top:0;z-index:2147483647;pointer-events:none;transform:translate(-100px,-100px)';
        // <dialog> рисуется поверх всего, поэтому и курсор переносим в верхний слой.
        cursor.popover = 'manual';
        Object.assign(cursor.style, { margin: 0, padding: 0, border: 0, background: 'none', overflow: 'visible' });
        document.documentElement.append(cursor);
        cursor.showPopover();
        const [x, y] = (sessionStorage.demoCursor || '-100,-100').split(',');
        cursor.style.transform = `translate(${x}px,${y}px)`;
        addEventListener('mousemove', (event) => {
            sessionStorage.demoCursor = `${event.clientX},${event.clientY}`;
            cursor.style.transform = `translate(${event.clientX - 5}px,${event.clientY - 3}px)`;
        }, true);
        addEventListener('mousedown', () => {
            cursor.hidePopover();
            cursor.showPopover();
            const ring = document.createElement('i');
            ring.style.cssText = 'position:absolute;left:-13px;top:-13px;width:36px;height:36px;border-radius:50%;background:#0b7a58';
            cursor.prepend(ring);
            ring.animate([{ opacity: 0.45, transform: 'scale(.3)' }, { opacity: 0, transform: 'scale(1.4)' }], 500).onfinish = () => ring.remove();
        }, true);
    };
    document.readyState === 'loading' ? addEventListener('DOMContentLoaded', mount) : mount();
};

/** Сцена — вкладка, с которой снимаются кадры. */
async function scene(browser, name, viewport, state) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: 1.5, locale: 'ru-RU', timezoneId: 'Europe/Moscow', storageState: state });
    await context.addInitScript(cursorScript);
    const page = await context.newPage();
    const session = await context.newCDPSession(page);
    let mouse = { x: viewport.width / 2, y: viewport.height * 0.6 };
    let last = null;

    session.on('Page.screencastFrame', async ({ data, sessionId }) => {
        session.send('Page.screencastFrameAck', { sessionId }).catch(() => {});
        last = data;
        if (active?.name === name) save(data);
    });
    await session.send('Page.startScreencast', { format: 'jpeg', quality: 95, maxWidth: 1920, maxHeight: 1920 });

    function save(data) {
        const file = `${String(timeline.frames.length).padStart(6, '0')}.jpg`;
        fs.writeFileSync(path.join(frames, file), Buffer.from(data, 'base64'));
        timeline.frames.push({ file, at: now(), scene: name });
    }

    const api = {
        name,
        page,
        async start() {
            await sleep(300);
            active = { name, since: Date.now() };
            // Первый кадр новой сцены: без него до первого изменения осталась бы предыдущая.
            save((await page.screenshot({ type: 'jpeg', quality: 95 })).toString('base64'));
        },
        stop() {
            clock = now();
            active = null;
        },
        async moveTo(locator) {
            await locator.scrollIntoViewIfNeeded();
            let box = await locator.boundingBox();
            const hidden = box.y < 70 || box.y + box.height > viewport.height - 90;
            if (hidden) {
                await locator.evaluate((element) => element.scrollIntoView({ block: 'center', behavior: 'smooth' }));
                // Ждём, пока плавная прокрутка остановится.
                for (let previous = null; previous !== box.y; ) {
                    previous = box.y;
                    await sleep(180);
                    box = await locator.boundingBox();
                }
            }
            const target = { x: box.x + Math.min(box.width / 2, 160), y: box.y + box.height / 2 };
            const steps = 24;
            for (let i = 1; i <= steps; i++) {
                const t = i / steps;
                const ease = t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2;
                await page.mouse.move(mouse.x + (target.x - mouse.x) * ease, mouse.y + (target.y - mouse.y) * ease);
                await sleep(16);
            }
            mouse = target;
            await sleep(120);
        },
        async click(locator) {
            await api.moveTo(locator);
            await page.mouse.down();
            await sleep(60);
            await page.mouse.up();
            await sleep(350);
        },
        async type(locator, text, delay = 45) {
            await api.click(locator);
            await page.keyboard.type(text, { delay });
            await sleep(150);
        },
        async select(locator, value) {
            await api.moveTo(locator);
            await locator.selectOption(value);
            await sleep(400);
        },
        async scrollTo(locator) {
            await locator.evaluate((element) => element.scrollIntoView({ block: 'center', behavior: 'smooth' }));
            await sleep(800);
        },
        last: () => last,
    };

    return api;
}

const now = () => clock + (active ? Date.now() - active.since : 0);

/** Реплика и действия идут одновременно. Следующая реплика начнётся, когда закончится и то и другое. */
async function say(id, actions = async () => {}, tail = 350) {
    const { text, chapter } = narration.find((item) => item.id === id);
    const length = duration(id);
    const start = now();
    timeline.segments.push({ id, text, chapter, start, length });
    await Promise.all([sleep(length), actions()]);
    await sleep(tail);
    timeline.segments.at(-1).end = now();
    console.log(`${(start / 1000).toFixed(1)}s ${id} (${(length / 1000).toFixed(1)}s)`);
}

(async () => {
    const browser = await chromium.launch({
        // Масштаб нужен и здесь: без него кадры снимаются в половинном размере. Язык — для поля даты.
        args: ['--host-resolver-rules=MAP okoshko.test 127.0.0.1', '--force-device-scale-factor=1.5', '--lang=ru-RU'],
        env: { ...process.env, LANGUAGE: 'ru', LANG: 'ru_RU.UTF-8' },
    });
    const desktop = { width: 1280, height: 640 };
    const phone = { width: 390, height: 640 };

    const card = await scene(browser, 'card', desktop);
    const cardHtml = (title, text) => `<body style="margin:0;height:100vh;display:grid;place-content:center;text-align:center;background:#f6f7f9;color:#16181d;font-family:'Onest Variable'">
        <svg style="margin:auto" width="84" viewBox="0 0 24 24"><rect x="2" y="2" width="9" height="9" rx="2.5"/><rect x="13" y="2" width="9" height="9" rx="2.5" fill="#0b7a58"/><rect x="2" y="13" width="9" height="9" rx="2.5"/><rect x="13" y="13" width="9" height="9" rx="2.5"/></svg>
        <h1 style="font-size:60px;font-weight:600;letter-spacing:-.02em;margin:26px 0 6px">${title}</h1><p style="font-size:25px;color:#5b6270;margin:0">${text}</p></body>`;
    const showCard = async (title, text) => {
        await card.page.goto(baseUrl);
        await card.page.evaluate((html) => { document.querySelector('#demo-cursor')?.remove(); document.body.outerHTML = html; }, cardHtml(title, text));
    };

    await showCard('Окошко', 'Онлайн-запись клиентов');
    await card.start();
    await say('intro');
    card.stop();

    // --- Администратор ---
    const admin = await scene(browser, 'admin', desktop);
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
        await admin.type(a.getByLabel('Фамилия'), 'Соколова');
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

    // --- Клиент с телефона ---
    const client = await scene(browser, 'client', phone);
    const c = client.page;
    await c.goto(link);
    await client.start();
    await say('client', async () => {
        await sleep(3500);
        await client.moveTo(c.locator('[data-date]:enabled').nth(1));
    });
    await say('pick', async () => {
        await client.click(c.locator('[data-date]:enabled').nth(1));
        await client.scrollTo(c.getByTestId('slots'));
        await sleep(1200);
        await client.click(c.getByTestId('slots').getByRole('button', { name: '18:00' }));
    });
    await say('contacts', async () => {
        await client.type(c.getByLabel('Имя'), 'Мария');
        await client.type(c.getByLabel('Фамилия'), 'Кузнецова');
        await client.type(c.getByLabel('Телефон'), '9000000022');
        await client.click(c.getByRole('button', { name: 'Получить код' }));
    });
    await say('booked', async () => {
        await client.type(c.getByLabel('Код из сообщения'), '0000', 200);
        await c.getByTestId('booked').waitFor();
    });
    client.stop();

    // --- Администратор видит запись ---
    await a.goto(`${baseUrl}/admin`);
    await admin.start();
    await say('admin', async () => {
        await sleep(1200);
        await admin.moveTo(a.getByText('Мария Кузнецова'));
        await sleep(1500);
        await admin.moveTo(a.getByText('Группа, 1 из 8'));
        await sleep(1200);
        await admin.moveTo(a.getByRole('button', { name: /Отменить запись/ }));
    });
    await say('webhook', async () => {
        await admin.click(a.getByRole('link', { name: 'Интеграция' }));
        await a.getByText('Подпись верна, событие принято').waitFor({ timeout: 15000 });
        await sleep(2500);
        await admin.moveTo(a.getByText('Подпись верна, событие принято'));
    });
    await say('payload', async () => {
        await admin.click(a.getByRole('button', { name: 'Что отправлено' }));
        await admin.scrollTo(a.getByLabel('Данные события'));
        await sleep(3000);
    });
    await say('custom', async () => {
        await admin.click(a.getByText('Своя система'));
        await admin.moveTo(a.getByLabel('Адрес', { exact: true }));
    });
    await admin.page.getByText('Тестовая система').click();
    admin.stop();

    // --- Клиент отменяет ---
    await client.start();
    await say('cabinet', async () => {
        await sleep(600);
        await client.click(c.getByRole('link', { name: 'Мои записи' }).last());
        await c.getByTestId('upcoming').waitFor();
    });
    await say('cancel', async () => {
        await client.click(c.getByRole('button', { name: 'Отменить' }).first());
        await client.click(c.getByRole('dialog').getByRole('button', { name: 'Отменить запись' }));
        await c.getByText('Предстоящих записей нет').waitFor();
    }, 1200);
    client.stop();

    await a.goto(`${baseUrl}/admin?tab=cancelled`);
    await admin.start();
    await say('freed', async () => {
        await sleep(1500);
        await admin.click(a.getByRole('link', { name: 'Интеграция' }));
        await a.getByText('Отмена записи').waitFor({ timeout: 15000 });
        await admin.moveTo(a.getByText('Отмена записи'));
    });
    admin.stop();

    await showCard('Окошко', 'Настроили, отправили ссылку — клиенты записываются сами');
    await card.start();
    await say('outro', undefined, 1200);
    card.stop();

    timeline.total = clock;
    fs.writeFileSync(path.join(work, 'timeline.json'), JSON.stringify(timeline, null, 1));
    console.log(`Кадров: ${timeline.frames.length}, длительность ${(clock / 1000).toFixed(1)} с`);
    await browser.close();
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
