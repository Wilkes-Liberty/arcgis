/**
 * @file
 * Optional live tests against a dedicated two-block test page.
 */

const { test, expect } = require('@playwright/test');

const pageUrl = process.env.ARCGIS_TEST_URL;
test.skip(!pageUrl, 'Provide a test page as described in TESTING.md.');

test('public map and on-request scene work independently', async ({ page }) => {
  await page.goto(pageUrl);
  const map = page.locator('figure[data-arcgis-kind="map"]').first();
  const scene = page.locator('figure[data-arcgis-kind="scene"]').first();
  await expect(scene.locator('arcgis-scene')).toHaveCount(0);
  for (const [figure, tag] of [[map, 'arcgis-map'], [scene, 'arcgis-scene']]) {
    const control = figure.locator('.arcgis-item__toggle');
    if (figure === scene) {
      await control.press('Enter');
    }
    const component = figure.locator(tag);
    await expect.poll(() => component.evaluate((el) =>
      Boolean(el.view?.ready && !el.view.fatalError && !el.view.updating),
    ), { timeout: 60000 }).toBe(true);
    await expect(page.locator('input[type="password"]')).toHaveCount(0);
    await expect(figure.locator('iframe')).toHaveCount(0);
    expect(await figure.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    await control.press('Space');
    await expect(component).toHaveCount(0);
    await expect(control).toBeFocused();
  }
});

test('a blocked SDK leaves the source accessible', async ({ page }) => {
  await page.route('https://js.arcgis.com/**', (route) => route.abort());
  await page.goto(pageUrl);
  const map = page.locator('figure[data-arcgis-kind="map"]').first();
  await expect(map.getByRole('status')).toContainText('Unable to load');
  await expect(map.getByRole('link')).toHaveAttribute('href', /^https:\/\/www\.arcgis\.com\/home\/item\.html\?id=[a-f0-9]{32}$/);
  await expect(map.locator('arcgis-map')).toHaveCount(0);
});

test('no JavaScript leaves both descriptions and links', async ({ browser }) => {
  const page = await browser.newPage({ javaScriptEnabled: false });
  await page.goto(pageUrl);
  await expect(page.locator('figure.arcgis-item figcaption a')).toHaveCount(2);
  await expect(page.locator('.arcgis-item__toggle')).toHaveCount(0);
  await page.close();
});
