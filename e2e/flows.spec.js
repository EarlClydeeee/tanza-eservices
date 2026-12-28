import { expect, image, loginResident, loginStaff, smsCode, step, test, watch } from './helpers.js';

const reference = async (page) => (await page.locator('main').innerText()).match(/TZ-[A-Z0-9]{4}-[A-Z0-9]{4}/)[0];

test('Tanza ID: register, apply, verify, and release', async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    const problems = watch(page);
    const mobile = `09${String(Date.now()).slice(-9)}`;
    await page.goto('/apply/tanza-id');
    await page.getByRole('link', { name: 'Create an account' }).click();
    for (const [label, value] of [['First name', 'Maria'], ['Last name', 'Reyes'], ['Email', `maria${Date.now()}@example.com`], ['Mobile number', mobile], ['Create a password', 'long-enough-1'], ['Date of birth', '1995-05-05'], ['House number and street', '5 Test Street']]) {
        await page.getByLabel(label, { exact: true }).fill(value);
    }
    await page.getByLabel('Barangay').selectOption('Biga');
    await page.getByLabel('My mobile number').check();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page.getByLabel('Verification code')).toBeVisible();
    await page.getByLabel('Verification code').fill(smsCode(mobile));
    await page.getByRole('button', { name: 'Confirm' }).click();

    // The person returns to the form they first opened.
    await step(page, 'Your details');
    await page.getByRole('button', { name: 'Continue' }).click();
    await step(page, 'Application');
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByText('Fill in “Application type”.')).toBeVisible();
    await page.getByLabel('Application type').selectOption('New ID');
    await page.getByLabel('Emergency contact name').fill('Ben');
    await page.getByLabel('Emergency contact number').fill('09171112222');
    await page.getByRole('button', { name: 'Continue' }).click();
    await step(page, 'Documents');
    const inputs = page.locator('input[type=file]');
    for (let i = 0; i < 3; i++) {
        await inputs.nth(i).setInputFiles(image(`file-${i}.png`));
        await expect(page.getByText(`file-${i}.png`)).toBeVisible();
    }
    await page.getByRole('button', { name: 'Continue' }).click();
    await step(page, 'Review');
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Submit application' }).click();
    await expect(page.getByText('Application sent.')).toBeVisible();
    const ref = await reference(page);

    const staff = await (await browser.newContext()).newPage();
    await loginStaff(staff, 'tanza-id@example.com');
    await staff.goto('/staff/requests');
    await staff.getByLabel('Reference number or resident').fill(ref);
    await expect(staff.locator('tbody tr')).toHaveCount(1);
    await staff.getByRole('link', { name: `Open ${ref}` }).click();
    await staff.getByRole('button', { name: 'Start review' }).click();
    const [file] = await Promise.all([staff.waitForEvent('popup'), staff.getByRole('link', { name: 'Open One valid government ID' }).click()]);
    await file.waitForLoadState();
    expect(file.url()).toContain('signature=');
    await staff.getByRole('button', { name: 'Approve' }).click();
    await expect(staff.getByRole('button', { name: 'Mark as released' })).toBeDisabled();
    await staff.goto('/residents?q=Maria');
    const row = staff.locator('tr', { hasText: 'Maria Reyes' }).last();
    await row.getByRole('checkbox').check();
    await row.getByRole('button', { name: /Verify/ }).click();
    await expect(staff.locator('.toast')).toContainText('Maria Reyes is verified');
    await staff.goto(`/staff/requests/${ref}`);
    await staff.getByRole('button', { name: 'Mark as released' }).click();
    await expect(staff.getByText('This request is closed.')).toBeVisible();

    await page.reload();
    await expect(page.locator('main .chip').first()).toHaveText('Completed');
    expect(problems).toEqual([]);
});

test('Civil registry: fix a returned request, pay per copy, and release', async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    const problems = watch(page);
    await loginResident(page, 'juan@example.com');
    await page.getByRole('link', { name: /Fix application/ }).click();
    const ref = await reference(page);
    await page.getByRole('link', { name: 'Fix application' }).click();
    await expect(page.getByText('The ID photo is blurry')).toBeVisible();
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByLabel('Number of copies').fill('3');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.locator('input[type=file]').first().setInputFiles(image('clear.png'));
    await expect(page.getByText('clear.png')).toBeVisible();
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByText('₱450.00, after approval')).toBeVisible();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Send again' }).click();
    await expect(page.locator('main .chip').first()).toHaveText('Submitted');

    const staff = await (await browser.newContext()).newPage();
    await loginStaff(staff, 'civil-registry@example.com');
    await staff.goto(`/staff/requests/${ref}`);
    await staff.getByRole('button', { name: 'Start review' }).click();
    await staff.getByRole('button', { name: 'Approve' }).click();
    await expect(staff.getByText('Waiting for payment of ₱450.00')).toBeVisible();

    await page.reload();
    await page.getByRole('link', { name: 'Pay now' }).click();
    await page.getByRole('button', { name: 'Pay ₱450.00' }).click();
    await page.getByLabel('Maya').check();
    await page.getByRole('button', { name: 'Simulate successful payment' }).click();
    await expect(page.getByRole('heading', { name: 'Payment received' })).toBeVisible();

    await staff.reload();
    await staff.getByRole('button', { name: 'Mark as released' }).click();
    await expect(staff.locator('main .chip').first()).toHaveText('Completed');
    expect(problems).toEqual([]);
});

