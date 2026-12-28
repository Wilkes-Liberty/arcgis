<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Unit;

use Drupal\arcgis\ShapefilePackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the staged shapefile dataset contract without files from a portal.
 *
 * @group arcgis
 */
#[CoversClass(ShapefilePackage::class)]
final class ShapefilePackageTest extends TestCase {

  private const PROJECTION = 'GEOGCS["WGS 84",DATUM["WGS_1984",SPHEROID["WGS 84",6378137,298.257223563]],PRIMEM["Greenwich",0],UNIT["degree",0.0174532925199433]]';

  /**
   * The temporary file paths to clean up.
   *
   * @var list<string>
   */
  private array $temporaryFiles = [];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ($this->temporaryFiles as $file) {
      unlink($file);
    }
    parent::tearDown();
  }

  /**
   * Reports an independently parseable point dataset with attributes.
   */
  public function testPointDataset(): void {
    $entries = $this->package();
    $entries['folder/Parks.CPG'] = $this->stage("UTF-8\r\n");
    self::assertSame(['crs' => 'WGS 84', 'features' => 2], ShapefilePackage::inspect($entries));
  }

  /**
   * Accepts polygon records and an explicitly declared projected CRS.
   */
  public function testPolygonDataset(): void {
    $geometry = pack('Ve4V3e8', 5, 0.0, 0.0, 1.0, 1.0, 1, 4, 0, 0., 0., 0., 1., 1., 1., 0., 0.);
    $projection = 'PROJCS["WGS 84 / UTM zone 18N",' . self::PROJECTION . ',PROJECTION["Transverse_Mercator"],PARAMETER["Central_Meridian",-75],UNIT["metre",1]]';
    $entries = $this->package(5, [$geometry], $projection);

    self::assertSame(['crs' => 'WGS 84 / UTM zone 18N', 'features' => 1], ShapefilePackage::inspect($entries));
  }

  /**
   * Accepts WKT2 and escaped quotes within the CRS name.
   */
  public function testWkt2(): void {
    $wkt = "\xEF\xBB\xBF" . 'GEOGCRS["Example ""survey"" CRS",DATUM["Example",ELLIPSOID["Example",6378137,298.25]],CS[ellipsoidal,2],AXIS["latitude",north,ORDER[1]],AXIS["longitude",east,ORDER[2]],ANGLEUNIT["degree",1.74532925199433E-2]]';
    $entries = $this->package(projection: $wkt);
    self::assertSame('Example "survey" CRS', ShapefilePackage::inspect($entries)['crs']);
  }

  /**
   * Accepts a valid package with no features.
   */
  public function testEmptyDataset(): void {
    self::assertSame(['crs' => 'WGS 84', 'features' => 0], ShapefilePackage::inspect($this->package(1, [])));
  }

  /**
   * Requires all components to belong to one complete dataset.
   */
  public function testMixedBasenames(): void {
    $entries = $this->package();
    $entries['somewhere/Parks.SHP'] = $entries['folder/Parks.SHP'];
    unset($entries['folder/Parks.SHP']);
    $this->expectException(\RuntimeException::class);
    ShapefilePackage::inspect($entries);
  }

  /**
   * Refuses an incomplete dataset before any geometry is trusted.
   */
  public function testIncompleteDataset(): void {
    $entries = $this->package();
    unset($entries['folder/parks.dbf']);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Supply one shapefile dataset with .shp, .shx, .dbf and .prj files.');
    ShapefilePackage::inspect($entries);
  }

  /**
   * Requires the projection component.
   */
  public function testMissingProjection(): void {
    $entries = $this->package();
    unset($entries['folder/parks.prj']);
    $this->expectException(\RuntimeException::class);
    ShapefilePackage::inspect($entries);
  }

  /**
   * Rejects duplicate extensions and unrecognized ancillary files.
   *
   * @dataProvider extraFileProvider
   */
  #[DataProvider('extraFileProvider')]
  public function testUnexpectedEntry(string $name): void {
    $entries = $this->package();
    $entries[$name] = $this->stage('');
    $this->expectException(\RuntimeException::class);
    ShapefilePackage::inspect($entries);
  }

  /**
   * Supplies unsupported filenames.
   */
  public static function extraFileProvider(): array {
    return [
      'case collision' => ['folder/parks.shp'],
      'unsupported ancillary file' => ['folder/parks.xml'],
      'traversal' => ['folder/../parks.cpg'],
    ];
  }

  /**
   * Rejects invalid source data even when the expected extensions are present.
   *
   * @dataProvider componentFailureProvider
   */
  #[DataProvider('componentFailureProvider')]
  public function testInvalidComponent(string $entry, int $offset, string $replacement): void {
    $entries = $this->package();
    $file = $entries[$entry];
    $bytes = file_get_contents($file);
    self::assertIsString($bytes);
    file_put_contents($file, $offset === 0 ? $replacement : substr_replace($bytes, $replacement, $offset, strlen($replacement)));
    $this->expectException(\RuntimeException::class);
    ShapefilePackage::inspect($entries);
  }

  /**
   * Supplies malformed geometry, index, attributes and projection cases.
   */
  public static function componentFailureProvider(): array {
    return [
      'unrelated SHP bytes' => ['folder/Parks.SHP', 0, 'Not a shapefile'],
      'out of sequence index' => ['folder/parks.shx', 100, pack('N', 52)],
      'different header shape type' => ['folder/parks.shx', 32, pack('V', 3)],
      'different record length' => ['folder/Parks.SHP', 104, pack('N', 8)],
      'nonfinite point' => ['folder/Parks.SHP', 112, pack('e', INF)],
      'attribute count mismatch' => ['folder/parks.dbf', 4, pack('V', 1)],
      'attribute width mismatch' => ['folder/parks.dbf', 10, pack('v', 2)],
      'invalid attribute record marker' => ['folder/parks.dbf', 65, 'Q'],
      'projection with unbalanced groups' => ['folder/parks.prj', 0, 'GEOGCS["The Place",DATUM["Bad"]'],
      'projection with a trailing document' => ['folder/parks.prj', 0, self::PROJECTION . self::PROJECTION],
      'missing datum' => ['folder/parks.prj', 0, 'GEOGCS["Named projection",UNIT["metre",1]]'],
      'empty projection title' => ['folder/parks.prj', 0, 'GEOGCS[" ",DATUM["Empty"]]'],
    ];
  }

  /**
   * Bounds component length before reading the geometry.
   */
  public function testComponentLimit(): void {
    $entries = $this->package();
    $handle = fopen($entries['folder/Parks.SHP'], 'r+b');
    self::assertIsResource($handle);
    self::assertTrue(ftruncate($handle, 128 * 1024 * 1024 + 1));
    fclose($handle);
    $this->expectException(\RuntimeException::class);
    ShapefilePackage::inspect($entries);
  }

  /**
   * Builds a synthetic shapefile from portable specification primitives.
   *
   * @param int $shape
   *   The type stored in the file header.
   * @param list<string>|null $records
   *   Geometry records, or null for two point fixtures.
   * @param string $projection
   *   The projection declaration.
   *
   * @return array<string, string>
   *   Relative dataset names mapped to staged paths.
   */
  private function package(int $shape = 1, ?array $records = NULL, string $projection = self::PROJECTION): array {
    $records ??= [pack('Ve2', 1, 0.25, 0.25), pack('Ve2', 1, 0.75, 0.75)];
    $shp = $shx = '';
    foreach ($records as $number => $record) {
      $words = intdiv(strlen($record), 2);
      $shx .= pack('N2', intdiv(100 + strlen($shp), 2), $words);
      $shp .= pack('N2', 1 + $number, $words) . $record;
    }
    $header = static fn (string $data): string => pack('N7V2e8', 9994, 0, 0, 0, 0, 0, intdiv(100 + strlen($data), 2), 1000, $shape, 0., 0., 1., 1., 0., 0., 0., 0.) . $data;

    // A dBASE III table with one character field, and one row per shape.
    $dbf = pack('C4Vvv', 3, 126, 1, 1, count($records), 65, 5);
    $dbf .= str_repeat("\0", 20) . str_pad('NAME', 11, "\0") . 'C' . str_repeat("\0", 4) . "\x04" . str_repeat("\0", 15) . "\r";
    $dbf .= str_repeat(' Park', count($records)) . "\x1A";

    return [
      'folder/Parks.SHP' => $this->stage($header($shp)),
      'folder/parks.shx' => $this->stage($header($shx)),
      'folder/parks.dbf' => $this->stage($dbf),
      'folder/parks.prj' => $this->stage($projection),
    ];
  }

  /**
   * Writes the given bytes to an isolated test file.
   */
  private function stage(string $bytes): string {
    $file = tempnam(sys_get_temp_dir(), 'arcgis-');
    self::assertIsString($file);
    $this->temporaryFiles[] = $file;
    self::assertSame(strlen($bytes), file_put_contents($file, $bytes));
    return $file;
  }

}
