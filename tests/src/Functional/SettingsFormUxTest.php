<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests visible labels, descriptions and named errors on ArcGIS forms.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class SettingsFormUxTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'arcgis',
    'block',
    'inline_form_errors',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'starterkit_theme';

  /**
   * Catalog settings expose visible labels, a kinds legend and descriptions.
   */
  public function testSettingsFormLabelsAndDescriptions(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $this->drupalGet('admin/config/media/arcgis');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $this->assertVisibleLabel('allowed_portals', 'Allowed Enterprise portal roots');
    $assert->elementTextContains('css', '#edit-allowed-kinds legend', 'Item types this site may approve');
    foreach ([
      'map' => ['Web Map', 'Public 2D Web Maps'],
      'scene' => ['Web Scene', 'Public 3D Web Scenes'],
      'feature_layer' => ['Feature layer (opt in)', 'public, read-only layers'],
    ] as $kind => [$label, $description]) {
      $this->assertVisibleLabel("allowed_kinds[$kind]", $label);
      $kind_id = $assert->fieldExists("allowed_kinds[$kind]")->getAttribute('id');
      $assert->elementTextContains('css', '#' . $kind_id . '--description', $description);
    }

    $assert->elementTextContains('css', '#edit-layer-capabilities legend', 'Allowed operations');
    $this->assertVisibleLabel('layer[capabilities][query]', 'Query');
    $query_id = $assert->fieldExists('layer[capabilities][query]')->getAttribute('id');
    $assert->elementTextContains('css', '#' . $query_id . '--description', 'signed-out visitors to read matching records only');
    $this->assertVisibleLabel('layer[max_records]', 'Maximum records');
    $max_field = $assert->fieldExists('layer[max_records]');
    $max_id = $max_field->getAttribute('id');
    $this->assertSame('1', $max_field->getAttribute('min'));
    $this->assertSame('2000', $max_field->getAttribute('max'));
    $assert->elementTextContains('css', '#' . $max_id . '--description', 'integer from 1 through 2000');
    $assert->elementTextContains('css', '#' . $max_id . '--description', 'signed-out requests');

    $this->assertVisibleLabel('sdk_base', 'Site-hosted Maps SDK');
    $sdk_id = $assert->fieldExists('sdk_base')->getAttribute('id');
    $assert->elementTextContains('css', '#' . $sdk_id . '--description', 'Leave empty to load Esri 5.1.27 files from js.arcgis.com');
    $assert->elementTextContains('css', '#' . $sdk_id . '--description', 'The folder must contain core.js');
  }

  /**
   * Saving after a deleted config recreates install defaults.
   */
  public function testSettingsFormSaveAfterConfigDeleted(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $this->config('arcgis.settings')->delete();
    $this->container->get('config.factory')->reset('arcgis.settings');
    $this->assertFalse($this->container->get('config.storage')->exists('arcgis.settings'));

    $this->drupalGet('admin/config/media/arcgis');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $this->assertVisibleLabel('allowed_portals', 'Allowed Enterprise portal roots');
    $this->assertTrue($assert->fieldExists('allowed_kinds[map]')->isChecked());
    $this->assertTrue($assert->fieldExists('allowed_kinds[scene]')->isChecked());
    $this->assertFalse($assert->fieldExists('allowed_kinds[feature_layer]')->isChecked());

    $this->submitForm([], 'Save configuration');
    $assert->statusCodeEquals(200);
    $this->container->get('config.factory')->reset('arcgis.settings');
    $saved = $this->config('arcgis.settings');
    $this->assertSame([], $saved->get('allowed_portals'));
    $this->assertSame(['map', 'scene'], $saved->get('allowed_kinds'));
    $this->assertSame([], $saved->get('catalog'));
    $this->assertTrue($saved->get('interactive'));
    $this->assertFalse($saved->get('autoload'));
    $this->assertTrue($saved->get('legend'));
    $this->assertTrue($saved->get('layers'));
    $this->assertSame('', $saved->get('sdk_base'));
  }

  /**
   * Invalid settings submits name and link the failing fields.
   */
  public function testSettingsFormNamedErrors(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $path = 'admin/config/media/arcgis';
    $this->drupalGet($path);
    $assert = $this->assertSession();

    $this->submitForm([
      'name' => 'Parks',
      'identifier' => 'https://example.org',
    ], 'Save configuration');
    $assert->elementExists('css', '.messages--error a[href="#edit-identifier"]');
    $assert->pageTextContains('Enter a valid ArcGIS Online item ID.');

    $this->drupalGet($path);
    $this->submitForm([
      'allowed_portals' => 'http://gis.example.gov/portal',
    ], 'Save configuration');
    $assert->elementExists('css', '.messages--error a[href="#edit-allowed-portals"]');
    $assert->pageTextContains('credentials, tokens or non-HTTPS');

    $this->drupalGet($path);
    $this->submitForm([
      'sdk_base' => 'https://js.arcgis.com/5.1/',
    ], 'Save configuration');
    $assert->elementExists('css', '.messages--error a[href="#edit-sdk-base"]');
    $assert->pageTextContains('cannot point at js.arcgis.com');

    $this->drupalGet($path);
    $this->submitForm([
      'identifier' => '0123456789abcdef0123456789abcdef',
      'name' => 'Trail layer',
      'kind' => 'feature_layer',
      'allowed_kinds[map]' => 'map',
      'allowed_kinds[scene]' => 'scene',
      'allowed_kinds[feature_layer]' => 'feature_layer',
      'layer[fields]' => '',
      'layer[capabilities][query]' => FALSE,
      'layer[max_records]' => '0',
      'layer[attribution]' => '',
    ], 'Save configuration');
    $assert->elementExists('css', '.messages--error a[href="#edit-layer-fields"]');
    $assert->elementExists('css', '.messages--error a[href="#edit-layer-capabilities-query"]');
    $assert->elementExists('css', '.messages--error a[href="#edit-layer-max-records"]');
    $assert->elementExists('css', '.messages--error a[href="#edit-layer-attribution"]');
    $assert->pageTextContains('comma-separated public field names');
    $assert->pageTextContains('Enable Query');
    $assert->pageTextContains('between 1 and 2000 records');
    $assert->pageTextContains('plain-text attribution');

    $this->drupalGet($path);
    $this->submitForm([
      'identifier' => '0123456789abcdef0123456789abcdef',
      'name' => 'Trail layer',
      'kind' => 'feature_layer',
      'allowed_kinds[map]' => 'map',
      'allowed_kinds[scene]' => 'scene',
      'allowed_kinds[feature_layer]' => 'feature_layer',
      'layer[fields]' => 'name, status',
      'layer[capabilities][query]' => 'query',
      'layer[max_records]' => '2001',
      'layer[attribution]' => 'County trails',
    ], 'Save configuration');
    $assert->elementExists('css', '.messages--error a[href="#edit-layer-max-records"]');
    $assert->pageTextContains('between 1 and 2000 records');
  }

  /**
   * In-range record limits still save on the settings form.
   */
  public function testSettingsFormSavesInRangeRecordLimit(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $this->drupalGet('admin/config/media/arcgis');
    $this->submitForm([
      'identifier' => '0123456789abcdef0123456789abcdef',
      'name' => 'Trail layer',
      'kind' => 'feature_layer',
      'allowed_kinds[map]' => 'map',
      'allowed_kinds[scene]' => 'scene',
      'allowed_kinds[feature_layer]' => 'feature_layer',
      'layer[fields]' => 'name, status',
      'layer[capabilities][query]' => 'query',
      'layer[max_records]' => '2000',
      'layer[attribution]' => 'County trails',
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->container->get('config.factory')->reset('arcgis.settings');
    $saved = $this->config('arcgis.settings')->get('catalog')['0123456789abcdef0123456789abcdef'];
    $this->assertSame(2000, $saved['max_records']);
  }

  /**
   * The placement form exposes labels and names invalid alternative and bounds.
   */
  public function testBlockFormLabelsAndNamedErrors(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer arcgis',
      'administer blocks',
    ]));
    $id = '237b9584339446a0b56317b5962a4971';
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['name' => 'Parks', 'kind' => 'map'],
    ])->save();
    $this->drupalGet('admin/structure/block/add/arcgis_item/starterkit_theme');
    $assert = $this->assertSession();

    $this->assertVisibleLabel('settings[portal_id]', 'Approved item');
    $this->assertVisibleLabel('settings[alternative]', 'Text alternative');
    $assert->elementTextContains('css', '#edit-settings-loading--wrapper legend', 'Load interactive content');
    $inherit = $assert->elementExists('xpath', '//input[@name="settings[loading]" and @value="inherit"]');
    $inherit_label = $assert->elementExists('css', 'label[for="' . $inherit->getAttribute('id') . '"]');
    $this->assertStringContainsString('Site default (on request)', $inherit_label->getText());
    $this->assertStringNotContainsString('visually-hidden', (string) $inherit_label->getAttribute('class'));
    $this->assertVisibleLabel('settings[bounds]', 'Starting extent for 2D maps');
    $assert->pageTextContains('west, south, east, north coordinates in decimal degrees');

    $this->submitForm([
      'settings[portal_id]' => $id,
      'settings[alternative]' => '',
      'id' => 'cityparks',
      'region' => 'content',
    ], 'Save block');
    $assert->elementExists('css', '.messages--error a[href="#edit-settings-alternative"]');

    $this->submitForm([
      'settings[alternative]' => 'Park and trail locations',
      'settings[bounds]' => '0,90,0,90',
    ], 'Save block');
    $assert->elementExists('css', '.messages--error a[href="#edit-settings-bounds"]');
    $assert->pageTextContains('Use west, south, east, north');
  }

  /**
   * Asserts that a control has a visible label containing the expected text.
   *
   * @param string $name
   *   The form element name.
   * @param string $text
   *   Text that must appear in the visible label.
   *
   * @return void
   *   The assertion fails when the label is missing or visually hidden.
   */
  private function assertVisibleLabel(string $name, string $text): void {
    $field = $this->assertSession()->fieldExists($name);
    $label = $this->assertSession()->elementExists('css', 'label[for="' . $field->getAttribute('id') . '"]');
    $this->assertStringContainsString($text, $label->getText());
    $this->assertStringNotContainsString('visually-hidden', (string) $label->getAttribute('class'));
  }

}
