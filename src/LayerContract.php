<?php

declare(strict_types=1);

namespace Drupal\arcgis;

/**
 * Evaluates a proposed feature layer without publishing it.
 *
 * Dataset inspection through ShapefilePackage is independent of this
 * contract. Passing inspection does not approve a hosted layer, grant
 * catalog placement or contact a portal.
 */
final class LayerContract {

  public const FALLBACK = 'Use an approved public Web Map or Web Scene.';

  /**
   * Refuses publication and records why the proposal cannot be placed.
   *
   * @param array<array-key, mixed> $proposal
   *   A service, layer or field declaration supplied by a caller.
   *
   * @return array
   *   A stable refusal with supported set to FALSE, a reason, plain-text
   *   attribution, a fallback message, and empty field and capability lists.
   *   Callers must keep the text alternative visible.
   */
  public static function evaluate(array $proposal): array {
    $reason = 'Direct feature layer publication is not supported.';
    if (PortalBoundary::containsSecret($proposal) || self::requiresIdentity($proposal)) {
      $reason = 'Layers that require identity, credentials or a private portal cannot be approved.';
    }
    elseif (self::hasDisallowedCapability($proposal)) {
      $reason = 'Editing, download, attachment or unbounded query capabilities are not allowed.';
    }
    elseif (self::hasDisallowedField($proposal)) {
      $reason = 'The proposed field list is empty or includes fields outside the public allowlist.';
    }
    $attribution = '';
    if (is_string($proposal['attribution'] ?? NULL)
      && strip_tags($proposal['attribution']) === $proposal['attribution']) {
      $attribution = trim($proposal['attribution']);
    }
    return [
      'supported' => FALSE,
      'reason' => $reason,
      'attribution' => $attribution,
      'fallback' => self::FALLBACK,
      'fields' => SupportedTypes::LAYER_FIELDS,
      'capabilities' => SupportedTypes::LAYER_CAPABILITIES,
    ];
  }

  /**
   * Detects an identity or Enterprise requirement.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   */
  private static function requiresIdentity(array $proposal): bool {
    foreach (['identity', 'portal', 'url', 'service'] as $key) {
      $value = $proposal[$key] ?? NULL;
      if (is_string($value) && $value !== '' && PortalBoundary::isHeldEnterpriseOrigin($value)) {
        return TRUE;
      }
    }
    return !empty($proposal['requires_identity']) || !empty($proposal['token']);
  }

  /**
   * Detects operations this release will not expose.
   *
   * The public allowlist is empty, so any requested capability is refused.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   */
  private static function hasDisallowedCapability(array $proposal): bool {
    $capabilities = $proposal['capabilities'] ?? [];
    return !is_array($capabilities) || $capabilities !== [];
  }

  /**
   * Detects fields outside the empty public allowlist.
   *
   * @param array<array-key, mixed> $proposal
   *   The proposed layer.
   */
  private static function hasDisallowedField(array $proposal): bool {
    $fields = $proposal['fields'] ?? NULL;
    if (!is_array($fields) || $fields === []) {
      return TRUE;
    }
    foreach ($fields as $field) {
      if (!is_string($field)) {
        return TRUE;
      }
    }
    // No public layer fields are approved in this release.
    return TRUE;
  }

}
