<?php

declare(strict_types=1);

namespace Drupal\arcgis;

/**
 * Names the item types this module will consider for the catalog.
 *
 * Web Maps and Web Scenes are enabled by default. Feature layers require an
 * explicit site-wide opt-in and still fail closed unless LayerContract
 * accepts the proposal. Dashboards, StoryMaps, applications and related
 * types have typed refusals and cannot be enabled from configuration.
 */
final class SupportedTypes {

  public const MAP = 'map';
  public const SCENE = 'scene';
  public const FEATURE_LAYER = 'feature_layer';

  /**
   * Catalog fields stored for every approved public item.
   */
  public const CATALOG_FIELDS = ['name', 'kind'];

  /**
   * Geometry and attribute fields a public layer may expose after opt-in.
   *
   * The default allowlist is empty. LayerContract copies a proposal's
   * reviewed field names only when the site has opted in.
   */
  public const LAYER_FIELDS = [];

  /**
   * Service operations a public layer may expose after opt-in.
   *
   * Query is the only operation LayerContract will copy. Edit, download and
   * attachment operations stay refused.
   */
  public const LAYER_CAPABILITIES = ['query'];

  /**
   * Confirms a kind the catalog can store when the site has opted into it.
   */
  public static function isCatalogKind(string $kind): bool {
    return $kind === self::MAP || $kind === self::SCENE || $kind === self::FEATURE_LAYER;
  }

  /**
   * Confirms a kind the native SDK viewer can render.
   *
   * @param string $kind
   *   A catalog kind.
   */
  public static function isInteractiveKind(string $kind): bool {
    return $kind === self::MAP || $kind === self::SCENE;
  }

  /**
   * Confirms a catalog kind that is enabled on this site.
   *
   * @param string $kind
   *   A catalog kind.
   * @param list<string> $allowed_kinds
   *   Kinds the administrator has opted into.
   */
  public static function isAllowedKind(string $kind, array $allowed_kinds): bool {
    if (!self::isCatalogKind($kind)) {
      return FALSE;
    }
    $allowed = $allowed_kinds === [] ? [self::MAP, self::SCENE] : $allowed_kinds;
    return in_array($kind, $allowed, TRUE);
  }

  /**
   * Confirms a catalog kind using the default map and scene allowlist.
   */
  public static function isSupportedKind(string $kind): bool {
    return self::isAllowedKind($kind, [self::MAP, self::SCENE]);
  }

  /**
   * Lists the viewer capabilities for a supported kind.
   *
   * @param string $kind
   *   A catalog kind.
   *
   * @return list<string>
   *   Capabilities the native viewer may enable, or an empty list for a
   *   non-interactive catalog kind.
   */
  public static function capabilities(string $kind): array {
    switch ($kind) {
      case self::MAP:
        return ['extent', 'zoom', 'legend', 'layers', 'popup', 'attribution'];

      case self::SCENE:
        return ['camera', 'zoom', 'legend', 'layers', 'popup', 'attribution'];

      case self::FEATURE_LAYER:
        return self::LAYER_CAPABILITIES;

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
      self::FEATURE_LAYER => 'Feature layer',
    ];
  }

  /**
   * Typed refusals for item types this module will not place.
   *
   * @return array<string, string>
   *   Machine names mapped to English reasons. Callers translate the text.
   */
  public static function refusedTypes(): array {
    return [
      'dashboard' => 'Dashboards are applications, not public maps or scenes.',
      'storymap' => 'StoryMaps are applications, not public maps or scenes.',
      'web_app' => 'Custom applications are outside the public catalog.',
      'application' => 'Custom applications are outside the public catalog.',
      'form' => 'Survey forms are outside the public catalog.',
      'insight' => 'Insights workbooks are outside the public catalog.',
      'hub_site' => 'Hub sites are outside the public catalog.',
      'experience' => 'Experience Builder applications are outside the public catalog.',
    ];
  }

  /**
   * Returns the typed refusal for an unsupported kind, if one exists.
   */
  public static function refusal(string $kind): ?string {
    $reasons = self::refusedTypes();
    return $reasons[$kind] ?? (self::isCatalogKind($kind) ? NULL : 'This ArcGIS item type is not approved for catalog placement.');
  }

}
