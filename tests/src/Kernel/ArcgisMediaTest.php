<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\field_guard\ProtectedFieldMap;
use Drupal\visualizations\Catalog;
use Drupal\arcgis\Controller\EditorGuide;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;

/**
 * Reuses the Drupal Media source and filtered editor embed together.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class ArcgisMediaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!class_exists(Catalog::class)) {
      self::markTestSkipped('The optional Media integration requires Visualizations.');
    }
    parent::setUp();
  }

  private const ITEM = '0123456789abcdef0123456789abcdef';
  private const ALTERNATIVE = 'The survey shows a trail beside the river.';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'arcgis',
    'arcgis_media',
    'block',
    'contextual',
    'field',
    'file',
    'filter',
    'image',
    'layout_builder',
    'layout_discovery',
    'media',
    'node',
    'system',
    'text',
    'user',
    'visualizations',
  ];

  /**
   * Checks Media embeds with access control and live revocation.
   */
  public function testNativeEditorEmbedAndRevocation(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['arcgis', 'arcgis_media', 'field', 'filter', 'image', 'media', 'system', 'user']);
    $this->config('arcgis.settings')->set('catalog', [self::ITEM => ['name' => 'River trails', 'kind' => 'map']])->save();

    $type = MediaType::create([
      'id' => 'map',
      'label' => 'Map',
      'source' => 'visualization',
      'source_configuration' => ['source_field' => 'field_map'],
    ]);
    $type->save();
    $field = FieldStorageConfig::create([
      'entity_type' => 'media',
      'field_name' => 'field_map',
      'type' => 'visualization',
    ]);
    $field->save();
    FieldConfig::create([
      'field_storage' => $field,
      'bundle' => $type->id(),
      'label' => 'Map',
      'required' => TRUE,
    ])->save();
    EntityViewDisplay::create([
      'targetEntityType' => 'media',
      'bundle' => $type->id(),
      'mode' => 'arcgis_summary',
      'status' => TRUE,
    ])->setComponent('field_map', [
      'label' => 'hidden',
      'type' => 'arcgis_summary',
    ])->save();

    // This is the text-format filter used by core's CKEditor Media integration.
    FilterFormat::create([
      'format' => 'map_embed',
      'name' => 'Map embed',
      'filters' => [
        'media_embed' => [
          'status' => TRUE,
          'settings' => [
            'default_view_mode' => 'arcgis_summary',
            'allowed_view_modes' => ['arcgis_summary' => 'arcgis_summary'],
            'allowed_media_types' => ['map' => 'map'],
          ],
        ],
      ],
    ])->save();

    $media = Media::create([
      'bundle' => $type->id(),
      'name' => 'River trails',
      'status' => 1,
      'field_map' => [
        'value' => 'arcgis_item/' . self::ITEM,
        'alternative' => self::ALTERNATIVE,
        'loading' => 'immediate',
      ],
    ]);
    $media->save();

    $anonymous = Role::load('anonymous');
    self::assertNotNull($anonymous);
    $anonymous->grantPermission('view media')->save();
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());

    $interactive = $media->get('field_map')->view(['type' => 'visualization', 'label' => 'hidden']);
    $viewer = (string) $this->container->get('renderer')->renderInIsolation($interactive);
    self::assertStringContainsString('data-arcgis-id="' . self::ITEM . '"', $viewer);

    $published = $this->embed($media);
    self::assertStringContainsString(self::ALTERNATIVE, $published);
    self::assertStringContainsString('https://www.arcgis.com/home/item.html?id=' . self::ITEM, $published);
    self::assertStringNotContainsString('data-arcgis-id', $published);

    // Exercise the optional policy on the same warmed entity and request.
    if (class_exists(ProtectedFieldMap::class)) {
      $this->enableModules(['field_guard']);
      $this->installConfig(['field_guard']);
      $policy = $this->config('field_guard.settings');
      $policy->set('protected', [
        'media' => ['map' => ['field_map' => ['view' => 'administer media']]],
      ])->save();
      $restricted = $this->embed($media);
      self::assertStringNotContainsString(self::ALTERNATIVE, $restricted);
      self::assertStringNotContainsString(self::ITEM, $restricted);
      $policy->set('protected', [])->save();
      self::assertStringContainsString(self::ALTERNATIVE, $this->embed($media));
      $this->disableModules(['field_guard']);
    }

    $draft = clone $media;
    $draft->setNewRevision(TRUE);
    $draft->isDefaultRevision(FALSE);
    $draft->setUnpublished();
    $draft->set('field_map', [
      'value' => 'arcgis_item/' . self::ITEM,
      'alternative' => 'Pending data awaiting review.',
    ])->save();
    $current = $this->embed($media);
    self::assertStringContainsString(self::ALTERNATIVE, $current);
    self::assertStringNotContainsString('Pending data awaiting review.', $current);

    $this->config('arcgis.settings')->set('catalog', [])->save();
    $revoked = $this->embed($media);
    self::assertStringContainsString(self::ALTERNATIVE, $revoked);
    self::assertStringNotContainsString('arcgis.com', $revoked);

    // Editorial workflow saves a new revision. Clear request-local access
    // decisions as Drupal does between the editor's save and a visitor read.
    $media->setNewRevision(TRUE);
    $media->setUnpublished()->save();
    $this->container->get('entity_type.manager')->getAccessControlHandler('media')->resetCache();
    self::assertFalse($media->access('view'));
    self::assertStringNotContainsString(self::ALTERNATIVE, $this->embed($media));

    $this->container->get('router.builder')->rebuild();
    $guide = EditorGuide::create($this->container);
    self::assertArrayNotHasKey('related', $guide->build());
    $anonymous->grantPermission('access visualization reports')->save();
    $report = $guide->build()['related']['#items'][0]['#url'];
    self::assertSame('visualizations.placements', $report->getRouteName());
    self::assertSame(['type' => 'arcgis_item'], $report->getOption('query'));
  }

  /**
   * Renders the same structured embed markup authored by CKEditor.
   */
  private function embed(Media $media): string {
    $build = [
      '#type' => 'processed_text',
      '#text' => '<drupal-media data-entity-type="media" data-entity-uuid="' . $media->uuid() . '" data-view-mode="arcgis_summary"></drupal-media>',
      '#format' => 'map_embed',
    ];
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
