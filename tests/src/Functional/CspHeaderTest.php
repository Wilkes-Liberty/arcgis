<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the policy header sent with a rendered map placement.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class CspHeaderTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'block', 'csp'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Adds viewer sources with the map and removes them with its approval.
   */
  public function testHeaderFollowsPlacement(): void {
    $this->config('csp.settings')->set('enforce', [
      'enable' => TRUE,
      'directives' => ['default-src' => ['base' => 'self']],
    ])->save();
    $id = '237b9584339446a0b56317b5962a4971';
    $this->config('arcgis.settings')->set('catalog', [
      $id => ['name' => 'Parks', 'kind' => 'map'],
    ])->save();
    $this->drupalPlaceBlock('arcgis_item', [
      'portal_id' => $id,
      'alternative' => 'Park and trail locations',
    ]);

    // The second response comes from the page cache.
    foreach (['MISS', 'HIT'] as $cache) {
      $this->drupalGet('<front>');
      $this->assertSession()->responseHeaderEquals('X-Drupal-Cache', $cache);
      $header = (string) $this->getSession()->getResponseHeader('Content-Security-Policy');
      self::assertStringContainsString("'wasm-unsafe-eval'", $header);
      self::assertStringContainsString('worker-src', $header);
      self::assertStringContainsString('https://*.arcgis.com', $header);
    }

    $this->config('arcgis.settings')->set('catalog', [])->save();
    $this->drupalGet('<front>');
    $header = (string) $this->getSession()->getResponseHeader('Content-Security-Policy');
    self::assertStringContainsString("default-src 'self'", $header);
    self::assertStringNotContainsString('wasm-unsafe-eval', $header);
    self::assertStringNotContainsString('https://*.arcgis.com', $header);
  }

}
