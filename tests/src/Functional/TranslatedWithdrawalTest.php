<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Functional;

use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\Role;

/**
 * Checks cached translated placements and the local data endpoint.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\Group('arcgis')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class TranslatedWithdrawalTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'arcgis', 'block', 'node', 'language', 'page_cache', 'dynamic_page_cache',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Ensures a language override cannot keep an approval alive.
   */
  public function testWithdrawal(): void {
    ConfigurableLanguage::createFromLangcode('es')->save();
    Role::load('anonymous')->grantPermission('view approved arcgis item data')->save();
    $id = str_repeat('e', 32);
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['name' => 'Trail terrain', 'kind' => 'scene'],
    ])->save();
    /** @var \Drupal\language\ConfigurableLanguageManagerInterface $manager */
    $manager = $this->container->get('language_manager');
    $manager->getLanguageConfigOverride('es', 'arcgis.settings')
      ->set("catalog.$id.name", 'Relieve del sendero')
      ->save();
    $this->drupalPlaceBlock('arcgis_item', [
      'portal_id' => $id,
      'alternative' => 'River crossing',
      'region' => 'content',
      // A public block on the site's HTML error page would still be visible.
      // Keep the placement off that page when checking the data permission.
      'visibility' => [
        'request_path' => ['id' => 'request_path', 'pages' => '/user/login', 'negate' => FALSE],
      ],
    ]);
    $assert = $this->assertSession();
    foreach (['initial', 'warm', 'denied', 'withdrawn'] as $stage) {
      if ($stage === 'denied') {
        Role::load('anonymous')->revokePermission('view approved arcgis item data')->save();
      }
      if ($stage === 'withdrawn') {
        Role::load('anonymous')->grantPermission('view approved arcgis item data')->save();
        $this->config('arcgis.settings')->set('catalog', [])->save();
      }
      foreach (['' => 'Trail terrain', '/es' => 'Relieve del sendero'] as $prefix => $name) {
        $this->drupalGet($prefix . '/user/login');
        $assert->statusCodeEquals(200);
        $assert->pageTextContains('River crossing');
        if ($stage === 'warm') {
          $assert->responseHeaderEquals('X-Drupal-Cache', 'HIT');
        }
        if ($stage === 'withdrawn') {
          $assert->responseNotContains($id);
          $assert->responseNotContains($name);
          $assert->elementNotExists('css', '[data-arcgis-id]');
        }
        else {
          $assert->elementExists('css', '[data-arcgis-kind="scene"][data-arcgis-name="' . $name . '"]');
        }
        $this->drupalGet($prefix . '/arcgis/items/' . $id);
        if ($stage === 'denied') {
          $assert->statusCodeEquals(403);
          $assert->responseNotContains($name);
          continue;
        }
        $assert->statusCodeEquals($stage === 'withdrawn' ? 404 : 200);
        $item = json_decode($this->getSession()->getPage()->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($stage === 'withdrawn' ? NULL : $name, $item['item']['name'] ?? NULL);
        if ($stage === 'withdrawn') {
          $assert->responseNotContains($id);
          $assert->responseNotContains($name);
        }
        else {
          $assert->responseContains($name);
        }
      }
    }
  }

}
