<?php

declare(strict_types=1);

namespace Drupal\arcgis;

/**
 * Evaluates a proposed feature layer without publishing it.
 *
 * Dataset inspection through ShapefilePackage is independent of this
 * contract. Passing inspection does not approve a hosted layer, grant
 * catalog placement or contact a portal. Interactive SDK views are never
 * attached for a feature layer; approved rows keep the text alternative
 * and source link only.
 */
final class LayerContract {

  public const FALLBACK = 'Use an approved public Web Map or Web Scene.';

  public const MAX_RECORDS_LIMIT = 2000;

  /**
   * Field names that cannot appear on a public layer.
   */
  private const DISALLOWED_FIELDS = [
    'access_token',
    'api_key',
    'apikey',
    'authorization',
    'client_secret',
    'credential',
    'email',
    'password',
    'phone',
    'private_key',
    'refresh_token',
    'secret',
    'ssn',
    'token',
  ];

  /**
   * Operations this contract will never copy into an approval.
   */
  private const REFUSED_CAPABILITIES = [
    'add',
    'attachment',
    'attachments',
    'change',
    'create',
    'delete',
    'download',
    'edit',
    'editing',
    'extract',
    'sync',
    'update',
    'uploads',
  ];

  /**
   * Refuses publication unless the site opted in and the proposal is public.
   *
   * @param array<array-key, mixed> $proposal
   *   A service, layer or field declaration supplied by a caller.
   * @param array{allowed_portals?: list<string>, allowed_kinds?: list<string>} $policy
   *   Current portal and kind policy.
   *
   * @return array{supported: bool, reason: string, attribution: string, fallback: string, fields: list<string>, capabilities: list<string>, max_records: int}
   *   A stable decision. Callers must keep the text alternative visible.
   */
  public static function evaluate(array $proposal, array $policy = []): array {
    $allowlist = $policy['allowed_portals'] ?? [];
    $kinds = $policy['allowed_kinds'] ?? [SupportedTypes::MAP, SupportedTypes::SCENE];
    $attribution = '';
    if (is_string($proposal['attribution'] ?? NULL)
      && strip_tags($proposal['attribution']) === $proposal['attribution']) {
      $attribution = trim($proposal['attribution']);
    }
    $refused = [
      'supported' => FALSE,
      'reason' => 'Direct feature layer publication is not supported.',
      'attribution' => $attribution,
      'fallback' => self::FALLBACK,
      'fields' => SupportedTypes::LAYER_FIELDS,
      'capabilities' => [],
      'max_records' => 0,
    ];

    if (PortalBoundary::containsSecret($proposal, $allowlist) || self::requiresIdentity($proposal, $allowlist)) {
      $refused['reason'] = 'Layers that require identity, credentials or a private portal cannot be approved.';
      $refused['attribution'] = '';
      return $refused;
    }
    if (!SupportedTypes::isAllowedKind(SupportedTypes::FEATURE_LAYER, $kinds)) {
      $refused['reason'] = 'Feature layers are disabled until an administrator opts in on the ArcGIS settings form.';
      return $refused;
    }
    if (self::hasDisallowedCapability($proposal)) {
      $refused['reason'] = 'Editing, download, attachment or unbounded query capabilities are not allowed.';
      return $refused;
    }
    $fields = self::publicFields($proposal);
    if ($fields === NULL) {
      $refused['reason'] = 'The proposed field list is empty or includes fields outside the public allowlist.';
      return $refused;
    }
    $max_records = self::boundedRecords($proposal);
    if ($max_records === NULL) {
      $refused['reason'] = 'A feature layer must declare a maximum record count between 1 and ' . self::MAX_RECORDS_LIMIT . '.';
      return $refused;
    }
    if ($attribution === '') {
      $refused['reason'] = 'A feature layer must include plain-text attribution for the public dataset.';
      return $refused;
    }
    $portal = $proposal['portal'] ?? PortalBoundary::PUBLIC_ORIGIN;
    if (!is_string($portal) || $portal === '') {
      $portal = PortalBoundary::PUBLIC_ORIGIN;
    }
    if (!PortalBoundary::isAllowedPortal($portal, $allowlist)) {
      $refused['reason'] = 'The layer portal is missing, unapproved or not an HTTPS portal root.';
      return $refused;
    }

    return [
      'supported' => TRUE,
      'reason' => 'Read-only public feature layer with an explicit field allowlist.',
      'attribution' => $attribution,
      'fallback' => self::FALLBACK,
      'fields' => $fields,
      'capabilities' => ['query'],
      'max_records' => $max_records,
    ];
  }

  /**
   * Detects an identity or unapproved Enterprise requirement.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   * @param list<string> $allowlist
   *   Administrator-approved Enterprise portal roots.
   */
  private static function requiresIdentity(array $proposal, array $allowlist): bool {
    if (!empty($proposal['requires_identity'])) {
      return TRUE;
    }
    foreach (['portal', 'url', 'service'] as $key) {
      $value = $proposal[$key] ?? NULL;
      if (!is_string($value) || $value === '') {
        continue;
      }
      if (PortalBoundary::isAllowedPortal($value, $allowlist) || PortalBoundary::isApprovedItemUrl($value, $allowlist)) {
        continue;
      }
      return TRUE;
    }
    return FALSE;
  }

  /**
   * Detects operations this release will not expose.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   */
  private static function hasDisallowedCapability(array $proposal): bool {
    $capabilities = $proposal['capabilities'] ?? [];
    if (!is_array($capabilities) || $capabilities === []) {
      return TRUE;
    }
    foreach ($capabilities as $capability) {
      if (!is_string($capability)) {
        return TRUE;
      }
      $name = strtolower($capability);
      if (in_array($name, self::REFUSED_CAPABILITIES, TRUE) || $name !== 'query') {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Copies reviewed public field names, or NULL when the list is unsafe.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   *
   * @return list<string>|null
   *   Unique public field names, or NULL when the proposal must be refused.
   */
  private static function publicFields(array $proposal): ?array {
    $fields = $proposal['fields'] ?? NULL;
    if (!is_array($fields) || $fields === []) {
      return NULL;
    }
    $names = [];
    foreach ($fields as $field) {
      if (!is_string($field) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $field)) {
        return NULL;
      }
      if (in_array(strtolower($field), self::DISALLOWED_FIELDS, TRUE)) {
        return NULL;
      }
      $names[] = $field;
    }
    return array_values(array_unique($names));
  }

  /**
   * Reads a bounded query size, or NULL when missing or too large.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   */
  private static function boundedRecords(array $proposal): ?int {
    $value = $proposal['max_records'] ?? NULL;
    if (is_string($value) && ctype_digit($value)) {
      $value = (int) $value;
    }
    if (!is_int($value) || $value < 1 || $value > self::MAX_RECORDS_LIMIT) {
      return NULL;
    }
    return $value;
  }

}
