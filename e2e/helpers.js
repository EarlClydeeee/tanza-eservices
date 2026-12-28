import { expect, test as base } from '@playwright/test';
import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';

// The two-step key of every sample staff account. See database/seeders/DemoSeeder.php.
const SECRET = 'TANZADEMOTANZADEMOTANZADEMOTANZA';

// Each worker has its own server and database, so tests cannot affect each other.
export const test = base.extend({
    baseURL: async ({}, use, info) => use(`http://127.0.0.1:${8123 + info.parallelIndex}`),
    browser: [async ({ browser }, use, info) => {
        const open = browser.newContext.bind(browser);
        browser.newContext = (options = {}) => open({ baseURL: `http://127.0.0.1:${8123 + info.parallelIndex}`, locale: 'en-PH', ...options });
        await use(browser);
    }, { scope: 'worker' }],
});
export { expect };

export function totp(time = Date.now()) {
    const bits = [...SECRET].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(time / 30000)));
    const mac = createHmac('sha1', key).update(counter).digest();
    const at = mac[19] & 15;
    return String((mac.readUInt32BE(at) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

export async function loginResident(page, email) {
    await page.goto('/login');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password').fill('password');
    await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Hello');
}

export async function loginStaff(page, email) {
    await page.goto('/staff/login');
    await page.getByLabel('Work email').fill(email);
    await page.getByLabel('Password').fill('password');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByLabel('6-digit code').fill(totp());
    await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
    await expect(page.getByRole('navigation', { name: 'Account' })).toBeVisible();
}

/** Reads the latest code that the log-only SMS driver wrote. */
export function smsCode(mobile) {
    const log = readFileSync('storage/logs/laravel.log', 'utf8');
    return [...log.matchAll(new RegExp(`SMS to ${mobile}: Your Tanza e-Services code is (\\d{6})`, 'g'))].at(-1)[1];
}

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
export const image = (name) => ({ name, mimeType: 'image/png', buffer: PNG });

export async function step(page, title) {
    await expect(page.locator('[data-step-title]')).toHaveText(title);
}

/** Collects script errors and blocked content, so a test can fail on them. */
export function watch(page) {
    const problems = [];
    page.on('pageerror', (e) => problems.push(`${page.url()} ${e.message}`));
    page.on('console', (m) => m.type() === 'error' && !/status of 4\d\d/.test(m.text()) && problems.push(`${page.url()} ${m.text()}`));
    return problems;
}