test('Business permit: send four files, assess a fee, fail once, then pay', async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    await loginResident(page, 'resident.b@example.com');
    await page.goto('/apply/business-permit');
    await page.getByRole('button', { name: 'Continue' }).click();
    await step(page, 'Application');
    await page.getByLabel('Application type').selectOption('New');
    await page.getByLabel('Business name').fill('Test Bakery');
    await page.getByLabel('Line of business').fill('Food');
    await page.getByLabel('Barangay').selectOption('Biga');
    await page.getByRole('button', { name: 'Continue' }).click();
    await step(page, 'Documents');
    const files = page.locator('input[type=file]');
    const count = await files.count();
    for (let i = 0; i < count; i++) {
        await files.nth(i).setInputFiles(image(`permit-${i}.png`));
        await expect(page.getByText(`permit-${i}.png`)).toBeVisible();
    }
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Submit application' }).click();
    await expect(page.getByText('Application sent.')).toBeVisible();
    const ref = await reference(page);

    const staff = await (await browser.newContext()).newPage();
    await loginStaff(staff, 'business-permit@example.com');
    await staff.goto(`/staff/requests/${ref}`);
    await staff.getByRole('button', { name: 'Start review' }).click();
    await staff.getByRole('button', { name: 'Approve' }).click();
    await expect(staff.getByText('Enter an amount like 1500')).toBeVisible();
    await staff.getByLabel(/Fee in pesos/).fill('2,125.50');
    await staff.getByRole('button', { name: 'Approve' }).click();
    await expect(staff.getByText('Waiting for payment of ₱2,125.50')).toBeVisible();

    await page.reload();
    await page.getByRole('link', { name: 'Pay now' }).click();
    await page.getByRole('button', { name: /Pay ₱2,125.50/ }).click();
    await page.getByRole('button', { name: 'Simulate failed payment' }).click();
    await expect(page.getByText('did not go through')).toBeVisible();
    await page.getByRole('button', { name: /Pay ₱2,125.50/ }).click();
    await page.getByRole('button', { name: 'Simulate successful payment' }).click();
    await page.getByRole('link', { name: 'Back to request' }).click();
    await expect(page.locator('main .chip').first()).toHaveText('Ready for pickup');
});

test('Amilyar: a visitor looks up and pays, and Treasury sees it', async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    await page.goto('/services/amilyar');
    await page.getByRole('link', { name: 'Look up my bill' }).click();
    await page.getByLabel('Tax declaration number').fill('td-07-0012345');
    await page.getByRole('button', { name: 'Look up bill' }).click();
    await page.getByRole('link', { name: 'Continue to payment' }).click();
    await page.getByRole('button', { name: 'Pay ₱3,260.00' }).click();
    await page.getByRole('button', { name: 'Simulate successful payment' }).click();
    await expect(page.getByRole('heading', { name: 'Payment received' })).toBeVisible();

    const staff = await (await browser.newContext()).newPage();
    await loginStaff(staff, 'treasury@example.com');
    await staff.goto('/treasury/daily');
    await expect(staff.locator('tr', { hasText: 'TD-07-0012345' })).toContainText('3,260.00');
});

test('Report: send from a phone with a location, then resolve', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 360, height: 740 }, hasTouch: true, isMobile: true, geolocation: { latitude: 14.394, longitude: 120.853 }, permissions: ['geolocation'] });
    const page = await context.newPage();
    const problems = watch(page);
    await loginResident(page, 'resident.b@example.com');
    await page.goto('/apply/file-report');
    await page.getByRole('button', { name: 'Continue' }).tap();
    await step(page, 'The report');
    await page.getByLabel('What is the problem?').selectOption('Garbage');
    await page.getByLabel('Barangay').selectOption('Biga');
    await page.getByLabel('Street or landmark').fill('Market');
    await page.getByLabel('Describe what you saw').fill('Uncollected garbage');
    await page.getByRole('button', { name: 'Use my current location' }).tap();
    await expect(page.getByText('Location added: 14.394, 120.853')).toBeVisible();
    await page.getByRole('button', { name: 'Continue' }).tap();
    await step(page, 'Photo');
    await page.getByRole('button', { name: 'Continue' }).tap();
    await step(page, 'Review');
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Send report' }).tap();
    await expect(page.getByText('Report sent.')).toBeVisible();
    const ref = await reference(page);
    expect(problems).toEqual([]);

    const staff = await (await browser.newContext()).newPage();
    await loginStaff(staff, 'file-report@example.com');
    await staff.goto(`/staff/requests/${ref}`);
    await staff.getByRole('button', { name: 'Start review' }).click();
    await staff.getByRole('button', { name: 'Mark as resolved' }).click();
    await expect(staff.locator('main .chip').first()).toHaveText('Completed');
});
