<?php

namespace Drupal\arcgis\Form;

use Drupal\arcgis\PortalBoundary;
use Drupal\arcgis\SupportedTypes;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Manages explicit approvals without fetching user-supplied URLs.
 */
final class CatalogForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'arcgis_catalog';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['arcgis.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $settings = $this->config('arcgis.settings');
    $form['help'] = [
      '#markup' => $this->t('Verify each item and its layers while signed out. Check the publisher, terms and accessible alternatives. Place approved items using the ArcGIS block in Block layout or Layout Builder.'),
    ];
    $form['items'] = [
      '#type' => 'table',
      '#caption' => $this->t('Approved items'),
      '#header' => [$this->t('ArcGIS Online item'), $this->t('Item ID'), $this->t('Type'), $this->t('Remove approval')],
      '#empty' => $this->t('Add your first public item below.'),
    ];
    foreach ($settings->get('catalog') as $id => $entry) {
      $form['items'][$id]['name'] = [
        '#type' => 'link',
        '#title' => $entry['name'],
        '#attributes' => ['aria-label' => $this->t('@name (@id)', ['@name' => $entry['name'], '@id' => $id])],
        '#url' => Url::fromUri('https://www.arcgis.com/home/item.html', ['query' => ['id' => $id]]),
      ];
      $form['items'][$id]['identifier'] = ['#plain_text' => $id];
      $form['items'][$id]['kind'] = [
        '#plain_text' => $entry['kind'] === SupportedTypes::SCENE ? $this->t('Web Scene') : $this->t('Web Map'),
      ];
      $form['items'][$id]['remove'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Remove approval for @name (@id)', ['@name' => $entry['name'], '@id' => $id]),
        '#title_display' => 'invisible',
        '#description' => $this->t('Save to stop showing this item on the site. Its description stays in place.'),
      ];
    }
    $form['add'] = [
      '#type' => 'details',
      '#title' => $this->t('Approve a public item'),
      '#open' => !$settings->get('catalog'),
      '#description' => $this->t('Removing approval leaves the text alternative on existing placements. To update an item, remove its approval and add the same ID again.'),
    ];
    $form['add']['identifier'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Item ID'),
      '#maxlength' => 32,
      '#description' => $this->t('Copy the 32 hexadecimal characters after id= on the ArcGIS Online item page. Do not paste a URL or token.'),
    ];
    $form['add']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Item name'),
      '#description' => $this->t('Use a short, distinct title for the block picker and public source link.'),
    ];
    $form['add']['kind'] = [
      '#type' => 'select',
      '#title' => $this->t('Item type'),
      '#description' => $this->t('Match the type on the public item page. Choose Web Map for a 2D map or Web Scene for a 3D view.'),
      '#options' => [
        SupportedTypes::MAP => $this->t('Web Map'),
        SupportedTypes::SCENE => $this->t('Web Scene'),
      ],
    ];
    $form['policy'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Display settings'),
      '#description' => $this->t('Interactive views contact Esri and layer providers. These settings apply across the site.'),
    ];
    $help = [
      'interactive' => $this->t('Allow visitors to explore maps and scenes. Clear this to show only the description and source link.'),
      'autoload' => $this->t('Load the view when the page opens. Leave this off to wait for visitors to request it. Individual placements can override this default.'),
      'legend' => $this->t('Explain symbols and colors for layers that provide a legend.'),
      'layers' => $this->t('Show the available map layers so visitors can change which ones are visible.'),
    ];
    foreach ([
      'interactive' => $this->t('Enable interactive views'),
      'autoload' => $this->t('Load automatically unless a block specifies otherwise'),
      'legend' => $this->t('Include a legend'),
      'layers' => $this->t('Include a layer list'),
    ] as $key => $title) {
      $form['policy'][$key] = [
        '#type' => 'checkbox',
        '#title' => $title,
        '#description' => $help[$key],
        '#default_value' => $settings->get($key),
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $id = strtolower(trim((string) $form_state->getValue('identifier')));
    $name = trim((string) $form_state->getValue('name'));
    $kind = (string) $form_state->getValue('kind');
    if ($id !== '' || $name !== '') {
      if (!PortalBoundary::isPublicItemId($id)) {
        $form_state->setErrorByName('identifier', $this->t('Enter a valid ArcGIS Online item ID.'));
      }
      if ($name === '' || strip_tags($name) !== $name || PortalBoundary::looksLikeSecret($name)) {
        $form_state->setErrorByName('name', $this->t('Enter a plain text name.'));
      }
      if (!SupportedTypes::isSupportedKind($kind)) {
        $form_state->setErrorByName('kind', $this->t('Choose a public Web Map or Web Scene.'));
      }
      if (isset($this->config('arcgis.settings')->get('catalog')[$id]) &&
        !$form_state->getValue(['items', $id, 'remove'])) {
        $form_state->setErrorByName('identifier', $this->t('This item is already approved.'));
      }
      $form_state->setValue('identifier', $id);
      $form_state->setValue('name', $name);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('arcgis.settings');
    $catalog = $config->get('catalog');
    foreach (array_keys($catalog) as $id) {
      if ($form_state->getValue(['items', $id, 'remove'])) {
        unset($catalog[$id]);
      }
    }
    $id = (string) $form_state->getValue('identifier');
    if ($id !== '' && PortalBoundary::isPublicItemId($id) && SupportedTypes::isSupportedKind((string) $form_state->getValue('kind'))) {
      $catalog[$id] = [
        'name' => $form_state->getValue('name'),
        'kind' => $form_state->getValue('kind'),
      ];
    }
    foreach (['interactive', 'autoload', 'legend', 'layers'] as $key) {
      $config->set($key, (bool) $form_state->getValue($key));
    }
    $config->set('catalog', $catalog)->save();
    parent::submitForm($form, $form_state);
  }

}
