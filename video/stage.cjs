/**
 * Съёмка видео: открывает настоящее приложение, двигает курсор и сохраняет кадры.
 * Реплики заранее озвучены (audio/<id>.wav), поэтому действия идут в темпе голоса.
 *
 *   node admin.cjs <адрес приложения> <его IP> <рабочая папка>
 */
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const [, script, baseUrl, address, work] = process.argv;
const name = path.basename(script, '.cjs');
const narration = JSON.parse(fs.readFileSync(path.join(__dirname, 'narration', `${name}.json`), 'utf8'));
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
async function scene(browser, name, viewport, { label = 'Телефон<br>клиента', ...options } = {}) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: 1.5, locale: 'ru-RU', timezoneId: 'Europe/Moscow', ...options });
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
        timeline.frames.push({ file, at: now(), scene: name, phone: viewport.width < 600 ? label : null });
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

const desktop = { width: 1280, height: 640 };
const phone = { width: 390, height: 640 };

/** Проводит съёмку: заставка, сценарий, концовка. */
async function shoot({ intro, outro }, scenario) {
    const browser = await chromium.launch({
        // Масштаб нужен и здесь: без него кадры снимаются в половинном размере. Язык — для поля даты.
        args: [`--host-resolver-rules=MAP okoshko.test ${address}`, '--force-device-scale-factor=1.5', '--lang=ru-RU'],
        env: { ...process.env, LANGUAGE: 'ru', LANG: 'ru_RU.UTF-8' },
    });
    const card = await scene(browser, 'card', desktop);
    const showCard = async (title, text) => {
        await card.page.goto(baseUrl);
        await card.page.evaluate((html) => {
            document.querySelector('#demo-cursor')?.remove();
            document.body.outerHTML = html;
        }, `<body style="margin:0;height:100vh;display:grid;place-content:center;text-align:center;background:#f6f7f9;color:#16181d;font-family:'Onest Variable'">
            <svg style="margin:auto" width="84" viewBox="0 0 24 24"><rect x="2" y="2" width="9" height="9" rx="2.5"/><rect x="13" y="2" width="9" height="9" rx="2.5" fill="#0b7a58"/><rect x="2" y="13" width="9" height="9" rx="2.5"/><rect x="13" y="13" width="9" height="9" rx="2.5"/></svg>
            <h1 style="font-size:60px;font-weight:600;letter-spacing:-.02em;margin:26px 0 6px">${title}</h1><p style="font-size:25px;color:#5b6270;margin:0">${text}</p></body>`);
        await card.start();
    };

    try {
        await showCard(...intro);
        await say('intro');
        card.stop();

        await scenario({ browser, scene: (...args) => scene(browser, ...args) });

        await showCard(...outro);
        await say('outro', undefined, 1200);
        card.stop();
    } finally {
        await browser.close();
    }

    timeline.total = clock;
    fs.writeFileSync(path.join(work, 'timeline.json'), JSON.stringify(timeline, null, 1));
    console.log(`Кадров: ${timeline.frames.length}, длительность ${(clock / 1000).toFixed(1)} с`);
}

/** Действия за кадром: подготовка людей и записей, которую зрителю показывать незачем. */
const offstage = {
    async signIn(page, phoneNumber) {
        await page.goto(`${baseUrl}/login`);
        await page.getByLabel('Телефон').fill(phoneNumber);
        await page.getByRole('button', { name: 'Получить код' }).click();
        await page.getByLabel('Код из сообщения').fill('0000');
        await page.waitForURL(/\/(admin|my|register)/);
    },
    async calendar(browser, { name: firstName, phoneNumber, business, setUp = async () => {} }) {
        const page = await (await browser.newContext({ timezoneId: 'Europe/Moscow' })).newPage();
        await offstage.signIn(page, phoneNumber);
        await page.getByRole('button', { name: 'Создать календарь' }).click();
        await page.getByLabel('Имя').fill(firstName);
        await page.getByLabel('Название бизнеса').fill(business);
        await page.getByRole('button', { name: 'Создать календарь' }).click();
        await page.getByRole('heading', { name: 'Когда вы принимаете клиентов?' }).waitFor();
        await setUp(page);

        return { page, link: await offstage.publish(page) };
    },
    /** Рабочая неделя: до `until` индивидуально, с 18 до 20 группа. */
    async week(page, { until, places }) {
        const monday = page.locator('[data-weekday="1"]');
        const interval = (index) => monday.getByRole('group', { name: /интервал/ }).nth(index);
        await interval(0).getByLabel('Конец').selectOption(until);
        await monday.getByRole('button', { name: 'Добавить интервал' }).click();
        await interval(1).getByLabel('Начало').selectOption('18:00');
        await interval(1).getByLabel('Конец').selectOption('20:00');
        await interval(1).getByText('Группа').click();
        await interval(1).getByLabel('Максимум участников').fill(places);
        await monday.getByRole('button', { name: 'Так же во все рабочие дни' }).click();
    },
    async publish(page) {
        await page.getByRole('button', { name: 'Сохранить и получить ссылку' }).click();
        await page.getByTestId('published').waitFor();

        return page.getByTestId('published').getByTestId('public-link').getAttribute('href');
    },
    /** Доводит запись до конца или до шага с кодом. */
    async book(page, link, { day, time, name: firstName, phoneNumber, finish = true }) {
        await page.goto(link);
        await page.locator('[data-date]:enabled').nth(day).click();
        await page.getByTestId('slots').getByRole('button', { name: time }).click();
        await page.getByLabel('Имя').fill(firstName);
        await page.getByLabel('Телефон').fill(phoneNumber);
        await page.getByRole('button', { name: 'Получить код' }).click();
        await page.getByLabel('Код из сообщения').waitFor();
        if (finish) {
            await page.getByLabel('Код из сообщения').fill('0000');
            await page.getByTestId('booked').waitFor();
        }
    },
};

const run = (...args) =>
    shoot(...args).catch((error) => {
        console.error(error);
        process.exit(1);
    });

module.exports = { run, say, sleep, offstage, desktop, phone, baseUrl };
