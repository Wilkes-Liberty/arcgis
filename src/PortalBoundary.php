<?php

declare(strict_types=1);

namespace Drupal\arcgis;

/**
 * Holds authenticated Enterprise portals outside the public catalog.
 *
 * Public ArcGIS Online item pages use a single origin. Enterprise adapters
 * that need a distinct portal, identity grant or stored credential remain
 * out of scope. Credentials must never appear in configuration, JSON
 * responses, block markup or browser settings.
 */
final class PortalBoundary {

  public const PUBLIC_ORIGIN = 'https://www.arcgis.com';
  public const SDK_ORIGIN = 'https://js.arcgis.com';

  private const ID_PATTERN = '/\A[a-f0-9]{32}\z/';

  /**
   * Configuration and payload keys that must never leave the server.
   */
  private const SECRET_KEYS = [
    'access_token',
    'api_key',
    'apikey',
    'authorization',
    'client_secret',
    'credential',
    'password',
    'private_key',
    'refresh_token',
    'secret',
    'session',
    'token',
  ];

  /**
   * Confirms a lowercase ArcGIS Online item identifier.
   */
  public static function isPublicItemId(string $id): bool {
    return (bool) preg_match(self::ID_PATTERN, $id);
  }

  /**
   * Builds the public item page, or NULL when the identifier is invalid.
   */
  public static function sourceUrl(string $id): ?string {
    return self::isPublicItemId($id)
      ? self::PUBLIC_ORIGIN . '/home/item.html?id=' . $id
      : NULL;
  }

  /**
   * Reports whether an origin is the public ArcGIS Online item host.
   */
  public static function isPublicOrigin(string $origin): bool {
    $parts = parse_url($origin);
    return is_array($parts)
      && ($parts['scheme'] ?? '') === 'https'
      && ($parts['host'] ?? '') === 'www.arcgis.com'
      && empty($parts['user'])
      && empty($parts['pass']);
  }

  /**
   * Holds every non-public portal, including Enterprise and named orgs.
   */
  public static function isHeldEnterpriseOrigin(string $origin): bool {
    return $origin !== '' && !self::isPublicOrigin($origin);
  }

  /**
   * Returns the public name and kind, or NULL when the record is unsafe.
   *
   * Extra keys such as portal, token or field lists void the approval even
   * when the identifier looks valid. The same ID on a different portal does
   * not establish a public ArcGIS Online approval.
   *
   * @param array<array-key, mixed> $entry
   *   A catalog row as stored in configuration.
   *
   * @return array{name: string, kind: string}|null
   *   The public fields, or NULL when the row must be ignored.
   */
  public static function publicCatalogFields(array $entry): ?array {
    if (self::containsSecret($entry) || array_diff_key($entry, ['name' => TRUE, 'kind' => TRUE])) {
      return NULL;
    }
    $name = $entry['name'] ?? NULL;
    $kind = $entry['kind'] ?? NULL;
    if (!is_string($name) || trim($name) === '' || strip_tags($name) !== $name) {
      return NULL;
    }
    if (!is_string($kind) || !SupportedTypes::isSupportedKind($kind)) {
      return NULL;
    }
    return ['name' => $name, 'kind' => $kind];
  }

  /**
   * Detects credentials, tokens and private URLs in a nested payload.
   *
   * @param array<array-key, mixed> $payload
   *   Configuration, JSON or browser settings.
   */
  public static function containsSecret(array $payload): bool {
    foreach ($payload as $key => $value) {
      if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, TRUE)) {
        return TRUE;
      }
      if (is_array($value) && self::containsSecret($value)) {
        return TRUE;
      }
      if (!is_string($value) || $value === '') {
        continue;
      }
      if (is_string($key) && $key === 'source' && self::sourceUrlFromValue($value)) {
        continue;
      }
      if (self::looksLikeSecret($value)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Detects tokens, passwords and Enterprise URLs in a single string.
   */
  public static function looksLikeSecret(string $value): bool {
    if (preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $value)) {
      return TRUE;
    }
    $parts = parse_url($value);
    if (!is_array($parts) || empty($parts['scheme'])) {
      return FALSE;
    }
    if (!empty($parts['user']) || !empty($parts['pass'])) {
      return TRUE;
    }
    if (isset($parts['query']) && preg_match('/(^|&)(token|access_token|api_key|client_secret)=/i', $parts['query'])) {
      return TRUE;
    }
    $host = strtolower($parts['host'] ?? '');
    return $host !== ''
      && $host !== 'www.arcgis.com'
      && $host !== 'js.arcgis.com';
  }

  /**
   * Accepts only the documented public item URL for a known ID.
   */
  private static function sourceUrlFromValue(string $value): bool {
    $parts = parse_url($value);
    if (!is_array($parts) || ($parts['path'] ?? '') !== '/home/item.html') {
      return FALSE;
    }
    parse_str($parts['query'] ?? '', $query);
    $id = $query['id'] ?? '';
    return is_string($id)
      && self::isPublicItemId($id)
      && self::isPublicOrigin($value)
      && $value === self::sourceUrl($id);
  }

}
