<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Unit;

use Drupal\arcgis\PortalBoundary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Holds Enterprise origins and credentials outside public payloads.
 *
 * @group arcgis
 */
#[CoversClass(PortalBoundary::class)]
final class PortalBoundaryTest extends TestCase {

  private const ITEM = '0123456789abcdef0123456789abcdef';

  /**
   * Accepts only the public ArcGIS Online item URL for a valid ID.
   */
  public function testPublicSourceUrl(): void {
    $source = PortalBoundary::sourceUrl(self::ITEM);
    self::assertSame(
      'https://www.arcgis.com/home/item.html?id=' . self::ITEM,
      $source,
    );
    self::assertTrue(PortalBoundary::isPublicOrigin($source));
    self::assertFalse(PortalBoundary::isHeldEnterpriseOrigin($source));
    self::assertNull(PortalBoundary::sourceUrl('not-an-id'));
  }

  /**
   * Holds every authenticated or named portal outside the public catalog.
   *
   * @dataProvider enterpriseOriginProvider
   */
  #[DataProvider('enterpriseOriginProvider')]
  public function testHeldEnterpriseOrigins(string $origin): void {
    self::assertTrue(PortalBoundary::isHeldEnterpriseOrigin($origin));
    self::assertFalse(PortalBoundary::isPublicOrigin($origin));
  }

  /**
   * Supplies origins that must not be treated as ArcGIS Online.
   */
  public static function enterpriseOriginProvider(): array {
    return [
      'named org' => ['https://example.maps.arcgis.com'],
      'enterprise portal' => ['https://gis.example.gov/portal'],
      'credentials in origin' => ['https://user:token@www.arcgis.com'],
      'http public host' => ['http://www.arcgis.com'],
    ];
  }

  /**
   * Extra keys, tokens and Enterprise URLs void a catalog row.
   *
   * @dataProvider unsafeCatalogProvider
   */
  #[DataProvider('unsafeCatalogProvider')]
  public function testUnsafeCatalogRows(array $entry): void {
    self::assertNull(PortalBoundary::publicCatalogFields($entry));
  }

  /**
   * Supplies catalog rows that must not become public items.
   */
  public static function unsafeCatalogProvider(): array {
    $valid = ['name' => 'Trails', 'kind' => 'map'];
    return [
      'feature layer' => [['name' => 'Trails', 'kind' => 'feature_layer']],
      'dashboard' => [['name' => 'Trails', 'kind' => 'dashboard']],
      'enterprise portal field' => [$valid + ['portal' => 'https://gis.example.gov']],
      'token field' => [$valid + ['token' => 'abc.def.ghi']],
      'field list' => [$valid + ['fields' => ['name']]],
      'html name' => [['name' => '<iframe src="https://example.org"></iframe>', 'kind' => 'map']],
      'empty name' => [['name' => '  ', 'kind' => 'scene']],
    ];
  }

  /**
   * Public payloads keep credentials and private URLs out of exports.
   */
  public function testPublicPayloadHasNoSecrets(): void {
    $payload = [
      'item' => [
        'id' => self::ITEM,
        'name' => 'Trails',
        'kind' => 'map',
        'source' => PortalBoundary::sourceUrl(self::ITEM),
      ],
      'viewer' => [
        'interactive' => TRUE,
        'autoload' => FALSE,
        'legend' => TRUE,
        'layers' => TRUE,
      ],
    ];
    self::assertFalse(PortalBoundary::containsSecret($payload));
    self::assertTrue(PortalBoundary::containsSecret($payload + [
      'token' => 'secret-value',
    ]));
    self::assertTrue(PortalBoundary::containsSecret([
      'url' => 'https://gis.example.gov/sharing/rest?token=abcd',
    ]));
    self::assertTrue(PortalBoundary::looksLikeSecret('https://user:pass@gis.example.gov'));
    self::assertFalse(PortalBoundary::looksLikeSecret('Regional trails'));
  }

}
