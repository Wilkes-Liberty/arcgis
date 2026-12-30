/**
 * @file
 * Headless Chromium checks for keyboard access, reflow and fallback markup.
 *
 * These tests serve local module files. They abort the Esri SDK so a blocked
 * network cannot be converted into a passing live viewer result. A site-hosted
 * path is tested with a stand-in copy that is not Esri's SDK.
 */

const crypto = require('node:crypto');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const root = path.join(__dirname, '..');

function contentType(file) {
  if (file.endsWith('.css')) return 'text/css; charset=utf-8';
  if (file.endsWith('.js')) return 'text/javascript; charset=utf-8';
  return 'text/html; charset=utf-8';
}

async function listen() {
  const server = http.createServer((request, response) => {
    const relative = decodeURIComponent((request.url || '/').split('?')[0]);
    const file = path.normalize(path.join(root, relative === '/' ? '/tests/fixtures/chrome.html' : relative));
    if (!file.startsWith(root) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) {
      response.statusCode = 404;
      response.end('Not found');
      return;
    }
    response.setHeader('Content-Type', contentType(file));
    response.end(fs.readFileSync(file));
  });
  await new Promise((resolve) => {
    server.listen(0, '127.0.0.1', resolve);
  });
  const address = server.address();
  return { server, url: `http://127.0.0.1:${address.port}/tests/fixtures/chrome.html` };
}

test.describe.configure({ mode: 'serial' });

let server;
let pageUrl;

test.beforeAll(async () => {
  ({ server, url: pageUrl } = await listen());
});

test.afterAll(async () => {
  await new Promise((resolve, reject) => {
    server.close((error) => (error ? reject(error) : resolve()));
  });
});

test.beforeEach(async ({ page }) => {
  // Requests are delayed and aborted below, so these hashes are never compared.
  await page.addInitScript(() => {
    const hash = `sha384-${'A'.repeat(64)}`;
    window.drupalSettings = {
      arcgis: {
        integrity: {
          'core.js': hash,
          'map-components/index.js': hash,
          'esri/themes/light/main.css': hash,
        },
      },
    };
  });
  await page.route('https://js.arcgis.com/**', async (route) => {
    await new Promise((resolve) => {
      setTimeout(resolve, 4000);
    });
    await route.abort();
  });
});

test('keyboard navigation opens and Escape closes the map chrome', async ({ page }) => {
  await page.goto(pageUrl);
  const map = page.locator('figure[data-arcgis-kind="map"]').first();
  const control = map.locator('.arcgis-item__toggle');
  await expect(control).toHaveAttribute('aria-expanded', 'false');
  await map.getByRole('link').focus();
  await expect(map.getByRole('link')).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(map.locator('summary')).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(control).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(control).toHaveAttribute('aria-expanded', 'true');
  await expect(control).toHaveText('Hide map');
  await page.keyboard.press('Escape');
  await expect(control).toHaveAttribute('aria-expanded', 'false');
  await expect(control).toBeFocused();
  await expect(map.locator('arcgis-map')).toHaveCount(0);
});

test('Space toggles the scene chrome without an iframe', async ({ page }) => {
  await page.goto(pageUrl);
  const scene = page.locator('figure[data-arcgis-kind="scene"]').first();
  const control = scene.locator('.arcgis-item__toggle');
  await control.press('Space');
  await expect(control).toHaveAttribute('aria-expanded', 'true');
  await expect(scene.locator('iframe')).toHaveCount(0);
  await control.press('Space');
  await expect(control).toHaveAttribute('aria-expanded', 'false');
  await expect(control).toBeFocused();
});

test.describe('touch navigation', () => {
  test.use({ hasTouch: true, viewport: { width: 320, height: 640 } });

  test('a tap starts only the chosen viewer and keeps the alternative available', async ({ page }) => {
    const requests = [];
    page.on('request', (request) => {
      if (!request.url().startsWith(pageUrl.split('/tests/')[0])) {
        requests.push(request.url());
      }
    });
    await page.goto(pageUrl);
    const scene = page.locator('figure[data-arcgis-kind="scene"]');
    const control = scene.locator('.arcgis-item__toggle');
    await expect(control).toBeVisible();
    expect(requests).toEqual([]);
    await control.tap();
    await expect(control).toHaveAttribute('aria-expanded', 'true');
    await expect.poll(() => requests.length).toBeGreaterThan(0);
    await expect(page.locator('figure[data-arcgis-kind="map"] .arcgis-item__toggle')).toHaveAttribute('aria-expanded', 'false');
    await expect(scene.getByRole('link')).toBeVisible();
    await control.tap();
    await expect(control).toHaveAttribute('aria-expanded', 'false');
    await expect(scene.getByText('Volcanic terrain')).toBeVisible();
    await expect(scene.locator('arcgis-scene, iframe')).toHaveCount(0);
  });
});

