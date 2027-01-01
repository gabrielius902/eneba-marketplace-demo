import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/browser',
    use: { baseURL: 'http://127.0.0.1:8011' },
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8011 --no-reload',
        url: 'http://127.0.0.1:8011/up',
        env: {
            APP_ENV: 'testing',
            APP_DEBUG: 'false',
            DB_CONNECTION: 'pgsql',
            DB_HOST: '127.0.0.1',
            DB_DATABASE: 'eneba_test',
            DB_URL: '',
            SESSION_DRIVER: 'database',
            SESSION_ENCRYPT: 'true',
        },
    },
});
