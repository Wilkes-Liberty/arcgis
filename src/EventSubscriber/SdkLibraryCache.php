<?php

declare(strict_types=1);

namespace Drupal\arcgis\EventSubscriber;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rebuilds the SDK library definition when ArcGIS settings change.
 */
final class SdkLibraryCache implements EventSubscriberInterface {

  public function __construct(
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ConfigEvents::SAVE => 'onChange',
      ConfigEvents::DELETE => 'onChange',
    ];
  }

  /**
   * Clears library discovery after catalog or SDK source settings change.
   */
  public function onChange(ConfigCrudEvent $event): void {
    if ($event->getConfig()->getName() === 'arcgis.settings') {
      $this->cacheTagsInvalidator->invalidateTags(['library_info']);
    }
  }

}
