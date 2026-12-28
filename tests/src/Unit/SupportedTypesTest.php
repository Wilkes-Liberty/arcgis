<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Unit;

use Drupal\arcgis\SupportedTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Locks the public catalog to Web Maps and Web Scenes.
 *
 * @group arcgis
 */
#[CoversClass(SupportedTypes::class)]
final class SupportedTypesTest extends TestCase {

  /**
   * Names the kinds the native viewer can render.
   */
  public function testAllowlist(): void {
    self::assertTrue(SupportedTypes::isSupportedKind(SupportedTypes::MAP));
    self::assertTrue(SupportedTypes::isSupportedKind(SupportedTypes::SCENE));
    self::assertFalse(SupportedTypes::isSupportedKind('feature_layer'));
    self::assertFalse(SupportedTypes::isSupportedKind('dashboard'));
    self::assertFalse(SupportedTypes::isSupportedKind('storymap'));
  }

  /**
   * Map and scene viewers share attribution and differ on extent vs camera.
   */
  public function testCapabilities(): void {
    self::assertContains('extent', SupportedTypes::capabilities(SupportedTypes::MAP));
    self::assertContains('camera', SupportedTypes::capabilities(SupportedTypes::SCENE));
    self::assertContains('attribution', SupportedTypes::capabilities(SupportedTypes::MAP));
    self::assertContains('popup', SupportedTypes::capabilities(SupportedTypes::SCENE));
    $this->expectException(\InvalidArgumentException::class);
    SupportedTypes::capabilities('feature_layer');
  }

}
