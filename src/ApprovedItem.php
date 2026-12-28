<?php

declare(strict_types=1);

namespace Drupal\arcgis;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigBase;

/**
 * Builds safe public item data from the administrative catalog.
 */
final class ApprovedItem {

  /**
   * Looks up a current, supported catalog entry.
   *
   * @return array{id: string, name: string, kind: string, source: string, portal: string}|null
   *   The approved item data, or NULL when no approval applies.
   */
  public static function lookup(ConfigBase $policy, string $id): ?array {
    if (!PortalBoundary::isPublicItemId($id)) {
      return NULL;
    }
    $entry = $policy->get('catalog')[$id] ?? NULL;
    // Never reinterpret a portal-specific record as a public item.
    if (!is_array($entry)) {
      return NULL;
    }
    $boundary = PortalBoundary::policyFrom($policy);
    $fields = PortalBoundary::publicCatalogFields($entry, $boundary);
    if ($fields === NULL) {
      return NULL;
    }
    $source = PortalBoundary::sourceUrl($id, $fields['portal'], $boundary['allowed_portals']);
    if ($source === NULL) {
      return NULL;
    }
    return [
      'id' => $id,
      'name' => $fields['name'],
      'kind' => $fields['kind'],
      'source' => $source,
      'portal' => $fields['portal'],
    ];
  }

  /**
   * Lists currently approved items for editors, using the full item ID.
   *
   * @return array<string, string>
   *   Item IDs mapped to "Name (full-id)" labels.
   */
  public static function choices(ConfigBase $policy): array {
    $options = [];
    foreach (array_keys($policy->get('catalog') ?? []) as $id) {
      $entry = self::lookup($policy, (string) $id);
      if ($entry) {
        $options[$entry['id']] = $entry['name'] . ' (' . $entry['id'] . ')';
      }
    }
    natcasesort($options);
    return $options;
  }

  /**
   * Renders a text alternative and an optional approved source link.
   *
   * The description remains when an approval is withdrawn. Consumers that add
   * an interactive enhancement still share the same approval and cache tags.
   *
   * @param \Drupal\Core\Config\ConfigBase $policy
   *   Current ArcGIS policy.
   * @param array{id: string, name: string, kind: string, source: string, portal: string}|null $entry
   *   An already approved item, if one applies.
   * @param string $alternative
   *   Plain text supplied by the author.
   */
  public static function description(ConfigBase $policy, ?array $entry, string $alternative): array {
    $cache = [
      'tags' => $policy->getCacheTags(),
      'contexts' => Cache::mergeContexts($policy->getCacheContexts(), [
        'languages:language_interface',
      ]),
      'max-age' => $policy->getCacheMaxAge(),
    ];
    if (!$entry) {
      return ['#plain_text' => $alternative, '#cache' => $cache];
    }

    return [
      '#theme' => 'arcgis_item',
      '#name' => $entry['name'],
      '#alternative' => $alternative,
      '#source' => $entry['source'],
      '#portal' => $entry['portal'],
      '#cache' => $cache,
    ];
  }

}
