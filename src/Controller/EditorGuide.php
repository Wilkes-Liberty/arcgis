<?php

declare(strict_types=1);

namespace Drupal\arcgis\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

/**
 * Guides authors through placement and verification.
 */
final class EditorGuide extends ControllerBase {

  /**
   * Page title so catalog terms stay independently translatable.
   */
  public function title() {
    return $this->t('Place an @block', [
      '@block' => $this->t('ArcGIS map or scene'),
    ]);
  }

  /**
   * Builds a checklist that works with just the ArcGIS module enabled.
   */
  public function build(): array {
    $steps = [
      'choose' => [
        $this->t('Choose an approved source'),
        $this->t('Find an approved Web Map or @scene in Block layout, Layout Builder, or the visualization library if it is installed. Compare the full item ID when two items share a name. @layers and Enterprise items, when allowed, keep the description and source link without loading the public SDK. If a map is missing, ask the catalog administrator to check its sharing, portal allowlist and layer access.', [
          '@scene' => $this->t('Web Scene'),
          '@layers' => $this->t('Feature layers'),
        ]),
      ],
      'describe' => [
        $this->t('Describe the information in the map'),
        $this->t('Name the geographic area and explain the pattern in plain text. Explain essential symbols instead of relying on color alone. Add an accessible table or download with the same locations and values.'),
      ],
      'consent' => [
        $this->t('Choose when the view loads'),
        $this->t('On request waits until a visitor opens the view before contacting ArcGIS. Automatic loading starts that connection when the page opens. The site administrator can disable interactive views for every placement.'),
      ],
      'credit' => [
        $this->t('Keep the source and credits visible'),
        $this->t('Leave the @catalog source link in place. The interactive view adds provider credits after it loads. When the SDK is blocked or a site-hosted copy is missing, visitors still have the description and the original item link.', [
          '@catalog' => $this->t('ArcGIS Online'),
        ]),
      ],
      'replace' => [
        $this->t('Review a replacement before publishing'),
        $this->t('Withdrawing approval keeps the description and removes the source link and viewer. To change the item, place the new approval and check the page as a visitor before removing the previous one.'),
      ],
      'verify' => [
        $this->t('Check the saved page as a visitor'),
        $this->t('At a narrow width, use Tab to reach the view controls and Enter or Space to show or hide the map. Press Escape to close an open view. Check the description and data link with the interactive view unavailable. Check that every required layer is visible while signed out.'),
      ],
    ];
    if ($this->moduleHandler()->moduleExists('arcgis_media')) {
      $steps['media'] = [
        $this->t('Reuse an approved item in text'),
        $this->moduleHandler()->moduleExists('media_library')
          ? $this->t('Use the Media Library button if your text format offers it. Select a published item and choose ArcGIS text and source when available. Check the text and link in a draft. This display stays static for visitors. For interactive controls, place the map or scene block instead.')
          : $this->t('Ask a site builder to configure the ArcGIS text and source display for reusable Media. It shows the description and approved link. For interactive controls, place the map or scene block.'),
      ];
    }
    $build = [];
    foreach ($steps as $key => [$title, $description]) {
      $build[$key] = [
        '#type' => 'details',
        '#title' => $title,
        '#open' => TRUE,
        '#attributes' => ['id' => 'arcgis-guide-' . $key],
        'description' => ['#plain_text' => $description],
      ];
    }

    $links = ['arcgis.settings' => [$this->t('ArcGIS settings'), []]];
    if ($this->moduleHandler()->moduleExists('visualizations')) {
      $links['visualizations.placements'] = [
        $this->t('Find ArcGIS placements'),
        ['query' => ['type' => 'arcgis_item']],
      ];
    }

    if ($this->moduleHandler()->moduleExists('arcgis_media')) {
      $links['entity.media.collection'] = [$this->t('Browse Media'), []];
    }
    if ($this->moduleHandler()->moduleExists('content_doctor')) {
      $links['content_doctor.report'] = [
        $this->t('Review embedded frames'),
        ['query' => ['rule' => 'iframe']],
      ];
    }

    $metadata = (new CacheableMetadata())->addCacheTags(['config:core.extension']);
    foreach ($links as $route => [$title, $options]) {
      $url = Url::fromRoute($route, [], $options);
      $access = $url->access(NULL, TRUE);
      $metadata->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $build['related']['#items'][] = ['#type' => 'link', '#title' => $title, '#url' => $url];
      }
    }
    if (isset($build['related'])) {
      $build['related']['#theme'] = 'item_list';
    }
    $metadata->applyTo($build);
    return $build;
  }

}
