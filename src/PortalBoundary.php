<?php

declare(strict_types=1);

namespace Drupal\arcgis;

use Drupal\Core\Config\ConfigBase;

/**
 * Isolates public ArcGIS Online from optional Enterprise portal roots.
 *
 * The catalog defaults to the public ArcGIS Online item host. Administrators
 * may allowlist explicit HTTPS Enterprise portal roots. Unapproved hosts,
 * credentials and tokens never become source URLs, configuration values or
 * browser settings. Allowlisted Enterprise items stay out of the public SDK
 * session: Drupal shows the description and source link only.
 */
final class PortalBoundary {

  public const PUBLIC_ORIGIN = 'https://www.arcgis.com';
  public const PUBLIC_HOST = 'www.arcgis.com';
  public const SDK_ORIGIN = 'https://js.arcgis.com';
  public const SDK_HOST = 'js.arcgis.com';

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
   * Confirms a lowercase ArcGIS item identifier.
   */
  public static function isPublicItemId(string $id): bool {
    return (bool) preg_match(self::ID_PATTERN, $id);
  }

  /**
   * Reads the allowlisted portal roots and opted-in kinds from site policy.
   *
   * Unknown portal strings are dropped. An empty kind list falls back to
   * public Web Maps and Web Scenes so a partial upgrade stays fail-closed
   * without disabling the catalog.
   *
   * @return array{allowed_portals: list<string>, allowed_kinds: list<string>}
   *   Normalized policy used by lookup, forms and JSON responses.
   */
  public static function policyFrom(ConfigBase $policy): array {
    $portals = [];
    foreach ($policy->get('allowed_portals') ?? [] as $value) {
      if (is_string($value)) {
        $root = self::normalizePortalRoot($value);
        if ($root !== NULL && !self::isPublicPortal($root)) {
          $portals[] = $root;
        }
      }
    }
    $kinds = [];
    foreach ($policy->get('allowed_kinds') ?? [SupportedTypes::MAP, SupportedTypes::SCENE] as $kind) {
      if (is_string($kind) && SupportedTypes::isCatalogKind($kind)) {
        $kinds[] = $kind;
      }
    }
    $kinds = array_values(array_unique($kinds));
    if ($kinds === []) {
      $kinds = [SupportedTypes::MAP, SupportedTypes::SCENE];
    }
    return [
      'allowed_portals' => array_values(array_unique($portals)),
      'allowed_kinds' => $kinds,
    ];
  }

  /**
   * Normalizes an administrator-supplied HTTPS portal root, or NULL.
   *
   * The root is scheme, host, optional non-default port and optional path.
   * Credentials, query strings, fragments, IP hosts, the SDK host and
   * non-HTTPS URLs are refused.
   */
  public static function normalizePortalRoot(string $value): ?string {
    $value = trim($value);
    if ($value === '' || strpbrk($value, " \t\n\r") !== FALSE) {
      return NULL;
    }
    $parts = parse_url($value);
    if (!is_array($parts)
      || ($parts['scheme'] ?? '') !== 'https'
      || empty($parts['host'])
      || !empty($parts['user'])
      || !empty($parts['pass'])
      || isset($parts['query'])
      || isset($parts['fragment'])) {
      return NULL;
    }
    $host = strtolower((string) $parts['host']);
    if ($host === self::SDK_HOST
      || filter_var($host, FILTER_VALIDATE_IP)
      || !preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/', $host)) {
      return NULL;
    }
    $root = 'https://' . $host;
    $port = $parts['port'] ?? NULL;
    if (is_int($port) && $port !== 443 && $port > 0) {
      $root .= ':' . $port;
    }
    $path = $parts['path'] ?? '';
    if ($path !== '' && $path !== '/') {
      $path = rtrim($path, '/');
      if (!preg_match('#\A(?:/[A-Za-z0-9._~-]+)+\z#', $path)) {
        return NULL;
      }
      $root .= $path;
    }
    return $root;
  }

  /**
   * Reports whether a normalized root is the public ArcGIS Online host.
   */
  public static function isPublicPortal(string $root): bool {
    return $root === self::PUBLIC_ORIGIN;
  }

