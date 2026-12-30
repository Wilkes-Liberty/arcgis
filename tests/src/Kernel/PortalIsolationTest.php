<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\arcgis\ApprovedItem;
use Drupal\arcgis\Controller\ItemData;
use Drupal\arcgis\LayerContract;
use Drupal\arcgis\PortalBoundary;
use Drupal\arcgis\SupportedTypes;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Isolates unapproved portals and leaked tokens from the public catalog.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class PortalIsolationTest extends KernelTestBase {

  private const MAP = '0123456789abcdef0123456789abcdef';
  private const ENTERPRISE = 'https://gis.example.gov/portal';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'system', 'user'];

  /**
   * Unapproved hosts, tokens and HTTP roots never become source URLs.
   */
  public function testUnapprovedHostsAreRefused(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    $settings->set('catalog', [
      self::MAP => [
        'name' => 'Trails',
        'kind' => 'map',
        'portal' => self::ENTERPRISE,
      ],
    ])->save();
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));

    $settings->set('allowed_portals', ['https://user:token@gis.example.gov/portal'])->save();
    self::assertSame([], PortalBoundary::policyFrom($settings)['allowed_portals']);
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));

    $controller = ItemData::create($this->container);
    self::assertSame(404, $controller->get(self::MAP)->getStatusCode());
    // Even a valid SDK source cannot approve an item from the same root.
    $settings->set('sdk_base', self::ENTERPRISE)->save();
    $settings->set('allowed_portals', [])->save();
    self::assertSame(404, $controller->get(self::MAP)->getStatusCode());
    $settings->set('catalog', [
      self::MAP => [
        'name' => 'Trails',
        'kind' => 'map',
        'token' => 'abc.def.ghi',
      ],
    ]);
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));
  }

  /**
   * An allowlisted Enterprise root can be approved and is isolated on removal.
   */
  public function testAllowlistThenIsolation(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    $settings->set('allowed_portals', [self::ENTERPRISE])->set('catalog', [
      self::MAP => [
        'name' => 'Trails',
        'kind' => 'map',
        'portal' => self::ENTERPRISE,
      ],
    ])->save();
    $entry = ApprovedItem::lookup($settings, self::MAP);
    self::assertNotNull($entry);
    self::assertSame(self::ENTERPRISE, $entry['portal']);
    self::assertSame(self::ENTERPRISE . '/home/item.html?id=' . self::MAP, $entry['source']);
    self::assertTrue(PortalBoundary::isHeldEnterpriseOrigin($entry['source']));
    self::assertFalse(PortalBoundary::containsSecret([
      'item' => $entry,
    ], [self::ENTERPRISE]));

    $controller = ItemData::create($this->container);
    $response = $controller->get(self::MAP);
    self::assertSame(200, $response->getStatusCode());
    $payload = json_decode((string) $response->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertSame($entry['source'], $payload['item']['source']);
    self::assertFalse($payload['viewer']['interactive']);
    self::assertFalse($payload['viewer']['autoload']);

    $settings->set('allowed_portals', [])->save();
    self::assertSame(404, $controller->get(self::MAP)->getStatusCode());
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));
    $fallback = ApprovedItem::description($settings, NULL, 'Trail heads along the river.');
    self::assertSame('Trail heads along the river.', $fallback['#plain_text']);
  }

  /**
   * Feature layers stay refused until opt-in and still skip the SDK viewer.
   */
  public function testFeatureLayerOptInIsFailClosed(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    $proposal = [
      'kind' => SupportedTypes::FEATURE_LAYER,
      'name' => 'Trails',
      'fields' => ['name', 'status'],
      'capabilities' => ['query'],
      'max_records' => 200,
      'attribution' => 'County trails',
    ];
    self::assertFalse(LayerContract::evaluate($proposal, PortalBoundary::policyFrom($settings))['supported']);
    $settings->set('catalog', [self::MAP => $proposal])->save();
    self::assertNull(ApprovedItem::lookup($settings, self::MAP));

    $settings->set('allowed_kinds', [
      SupportedTypes::MAP,
      SupportedTypes::SCENE,
      SupportedTypes::FEATURE_LAYER,
    ])->save();
    $decision = LayerContract::evaluate($proposal, PortalBoundary::policyFrom($settings));
    self::assertTrue($decision['supported']);
    $settings->set('catalog', [self::MAP => $proposal])->save();
    $entry = ApprovedItem::lookup($settings, self::MAP);
    self::assertNotNull($entry);
    self::assertSame(SupportedTypes::FEATURE_LAYER, $entry['kind']);
    self::assertSame(PortalBoundary::PUBLIC_ORIGIN, $entry['portal']);
    self::assertFalse(SupportedTypes::isInteractiveKind($entry['kind']));
    $settings->set('autoload', TRUE)->save();
    $controller = ItemData::create($this->container);
    $response = $controller->get(self::MAP);
    self::assertSame(200, $response->getStatusCode());
    $payload = json_decode((string) $response->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertFalse($payload['viewer']['interactive']);
    self::assertFalse($payload['viewer']['autoload']);
    self::assertSame('County trails', $payload['item']['attribution']);
    self::assertArrayNotHasKey('fields', $payload['item']);
    self::assertArrayNotHasKey('capabilities', $payload['item']);
    self::assertArrayNotHasKey('max_records', $payload['item']);
    $settings->set('allowed_kinds', [SupportedTypes::MAP])->save();
    self::assertSame(404, $controller->get(self::MAP)->getStatusCode());
  }

  /**
   * Typed refusals cover dashboards and applications.
   */
  public function testRefusedItemTypes(): void {
    $this->installConfig(['arcgis']);
    $settings = $this->config('arcgis.settings');
    foreach (['dashboard', 'storymap', 'web_app', 'application'] as $kind) {
      $settings->set('catalog', [
        self::MAP => ['name' => 'Trails', 'kind' => $kind],
      ])->save();
      self::assertNull(ApprovedItem::lookup($settings, self::MAP), $kind);
      self::assertNotNull(SupportedTypes::refusal($kind), $kind);
    }
  }

}
