# ArcGIS Audit Chain

When you change the ArcGIS catalog or viewer settings, this optional
module records how many items you added, removed or changed and which
viewer options changed. It leaves out item IDs, names and URLs. Reordering
the catalog by itself creates no record. The module does not track portal
activity, page views or access checks.

## Set up and verify

1. On Drupal 11.4 or a compatible later 11.x release, install
   [Audit Chain](https://www.drupal.org/project/audit_chain) 1.14.2 or later.
   Review access and retention first. Audit Chain records account IDs and
   request information, including the IP address and user agent when
   available. Check signing, encryption and scheduled verification settings.
2. Enable `arcgis_audit_chain` on a test site. It adds no permissions and
   works without [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel)
   or the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector).
3. Change one viewer setting. Check for one `settings_changed` record on
   the `arcgis` channel. View the catalog and change an unrelated setting.
   Neither action should add a record. Verify the chain.

## Logging failures and removal

A logging failure does not prevent Drupal from saving the change. Check
the `arcgis_audit_chain` channel for errors. If logging failed, the audit
history may be incomplete.

To stop recording changes, uninstall only `arcgis_audit_chain`. Leave
ArcGIS and the existing audit records in place.
