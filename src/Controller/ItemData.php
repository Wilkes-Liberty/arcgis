<?php

declare(strict_types=1);

namespace Drupal\arcgis\Controller;

use Drupal\arcgis\ApprovedItem;
use Drupal\arcgis\PortalBoundary;
use Drupal\arcgis\SdkSource;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Supplies approved catalog metadata for decoupled clients.
 */
final class ItemData extends ControllerBase {

  /**
   * Constructs the catalog data controller.
   */
  public function __construct(
    private readonly SdkSource $sdkSource,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('arcgis.sdk_source'),
    );
  }

  /**
   * Returns one public item and its viewer policy.
   */
  public function get(string $identifier): CacheableJsonResponse {
    $policy = $this->config('arcgis.settings');
    $item = ApprovedItem::lookup($policy, $identifier);
    $payload = $item ? [
      'item' => [
        'id' => $item['id'],
        'name' => $item['name'],
        'kind' => $item['kind'],
        'source' => $item['source'],
        'portal' => $item['portal'],
      ],
      'viewer' => [
        'interactive' => (bool) $policy->get('interactive'),
        'autoload' => (bool) $policy->get('autoload'),
        'legend' => (bool) $policy->get('legend'),
        'layers' => (bool) $policy->get('layers'),
        'sdk' => $this->sdkSource->clientSettings(),
      ],
    ] : ['message' => (string) $this->t('This ArcGIS item is unavailable.')];
    if (PortalBoundary::containsSecret($payload)) {
      $item = NULL;
      $payload = ['message' => (string) $this->t('This ArcGIS item is unavailable.')];
    }
    $response = new CacheableJsonResponse($payload, $item ? 200 : 404);
    $response->addCacheableDependency((new CacheableMetadata())
      ->addCacheableDependency($policy)
      ->addCacheContexts(['languages:language_interface', 'user.permissions']));
    return $response;
  }

}
