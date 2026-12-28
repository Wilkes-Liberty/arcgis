<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Unit;

use Drupal\arcgis\LayerContract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Refuses layer publication independently of shapefile inspection.
 *
 * @group arcgis
 */
#[CoversClass(LayerContract::class)]
final class LayerContractTest extends TestCase {

  /**
   * A public-looking layer still cannot be placed or queried.
   */
  public function testPublicLayerIsRefused(): void {
    $result = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'url' => 'https://www.arcgis.com/home/item.html?id=0123456789abcdef0123456789abcdef',
      'fields' => ['name', 'status'],
      'capabilities' => ['query'],
      'attribution' => 'County trails <script>alert(1)</script>',
    ]);
    self::assertFalse($result['supported']);
    self::assertSame([], $result['fields']);
    self::assertSame([], $result['capabilities']);
    self::assertSame('', $result['attribution']);
    $plain = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'fields' => ['name'],
      'capabilities' => ['query'],
      'attribution' => 'County trails',
    ]);
    self::assertSame('County trails', $plain['attribution']);
    self::assertSame(LayerContract::FALLBACK, $result['fallback']);
    self::assertStringContainsString('not allowed', $result['reason']);
  }

  /**
   * Identity, tokens and Enterprise URLs stay out of the public catalog.
   */
  public function testIdentityLayerIsRefused(): void {
    $result = LayerContract::evaluate([
      'portal' => 'https://gis.example.gov/portal',
      'token' => 'abc.def.ghi',
      'requires_identity' => TRUE,
      'fields' => [],
      'capabilities' => [],
    ]);
    self::assertFalse($result['supported']);
    self::assertStringContainsString('identity', $result['reason']);
    self::assertSame(LayerContract::FALLBACK, $result['fallback']);
  }

  /**
   * An empty field list cannot be treated as a public equivalent.
   */
  public function testMissingFieldsAreRefused(): void {
    $result = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'fields' => [],
      'capabilities' => [],
    ]);
    self::assertFalse($result['supported']);
    self::assertStringContainsString('field', $result['reason']);
  }

  /**
   * Shapefile inspection does not create a layer approval.
   */
  public function testInspectionDoesNotPublish(): void {
    $result = LayerContract::evaluate([
      'source' => 'shapefile',
      'crs' => 'WGS 84',
      'features' => 2,
    ]);
    self::assertFalse($result['supported']);
    self::assertSame(LayerContract::FALLBACK, $result['fallback']);
  }

}
