<?php

namespace Drupal\Tests\arcgis\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests catalog access, safe placement and cache invalidation through the UI.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class ArcgisTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'block', 'node', 'layout_builder', 'field_ui'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Exercises site defaults and revocation of an existing placement.
   */
  public function testApproval(): void {
    $this->drupalPlaceBlock('system_main_block');
    $path = 'admin/config/media/arcgis';
    $this->drupalGet($path);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis', 'administer blocks']));
    $this->drupalGet($path);
    $id = '237b9584339446a0b56317b5962a4971';
    $this->submitForm(['name' => 'Parks', 'identifier' => 'https://example.org'], 'Save configuration');
    $assert->pageTextContains('Enter a valid ArcGIS Online item ID.');
    $this->submitForm(['identifier' => $id, 'name' => 'Parks'], 'Save configuration');
    $assert->linkExists('Parks');
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $this->submitForm([
      'settings[portal_id]' => $id,
      'settings[alternative]' => 'Park and trail locations',
      'settings[bounds]' => '0,90,0,90',
      'id' => 'cityparks',
      'region' => 'content',
    ], 'Save block');
    $assert->pageTextContains('Use west, south, east, north');
    $this->submitForm(['settings[bounds]' => '-119,33,-117,35'], 'Save block');
    $this->drupalGet($path);
    $assert->elementExists('css', '[data-arcgis-auto="0"][data-arcgis-bounds="-119,33,-117,35"]');
    $this->submitForm(['autoload' => TRUE], 'Save configuration');
    $assert->elementExists('css', '[data-arcgis-auto="1"]');
    $this->submitForm(['interactive' => FALSE], 'Save configuration');
    $assert->elementNotExists('css', '[data-arcgis-id]');
    $assert->linkExists('View Parks on ArcGIS Online');
    $this->submitForm(["items[$id][remove]" => TRUE], 'Save configuration');
    $assert->linkNotExists('View Parks on ArcGIS Online');
    $assert->pageTextContains('Park and trail locations');
  }

  /**
   * Identifies and removes one approval with a shared name and ID suffix.
   */
  public function testMatchingNames(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $first = '1' . str_repeat('a', 31);
    $second = '2' . str_repeat('a', 31);
    $entry = ['name' => 'Parks', 'kind' => 'map'];
    $this->config('arcgis.settings')->set('catalog', [$first => $entry, $second => $entry])->save();
    $this->drupalGet('admin/config/media/arcgis');
    $assert = $this->assertSession();
    foreach ([$first, $second] as $id) {
      $row = $assert->elementExists('xpath', "//tr[.//a[@href='https://www.arcgis.com/home/item.html?id=$id']]");
      $this->assertStringContainsString($id, $row->getText());
      $assert->elementExists('css', 'a[aria-label="Parks (' . $id . ')"]', $row);
      $field = $assert->fieldExists("items[$id][remove]");
      $label = $assert->elementExists('css', 'label[for="' . $field->getAttribute('id') . '"]', $row);
      $this->assertSame("Remove approval for Parks ($id)", $label->getText());
    }
    $this->submitForm(["items[$second][remove]" => TRUE], 'Save configuration');
    $assert->pageTextContains($first);
    $assert->pageTextNotContains($second);
    $this->assertSame([$first => $entry], $this->config('arcgis.settings')->get('catalog'));
  }

  /**
   * Places a scene in a page override without loading it inside the editor.
   */
  public function testLayout(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalCreateContentType(['type' => 'page']);
    $this->drupalLogin($this->drupalCreateUser([], NULL, TRUE));
    $id = '5a392557cffb485f8fe004e668e9edc0';
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['kind' => 'scene', 'name' => 'Vesuvius'],
    ])->save();
    $this->drupalGet('admin/structure/types/manage/page/display/default');
    $this->submitForm(['layout[enabled]' => TRUE], 'Save');
    $this->submitForm(['layout[allow_custom]' => TRUE], 'Save');
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();
    $node = $this->drupalCreateNode(['type' => 'page']);
    $this->drupalGet('node/' . $node->id() . '/layout');
    $this->clickLink('Add block');
    $this->clickLink('ArcGIS map or scene');
    $this->submitForm([
      'settings[portal_id]' => $id,
      'settings[alternative]' => 'Volcanic terrain',
      'settings[loading]' => 'immediate',
    ], 'Add block');
    $this->assertSession()->pageTextContains('Volcanic terrain');
    $this->assertSession()->elementNotExists('css', '[data-arcgis-id]');
    $this->submitForm([], 'Save layout');
    $this->drupalGet($node->toUrl());
    $this->assertSession()->elementExists('css', '[data-arcgis-kind="scene"][data-arcgis-auto="1"]');
  }

}
