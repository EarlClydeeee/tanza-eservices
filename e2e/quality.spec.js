import AxeBuilder from '@axe-core/playwright';
import { expect, test } from './helpers.js';
import { loginResident, loginStaff, watch } from './helpers.js';

/** Checks one page at both widths for accessibility problems and sideways scrolling. */
async function check(page, paths) {
    const found = [];
    for (const path of paths) {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto(path);
        for (const width of [1280, 360]) {
            await page.setViewportSize({ width, height: 800 });
            const wide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            if (wide > 0) found.push(`${path} at ${width}px scrolls sideways by ${wide}px`);
            const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            for (const v of violations) found.push(`${path} at ${width}px ${v.id}: ${v.nodes.slice(0, 2).map((n) => n.html.slice(0, 160)).join(' | ')}`);
        }
    }
    return found;
}

const areas = {
    'public pages': [null, ['/', '/services', '/services/business-permit', '/services/scholarship', '/charter', '/news', '/news/1', '/track']],
    'more public pages': [null, ['/contact', '/help', '/privacy', '/terms', '/login', '/register', '/staff/login', '/forgot-password', '/pay/amilyar', '/nothing-here']],
    'resident pages': [(p) => loginResident(p, 'juan@example.com'), ['/my', '/my/requests', '/my/payments', '/my/documents', '/my/notifications', '/my/profile', '/apply/file-report']],
    'treasury pages': [(p) => loginStaff(p, 'treasury@example.com'), ['/treasury', '/treasury/daily', '/treasury/import']],
    'admin pages': [(p) => loginStaff(p, 'admin@example.com'), ['/admin', '/admin/staff', '/admin/services', '/admin/services/tanza-id/edit', '/admin/announcements', '/admin/audit', '/residents']],
};
for (const [name, [login, paths]] of Object.entries(areas)) {
    test(`${name} are accessible and fit a phone`, async ({ page }) => {
        const problems = watch(page);
        if (login) await login(page);
        expect(await check(page, paths)).toEqual([]);
        expect(problems).toEqual([]);
    });
}

test('the main path works by keyboard alone', async ({ page }) => {
    await page.goto('/');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Skip to content' })).toBeFocused();
    await page.getByLabel('Search services').focus();
    await page.keyboard.type('business permit');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/q=business\+permit/);
    const link = page.getByRole('main').getByRole('link', { name: 'Business permit', exact: true });
    for (let i = 0; i < 40 && !(await link.evaluate((e) => e === document.activeElement)); i++) await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Business permit');
});

test('the home page is light', async ({ page }) => {
    const bodies = [];
    page.on('response', (r) => bodies.push(r.body()));
    await page.goto('/', { waitUntil: 'networkidle' });
    const bytes = (await Promise.all(bodies)).reduce((sum, b) => sum + b.length, 0);
    console.log(`home page: ${Math.round(bytes / 1024)} KB before compression`);
    expect(bytes).toBeLessThan(300 * 1024);
});

test('a tap before the page is ready is kept', async ({ page }) => {
    await loginResident(page, 'juan@example.com');
    await page.route('**/livewire*/**', async (route) => { await new Promise((r) => setTimeout(r, 1500)); await route.continue(); });
    await page.goto('/apply/file-report', { waitUntil: 'commit' });
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.locator('[data-step-title]')).toHaveText('The report');
    expect(page.url()).toMatch(/\/apply\/file-report$/);
});

test('request, review, and payment pages are accessible and fit a phone', async ({ browser }) => {
    const resident = await (await browser.newContext()).newPage();
    await loginResident(resident, 'juan@example.com');
    await resident.goto('/my/requests');
    const own = await resident.locator('main .list a').evaluateAll((links) => links.map((a) => new URL(a.href).pathname));
    expect(await check(resident, own)).toEqual([]);

    const staff = await (await browser.newContext()).newPage();
    await loginStaff(staff, 'tanza-id@example.com');
    await staff.goto('/staff/requests');
    const review = new URL(await staff.locator('tbody a').first().evaluate((a) => a.href)).pathname;
    expect(await check(staff, ['/staff', '/staff/requests', review])).toEqual([]);

    const visitor = await (await browser.newContext()).newPage();
    await visitor.goto('/pay/amilyar');
    await visitor.getByLabel('Tax declaration number').fill('TD-07-0099999');
    await visitor.getByRole('button', { name: 'Look up bill' }).click();
    const bill = new URL(await visitor.getByRole('link', { name: 'Continue to payment' }).evaluate((a) => a.href)).pathname;
    expect(await check(visitor, [bill])).toEqual([]);
});
