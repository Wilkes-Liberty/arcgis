<?php

declare(strict_types=1);

namespace Drupal\arcgis;

/**
 * Inspects a single shapefile dataset in private, scanned staging storage.
 *
 * This class does not extract archives, grant file access, interpret attribute
 * values, transform coordinates, or publish an item to ArcGIS. The caller
 * owns quarantine, byte limits for the archive, scanning, and cleanup.
 *
 * @see https://www.esri.com/library/whitepapers/pdfs/shapefile.pdf
 */
final class ShapefilePackage {

  private const MAX_BYTES = 128 * 1024 * 1024;
  private const MAX_FEATURES = 100000;
  private const REQUIRED_EXTENSIONS = ['shp', 'shx', 'dbf', 'prj'];
  private const SHAPE_TYPES = [0, 1, 3, 5, 8, 11, 13, 15, 18, 21, 23, 25, 28, 31];

  /**
   * Validates matching staged components and reports their declared metadata.
   *
   * @param array<string, string> $entries
   *   Relative archive entry names mapped to private, immutable local files.
   *
   * @return array{crs: string, features: int}
   *   The declared CRS name and structural feature record count. This count
   *   includes null shapes and DBF rows marked deleted.
   *
   * @throws \RuntimeException
   *   An entry, component or record fails validation.
   */
  public static function inspect(array $entries): array {
    $components = self::components($entries);
    $streams = [];
    try {
      $sizes = [];
      foreach ($components as $extension => $path) {
        // Accept only paths supplied by the staging service, without wrappers.
        if (str_contains($path, '://') || is_link($path) || !is_file($path) || !is_readable($path)) {
          throw new \RuntimeException('A staged shapefile component is unavailable.');
        }
        $streams[$extension] = $stream = fopen($path, 'rb');
        $stat = $stream === FALSE ? FALSE : fstat($stream);
        if ($stat === FALSE || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] > self::MAX_BYTES) {
          throw new \RuntimeException('A shapefile component exceeds the size limit or is unavailable.');
        }
        $sizes[$extension] = $stat['size'];
      }

      $crs = self::projection($streams['prj'], $sizes['prj']);
      if (isset($streams['cpg']) && ($sizes['cpg'] > 80 || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9 ._+-]*\z/', trim(self::read($streams['cpg'], $sizes['cpg']))))) {
        throw new \RuntimeException('The shapefile code-page declaration is invalid.');
      }

      [$shp, $shx] = [$streams['shp'], $streams['shx']];
      $type = self::shapeHeader($shp, $sizes['shp']);
      $indexBytes = $sizes['shx'] - 100;
      if (self::shapeHeader($shx, $sizes['shx']) !== $type || $indexBytes % 8 !== 0 || $indexBytes > 8 * self::MAX_FEATURES) {
        throw new \RuntimeException('The shapefile index has an invalid type, length or feature count.');
      }
      $features = intdiv($indexBytes, 8);
      self::attributes($streams['dbf'], $sizes['dbf'], $features);
      self::shapes($shp, $shx, $sizes['shp'], $type, $features);

      return ['crs' => $crs, 'features' => $features];
    }
    finally {
      foreach ($streams as $stream) {
        if (is_resource($stream)) {
          fclose($stream);
        }
      }
    }
  }

  /**
   * Matches a single basename in one relative directory.
   *
   * @param array<array-key, mixed> $entries
   *   Relative entry names mapped to staged paths, before type validation.
   *
   * @return array<string, string>
   *   Extensions mapped to staged paths.
   */
  private static function components(array $entries): array {
    if (count($entries) < 4 || count($entries) > 5) {
      throw new \RuntimeException('Supply one shapefile dataset with .shp, .shx, .dbf and .prj files.');
    }

    $basename = NULL;
    $components = [];
    foreach ($entries as $name => $path) {
      if (!is_string($name) || !is_string($path) || strpbrk($name, "\\:") !== FALSE || preg_match('/[\x00-\x1f\x7f]/', $name)) {
        throw new \RuntimeException('A shapefile component name is invalid.');
      }
      foreach (explode('/', $name) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..' || trim($segment) !== $segment) {
          throw new \RuntimeException('Shapefile components require a safe relative name.');
        }
      }
      $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if (!in_array($extension, [...self::REQUIRED_EXTENSIONS, 'cpg'], TRUE) || isset($components[$extension])) {
        throw new \RuntimeException('The shapefile has an unsupported or duplicate component.');
      }
      $prefix = strtolower(substr($name, 0, -1 - strlen($extension)));
      $basename ??= $prefix;
      if ($prefix !== $basename || pathinfo($prefix, PATHINFO_BASENAME) === '') {
        throw new \RuntimeException('The shapefile components must share one basename and directory.');
      }
      $components[$extension] = $path;
    }

    foreach (self::REQUIRED_EXTENSIONS as $extension) {
      if (!isset($components[$extension])) {
        throw new \RuntimeException('The shapefile dataset is missing a required component.');
      }
    }
    return $components;
  }

  /**
   * Reads exactly the expected number of bytes or rejects a short read.
   *
   * @param resource $stream
   *   An open local file.
   * @param int $count
   *   The bounded byte count.
   */
  private static function read($stream, int $count): string {
    $bytes = $count === 0 ? '' : fread($stream, $count);
    if ($bytes === FALSE || strlen($bytes) !== $count) {
      throw new \RuntimeException('A shapefile component ended unexpectedly.');
    }
    return $bytes;
  }

  /**
   * Validates a SHP or SHX header and returns its shape type.
   *
   * @param resource $stream
   *   An open local file.
   * @param int $size
   *   Actual byte size.
   */
  private static function shapeHeader($stream, int $size): int {
    $header = self::read($stream, 100);
    $base = unpack('Ncode/x20/Nwords/Vversion/Vshape', $header);
    if ($base === FALSE || $base['code'] !== 9994 || $base['version'] !== 1000 || 2 * $base['words'] !== $size || !in_array($base['shape'], self::SHAPE_TYPES, TRUE) || substr($header, 4, 20) !== str_repeat("\0", 20)) {
      throw new \RuntimeException('The geometry or index file header is invalid.');
    }
    self::checkFinite(substr($header, 36));
    return $base['shape'];
  }

  /**
   * Validates the attribute table structure without exposing its values.
   *
   * @param resource $stream
   *   An open DBF file.
   * @param int $size
   *   Actual byte size.
   * @param int $features
   *   Record count from the index.
   */
  private static function attributes($stream, int $size, int $features): void {
    $header = self::read($stream, 32);
    $structure = unpack('Cversion/x3/Vcount/vheader/vrow', $header);
    if ($structure === FALSE || $structure['version'] !== 3 || $structure['count'] !== $features || $structure['header'] < 33 || ($structure['header'] - 33) % 32 !== 0 || $structure['row'] < 1) {
      throw new \RuntimeException('The dBASE III attribute header does not match the shapefile index.');
    }
    $required = $structure['header'] + $structure['row'] * $features;
    if ($size < $required || $size > $required + 1) {
      throw new \RuntimeException('The shapefile attribute table is truncated or has extra data.');
    }
    $rowBytes = 1;
    $fields = intdiv($structure['header'] - 33, 32);
    for ($field = 0; $field < $fields; $field++) {
      $descriptor = self::read($stream, 32);
      $length = ord($descriptor[16]);
      if ($length === 0 || !in_array($descriptor[11], ['C', 'D', 'F', 'L', 'N'], TRUE)) {
        throw new \RuntimeException('The shapefile attribute table has an unsupported field.');
      }
      $rowBytes += $length;
    }
    if ($rowBytes !== $structure['row'] || self::read($stream, 1) !== "\r") {
      throw new \RuntimeException('The shapefile attribute field sizes do not match its records.');
    }
    for ($row = 0; $row < $features; $row++) {
      if (!in_array(self::read($stream, 1), [' ', '*'], TRUE) || fseek($stream, $rowBytes - 1, SEEK_CUR) !== 0) {
        throw new \RuntimeException('The shapefile attribute table contains an invalid record.');
      }
    }
    if ($size > $required && self::read($stream, 1) !== "\x1a") {
      throw new \RuntimeException('The shapefile attribute file has an invalid terminator.');
    }
  }

  /**
   * Validates every geometry record against its corresponding index entry.
   *
   * @param resource $shp
   *   Open geometry file.
   * @param resource $shx
   *   Open index file.
   * @param int $size
   *   Geometry file byte size.
   * @param int $type
   *   Declared shape type.
   * @param int $features
   *   Record count from the index.
   */
  private static function shapes($shp, $shx, int $size, int $type, int $features): void {
    $offset = 100;
    for ($number = 1; $number <= $features; $number++) {
      $index = unpack('Noffset/Nwords', self::read($shx, 8));
      $record = unpack('Nnumber/Nwords/Vshape', self::read($shp, 12));
      if ($index === FALSE || $record === FALSE
        || 2 * $index['offset'] !== $offset
        || $record['number'] !== $number
        || $index['words'] !== $record['words']
        || $record['words'] < 2
        || $offset + 8 + 2 * $record['words'] > $size
        || !in_array($record['shape'], [0, $type], TRUE)
      ) {
        throw new \RuntimeException('A geometry record does not match the shapefile index.');
      }
      $bytes = 2 * $record['words'];
      self::shape($shp, $record['shape'], $bytes - 4);
      $offset += 8 + $bytes;
    }
    if ($offset !== $size) {
      throw new \RuntimeException('The geometry file has unindexed records.');
    }
  }

  /**
   * Validates a single shape's structure and finite coordinate values.
   *
   * @param resource $stream
   *   Geometry stream positioned after the shape type.
   * @param int $type
   *   This record's shape type.
   * @param int $bytes
   *   Bytes remaining in the geometry record.
   */
  private static function shape($stream, int $type, int $bytes): void {
    $fixedSizes = [0 => [0], 1 => [16], 11 => [24, 32], 21 => [24]];
    if (isset($fixedSizes[$type])) {
      if (!in_array($bytes, $fixedSizes[$type], TRUE)) {
        throw new \RuntimeException('A point or null shape has an invalid length.');
      }
      self::checkFinite(self::read($stream, $bytes));
      return;
    }

    $multipart = !in_array($type, [8, 18, 28], TRUE);
    $hasZ = in_array($type, [13, 15, 18, 31], TRUE);
    $canHaveM = $hasZ || in_array($type, [23, 25, 28], TRUE);
    $prefix = $multipart ? 40 : 36;
    if ($bytes < $prefix) {
      throw new \RuntimeException('A geometry record is missing its extent or counts.');
    }
    self::checkFinite(self::read($stream, 32));
    $parts = $multipart ? self::uint($stream) : 0;
    $points = self::uint($stream);
    $base = $prefix + ($type === 31 ? 8 : 4) * $parts + 16 * $points;
    $range = 16 + 8 * $points;
    $expected = $base + ($hasZ ? $range : 0);
    if (!$points || ($multipart && (!$parts || $parts > $points)) || ($bytes !== $expected && (!$canHaveM || $bytes !== $expected + $range))) {
      throw new \RuntimeException('A geometry record has invalid part or point counts.');
    }

    if ($multipart) {
      self::partIndices($stream, $type, $parts, $points);
    }
    if ($type === 31) {
      // MultiPatch adds one part-type field for each part.
      for ($part = 0; $part < $parts; $part++) {
        if (self::uint($stream) > 5) {
          throw new \RuntimeException('A MultiPatch contains an invalid part type.');
        }
      }
    }
    // Bound each allocation even when a shape has many coordinate values.
    $coordinateBytes = $bytes - $prefix - ($type === 31 ? 8 : 4) * $parts;
    for ($left = $coordinateBytes; $left > 0; $left -= $chunk) {
      $chunk = min($left, 8192);
      self::checkFinite(self::read($stream, $chunk));
    }
  }

  /**
   * Checks ordered part indices and usable vertex counts.
   *
   * @param resource $stream
   *   Geometry stream positioned at the part indices.
   * @param int $type
   *   This record's shape type.
   * @param int $parts
   *   Number of parts.
   * @param int $points
   *   Total number of points.
   */
  private static function partIndices($stream, int $type, int $parts, int $points): void {
    $minimum = match ($type) {
      5, 15, 25 => 4,
      31 => 3,
      default => 2,
    };
    $previous = -$minimum;
    for ($part = 0; $part <= $parts; $part++) {
      // The total count gives the exclusive end of the last part.
      $start = $part < $parts ? self::uint($stream) : $points;
      if (($part === 0 && $start !== 0) || $start > $points || $start - $previous < $minimum) {
        throw new \RuntimeException('A geometry record contains invalid part indices.');
      }
      $previous = $start;
    }
  }

  /**
   * Reads one little-endian integer from a geometry record.
   *
   * @param resource $stream
   *   The geometry stream.
   */
  private static function uint($stream): int {
    $number = unpack('V', self::read($stream, 4));
    if ($number === FALSE) {
      throw new \RuntimeException('A geometry record has an invalid integer.');
    }
    return $number[1];
  }

  /**
   * Refuses nonfinite coordinate or range values.
   */
  private static function checkFinite(string $bytes): void {
    $coordinates = $bytes === '' ? [] : unpack('e*', $bytes);
    if ($coordinates === FALSE) {
      throw new \RuntimeException('The shapefile geometry contains incomplete coordinates.');
    }
    foreach ($coordinates as $value) {
      if (!is_finite($value)) {
        throw new \RuntimeException('The shapefile geometry contains a nonfinite coordinate.');
      }
    }
  }

  /**
   * Reads one bounded, syntactically structured WKT CRS declaration.
   *
   * @param resource $stream
   *   The projection stream.
   * @param int $size
   *   Actual byte size.
   */
  private static function projection($stream, int $size): string {
    if ($size === 0 || $size > 16384) {
      throw new \RuntimeException('The shapefile requires a bounded text projection declaration.');
    }
    $wkt = self::read($stream, $size);
    $wkt = trim(str_starts_with($wkt, "\xEF\xBB\xBF") ? substr($wkt, 3) : $wkt, " \r\n\t");
    $elements = [
      'GEOGCS' => 'DATUM',
      'PROJCS' => 'GEOGCS',
      'GEOCCS' => 'DATUM',
      'LOCAL_CS' => 'LOCAL_DATUM',
      'VERT_CS' => 'VERT_DATUM',
      'COMPD_CS' => 'GEOGCS|PROJCS|GEOCCS|LOCAL_CS',
      'GEOGCRS' => 'DYNAMIC|DATUM|ENSEMBLE|GEODETICDATUM',
      'GEODCRS' => 'DYNAMIC|DATUM|ENSEMBLE|GEODETICDATUM',
      'PROJCRS' => 'BASEGEOGCRS|BASEGEODCRS',
      'ENGCRS' => 'EDATUM|ENGINEERINGDATUM',
      'VERTCRS' => 'DYNAMIC|VDATUM|VERTICALDATUM|ENSEMBLE',
      'COMPOUNDCRS' => 'GEOGCRS|GEODCRS|PROJCRS|ENGCRS|VERTCRS',
    ];
    if (!preg_match('/\A([A-Za-z_]+)\s*([\[(])\s*"((?:[^"]|"")*)"\s*,/u', $wkt, $match)) {
      throw new \RuntimeException('The .prj file must declare a named coordinate system in WKT.');
    }
    $element = $elements[strtoupper($match[1])] ?? NULL;
    if ($element === NULL || !preg_match('/\G\s*(?:' . $element . ')\s*[[\(]/i', $wkt, $first, 0, strlen($match[0]))) {
      throw new \RuntimeException('The projection is missing its coordinate system definition.');
    }
    $name = trim(str_replace('""', '"', $match[3]));
    if ($name === '' || strlen($name) > 255 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
      throw new \RuntimeException('The projection name is empty or invalid.');
    }

    // Check group and token boundaries without resolving or interpreting a CRS.
    $ends = [$match[2] === '[' ? ']' : ')'];
    $length = strlen($wkt);
    $value = TRUE;
    for ($offset = strlen($match[0]); $offset < $length; $offset += strlen($token[0])) {
      if (!$ends || !preg_match('/\G\s*("(?:[^"]|"")*"|[A-Za-z][A-Za-z0-9_]*\s*[[\(]|[A-Za-z][A-Za-z0-9_]*|[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[Ee][+-]?[0-9]+)?|[,\])])/u', $wkt, $token, 0, $offset)) {
        break;
      }
      $part = $token[1];
      if ($value && $part !== ',' && $part !== ']' && $part !== ')') {
        $last = substr($part, -1);
        if ($last === '[' || $last === '(') {
          $ends[] = $last === '[' ? ']' : ')';
          if (count($ends) > 32) {
            break;
          }
        }
        else {
          $value = FALSE;
        }
        continue;
      }
      if (!$value && $part === ',') {
        $value = TRUE;
        continue;
      }
      if (!$value && $part === end($ends)) {
        array_pop($ends);
        if (!$ends && $offset + strlen($token[0]) === $length) {
          return $name;
        }
        continue;
      }
      break;
    }
    throw new \RuntimeException('The shapefile coordinate system declaration is malformed.');
  }

}