test('320px reflow keeps controls and fallback text on screen', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 640 });
  await page.goto(pageUrl);
  for (const figure of await page.locator('figure.arcgis-item').all()) {
    expect(await figure.evaluate((element) => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    for (const target of await figure.locator('figcaption > a, summary').all()) {
      const box = await target.boundingBox();
      expect(box.height).toBeGreaterThanOrEqual(24);
      expect(box.width).toBeGreaterThanOrEqual(24);
    }
  }
  const embed = page.locator('#media-embed .arcgis-item');
  await expect(embed.getByRole('link')).toBeVisible();
  expect(await embed.evaluate((element) => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
});

test('reduced motion disables calcite duration on the viewport', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto(pageUrl);
  const duration = await page.locator('figure[data-arcgis-kind="map"]').evaluate((element) => {
    const viewport = element.querySelector('.arcgis-item__viewport');
    const probe = document.createElement('arcgis-map');
    viewport.append(probe);
    const value = getComputedStyle(probe).getPropertyValue('--calcite-duration-factor');
    probe.remove();
    return value.trim();
  });
  expect(duration).toBe('0');
});

test('a site-hosted SDK path never requests js.arcgis.com', async ({ page }) => {
  const cdn = [];
  await page.unroute('https://js.arcgis.com/**');
  await page.route('https://js.arcgis.com/**', (route) => {
    cdn.push(route.request().url());
    return route.abort();
  });
  await page.addInitScript(() => {
    window.drupalSettings = {
      arcgis: {
        sdkBase: '/tests/fixtures/sdk-stand-in/',
        assetsPath: '/tests/fixtures/sdk-stand-in/',
        usesCdn: false,
        available: true,
      },
    };
  });
  await page.goto(pageUrl);
  const map = page.locator('figure[data-arcgis-kind="map"]').first();
  await map.locator('.arcgis-item__toggle').click();
  await expect(map.getByRole('status')).toContainText('Unable to load', { timeout: 10000 });
  await expect(map.getByRole('link')).toHaveAttribute('href', /^https:\/\/www\.arcgis\.com\/home\/item\.html\?id=[a-f0-9]{32}$/);
  expect(cdn).toEqual([]);
});

for (const changed of [null, 'core.js', 'map-components/index.js', 'esri/themes/light/main.css']) {
  test(changed ? `a changed ${changed} is refused` : 'unchanged CDN files run', async ({ page }) => {
    const files = {
      'core.js': 'window.ran = ["core"]; window.$arcgis = {};',
      'map-components/index.js': 'window.ran.push("components");',
      'esri/themes/light/main.css': 'body { --theme: original; }',
    };
    const integrity = {};
    for (const [file, body] of Object.entries(files)) {
      integrity[file] = `sha384-${crypto.createHash('sha384').update(body).digest('base64')}`;
    }
    await page.unroute('https://js.arcgis.com/**');
    await page.route('https://js.arcgis.com/5.1.27/**', (route) => {
      const file = new URL(route.request().url()).pathname.replace('/5.1.27/', '');
      const css = file.endsWith('.css');
      const extra = css ? 'body { --theme: changed; }' : ';window.changed = true;';
      return route.fulfill({
        body: files[file] + (file === changed ? extra : ''),
        contentType: css ? 'text/css' : 'text/javascript',
        headers: { 'access-control-allow-origin': '*' },
      });
    });
    await page.addInitScript((hashes) => {
      window.drupalSettings = {
        arcgis: { sdkBase: 'https://js.arcgis.com/5.1.27/', usesCdn: true, integrity: hashes },
      };
    }, integrity);
    await page.goto(pageUrl);
    const map = page.locator('figure[data-arcgis-kind="map"]').first();
    await map.locator('.arcgis-item__toggle').click();
    if (changed) {
      await expect(map.getByRole('status')).toContainText('Unable to load', { timeout: 10000 });
      await expect(map.getByRole('link')).toBeVisible();
    } else {
      await expect(map.locator('arcgis-map')).toHaveCount(1);
      expect(await page.evaluate(() => window.ran)).toEqual(['core', 'components']);
    }
    expect(await page.evaluate(() => window.changed)).toBeUndefined();
    expect(await page.evaluate(() => getComputedStyle(document.body).getPropertyValue('--theme'))).not.toContain('changed');
  });
}

test('CDN files without recorded hashes are not requested', async ({ page }) => {
  const requests = [];
  page.on('request', (request) => requests.push(new URL(request.url()).hostname));
  await page.addInitScript(() => {
    window.drupalSettings = {};
  });
  await page.goto(pageUrl);
  const map = page.locator('figure[data-arcgis-kind="map"]').first();
  await map.locator('.arcgis-item__toggle').click();
  await expect(map.getByRole('status')).toContainText('Unable to load', { timeout: 3000 });
  expect(requests).not.toContain('js.arcgis.com');
});

test('a blocked SDK leaves the source accessible', async ({ page }) => {
  await page.unroute('https://js.arcgis.com/**');
  await page.route('https://js.arcgis.com/**', (route) => route.abort());
  await page.goto(pageUrl);
  const map = page.locator('figure[data-arcgis-kind="map"]').first();
  await map.locator('.arcgis-item__toggle').click();
  await expect(map.getByRole('status')).toContainText('Unable to load', { timeout: 10000 });
  await expect(map.getByRole('link')).toHaveAttribute('href', /^https:\/\/www\.arcgis\.com\/home\/item\.html\?id=[a-f0-9]{32}$/);
  await expect(map.locator('arcgis-map')).toHaveCount(0);
});

test('media embed fallback has no viewer chrome', async ({ page }) => {
  await page.goto(pageUrl);
  const embed = page.locator('#media-embed .arcgis-item');
  await expect(embed.locator('.arcgis-item__toggle')).toHaveCount(0);
  await expect(embed.getByRole('link')).toHaveAttribute('href', /item\.html\?id=[a-f0-9]{32}$/);
  await expect(embed.locator('iframe')).toHaveCount(0);
});

test('no JavaScript leaves descriptions and links', async ({ browser }) => {
  const page = await browser.newPage({ javaScriptEnabled: false });
  await page.goto(pageUrl);
  await expect(page.locator('figure.arcgis-item figcaption a')).toHaveCount(3);
  await expect(page.locator('.arcgis-item__toggle')).toHaveCount(0);
  await page.close();
});
