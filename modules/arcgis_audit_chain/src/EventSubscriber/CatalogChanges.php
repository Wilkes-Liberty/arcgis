<?php

declare(strict_types=1);

namespace Drupal\arcgis_audit_chain\EventSubscriber;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\audit_chain\AuditChainLoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Records one catalog and policy summary per settings change.
 */
final class CatalogChanges implements EventSubscriberInterface {

  /**
   * Constructs the catalog observer.
   */
  public function __construct(
    private readonly AuditChainLoggerInterface $audit,
    private readonly LoggerChannelFactoryInterface $channels,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ConfigEvents::SAVE => 'record',
      ConfigEvents::DELETE => 'record',
    ];
  }

  /**
   * Counts changed entries without recording names, item IDs or URLs.
   */
  public function record(ConfigCrudEvent $event, string $eventName): void {
    $config = $event->getConfig();
    if (!$config instanceof Config || $config->getName() !== 'arcgis.settings') {
      return;
    }
    try {
      $before = $config->getOriginal('', FALSE);
      $after = $eventName === ConfigEvents::DELETE ? [] : $config->getRawData();
      $old = (array) ($before['catalog'] ?? []);
      $new = (array) ($after['catalog'] ?? []);
      $added = count(array_diff_key($new, $old));
      $removed = count(array_diff_key($old, $new));
      $changed = 0;
      foreach (array_intersect_key($new, $old) as $key => $entry) {
        if ($entry !== $old[$key]) {
          $changed++;
        }
      }
      $policy = [];
      foreach (['interactive', 'autoload', 'legend', 'layers', 'allowed_portals', 'allowed_kinds'] as $key) {
        if (($before[$key] ?? NULL) !== ($after[$key] ?? NULL)) {
          $policy[] = $key;
        }
      }
      if ($added || $removed || $changed || $policy) {
        $this->audit->log('arcgis', 'settings_changed', [
          'added' => $added,
          'removed' => $removed,
          'changed' => $changed,
          'policy' => $policy,
        ]);
      }
    }
    catch (\Throwable) {
      try {
        $this->channels->get('arcgis_audit_chain')->error('Unable to record the settings change in Audit Chain.');
      }
      catch (\Throwable) {
        // A second logging failure must leave the original operation intact.
      }
    }
  }

}