  /**
   * Reports whether a portal root may be used for a source URL.
   *
   * Public ArcGIS Online is always allowed. Other roots must match the
   * administrator allowlist exactly after normalization.
   *
   * @param string $portal
   *   A candidate portal root.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  public static function isAllowedPortal(string $portal, array $allowlist): bool {
    $root = self::normalizePortalRoot($portal);
    if ($root === NULL) {
      return FALSE;
    }
    if (self::isPublicPortal($root)) {
      return TRUE;
    }
    $allowed = [];
    foreach ($allowlist as $candidate) {
      $normalized = self::normalizePortalRoot($candidate);
      if ($normalized !== NULL && !self::isPublicPortal($normalized)) {
        $allowed[] = $normalized;
      }
    }
    return in_array($root, $allowed, TRUE);
  }

  /**
   * Builds the item page for an allowed portal, or NULL when unsafe.
   *
   * @param string $id
   *   A lowercase item identifier.
   * @param string|null $portal
   *   An optional portal root. NULL uses public ArcGIS Online.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  public static function sourceUrl(string $id, ?string $portal = NULL, array $allowlist = []): ?string {
    if (!self::isPublicItemId($id)) {
      return NULL;
    }
    $root = $portal === NULL || $portal === ''
      ? self::PUBLIC_ORIGIN
      : self::normalizePortalRoot($portal);
    if ($root === NULL || !self::isAllowedPortal($root, $allowlist)) {
      return NULL;
    }
    return $root . '/home/item.html?id=' . $id;
  }

  /**
   * Reports whether an origin is the public ArcGIS Online item host.
   */
  public static function isPublicOrigin(string $origin): bool {
    $parts = parse_url($origin);
    return is_array($parts)
      && ($parts['scheme'] ?? '') === 'https'
      && strtolower((string) ($parts['host'] ?? '')) === self::PUBLIC_HOST
      && empty($parts['user'])
      && empty($parts['pass']);
  }

  /**
   * Holds every non-public portal, including Enterprise and named orgs.
   *
   * Allowlisting a portal does not place it in the public SDK session.
   */
  public static function isHeldEnterpriseOrigin(string $origin): bool {
    return $origin !== '' && !self::isPublicOrigin($origin);
  }

  /**
   * Returns public catalog fields, or NULL when the record is unsafe.
   *
   * Extra keys such as token or field lists void a map or scene even when
   * the identifier looks valid. A portal field is kept only when it matches
   * the allowlist. Feature layer rows must also pass LayerContract. The same
   * ID on a different, unapproved portal does not establish approval.
   *
   * @param array<array-key, mixed> $entry
   *   A catalog row as stored in configuration.
   * @param array{allowed_portals?: list<string>, allowed_kinds?: list<string>} $policy
   *   Current portal and kind policy.
   *
   * @return array{name: string, kind: string, portal: string, fields?: list<string>, capabilities?: list<string>, attribution?: string, max_records?: int}|null
   *   The allowed fields, or NULL when the row must be ignored.
   */
  public static function publicCatalogFields(array $entry, array $policy = []): ?array {
    if (self::containsSecret($entry, $policy['allowed_portals'] ?? [])) {
      return NULL;
    }
    $kind = $entry['kind'] ?? NULL;
    $kinds = $policy['allowed_kinds'] ?? [SupportedTypes::MAP, SupportedTypes::SCENE];
    if (!is_string($kind) || !SupportedTypes::isAllowedKind($kind, $kinds)) {
      return NULL;
    }
    $allowed_keys = ['name' => TRUE, 'kind' => TRUE, 'portal' => TRUE];
    if ($kind === SupportedTypes::FEATURE_LAYER) {
      $allowed_keys += [
        'fields' => TRUE,
        'capabilities' => TRUE,
        'attribution' => TRUE,
        'max_records' => TRUE,
      ];
    }
    if (array_diff_key($entry, $allowed_keys)) {
      return NULL;
    }
    $name = $entry['name'] ?? NULL;
    if (!is_string($name) || trim($name) === '' || strip_tags($name) !== $name) {
      return NULL;
    }
    $portal = $entry['portal'] ?? self::PUBLIC_ORIGIN;
    if (!is_string($portal)) {
      return NULL;
    }
    $root = $portal === '' ? self::PUBLIC_ORIGIN : self::normalizePortalRoot($portal);
    if ($root === NULL || !self::isAllowedPortal($root, $policy['allowed_portals'] ?? [])) {
      return NULL;
    }
    $fields = [
      'name' => $name,
      'kind' => $kind,
      'portal' => $root,
    ];
    if ($kind !== SupportedTypes::FEATURE_LAYER) {
      return $fields;
    }
    $decision = LayerContract::evaluate($entry, $policy);
    if (empty($decision['supported'])) {
      return NULL;
    }
    $fields['fields'] = $decision['fields'];
    $fields['capabilities'] = $decision['capabilities'];
    $fields['attribution'] = $decision['attribution'];
    $fields['max_records'] = $decision['max_records'];
    return $fields;
  }

