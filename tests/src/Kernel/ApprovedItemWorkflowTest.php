<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\arcgis\ApprovedItem;
use Drupal\arcgis\Controller\EditorGuide;
use Drupal\arcgis\Controller\ItemData;
use Drupal\arcgis\LayerContract;
use Drupal\arcgis\PortalBoundary;
use Drupal\arcgis\SdkSource;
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

  private const MAP = '0123456789abcdef0123456789abcdef';
  private const SCENE = 'fedcba9876543210fedcba9876543210';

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
      $settings->set('catalog', [self::MAP => $entry + ['name' => 'Trails']]);
      self::assertNull(ApprovedItem::lookup($settings, self::MAP));
    }
    $settings->set('catalog', [
      self::MAP => ['name' => 'Trails', 'kind' => 'map', 'token' => 'abc.def.ghi'],
    ]);
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));
  }

  /**
   * Distinguishes a map and a scene that share a public title.
   */
  public function testMatchingMapAndSceneChoices(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    $settings->set('catalog', [
      self::MAP => ['name' => 'Trails', 'kind' => 'map'],
      self::SCENE => ['name' => 'Trails', 'kind' => 'scene'],
    ])->save();
    $choices = ApprovedItem::choices($settings);
    self::assertSame('Trails (' . self::MAP . ')', $choices[self::MAP]);
    self::assertSame('Trails (' . self::SCENE . ')', $choices[self::SCENE]);
    self::assertNotSame($choices[self::MAP], $choices[self::SCENE]);
    $settings->set('catalog', [
      self::SCENE => ['name' => 'Trails', 'kind' => 'scene'],
    ])->save();
    $choices = ApprovedItem::choices($settings);
    self::assertArrayNotHasKey(self::MAP, $choices);
    self::assertSame('Trails (' . self::SCENE . ')', $choices[self::SCENE]);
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
      self::MAP => ['name' => 'Regional trails', 'kind' => 'map'],
      self::SCENE => ['name' => 'Coastal terrain', 'kind' => 'scene'],
    ])->save();

    $access = $this->container->get('access_manager');
    $params = ['identifier' => self::MAP];
    self::assertFalse($access->checkNamedRoute('arcgis.item_data', $params, new AnonymousUserSession()));
    $role = Role::load('anonymous');
    self::assertNotNull($role);
    $role->grantPermission('view approved arcgis item data')->save();
    // Keep role changes and the access check in separate request instances.
    self::assertTrue($access->checkNamedRoute('arcgis.item_data', $params, new AnonymousUserSession()));

    $controller = ItemData::create($this->container);
    $response = $controller->get(self::MAP);
    self::assertSame(200, $response->getStatusCode());
    $payload = json_decode((string) $response->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertSame([
      'item' => [
        'id' => self::MAP,
        'name' => 'Regional trails',
        'kind' => 'map',
        'source' => 'https://www.arcgis.com/home/item.html?id=' . self::MAP,
        'portal' => 'https://www.arcgis.com',
      ],
      'viewer' => [
        'interactive' => TRUE,
        'autoload' => FALSE,
        'legend' => TRUE,
        'layers' => TRUE,
        'sdk' => [
          'sdkBase' => SdkSource::CDN_BASE,
          'assetsPath' => '',
          'usesCdn' => TRUE,
          'available' => TRUE,
          'integrity' => SdkSource::INTEGRITY,
        ],
      ],
    ], $payload);
    self::assertFalse(PortalBoundary::containsSecret($payload));
    self::assertStringNotContainsString('<script', (string) $response->getContent());
    self::assertStringNotContainsString(self::SCENE, (string) $response->getContent());
    self::assertArrayNotHasKey('count', $payload);
    self::assertContains('config:arcgis.settings', $response->getCacheableMetadata()->getCacheTags());
    self::assertContains('user.permissions', $response->getCacheableMetadata()->getCacheContexts());
    self::assertContains('languages:language_interface', $response->getCacheableMetadata()->getCacheContexts());

    $scene = $controller->get(self::SCENE);
    self::assertSame(200, $scene->getStatusCode());
    self::assertSame('scene', json_decode((string) $scene->getContent(), TRUE, 512, JSON_THROW_ON_ERROR)['item']['kind']);

    $settings->set('catalog', [
      self::SCENE => ['name' => 'Coastal terrain', 'kind' => 'scene'],
    ])->save();
    $revoked = $controller->get(self::MAP);
    self::assertSame(404, $revoked->getStatusCode());
    self::assertStringNotContainsString('Regional trails', (string) $revoked->getContent());
    self::assertStringNotContainsString(self::MAP, (string) $revoked->getContent());
    self::assertContains('config:arcgis.settings', $revoked->getCacheableMetadata()->getCacheTags());
    self::assertSame(200, $controller->get(self::SCENE)->getStatusCode());

    $settings->set('catalog', [self::MAP => ['name' => 'Coastal terrain', 'kind' => 'scene']])->save();
    self::assertSame(200, $controller->get(self::MAP)->getStatusCode());

    $settings->set('sdk_base', 'https://maps.example.gov/sdk/5.1')->save();
    $custom = $controller->get(self::MAP);
    self::assertSame(200, $custom->getStatusCode());
    $remote = json_decode((string) $custom->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertSame('https://maps.example.gov/sdk/5.1/', $remote['viewer']['sdk']['sdkBase']);

    $settings->set('sdk_base', '/libraries/missing-sdk-476e')->save();
    $local = json_decode((string) $controller->get(self::MAP)->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertFalse($local['viewer']['interactive']);
    self::assertFalse($local['viewer']['sdk']['usesCdn']);
    self::assertFalse($local['viewer']['sdk']['available']);
    self::assertStringNotContainsString('js.arcgis.com', $local['viewer']['sdk']['sdkBase']);
    self::assertStringNotContainsString('js.arcgis.com', (string) json_encode($local['viewer']['sdk']));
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
    self::assertSame('arcgis-guide-consent', $build['consent']['#attributes']['id']);
    self::assertSame('arcgis-guide-credit', $build['credit']['#attributes']['id']);
    self::assertSame('arcgis-guide-replace', $build['replace']['#attributes']['id']);
    self::assertSame('arcgis-guide-verify', $build['verify']['#attributes']['id']);
    self::assertStringContainsString('full item ID', (string) $build['choose']['description']['#plain_text']);
    self::assertStringContainsString('Escape', (string) $build['verify']['description']['#plain_text']);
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
    self::assertSame('#arcgis-guide-consent', $tour->get('tips.consent.selector'));
    self::assertSame('#arcgis-guide-replace', $tour->get('tips.replace.selector'));
    self::assertSame('#arcgis-guide-verify', $tour->get('tips.verify.selector'));
  }

  /**
   * Exports and reimports catalog configuration without adding extra keys.
   */
  public function testConfigRoundTrip(): void {
    $this->installConfig(['arcgis']);
    $catalog = [
      self::MAP => ['name' => 'Regional trails', 'kind' => 'map'],
      self::SCENE => ['name' => 'Coastal terrain', 'kind' => 'scene'],
    ];
    $this->config('arcgis.settings')->set('catalog', $catalog)->set('autoload', TRUE)->save();
    $storage = $this->container->get('config.storage');
    $exported = $storage->read('arcgis.settings');
    self::assertIsArray($exported);
    self::assertSame($catalog, $exported['catalog']);
    self::assertTrue($exported['autoload']);
    self::assertArrayNotHasKey('token', $exported);
    self::assertArrayNotHasKey('portal', $exported['catalog'][self::MAP]);
    self::assertSame([], $exported['allowed_portals']);
    self::assertSame(['map', 'scene'], $exported['allowed_kinds']);

    $this->config('arcgis.settings')->set('catalog', [])->set('autoload', FALSE)->save();
    foreach ([1, 2] as $pass) {
      $storage->write('arcgis.settings', $exported);
      $this->container->get('config.factory')->reset('arcgis.settings');
      $imported = $this->config('arcgis.settings');
      self::assertSame($catalog, $imported->get('catalog'), 'Import pass ' . $pass);
      self::assertTrue($imported->get('autoload'));
      self::assertNotNull(ApprovedItem::lookup($imported, self::MAP));
      self::assertNotNull(ApprovedItem::lookup($imported, self::SCENE));
    }

    $typed = $this->container->get('config.typed')->getDefinition('arcgis.settings');
    self::assertSame('label', $typed['mapping']['catalog']['sequence']['mapping']['name']['type']);
    self::assertSame('text', $this->container->get('config.typed')->getDefinition('block.settings.arcgis_item')['mapping']['alternative']['type']);
  }

  /**
   * Layer proposals stay refused and do not alter the public catalog.
   */
  public function testLayerContractDoesNotApprove(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    $before = $settings->get('catalog');
    $result = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'fields' => ['name'],
      'capabilities' => ['query'],
    ]);
    self::assertFalse($result['supported']);
    $settings = $this->config('arcgis.settings');
    self::assertSame($before, $settings->get('catalog'));
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));
  }

  /**
   * Withdrawn items keep the author's text and drop the source link.
   */
  public function testDescriptionFallbackAndCache(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    $settings->set('catalog', [
      self::MAP => ['name' => 'Regional trails', 'kind' => 'map'],
    ])->save();
    $entry = ApprovedItem::lookup($settings, self::MAP);
    $build = ApprovedItem::description($settings, $entry, 'Trail heads along the river.');
    self::assertSame('arcgis_item', $build['#theme']);
    self::assertContains('config:arcgis.settings', $build['#cache']['tags']);
    self::assertContains('languages:language_interface', $build['#cache']['contexts']);
    $settings->set('catalog', [])->save();
    $fallback = ApprovedItem::description($settings, ApprovedItem::lookup($settings, self::MAP), 'Trail heads along the river.');
    self::assertSame('Trail heads along the river.', $fallback['#plain_text']);
    self::assertArrayNotHasKey('#source', $fallback);
  }

}
