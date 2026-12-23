<?php

namespace Drupal\arcgis\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Displays an approved public portal item with a persistent text alternative.
 */
#[Block(
  id: 'arcgis_item',
  admin_label: new TranslatableMarkup('ArcGIS map or scene'),
  category: new TranslatableMarkup('Maps'),
)]
class ArcgisBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a placement with access to site-wide policy.
   */
  final public function __construct(array $configuration, $plugin_id, $plugin_definition, protected ConfigFactoryInterface $settings) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('config.factory'));
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['portal_id' => '', 'alternative' => '', 'loading' => 'inherit', 'bounds' => ''];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['config:arcgis.settings']);
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $config = $this->settings->get('arcgis.settings');
    $options = [];
    foreach ($config->get('catalog') as $key => $entry) {
      $options[$key] = $entry['name'] . ' (' . substr($key, -6) . ')';
    }
    natcasesort($options);
    $form['portal_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Approved item'),
      '#options' => $options,
      '#required' => TRUE,
      '#description' => $options ? $this->t('The last six characters identify the item in ArcGIS Online.') : $this->t('Ask an administrator to approve an item under Configuration → Media → ArcGIS first.'),
    ];
    $form['alternative'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text alternative'),
      '#required' => TRUE,
      '#description' => $this->t('Explain what the visualization shows and its key findings. Provide a nearby data table or accessible download for detailed values.'),
    ];
    $form['loading'] = [
      '#type' => 'radios',
      '#title' => $this->t('Load interactive content'),
      '#options' => [
        'inherit' => $config->get('autoload') ? $this->t('Site default (automatic)') : $this->t('Site default (on request)'),
        'immediate' => $this->t('Automatically'),
        'request' => $this->t('On request'),
      ],
      '#description' => $this->t('On request delays contact with external services until the visitor opens the view.'),
      '#required' => TRUE,
    ];
    $form['bounds'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Starting extent for 2D maps'),
      '#description' => $this->t('Optional west, south, east, north coordinates in decimal degrees, for example -123, 37, -121, 39. Leave empty for the saved view. Scenes use their saved camera.'),
    ];
    foreach ($this->defaultConfiguration() as $key => $value) {
      $form[$key]['#default_value'] = $this->configuration[$key];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $text = trim($form_state->getValue('alternative'));
    if ($text === '' || strip_tags($text) !== $text) {
      $form_state->setErrorByName('alternative', $this->t('Enter a plain text alternative.'));
    }
    $bounds = trim($form_state->getValue('bounds'));
    if ($bounds !== '') {
      $values = array_map('trim', explode(',', $bounds));
      if (count($values) === 4 && count(array_filter($values, 'is_numeric')) === 4) {
        [$w, $s, $e, $n] = array_map('floatval', $values);
        if ($w >= -180 && $w < $e && $e <= 180 && $s >= -90 && $s < $n && $n <= 90) {
          return;
        }
      }
      $form_state->setErrorByName('bounds', $this->t('Use west, south, east, north with increasing longitudes and latitudes within world bounds.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    foreach (array_keys($this->defaultConfiguration()) as $key) {
      $this->configuration[$key] = trim($form_state->getValue($key));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $policy = $this->settings->get('arcgis.settings');
    $id = $this->configuration['portal_id'];
    $entry = $policy->get('catalog')[$id] ?? NULL;
    $description = $this->configuration['alternative'];
    // Removing approval must invalidate both cached output and external links.
    if (!$entry || !preg_match('/^[0-9a-f]{32}$/D', $id) || !in_array($entry['kind'], ['map', 'scene'], TRUE)) {
      return ['#plain_text' => $description, '#cache' => ['tags' => $this->getCacheTags()]];
    }
    $build = [
      '#theme' => 'arcgis_item',
      '#name' => $entry['name'],
      '#alternative' => $description,
      '#source' => 'https://www.arcgis.com/home/item.html?id=' . $id,
      '#cache' => ['tags' => $this->getCacheTags()],
    ];
    if ($policy->get('interactive') && !$this->inPreview) {
      $mode = $this->configuration['loading'];
      $build['#attributes'] = [
        'data-arcgis-id' => $id,
        'data-arcgis-kind' => $entry['kind'],
        'data-arcgis-name' => $entry['name'],
        'data-arcgis-bounds' => $this->configuration['bounds'],
        'data-arcgis-auto' => (int) ($mode === 'immediate' || ($mode === 'inherit' && $policy->get('autoload'))),
        'data-arcgis-legend' => (int) $policy->get('legend'),
        'data-arcgis-layers' => (int) $policy->get('layers'),
      ];
      $build['#attached']['library'][] = 'arcgis/viewer';
    }
    return $build;
  }

}
