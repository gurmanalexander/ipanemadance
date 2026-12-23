import AxeBuilder from '@axe-core/playwright';
import { expect, type Browser, type Page } from '@playwright/test';

/** Каждый тест работает со своими людьми, поэтому тесты не мешают друг другу. */
export const randomPhone = () => `+7 902 ${String(Math.floor(Math.random() * 1e7)).padStart(7, '0')}`;

export async function enterCode(page: Page, code = '0000') {
    await page.getByLabel('Код из сообщения').fill(code);
}

export async function login(page: Page, phone: string) {
    await page.goto('/login');
    await page.getByLabel('Телефон').fill(phone);
    await page.getByRole('button', { name: 'Получить код' }).click();
    await enterCode(page);
    await expect(page).toHaveURL(/\/(admin|my)$/);
}

/** Регистрирует администратора и останавливается на настройке расписания. */
export async function register(page: Page, business = '') {
    const phone = randomPhone();
    await page.goto('/register');
    await page.getByLabel('Имя').fill('Анна');
    await page.getByLabel('Фамилия').fill('Смирнова');
    await page.getByLabel('Телефон').fill(phone);
    await page.getByLabel('Название бизнеса').fill(business);
    await page.getByRole('button', { name: 'Получить код' }).click();
    await enterCode(page);
    await expect(page.getByRole('heading', { name: 'Когда вы принимаете клиентов?' })).toBeVisible();

    return phone;
}

export async function publish(page: Page) {
    await page.getByRole('button', { name: 'Сохранить и получить ссылку' }).click();
    await expect(page.getByTestId('published')).toBeVisible();

    return (await page.getByTestId('published').getByTestId('public-link').getAttribute('href')) ?? '';
}

export async function newPerson(browser: Browser) {
    const context = await browser.newContext();

    return context.newPage();
}

/** Второй доступный день: первый может закончиться, пока идёт тест. */
export async function chooseDay(page: Page) {
    await page.locator('[data-date]:enabled').nth(1).click();
}

export const slot = (page: Page, time: string) => page.getByTestId('slots').getByRole('button', { name: time });

export async function fillContacts(page: Page, phone: string, firstName = 'Мария') {
    await page.getByLabel('Имя').fill(firstName);
    await page.getByLabel('Фамилия').fill('Кузнецова');
    await page.getByLabel('Телефон').fill(phone);
    await page.getByRole('button', { name: 'Получить код' }).click();
}

export async function checkPage(page: Page) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, 'страница не прокручивается вбок').toBeLessThanOrEqual(0);

    // Заголовок приходит с сервера, затем его заменяет Inertia: второго остаться не должно.
    await expect(page.locator('head > title')).toHaveCount(1);
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa']).analyze();
    expect(violations.map(({ id, nodes }) => `${id}: ${nodes.map((node) => node.html).join('\n')}`)).toEqual([]);
}
