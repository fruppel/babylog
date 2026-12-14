import { test, expect, type Page } from '@playwright/test';

// No assertions on markup, which changes and would make these brittle enough to get deleted. A
// build that compiles and serves intact assets can still leave a blank page, and that shows up as
// an uncaught exception and an empty mount point. The routing assertions cover Caddyfile.prod,
// which only the real image exercises.

/** Collects real script failures. Returns both lists so a test can name which one broke. */
function watchForErrors(page: Page) {
    const pageErrors: string[] = [];
    const consoleErrors: string[] = [];
    page.on('pageerror', (e) => pageErrors.push(e.message));
    page.on('console', (m) => {
        if (m.type() !== 'error') return;
        // A 401 is expected without a session, and Chromium reports every
        // non-2xx response as a console error. Filtering the status noise keeps the assertion
        // about code that threw rather than about being logged out.
        if (m.text().includes('Failed to load resource')) return;
        consoleErrors.push(m.text());
    });
    return { pageErrors, consoleErrors };
}

for (const [name, path] of [
    ['app', '/'],
    ['admin', '/admin/'],
] as const) {
    test(`the ${name} bundle mounts`, async ({ page }) => {
        const { pageErrors, consoleErrors } = watchForErrors(page);

        await page.goto(path);

        // Both SPAs mount into #root. Empty means the bundle threw before rendering; waiting for an
        // element child rather than text means a spinner or a login form both count as mounted.
        await expect(page.locator('#root > *').first()).toBeAttached();

        expect(pageErrors, `uncaught exceptions in the ${name} bundle`).toEqual([]);
        expect(consoleErrors, `console errors in the ${name} bundle`).toEqual([]);
    });
}

test('/admin without a trailing slash redirects', async ({ request }) => {
    const response = await request.get('/admin', { maxRedirects: 0 });
    expect(response.status()).toBe(301);
    expect(response.headers()['location']).toBe('/admin/');
});

test('a deep link falls back to the SPA instead of 404', async ({ request }) => {
    // try_files in the Caddyfile. Without it every client-side route breaks on reload, which is
    // invisible until someone shares a link.
    const response = await request.get('/some/client-side/route');
    expect(response.status()).toBe(200);
    expect(await response.text()).toContain('id="root"');
});

test('the API is reachable and separate from the SPA', async ({ request }) => {
    const response = await request.get('/api/health');
    expect(response.ok()).toBeTruthy();
    // Distinguishes "PHP answered" from "the SPA fallback swallowed /api" — the latter would also
    // return 200, with HTML.
    expect(response.headers()['content-type']).toContain('json');
});
