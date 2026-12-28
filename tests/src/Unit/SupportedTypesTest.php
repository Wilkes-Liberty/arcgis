<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Unit;

use Drupal\arcgis\SupportedTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Locks the default catalog to Web Maps and Web Scenes.
 *
 * @group arcgis
 */
#[CoversClass(SupportedTypes::class)]
final class SupportedTypesTest extends TestCase {

  /**
   * Names the kinds the native viewer can render by default.
   */
  public function testAllowlist(): void {
    self::assertTrue(SupportedTypes::isSupportedKind(SupportedTypes::MAP));
    self::assertTrue(SupportedTypes::isSupportedKind(SupportedTypes::SCENE));
    self::assertFalse(SupportedTypes::isSupportedKind('feature_layer'));
    self::assertFalse(SupportedTypes::isSupportedKind('dashboard'));
    self::assertFalse(SupportedTypes::isSupportedKind('storymap'));
    self::assertTrue(SupportedTypes::isCatalogKind(SupportedTypes::FEATURE_LAYER));
    self::assertTrue(SupportedTypes::isAllowedKind(SupportedTypes::FEATURE_LAYER, [SupportedTypes::FEATURE_LAYER]));
    self::assertFalse(SupportedTypes::isInteractiveKind(SupportedTypes::FEATURE_LAYER));
    self::assertSame('Dashboards are applications, not public maps or scenes.', SupportedTypes::refusal('dashboard'));
  }

  /**
   * Map and scene viewers share attribution and differ on extent vs camera.
   */
  public function testCapabilities(): void {
    self::assertContains('extent', SupportedTypes::capabilities(SupportedTypes::MAP));
    self::assertContains('camera', SupportedTypes::capabilities(SupportedTypes::SCENE));
    self::assertContains('attribution', SupportedTypes::capabilities(SupportedTypes::MAP));
    self::assertContains('popup', SupportedTypes::capabilities(SupportedTypes::SCENE));
    self::assertSame(['query'], SupportedTypes::capabilities(SupportedTypes::FEATURE_LAYER));
    $this->expectException(\InvalidArgumentException::class);
    SupportedTypes::capabilities('dashboard');
  }

}
