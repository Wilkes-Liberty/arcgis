# ArcGIS changes

## 1.0.0-alpha3

The approved item catalog now shows each item ID. Link and removal labels include the ID so administrators can tell identically named items apart.

Rebuild Drupal caches after updating. The update requires no new permissions or configuration. See [issue #1](https://git.drupalcode.org/project/arcgis/-/work_items/1) for the remaining work.

## 1.0.0-alpha2

Display approved maps and scenes with accessible alternatives, per-placement loading and recovery from viewer errors. Reuse approved items through Media and read the current public catalog entry through a permission-checked JSON route. Validate staged shapefile components locally. This release supports public ArcGIS Online items only.

The base module works without MCP, Sentinel or Audit Chain. On compatible
Drupal 11.4 sites, the optional read-only MCP tool requires MCP Sentinel.
The separate Audit Chain observer works without a connector. Both features
are disabled by default. See the [setup instructions](README.md).

### Upgrading from alpha1

Back up the site and test the upgrade on a copy. Run the normal Drupal
database updates and rebuild caches. Review any new permissions before
assigning them. No additional feature needs to be enabled on upgrade.

Review display and loading defaults and verify approval and withdrawal on a test item. Install ArcGIS Media only on sites with Visualizations.

This is a prerelease for testing. Keep a matching database and code
snapshot for rollback. Remove new feature configuration and references
before removing supporting code.
