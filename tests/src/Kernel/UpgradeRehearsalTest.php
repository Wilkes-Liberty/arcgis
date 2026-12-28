<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\arcgis\ApprovedItem;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Rehearses alpha catalog upgrades, export/import, uninstall and rollback.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class UpgradeRehearsalTest extends KernelTestBase {

  private const MAP = '0123456789abcdef0123456789abcdef';
  private const SCENE = 'fedcba9876543210fedcba9876543210';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'system', 'user'];

  /**
   * Populated alpha catalogs gain allowlist defaults without losing items.
   */
  public function testAlphaCatalogGainsBoundaryDefaults(): void {
    $this->installConfig(['arcgis']);
    $catalog = [
      self::MAP => ['name' => 'Regional trails', 'kind' => 'map'],
      self::SCENE => ['name' => 'Coastal terrain', 'kind' => 'scene'],
    ];
    $settings = $this->config('arcgis.settings');
    $settings->setData([
      'interactive' => TRUE,
      'autoload' => FALSE,
      'legend' => TRUE,
      'layers' => TRUE,
      'catalog' => $catalog,
    ])->save();
    $this->container->get('module_handler')->loadInclude('arcgis', 'install');
    arcgis_update_10001();
    arcgis_update_10002();
    $this->container->get('config.factory')->reset('arcgis.settings');
    $upgraded = $this->config('arcgis.settings');
    self::assertSame([], $upgraded->get('allowed_portals'));
    self::assertSame(['map', 'scene'], $upgraded->get('allowed_kinds'));
    self::assertSame('', $upgraded->get('sdk_base'));
    self::assertSame($catalog, $upgraded->get('catalog'));
    self::assertNotNull(ApprovedItem::lookup($upgraded, self::MAP));
    self::assertNotNull(ApprovedItem::lookup($upgraded, self::SCENE));
  }

  /**
   * Exports and reimports twice, then uninstalls without leftover settings.
   */
  public function testDoubleExportImportUninstallAndRollback(): void {
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['arcgis', 'user']);
    $catalog = [
      self::MAP => ['name' => 'Regional trails', 'kind' => 'map'],
    ];
    $this->config('arcgis.settings')
      ->set('catalog', $catalog)
      ->set('allowed_portals', ['https://gis.example.gov/portal'])
      ->set('allowed_kinds', ['map', 'scene'])
      ->save();
    $storage = $this->container->get('config.storage');
    $exported = $storage->read('arcgis.settings');
    self::assertIsArray($exported);
    self::assertSame(['https://gis.example.gov/portal'], $exported['allowed_portals']);
    self::assertArrayNotHasKey('token', $exported);

    $this->config('arcgis.settings')->set('catalog', [])->set('allowed_portals', [])->save();
    foreach ([1, 2] as $pass) {
      $storage->write('arcgis.settings', $exported);
      $this->container->get('config.factory')->reset('arcgis.settings');
      $imported = $this->config('arcgis.settings');
      self::assertSame($catalog, $imported->get('catalog'), 'Import pass ' . $pass);
      self::assertSame(['https://gis.example.gov/portal'], $imported->get('allowed_portals'));
      self::assertNotNull(ApprovedItem::lookup($imported, self::MAP));
    }

    $snapshot = $storage->read('arcgis.settings');
    $this->container->get('module_installer')->uninstall(['arcgis']);
    self::assertFalse($this->container->get('config.storage')->exists('arcgis.settings'));

    $this->container->get('module_installer')->install(['arcgis']);
    $this->installConfig(['arcgis']);
    $this->container->get('config.factory')->reset('arcgis.settings');
    self::assertSame([], $this->config('arcgis.settings')->get('catalog'));

    $this->config('arcgis.settings')->setData($snapshot)->save();
    self::assertSame($catalog, $this->config('arcgis.settings')->get('catalog'));
    self::assertNotNull(ApprovedItem::lookup($this->config('arcgis.settings'), self::MAP));
  }

}
