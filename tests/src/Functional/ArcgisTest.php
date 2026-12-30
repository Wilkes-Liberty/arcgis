<?php

namespace Drupal\Tests\arcgis\Functional;

use Drupal\Core\File\FileSystemInterface;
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
   * Opens only the tools allowed for the current editor.
   */
  public function testOptionalEditorGuide(): void {
    $available = $this->container->get('extension.list.module');
    foreach (['visualizations', 'content_doctor'] as $module) {
      if (!$available->exists($module)) {
        $this->markTestSkipped('Requires Visualizations and Content Doctor.');
      }
    }
    $this->container->get('module_installer')->install([
      'media_library', 'ckeditor5', 'arcgis_media', 'content_doctor',
    ]);
    $this->drupalPlaceBlock('system_main_block');
    $path = 'admin/content/arcgis/guide';
    $permissions = ['access content', 'access arcgis author guide'];
    $this->drupalLogin($this->drupalCreateUser($permissions));
    $this->drupalGet($path);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->linkNotExists('Browse Media');
    $assert->linkNotExists('Review embedded frames');
    $assert->pageTextContains('ArcGIS text and source');

    $this->drupalLogin($this->drupalCreateUser([
      ...$permissions, 'access media overview', 'review content doctor findings',
    ]));
    $this->drupalGet($path);
    $assert->pageTextContains('Use the Media Library button');
    $this->clickLink('Browse Media');
    $assert->statusCodeEquals(200);
    $this->drupalGet($path);
    $this->clickLink('Review embedded frames');
    $assert->statusCodeEquals(200);
    $assert->fieldValueEquals('rule', 'iframe');
    $assert->elementNotExists('css', 'iframe');
  }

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
    $assert->elementsCount('css', '[data-arcgis-id]', 1);
    $assert->elementExists('css', '#block-cityparks figure.arcgis-item[data-arcgis-auto="0"][data-arcgis-bounds="-119,33,-117,35"] > figcaption details summary');
    $this->submitForm(['autoload' => TRUE], 'Save configuration');
    $assert->elementExists('css', '[data-arcgis-auto="1"]');
    $this->submitForm(['interactive' => FALSE], 'Save configuration');
    $assert->elementNotExists('css', '[data-arcgis-id]');
    $assert->elementNotExists('css', 'figure.arcgis-item details');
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
    // The editor may place approved content without administering the catalog.
    $editor = $this->drupalCreateUser([
      'access content',
      'edit own page content',
      'configure editable page node layout overrides',
    ]);
    $this->drupalLogin($editor);
    $this->drupalGet('admin/config/media/arcgis');
    $this->assertSession()->statusCodeEquals(403);
    $node = $this->drupalCreateNode(['type' => 'page', 'uid' => $editor->id()]);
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
    $figure = 'figure.arcgis-item[data-arcgis-id="' . $id . '"][data-arcgis-kind="scene"][data-arcgis-auto="1"]';
    $this->assertSession()->elementsCount('css', '[data-arcgis-id]', 1);
    $this->assertSession()->elementExists('css', $figure . ' > figcaption details summary');

    $role = $this->container->get('entity_type.manager')->getStorage('user_role')->load('anonymous');
    $this->grantPermissions($role, ['access content']);
    $this->drupalLogout();
    $this->drupalGet($node->toUrl());
    $this->drupalGet($node->toUrl());
    $this->assertSession()->responseHeaderEquals('X-Drupal-Cache', 'HIT');
    $this->assertSession()->elementsCount('css', '[data-arcgis-id]', 1);
    $this->assertSession()->elementExists('css', $figure . ' > figcaption details summary');
    $this->assertSession()->linkExists('View Vesuvius on ArcGIS Online');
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
    $assert->elementsCount('css', '[data-arcgis-id]', 2);
    $assert->elementExists('css', 'figure.arcgis-item[data-arcgis-kind="map"][data-arcgis-auto="0"][data-arcgis-bounds="-118.55,33.9,-118.20,34.2"]');
    $assert->elementExists('css', 'figure.arcgis-item[data-arcgis-kind="scene"][data-arcgis-auto="1"]');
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
    $assert->linkNotExists('Browse Media');
    $assert->linkNotExists('Review embedded frames');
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
    $this->assertTrue($payload['viewer']['sdk']['usesCdn']);
    $this->assertTrue($payload['viewer']['sdk']['available']);
    $this->assertStringContainsString('js.arcgis.com', $payload['viewer']['sdk']['sdkBase']);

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

  /**
   * Serves module help and the content-section guide tab for permitted users.
   */
  public function testModuleHelpAndContentTask(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalPlaceBlock('local_tasks_block');
    $assert = $this->assertSession();

    $this->drupalGet('admin/help/arcgis');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content/arcgis/guide');
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'access arcgis author guide',
      'access help pages',
      'access content overview',
    ]));
    $this->drupalGet('admin/help/arcgis');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Place approved public ArcGIS Online maps and scenes');
    $assert->linkExists('Adding an interactive map or scene');
    $assert->linkByHrefExists('/admin/help/topic/arcgis.setup');
    $this->clickLink('Adding an interactive map or scene');
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Two items can have the same name');

    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(200);
    $assert->linkExists('ArcGIS');
    $assert->linkByHrefExists('/admin/content/arcgis/guide');
    $this->clickLink('ArcGIS');
    $assert->statusCodeEquals(200);
    $assert->addressEquals('admin/content/arcgis/guide');
    $assert->pageTextContains('Choose when the view loads');

    $this->drupalLogin($this->drupalCreateUser(['access content overview']));
    $this->drupalGet('admin/content');
    $assert->statusCodeEquals(200);
    $assert->linkByHrefNotExists('/admin/content/arcgis/guide');
    $this->drupalGet('admin/content/arcgis/guide');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/help/arcgis');
    $assert->statusCodeEquals(403);

    $this->drupalLogout();
    $this->drupalGet('admin/help/arcgis');
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/content/arcgis/guide');
    $assert->statusCodeEquals(403);
  }

  /**
   * Keeps CDN libraries when empty and withholds the viewer when missing.
   */
  public function testSiteHostedSdkEmptyAndMissingFallback(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer arcgis',
      'administer blocks',
      'administer site configuration',
    ]));
    $path = 'admin/config/media/arcgis';
    $id = '237b9584339446a0b56317b5962a4971';
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['name' => 'Parks', 'kind' => 'map'],
    ])->save();
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $this->submitForm([
      'settings[portal_id]' => $id,
      'settings[alternative]' => 'Park and trail locations',
      'id' => 'cityparks',
      'region' => 'content',
    ], 'Save block');
    $this->drupalGet('<front>');
    $assert = $this->assertSession();
    $assert->elementExists('css', '[data-arcgis-id="' . $id . '"]');
    $assert->linkExists('View Parks on ArcGIS Online');
    $assert->pageTextContains('Park and trail locations');
    $html = $this->getSession()->getPage()->getContent();
    $this->assertStringContainsString('js.arcgis.com', $html);
    $this->assertStringContainsString('arcgis/js/arcgis.js', $html);
    $this->assertStringContainsString('"usesCdn":true', $html);

    $this->drupalGet('admin/reports/status');
    $assert->pageTextContains('Public CDN');
    $assert->pageTextContains('js.arcgis.com');

    $this->drupalGet($path);
    $this->submitForm(['sdk_base' => 'https://js.arcgis.com/5.1/'], 'Save configuration');
    $assert->pageTextContains('cannot point at js.arcgis.com');
    $this->submitForm(['sdk_base' => '/libraries/missing-sdk-476e'], 'Save configuration');
    $this->assertSame('/libraries/missing-sdk-476e', $this->config('arcgis.settings')->get('sdk_base'));

    $this->drupalGet('<front>');
    $assert->pageTextContains('Park and trail locations');
    $assert->linkExists('View Parks on ArcGIS Online');
    $assert->elementNotExists('css', '[data-arcgis-id]');
    $html = $this->getSession()->getPage()->getContent();
    $this->assertStringNotContainsString('js.arcgis.com', $html);
    $this->assertStringNotContainsString('arcgis/js/arcgis.js', $html);

    $this->drupalGet('admin/reports/status');
    $assert->pageTextContains('Site-hosted path missing');
    $assert->pageTextContains('/libraries/missing-sdk-476e/');
  }

  /**
   * Serves a present local copy without requesting js.arcgis.com.
   */
  public function testSiteHostedSdkPresentPathOmitsCdn(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer arcgis',
      'administer blocks',
      'administer site configuration',
    ]));
    $uri = 'public://arcgis-sdk-present-c761';
    $file_system = $this->container->get('file_system');
    $this->assertTrue($file_system->prepareDirectory($uri, FileSystemInterface::CREATE_DIRECTORY));
    $path = $file_system->realpath($uri);
    $this->assertNotFalse($path);
    file_put_contents($path . '/core.js', '// test stand-in; not the Esri SDK');
    $id = '237b9584339446a0b56317b5962a4971';
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['name' => 'Parks', 'kind' => 'map'],
    ])->set('sdk_base', $uri)->save();
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $this->submitForm([
      'settings[portal_id]' => $id,
      'settings[alternative]' => 'Park and trail locations',
      'id' => 'cityparks_local',
      'region' => 'content',
    ], 'Save block');
    $this->drupalGet('<front>');
    $assert = $this->assertSession();
    $assert->elementExists('css', '[data-arcgis-id="' . $id . '"]');
    $assert->linkExists('View Parks on ArcGIS Online');
    $assert->pageTextContains('Park and trail locations');
    $html = $this->getSession()->getPage()->getContent();
    $this->assertStringNotContainsString('js.arcgis.com', $html);
    $this->assertStringContainsString('arcgis/js/arcgis.js', $html);
    $this->assertStringContainsString('"usesCdn":false', $html);
    $this->assertStringContainsString('"available":true', $html);

    $this->drupalGet('admin/reports/status');
    $assert->pageTextContains('Site-hosted path');
    $assert->pageTextNotContains('Site-hosted path missing');
  }

  /**
   * Refuses unapproved portals and tokens, then isolates a removed allowlist.
   */
  public function testPortalAllowlistAndFeatureLayerOptIn(): void {
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalLogin($this->drupalCreateUser(['administer arcgis', 'administer blocks']));
    $path = 'admin/config/media/arcgis';
    $id = '237b9584339446a0b56317b5962a4971';
    $this->drupalGet($path);
    $assert = $this->assertSession();
    $this->submitForm([
      'allowed_portals' => "https://user:token@gis.example.gov/portal\nhttp://gis.example.gov/portal",
    ], 'Save configuration');
    $assert->pageTextContains('credentials, tokens or non-HTTPS');
    $this->submitForm([
      'allowed_portals' => 'https://gis.example.gov/portal',
    ], 'Save configuration');
    $this->submitForm([
      'identifier' => $id,
      'name' => 'Enterprise trails',
      'kind' => 'map',
      'portal' => 'https://gis.example.gov/portal',
    ], 'Save configuration');
    $assert->pageTextContains('https://gis.example.gov/portal');
    $this->assertSame('https://gis.example.gov/portal', $this->config('arcgis.settings')->get('catalog')[$id]['portal']);
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $this->submitForm([
      'settings[portal_id]' => $id,
      'settings[alternative]' => 'Trail heads along the river.',
      'id' => 'enterprise_trails',
      'region' => 'content',
    ], 'Save block');
    $this->drupalGet('<front>');
    $assert->linkExists('View Enterprise trails on the approved portal');
    $assert->elementNotExists('css', '[data-arcgis-id]');
    $this->drupalGet($path);
    $this->submitForm(['allowed_portals' => ''], 'Save configuration');
    $this->drupalGet('<front>');
    $assert->pageTextContains('Trail heads along the river.');
    $assert->linkNotExists('View Enterprise trails on the approved portal');
    $assert->elementNotExists('css', '[data-arcgis-id]');

    $layer = '0123456789abcdef0123456789abcdef';
    $this->drupalGet($path);
    $this->submitForm([
      'identifier' => $layer,
      'name' => 'Trail layer',
      'kind' => 'feature_layer',
    ], 'Save configuration');
    $assert->pageTextContains('opted into');
    $this->submitForm([
      'allowed_kinds[map]' => 'map',
      'allowed_kinds[scene]' => 'scene',
      'allowed_kinds[feature_layer]' => 'feature_layer',
    ], 'Save configuration');
    $this->submitForm([
      'identifier' => $layer,
      'name' => 'Trail layer',
      'kind' => 'feature_layer',
      'layer[fields]' => 'name, status',
      'layer[capabilities][query]' => 'query',
      'layer[max_records]' => '200',
      'layer[attribution]' => 'County trails',
    ], 'Save configuration');
    $this->assertSame('feature_layer', $this->config('arcgis.settings')->get('catalog')[$layer]['kind']);
    $this->drupalGet('admin/structure/block/add/arcgis_item/stark');
    $this->submitForm([
      'settings[portal_id]' => $layer,
      'settings[alternative]' => 'Named public trail segments.',
      'id' => 'trail_layer',
      'region' => 'content',
    ], 'Save block');
    $this->drupalGet('<front>');
    $assert->pageTextContains('Named public trail segments.');
    $assert->linkExists('View Trail layer on ArcGIS Online');
    $assert->pageTextContains('County trails');
    $this->config('arcgis.settings')->set('catalog', [])->save();
    $this->drupalGet('<front>');
    $assert->pageTextContains('Named public trail segments.');
    $assert->linkNotExists('View Trail layer on ArcGIS Online');
    $assert->pageTextNotContains('County trails');
    $assert->elementNotExists('css', '[data-arcgis-id]');
    $assert->elementNotExists('css', 'iframe');
  }

}
