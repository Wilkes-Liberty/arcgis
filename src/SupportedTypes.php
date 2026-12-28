<?php

declare(strict_types=1);

namespace Drupal\arcgis;

/**
 * Names the public item types this module will render.
 *
 * Web Maps and Web Scenes are the only catalog entries. Feature layers,
 * dashboards, StoryMaps and applications stay refused. A future read-only
 * layer provider needs its own approval, field allowlist and query bounds.
 */
final class SupportedTypes {

  public const MAP = 'map';
  public const SCENE = 'scene';

  /**
   * Catalog fields stored for an approved public item.
   */
  public const CATALOG_FIELDS = ['name', 'kind'];

  /**
   * Geometry and attribute fields a public layer could expose.
   *
   * The current release does not publish layers, so the allowlist is empty
   * until a separate provider is reviewed.
   */
  public const LAYER_FIELDS = [];

  /**
   * Service operations a public layer could expose.
   *
   * Query, edit, download and attachment operations stay refused.
   */
  public const LAYER_CAPABILITIES = [];

  /**
   * Confirms a catalog kind that the native viewer can render.
   */
  public static function isSupportedKind(string $kind): bool {
    return $kind === self::MAP || $kind === self::SCENE;
  }

  /**
   * Lists the viewer capabilities for a supported kind.
   *
   * @param string $kind
   *   A catalog kind.
   *
   * @return list<string>
   *   Capabilities the native viewer may enable.
   */
  public static function capabilities(string $kind): array {
    switch ($kind) {
      case self::MAP:
        return ['extent', 'zoom', 'legend', 'layers', 'popup', 'attribution'];

      case self::SCENE:
        return ['camera', 'zoom', 'legend', 'layers', 'popup', 'attribution'];

      default:
        throw new \InvalidArgumentException('Unsupported ArcGIS item type.');
    }
  }

  /**
   * Human-readable type labels used on forms and in the catalog table.
   *
   * @return array<string, string>
   *   Machine names mapped to English labels. Callers translate the labels.
   */
  public static function labels(): array {
    return [
      self::MAP => 'Web Map',
      self::SCENE => 'Web Scene',
    ];
  }

}
