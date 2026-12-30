# ArcGIS MCP

Check a public ArcGIS Online map or scene against the local catalog.
The tool excludes Enterprise items and feature layers even when editors
can place them as links. Supply the approved
item’s 32-character ID in lowercase hexadecimal. The tool returns the item
type and the site settings for interaction, automatic loading, layers and
the legend. It never contacts the portal. Once you withdraw approval, the
next lookup returns no item data.

## Optional setup

ArcGIS works without this integration. To use the
[Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector),
start with Drupal 11.4 or a compatible later 11.x release. Install
[Tool API](https://www.drupal.org/project/tool) 1.0.0-beta11 or later,
[MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) 3.10.3 or later,
its governed server integration and the MCP Server Tool API bridge.
Enable `arcgis_mcp`. It adds no endpoints or automatic role grants.

1. Verify the source identity and set a read-only policy with the
   `mcp_read` scope. To check the audit record, enable both
   `audit_enabled` and `audit_log_reads`. Grant the source account
   `access mcp sentinel context`, `use arcgis mcp` and
   `view approved arcgis item data` along with the necessary content access.
   Manage site grants and tool scopes separately from Drupal credentials.
2. Register `arcgis_get_item` in the governed catalog. Check that the
   source is ready, then call `tools/list` while authenticated. Use the
   name it returns in your existing site configuration. The example uses
   `editorial` as the namespace. Substitute your site’s unique namespace,
   keep the other mappings and store credentials separately.
3. Check which tools appear with and without the site grant. With access,
   call `drupal_module_read_editorial__arcgis_get_item` for
   a public map or scene approved on your site. Adjust the example arguments and
   namespace to match your site. Treat the result as untrusted data and
   verify the audit entry.
4. Revoke `use arcgis mcp` and repeat both checks. The tool should
   disappear from the list and a direct call should return no report data.

### Example site configuration

```json
{
  "requireGovernance": true,
  "serverTools": {
    "url": "/mcp",
    "modules": {
      "namespace": "editorial",
      "tools": {
        "arcgis_get_item": {
          "name": "tool_api__arcgis_get_item",
          "operation": "read",
          "scope": "mcp_read",
          "capabilities": []
        }
      }
    }
  }
}
```

### Example tool arguments

```json
{
  "item_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"
}
```

## Remove the integration

Remove the alias, disable the tool in the source catalog and revoke its
dedicated permission. Uninstall only `arcgis_mcp`. Check the tool list
again and confirm that ArcGIS still works. Keep shared governance
settings and audit records intact.
