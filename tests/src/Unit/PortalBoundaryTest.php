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
  private const ENTERPRISE = 'https://gis.example.gov/portal';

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
    self::assertFalse(PortalBoundary::isAllowedPortal($origin, []));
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
   * Extra keys, tokens and unapproved Enterprise URLs void a catalog row.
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
        'portal' => PortalBoundary::PUBLIC_ORIGIN,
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

  /**
   * Allowlisted Enterprise roots become source URLs; others stay refused.
   */
  public function testAllowlistedEnterpriseSource(): void {
    $allowlist = [self::ENTERPRISE];
    $source = PortalBoundary::sourceUrl(self::ITEM, self::ENTERPRISE, $allowlist);
    self::assertSame(self::ENTERPRISE . '/home/item.html?id=' . self::ITEM, $source);
    self::assertTrue(PortalBoundary::isAllowedPortal(self::ENTERPRISE, $allowlist));
    self::assertTrue(PortalBoundary::isApprovedItemUrl($source, $allowlist));
    self::assertFalse(PortalBoundary::containsSecret(['source' => $source], $allowlist));
    self::assertNull(PortalBoundary::sourceUrl(self::ITEM, self::ENTERPRISE, []));
    self::assertNull(PortalBoundary::sourceUrl(self::ITEM, 'https://other.example.gov/portal', $allowlist));
    self::assertNull(PortalBoundary::normalizePortalRoot('https://user:token@gis.example.gov/portal'));
    self::assertNull(PortalBoundary::normalizePortalRoot('http://gis.example.gov/portal'));
    self::assertNull(PortalBoundary::normalizePortalRoot('https://js.arcgis.com'));
    self::assertNull(PortalBoundary::normalizePortalRoot('https://gis.example.gov/portal?token=abcd'));
    self::assertNull(PortalBoundary::normalizePortalRoot('https://127.0.0.1/portal'));
  }

  /**
   * An allowlisted portal field is kept; clearing the list voids the row.
   */
  public function testAllowlistedCatalogRow(): void {
    $entry = [
      'name' => 'Trails',
      'kind' => 'map',
      'portal' => self::ENTERPRISE,
    ];
    $policy = [
      'allowed_portals' => [self::ENTERPRISE],
      'allowed_kinds' => ['map', 'scene'],
    ];
    $fields = PortalBoundary::publicCatalogFields($entry, $policy);
    self::assertSame(self::ENTERPRISE, $fields['portal']);
    self::assertNull(PortalBoundary::publicCatalogFields($entry, [
      'allowed_portals' => [],
      'allowed_kinds' => ['map', 'scene'],
    ]));
  }

}
