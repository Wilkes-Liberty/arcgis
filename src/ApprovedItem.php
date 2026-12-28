<?php

declare(strict_types=1);

namespace Drupal\arcgis;

use Drupal\Core\Config\ConfigBase;

/**
 * Builds safe public item data from the administrative catalog.
 */
final class ApprovedItem {

  /**
   * Looks up a current, supported catalog entry.
   *
   * @return array{id: string, name: string, kind: string, source: string}|null
   *   The whitelisted item data, or NULL when no approval applies.
   */
  public static function lookup(ConfigBase $policy, string $id): ?array {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
      return NULL;
    }
    $entry = $policy->get('catalog')[$id] ?? NULL;
    // Never reinterpret a portal-specific record as a public item.
    if (!is_array($entry) || array_diff_key($entry, ['name' => TRUE, 'kind' => TRUE])
      || !in_array($entry['kind'] ?? NULL, ['map', 'scene'], TRUE)
      || !is_string($entry['name'] ?? NULL) || trim($entry['name']) === ''
    ) {
      return NULL;
    }
    return [
      'id' => $id,
      'name' => $entry['name'],
      'kind' => $entry['kind'],
      'source' => 'https://www.arcgis.com/home/item.html?id=' . $id,
    ];
  }

  /**
   * Renders a text alternative and an optional approved source link.
   *
   * The description remains when an approval is withdrawn. Consumers that add
   * an interactive enhancement still share the same approval and cache tags.
   *
   * @param \Drupal\Core\Config\ConfigBase $policy
   *   Current ArcGIS policy.
   * @param array{id: string, name: string, kind: string, source: string}|null $entry
   *   An already approved item, if one applies.
   * @param string $alternative
   *   Plain text supplied by the author.
   */
  public static function description(ConfigBase $policy, ?array $entry, string $alternative): array {
    $cache = [
      'tags' => $policy->getCacheTags(),
      'contexts' => $policy->getCacheContexts(),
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
      '#cache' => $cache,
    ];
  }

}
