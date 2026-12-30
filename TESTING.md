# Verification

On a disposable Drupal installation with core development dependencies, set
SIMPLETEST_BASE_URL, SIMPLETEST_DB and BROWSERTEST_OUTPUT_DIRECTORY for
that installation. From the Composer root, adapt the module path as needed.

```sh
module=web/modules/contrib/arcgis
vendor/bin/phpunit -c web/core/phpunit.xml.dist "$module/tests/src"
vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,module,yml "$module"
vendor/bin/phpstan analyse -c "$module/phpstan.neon.dist"
```

The functional tests exercise the real catalog and block forms, invalid input,
authorization, revocation, loading policy, a Layout Builder page override,
module help, the content-section guide tab, and the site-hosted SDK empty
path, present local copy and missing-file fallback. They make no requests
to Esri. Kernel tests resolve the `arcgis/sdk` library and `arcgis/viewer`
settings for the CDN, a present local path and a missing local path. The
JSON item endpoint includes `viewer.sdk`. The staged dataset tests construct
small synthetic SHP, SHX, DBF and WKT files and exercise matching components,
record bounds, finite coordinates, attribute alignment and projection
reporting.
They require no Esri credentials, data downloads, or live portal. Run the
ArcGIS kernel tests with [Visualizations](https://www.drupal.org/project/visualizations) available to check reusable Media,
the core embed filter, access, revocation and client metadata. The standalone
guide and data tests run with only Drupal core and ArcGIS enabled.

The viewer lifecycle test uses Node's built-in test runner. It verifies
reattaching and unloading a figure when Drupal passes the figure itself,
and that a site-hosted SDK base never contacts js.arcgis.com.

```sh
node --test tests/viewer-lifecycle.test.cjs
```

Kernel tests for the policy sources need the
[Content Security Policy](https://www.drupal.org/project/csp) module.

Before a release or an SDK version change, compare the recorded hashes with
Esri's published files. This contacts js.arcgis.com.

```sh
scripts/check-sdk-integrity.sh
```

## Check the catalog

Approve a Web Map and a Web Scene with the same name. Check that their
full IDs are visible in the catalog, the block picker and each source
link and removal checkbox. Remove one approval and save. Confirm that the
other item remains approved and that existing placements of the withdrawn
item still show the description.

## Browser acceptance

Use two public examples that you have reviewed. Example item pages from
Esri's JavaScript team are [Los Angeles parks and trails](https://www.arcgis.com/home/item.html?id=237b9584339446a0b56317b5962a4971)
and [Mount Vesuvius](https://www.arcgis.com/home/item.html?id=5a392557cffb485f8fe004e668e9edc0).
These external examples may change. They are not installed with the module.

1. Place the map with automatic loading. Use bounds
   `-118.55,33.9,-118.20,34.2`. Place the scene on request. Check the map
   centers near longitude -118.375 and the scene waits for interaction.
   Then use a fresh browser with both placements on request. Before
   activation, verify that the viewer makes no third-party requests.
2. At desktop and 320px widths, check that both controls and credits
   fit. Test zoom, pan, legend, layers and popups. Tab into and out of each view,
   close it with Space or Escape and reopen with Enter. Open **Show legend**
   and **Show layers** separately. Press Escape in each panel. Check that
   focus returns to the corresponding button and the view stays open.
   Use **Home** after zooming to restore the map extent or scene camera.
   Verify that credits for Esri and the data providers remain available.
   See [Esri’s attribution guidance](https://developers.arcgis.com/javascript/latest/attribution/)
   and the [SDK license notes](docs/SITE_HOSTED_SDK.md).
3. Verify the text, source and status announcements with a screen reader.
   Compare the data alternative with the actual information in each layer.
4. Disable JavaScript and check the descriptions and source links. Block the
   SDK and check the recovery message. Block a data layer and verify the
   partial-data warning and absence of sign-in prompts.
5. Enable aggregation, reattach Drupal behaviors, remove the containing AJAX
   fragment while loading and verify no duplicate controls or orphaned views.
6. Disable the interactive viewer, then revoke approval. Verify each change
   as an anonymous visitor with page caches enabled.

## Optional Playwright tests

Headless Chromium checks for keyboard access, Escape, 320px reflow, reduced
motion and fallback markup run from the module directory without a live
portal. They do not contact Esri.

```sh
npx playwright test tests/chrome.spec.cjs --timeout=60000
```

Live SDK checks still need an English-language test page containing only the
two sample placements described above, WebGL and `ARCGIS_TEST_URL`. Leave
the legend and layer list enabled. The test adds a temporary point layer
in the browser so you can verify the legend and toggle the layer even
if the scene contains only terrain. Closing the viewer discards that layer.
The test makes no edits to the source item. No browser dependency is shipped.

```sh
ARCGIS_TEST_URL=https://example.org/test-page npx playwright test tests/viewer.spec.cjs --timeout=150000
```
