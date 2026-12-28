<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\arcgis\ApprovedItem;
use Drupal\arcgis\Controller\EditorGuide;
use Drupal\arcgis\Controller\ItemData;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests approved item reads from the optional standalone installation.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class ApprovedItemWorkflowTest extends KernelTestBase {

  private const ITEM = '0123456789abcdef0123456789abcdef';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'system', 'user'];

  /**
   * Rejects records outside the public map and scene contract.
   */
  public function testPublicCatalogBoundary(): void {
    $settings = $this->config('arcgis.settings');
    foreach ([
      ['kind' => 'feature_layer'],
      ['kind' => 'dashboard'],
      ['kind' => 'map', 'portal' => 'https://portal.example.org'],
      ['kind' => 'scene', 'fields' => ['name']],
    ] as $entry) {
      $settings->set('catalog', [self::ITEM => $entry + ['name' => 'Trails']]);
      self::assertNull(ApprovedItem::lookup($settings, self::ITEM));
    }
  }

  /**
   * Verifies route permission, limited data and revocation on the same route.
   */
  public function testClientDataAndRevocation(): void {
    $this->installConfig(['arcgis', 'user']);
    $this->installEntitySchema('user');
    $this->container->get('router.builder')->rebuild();
    $settings = $this->config('arcgis.settings');
    $settings->set('catalog', [
      self::ITEM => ['name' => 'Regional trails', 'kind' => 'map'],
    ])->save();

    $access = $this->container->get('access_manager');
    $params = ['identifier' => self::ITEM];
    self::assertFalse($access->checkNamedRoute('arcgis.item_data', $params, new AnonymousUserSession()));
    $role = Role::load('anonymous');
    self::assertNotNull($role);
    $role->grantPermission('view approved arcgis item data')->save();
    // Keep role changes and the access check in separate request instances.
    self::assertTrue($access->checkNamedRoute('arcgis.item_data', $params, new AnonymousUserSession()));

    $controller = ItemData::create($this->container);
    $response = $controller->get(self::ITEM);
    self::assertSame(200, $response->getStatusCode());
    self::assertSame([
      'item' => [
        'id' => self::ITEM,
        'name' => 'Regional trails',
        'kind' => 'map',
        'source' => 'https://www.arcgis.com/home/item.html?id=' . self::ITEM,
      ],
      'viewer' => ['interactive' => TRUE, 'autoload' => FALSE, 'legend' => TRUE, 'layers' => TRUE],
    ], json_decode((string) $response->getContent(), TRUE, 512, JSON_THROW_ON_ERROR));
    self::assertContains('config:arcgis.settings', $response->getCacheableMetadata()->getCacheTags());
    self::assertContains('user.permissions', $response->getCacheableMetadata()->getCacheContexts());

    $settings->set('catalog', [])->save();
    $revoked = $controller->get(self::ITEM);
    self::assertSame(404, $revoked->getStatusCode());
    self::assertStringNotContainsString('Regional trails', (string) $revoked->getContent());
    self::assertContains('config:arcgis.settings', $revoked->getCacheableMetadata()->getCacheTags());

    $settings->set('catalog', [self::ITEM => ['name' => 'Coastal terrain', 'kind' => 'scene']])->save();
    self::assertSame(200, $controller->get(self::ITEM)->getStatusCode());
  }

  /**
   * Verifies that the author guide works without optional integrations.
   */
  public function testGuideWithoutTourOrReports(): void {
    $this->installConfig(['arcgis', 'user']);
    $this->installEntitySchema('user');
    $this->container->get('router.builder')->rebuild();
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $build = EditorGuide::create($this->container)->build();
    self::assertSame('Choose an approved source', (string) $build['choose']['#title']);
    self::assertSame('arcgis-guide-verify', $build['verify']['#attributes']['id']);
    self::assertArrayNotHasKey('related', $build);
    self::assertContains('config:core.extension', $build['#cache']['tags']);
  }

  /**
   * Checks that adding Tour later installs its optional guide tips.
   */
  public function testOptionalTour(): void {
    if (!$this->container->get('extension.list.module')->exists('tour')) {
      self::markTestSkipped('Tour is not installed in this dependency set.');
    }
    $this->installConfig(['arcgis']);
    $this->container->get('module_installer')->install(['tour']);
    $tour = $this->config('tour.tour.arcgis-author');
    self::assertSame('arcgis.guide', $tour->get('routes.0.route_name'));
    self::assertSame('#arcgis-guide-verify', $tour->get('tips.verify.selector'));
  }

}
