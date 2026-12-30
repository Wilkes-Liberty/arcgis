<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests how active site policy appears on the approval form.
 *
 * @group arcgis
 */
#[Group('arcgis')]
#[RunTestsInSeparateProcesses]
final class CatalogPolicyTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Stops withdrawn Enterprise items appearing as ArcGIS Online links.
   */
  public function testCatalogPolicy(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $id = str_repeat('a', 32);
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['name' => 'River basins', 'kind' => 'scene', 'portal' => 'https://portal.example.org/maps'],
      str_repeat('b', 32) => ['name' => 'Public paths', 'kind' => 'map'],
    ])->save();
    $path = 'admin/config/media/arcgis';
    $this->drupalGet($path);
    $assert = $this->assertSession();
    $assert->linkNotExists('River basins');
    $assert->pageTextContains('River basins');
    $assert->pageTextContains('Inactive. Check the portal and item details.');
    $assert->linkExists('Public paths');
    $assert->linkExists('ArcGIS placement guide');
    $this->submitForm(['allowed_kinds[map]' => FALSE, 'allowed_kinds[scene]' => FALSE], 'Save configuration');
    $assert->pageTextContains('Select at least one item type.');
    $this->submitForm(['allowed_kinds[map]' => 'map', 'allowed_portals' => 'https://portal.example.org/maps'], 'Save configuration');
    $assert->linkNotExists('River basins');
    $assert->pageTextContains('Inactive. This item type is disabled.');
    $this->submitForm(['allowed_kinds[scene]' => 'scene'], 'Save configuration');
    $assert->linkByHrefExists('https://portal.example.org/maps/home/item.html?id=' . $id);
    $settings['config']['arcgis.settings']['interactive'] = (object) [
      'value' => FALSE,
      'required' => TRUE,
    ];
    $settings['config']['arcgis.settings']['allowed_portals'] = (object) [
      'value' => ['https://other.example.org/maps'],
      'required' => TRUE,
    ];
    $settings['config']['arcgis.settings']['allowed_kinds'] = (object) [
      'value' => ['scene', 'scene'],
      'required' => TRUE,
    ];
    $settings['config']['arcgis.settings']['sdk_base'] = (object) [
      'value' => '/libraries/alternate',
      'required' => TRUE,
    ];
    $this->writeSettings($settings);
    $this->drupalGet($path);
    $assert->pageTextContains('Managed outside this form');
    $assert->pageTextContains('Descriptions and source links only');
    $this->assertTrue($assert->fieldExists('interactive')->hasAttribute('disabled'));
    $this->assertFalse($assert->fieldExists('interactive')->isChecked());
    $assert->linkNotExists('River basins');
    $assert->linkNotExists('Public paths');
    $this->assertTrue($assert->fieldExists('allowed_portals')->hasAttribute('disabled'));
    $this->assertTrue($assert->fieldExists('allowed_kinds[map]')->hasAttribute('disabled'));
    $this->assertTrue($assert->fieldExists('sdk_base')->hasAttribute('disabled'));
    $this->submitForm(['legend' => FALSE], 'Save configuration');
    $this->container->get('config.factory')->reset('arcgis.settings');
    $settings = $this->config('arcgis.settings');
    $this->assertTrue($settings->get('interactive'));
    $this->assertSame(['map', 'scene'], $settings->get('allowed_kinds'));
    $this->assertSame(['https://portal.example.org/maps'], $settings->get('allowed_portals'));
    $this->assertSame('', $settings->get('sdk_base'));
    $this->assertFalse($settings->get('legend'));
    $this->assertSame('https://portal.example.org/maps', $settings->get("catalog.$id.portal"));
  }

}
