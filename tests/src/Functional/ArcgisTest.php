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
  protected static $modules = [
    'arcgis',
    'block',
    'node',
    'layout_builder',
    'field_ui',
    'help',
    'page_cache',
    'dynamic_page_cache',
  ];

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
   * Identifies and removes one of two same-name map and scene approvals.
   */
  public function testMatchingNames(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis']));
    $map = '1' . str_repeat('a', 31);
    $scene = '2' . str_repeat('a', 31);
    $this->config('arcgis.settings')->set('catalog', [
      $map => ['name' => 'Parks', 'kind' => 'map'],
      $scene => ['name' => 'Parks', 'kind' => 'scene'],
    ])->save();
    $this->drupalGet('admin/config/media/arcgis');
    $assert = $this->assertSession();
    foreach ([$map => 'Web Map', $scene => 'Web Scene'] as $id => $type) {
      $row = $assert->elementExists('xpath', "//tr[.//a[@href='https://www.arcgis.com/home/item.html?id=$id']]");
      $this->assertStringContainsString($id, $row->getText());
      $this->assertStringContainsString($type, $row->getText());
      $assert->elementExists('css', 'a[aria-label="Parks (' . $id . ')"]', $row);
      $field = $assert->fieldExists("items[$id][remove]");
      $label = $assert->elementExists('css', 'label[for="' . $field->getAttribute('id') . '"]', $row);
      $this->assertSame("Remove approval for Parks ($id)", $label->getText());
    }
    $this->submitForm([
      'identifier' => $map,
      'name' => '<script>alert(1)</script>',
      'kind' => 'map',
    ], 'Save configuration');
    $assert->pageTextContains('Enter a plain text name.');
    $this->drupalGet('admin/config/media/arcgis');
    $this->submitForm(["items[$scene][remove]" => TRUE], 'Save configuration');
    $assert->pageTextContains($map);
    $assert->pageTextNotContains($scene);
    $this->assertSame([
      $map => ['name' => 'Parks', 'kind' => 'map'],
    ], $this->config('arcgis.settings')->get('catalog'));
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

  /**
   * Places a map and a scene with different loading overrides on one host.
   */
  public function testIndependentPlacements(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis', 'administer blocks']));
    $map = '237b9584339446a0b56317b5962a4971';
    $scene = '5a392557cffb485f8fe004e668e9edc0';
    $this->config('arcgis.settings')->set('catalog', [
      $map => ['name' => 'Parks', 'kind' => 'map'],
      $scene => ['name' => 'Parks', 'kind' => 'scene'],
    ])->save();
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $assert = $this->assertSession();
    $assert->optionExists('settings[portal_id]', $map);
    $assert->optionExists('settings[portal_id]', $scene);
    $this->assertSession()->pageTextContains($map);
    $this->assertSession()->pageTextContains($scene);
    $this->submitForm([
      'settings[portal_id]' => $map,
      'settings[alternative]' => 'Park and trail locations',
      'settings[loading]' => 'request',
      'settings[bounds]' => '-118.55,33.9,-118.20,34.2',
      'id' => 'cityparks',
      'region' => 'content',
    ], 'Save block');
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $this->submitForm([
      'settings[portal_id]' => $scene,
      'settings[alternative]' => 'Volcanic terrain',
      'settings[loading]' => 'immediate',
      'id' => 'volcano',
      'region' => 'content',
    ], 'Save block');
    $this->drupalGet('<front>');
    $assert->elementExists('css', '[data-arcgis-kind="map"][data-arcgis-auto="0"][data-arcgis-bounds="-118.55,33.9,-118.20,34.2"]');
    $assert->elementExists('css', '[data-arcgis-kind="scene"][data-arcgis-auto="1"]');
    $assert->elementNotExists('css', 'iframe');
    $this->drupalGet('admin/config/media/arcgis');
    $this->submitForm(["items[$map][remove]" => TRUE], 'Save configuration');
    $this->drupalGet('<front>');
    $assert->elementNotExists('css', '[data-arcgis-kind="map"]');
    $assert->pageTextContains('Park and trail locations');
    $assert->elementExists('css', '[data-arcgis-kind="scene"][data-arcgis-auto="1"]');
    $assert->linkExists('View Parks on ArcGIS Online');
  }

  /**
   * Checks authoring help, the guide, and JSON access without cache clears.
   */
  public function testGuideHelpAndClientData(): void {
    $this->drupalPlaceBlock('system_main_block');
    $map = '237b9584339446a0b56317b5962a4971';
    $this->config('arcgis.settings')->set('catalog', [
      $map => ['name' => 'Parks', 'kind' => 'map'],
    ])->save();
    $author = $this->drupalCreateUser(['access arcgis author guide', 'access help pages']);
    $reader = $this->drupalCreateUser(['view approved arcgis item data']);
    $this->drupalLogin($author);
    $this->drupalGet('admin/content/arcgis/guide');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Choose when the view loads');
    $assert->pageTextContains('Review a replacement before publishing');
    $assert->elementExists('css', '#arcgis-guide-consent');
    $this->drupalGet('admin/help/topic/arcgis.setup');
    if ($this->getSession()->getStatusCode() === 200) {
      $assert->pageTextContains('Two items can have the same name');
    }
    $this->drupalGet('arcgis/items/' . $map);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($reader);
    $this->drupalGet('admin/config/media/arcgis');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content/arcgis/guide');
    $assert->statusCodeEquals(403);
    $this->drupalGet('arcgis/items/' . $map);
    $assert->statusCodeEquals(200);
    $assert->responseHeaderContains('Content-Type', 'application/json');
    $payload = json_decode($this->getSession()->getPage()->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame('map', $payload['item']['kind']);
    $this->assertArrayNotHasKey('token', $payload);

    $this->config('arcgis.settings')->set('catalog', [])->save();
    $this->drupalGet('arcgis/items/' . $map);
    $assert->statusCodeEquals(404);
    $this->assertStringNotContainsString('Parks', $this->getSession()->getPage()->getContent());

    $this->drupalLogout();
    $this->drupalGet('arcgis/items/' . $map);
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content/arcgis/guide');
    $assert->statusCodeEquals(403);
  }

}
