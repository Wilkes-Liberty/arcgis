# ArcGIS

I use this module to place approved public ArcGIS Online Web Maps and Web
Scenes in Drupal. Editors choose a catalog entry instead of pasting scripts,
tokens, iframe markup or service URLs. Drupal renders the text alternative and
source link before JavaScript runs.

## Site builder walkthrough

With core Help enabled, open **Help → Adding an interactive map or scene**
(`/admin/help/topic/arcgis.setup`). The walkthrough explains setup,
access and verification. The instructions below also work without Help.

## Installation

Install the module under `modules/contrib/arcgis` and enable **ArcGIS**.
For a local checkout, I use `drush en arcgis` and `drush cr`. For Composer
installations, check the [project page](https://www.drupal.org/project/arcgis)
for available versions. No PHP libraries beyond Drupal core are required.
Enable core Block for site regions or Layout Builder for page placements.

## Approve an item

1. Grant **Manage ArcGIS items and viewer settings** only to trusted site
   administrators. The module adds no permissions to existing roles.
2. Open the ArcGIS Online item and verify its owner, terms, attribution,
   public access, layers and data alternatives in a signed-out browser.
   A public item can reference restricted layers. Approval is an editorial
   decision. Drupal checks ID syntax without contacting the portal.
3. Go to **Configuration → Media → ArcGIS**. Enter the 32-character item ID,
   name and type, then save. The catalog starts empty.
4. Choose whether to enable the viewer, open it automatically and show the
   legend and layer list. By default the visitor initiates loading.
5. Export the site configuration if approvals are managed through deployment.
   Removing approval suppresses the source and viewer, leaving the descriptive
   text in existing placements. Reapproving the ID restores those placements.

## Place a map or scene

In **Structure → Block layout** or **Layout Builder**, choose **ArcGIS map
or scene**. Select the approved item. Explain the main patterns in plain
language and provide an equivalent table or download nearby. Keep the item
name meaningful when several maps appear on one page.

Choose the site default, automatic loading or loading on request. Disabling
the viewer at site level overrides all three choices. For a 2D map, enter
optional west, south, east and north bounds in decimal degrees. The extent
must not cross the antimeridian. Scenes use the saved camera.

Save and check the public page. The layout editor keeps the text and link
without instantiating an interactive view. On the published page use Enter
or Space to open or close a view. Use arrow keys to pan and plus or minus
to zoom. Check the original item when a layer is unavailable.

## External services and scope

The browser imports Esri's 5.1 SDK and theme from `https://js.arcgis.com`.
Map items, tiles, fonts, workers and layer data can involve other providers.
Review network requests, CSP, privacy, licensing and attribution for every
approved item. Loading on request is a performance and privacy choice, not
a consent management system. The SDK runs in the page's JavaScript context.
I use the module on pages without other ArcGIS SDK integrations. The viewer
disables SDK credential prompts and falls back to the item link when it
detects a conflicting SDK session.

This release targets public ArcGIS Online items. Authenticated resources,
Enterprise portals, dashboards, StoryMaps and custom applications are outside
its scope. Media, CKEditor and decoupled renderers are separate future work.
Automated checks alone cannot establish accessibility of a map or dataset.

- [Esri SDK documentation](https://developers.arcgis.com/javascript/latest/)
- [Third-party SDK license](https://js.arcgis.com/5.1/LICENSE.txt)
- [Issue queue](https://git.drupalcode.org/project/arcgis/-/work_items)
- [Testing instructions](TESTING.md)

## Maintainers

- [Jeremy Michael Cerda](https://www.drupal.org/u/jmcerda)
- [Wilkes & Liberty, LLC](https://wilkesliberty.com)

Drupal module code is licensed under GPL-2.0-or-later. The external SDK is
not redistributed. ArcGIS is a trademark of Esri. This independent project
is not endorsed by Esri.