  /**
   * Detects credentials, tokens and unapproved URLs in a nested payload.
   *
   * @param array<array-key, mixed> $payload
   *   Configuration, JSON or browser settings.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  public static function containsSecret(array $payload, array $allowlist = []): bool {
    foreach ($payload as $key => $value) {
      if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, TRUE)) {
        return TRUE;
      }
      if (is_array($value) && self::containsSecret($value, $allowlist)) {
        return TRUE;
      }
      if (!is_string($value) || $value === '') {
        continue;
      }
      if (is_string($key) && $key === 'source' && self::sourceUrlFromValue($value, $allowlist)) {
        continue;
      }
      if (self::looksLikeSecret($value, $allowlist)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Detects tokens, passwords and unapproved URLs in a single string.
   *
   * @param string $value
   *   A configuration or payload string.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  public static function looksLikeSecret(string $value, array $allowlist = []): bool {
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
    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($host === '') {
      return TRUE;
    }
    if ($host === self::SDK_HOST) {
      return $parts['scheme'] !== 'https' || !empty($parts['user']) || !empty($parts['pass']);
    }
    $root = self::portalRootFromUrl($value);
    if ($root !== NULL && self::isAllowedPortal($root, $allowlist)) {
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Accepts only an item URL on the public host or an allowlisted portal.
   *
   * @param string $value
   *   A candidate item URL.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  public static function isApprovedItemUrl(string $value, array $allowlist = []): bool {
    return self::sourceUrlFromValue($value, $allowlist);
  }

  /**
   * Accepts only an item URL on the public host or an allowlisted portal.
   *
   * @param string $value
   *   A candidate item URL.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  private static function sourceUrlFromValue(string $value, array $allowlist): bool {
    $parts = parse_url($value);
    if (!is_array($parts)) {
      return FALSE;
    }
    $path = $parts['path'] ?? '';
    if ($path === '' || !str_ends_with($path, '/home/item.html')) {
      return FALSE;
    }
    parse_str($parts['query'] ?? '', $query);
    $id = $query['id'] ?? '';
    if (!is_string($id) || !self::isPublicItemId($id) || count($query) !== 1) {
      return FALSE;
    }
    $root = self::portalRootFromUrl($value);
    return $root !== NULL
      && self::isAllowedPortal($root, $allowlist)
      && $value === self::sourceUrl($id, $root, $allowlist);
  }

  /**
   * Derives a portal root from an item or sharing URL.
   */
  private static function portalRootFromUrl(string $value): ?string {
    $parts = parse_url($value);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
      return NULL;
    }
    $path = $parts['path'] ?? '';
    if (str_ends_with($path, '/home/item.html')) {
      $path = substr($path, 0, -strlen('/home/item.html'));
    }
    $candidate = 'https://' . $parts['host'];
    if (isset($parts['port'])) {
      $candidate .= ':' . $parts['port'];
    }
    if ($path !== '') {
      $candidate .= $path;
    }
    return self::normalizePortalRoot($candidate);
  }

}
