<?php

declare(strict_types=1);

namespace Drupal\arcgis_media\Plugin\Field\FieldFormatter;

use Drupal\arcgis\ApprovedItem;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Keeps an approved ArcGIS Media reference useful without the SDK.
 */
#[FieldFormatter(
  id: 'arcgis_summary',
  label: new TranslatableMarkup('ArcGIS text and source'),
  field_types: ['visualization'],
)]
final class ArcgisSummary extends FormatterBase {

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $formatter = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $formatter->configFactory = $container->get('config.factory');
    return $formatter;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $output = [];
    $config = $this->configFactory->get('arcgis.settings');
    foreach ($items as $delta => $item) {
      $values = $item->getValue();
      [$provider, $identifier] = array_pad(explode('/', $values['value'] ?? '', 2), 2, '');
      $description = $values['alternative'] ?? '';
      $output[$delta] = $provider === 'arcgis_item'
        ? ApprovedItem::description($config, ApprovedItem::lookup($config, $identifier), $description)
        : ['#plain_text' => $description];
    }
    return $output;
  }

}
