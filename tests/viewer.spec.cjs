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
    await expect(figure.getByRole('link', { name: 'Esri', exact: true }).first()).toBeVisible();
    // Terrain-only scenes can have an empty legend. Add a local point to
    // exercise a populated legend without editing the published scene.
    if (figure === scene) {
      await component.evaluate(async (el) => {
        const FeatureLayer = await window.$arcgis.import('@arcgis/core/layers/FeatureLayer.js');
        const layer = new FeatureLayer({
          title: 'Test landmarks',
          geometryType: 'point',
          spatialReference: { wkid: 4326 },
          objectIdField: 'ObjectID',
          fields: [{ name: 'ObjectID', type: 'oid' }],
          source: [{
            geometry: {
              type: 'point',
              longitude: el.view.center.longitude,
              latitude: el.view.center.latitude,
            },
            attributes: { ObjectID: 1 },
          }],
          renderer: {
            type: 'simple',
            label: 'Survey point',
            symbol: { type: 'simple-marker', color: 'orange', size: 12 },
          },
        });
        el.view.map.add(layer);
        await el.view.whenLayerView(layer);
      });
    }
    for (const panel of ['legend', 'layers']) {
      const show = component.getByRole('button', { name: `Show ${panel}`, exact: true });
      const hide = component.getByRole('button', { name: `Hide ${panel}`, exact: true });
      await show.press('Enter');
      await expect(hide).toBeVisible();
      if (panel === 'legend') {
        await expect(component.getByRole('heading').first()).toBeVisible();
      } else {
        await expect(component.getByRole('treegrid')).toBeVisible();
      }
      if (figure === scene && panel === 'legend') {
        await expect(component.getByRole('heading', { name: 'Test landmarks' })).toBeVisible();
      }
      if (figure === scene && panel === 'layers') {
        for (const visible of [false, true]) {
          const action = visible ? 'Show' : 'Hide';
          await component.getByRole('button', { name: `${action} Test landmarks` }).click();
          await expect.poll(() => component.evaluate((el) =>
            el.view.map.layers.find((layer) => layer.title === 'Test landmarks').visible,
          )).toBe(visible);
        }
      }
      await page.keyboard.press('Escape');
      await expect(show).toBeFocused();
    }
    if (figure === scene) {
      await page.keyboard.press('Escape');
    } else {
      await control.press('Space');
    }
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
