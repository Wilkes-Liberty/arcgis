<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Unit;

use Drupal\arcgis\LayerContract;
use Drupal\arcgis\SupportedTypes;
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
   * A public-looking layer still cannot be placed until the site opts in.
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
    self::assertStringContainsString('opts in', $result['reason']);
  }

  /**
   * Identity, tokens and unapproved Enterprise URLs stay out of the catalog.
   */
  public function testIdentityLayerIsRefused(): void {
    $result = LayerContract::evaluate([
      'portal' => 'https://gis.example.gov/portal',
      'token' => 'abc.def.ghi',
      'requires_identity' => TRUE,
      'fields' => ['name'],
      'capabilities' => ['query'],
      'max_records' => 50,
      'attribution' => 'County trails',
    ], [
      'allowed_kinds' => [SupportedTypes::FEATURE_LAYER],
      'allowed_portals' => ['https://gis.example.gov/portal'],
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
      'capabilities' => ['query'],
      'max_records' => 50,
      'attribution' => 'County trails',
    ], [
      'allowed_kinds' => [SupportedTypes::FEATURE_LAYER],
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

  /**
   * Opt-in, public fields, query-only and a record bound can be accepted.
   */
  public function testOptInPublicLayerIsAccepted(): void {
    $result = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'name' => 'Trails',
      'fields' => ['name', 'status'],
      'capabilities' => ['query'],
      'max_records' => 200,
      'attribution' => 'County trails',
    ], [
      'allowed_kinds' => [SupportedTypes::MAP, SupportedTypes::SCENE, SupportedTypes::FEATURE_LAYER],
      'allowed_portals' => [],
    ]);
    self::assertTrue($result['supported']);
    self::assertSame(['name', 'status'], $result['fields']);
    self::assertSame(['query'], $result['capabilities']);
    self::assertSame(200, $result['max_records']);
    self::assertSame('County trails', $result['attribution']);
  }

  /**
   * Editing and contact fields stay refused even after opt-in.
   */
  public function testEditingAndContactFieldsStayRefused(): void {
    $editing = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'fields' => ['name'],
      'capabilities' => ['query', 'editing'],
      'max_records' => 200,
      'attribution' => 'County trails',
    ], ['allowed_kinds' => [SupportedTypes::FEATURE_LAYER]]);
    self::assertFalse($editing['supported']);
    $contact = LayerContract::evaluate([
      'kind' => 'feature_layer',
      'fields' => ['name', 'email'],
      'capabilities' => ['query'],
      'max_records' => 200,
      'attribution' => 'County trails',
    ], ['allowed_kinds' => [SupportedTypes::FEATURE_LAYER]]);
    self::assertFalse($contact['supported']);
  }

}
