import { defineConfig } from '@playwright/test';

const WORKERS = 3;
const OPCACHE = process.platform === 'win32' ? '-d zend_extension=opcache' : '';

// One PHP server and one database per worker. The databases are rebuilt on every run.
const server = (i) => ({
    command: `php artisan migrate:fresh --seeder=DemoSeeder --force && php ${OPCACHE} -d opcache.enable=1 -d opcache.cache_id=e2e${i} -d upload_max_filesize=12M -d post_max_size=100M -S 127.0.0.1:${8123 + i} -t public scripts/router.php`,
    url: `http://127.0.0.1:${8123 + i}/up`,
    env: {
        APP_ENV: 'local', APP_URL: `http://127.0.0.1:${8123 + i}`, DB_DATABASE: `tanza_e2e_${i}`, QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log',
        LOG_CHANNEL: 'single', TANZA_SMS_DRIVER: 'log', TANZA_PAYMENT_DRIVER: 'fake',
    },
    timeout: 60_000,
    stderr: 'ignore',
    reuseExistingServer: false,
});

export default defineConfig({
    testDir: 'e2e',
    timeout: 45_000,
    fullyParallel: true,
    workers: WORKERS,
    reporter: [['list']],
    use: { trace: 'retain-on-failure', locale: 'en-PH' },
    webServer: Array.from({ length: WORKERS }, (_, i) => server(i)),
});
