<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\arcgis\SdkSource;
use Drupal\Core\Cache\CacheCollectorInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Resolves the Maps SDK library from an empty, present or missing site path.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class SdkSourceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['arcgis', 'system']);
  }

  /**
   * Keeps the public CDN when the site-hosted path is empty.
   */
  public function testEmptySettingUsesCdnLibrary(): void {
    $source = $this->container->get('arcgis.sdk_source');
    self::assertSame('', $source->configuredPath());
    self::assertTrue($source->usesCdn());
    self::assertTrue($source->allowsInteractiveViews());
    self::assertSame(SdkSource::CDN_BASE, $source->baseUrl());
    self::assertSame(SdkSource::CDN_BASE, $source->clientSettings()['sdkBase']);
    self::assertSame('', $source->clientSettings()['assetsPath']);
    self::assertTrue($source->clientSettings()['available']);

    $library = $this->library('sdk');
    $this->assertLibraryUses($library, SdkSource::CDN_BASE);
    self::assertSame(SdkSource::CDN_ORIGIN, $library['remote']);
    self::assertFalse($library['license']['gpl-compatible']);
    foreach ([...$library['js'], ...$library['css']] as $asset) {
      $file = substr($asset['data'], strlen(SdkSource::CDN_BASE));
      self::assertSame(SdkSource::INTEGRITY[$file], $asset['attributes']['integrity']);
      self::assertSame('anonymous', $asset['attributes']['crossorigin']);
    }

    $viewer = $this->library('viewer');
    self::assertSame(SdkSource::CDN_BASE, $viewer['drupalSettings']['arcgis']['sdkBase']);
    self::assertTrue($viewer['drupalSettings']['arcgis']['usesCdn']);
    self::assertTrue($viewer['drupalSettings']['arcgis']['available']);
    self::assertSame('', $viewer['drupalSettings']['arcgis']['assetsPath']);
    self::assertSame(SdkSource::INTEGRITY, $viewer['drupalSettings']['arcgis']['integrity']);

    $requirement = $source->requirement();
    self::assertStringContainsString('Public CDN', (string) $requirement['value']);
    self::assertStringContainsString('js.arcgis.com', (string) $requirement['value']);
  }

  /**
   * Points libraries at a readable site path and never at js.arcgis.com.
   */
  public function testPresentLocalPathResolvesSiteLibrary(): void {
    $uri = $this->writeSdk('public://arcgis-sdk-present');
    $this->config('arcgis.settings')->set('sdk_base', $uri)->save();
    $source = $this->container->get('arcgis.sdk_source');
    self::assertFalse($source->usesCdn());
    self::assertTrue($source->isReachable());
    self::assertTrue($source->allowsInteractiveViews());
    self::assertStringNotContainsString('js.arcgis.com', $source->baseUrl());
    self::assertNotSame('', $source->clientSettings()['assetsPath']);
    self::assertStringNotContainsString('js.arcgis.com', $source->clientSettings()['assetsPath']);

    $library = $this->library('sdk');
    $this->assertLibraryOmitsCdn($library);
    $this->assertArrayNotHasKey('remote', $library);
    $js = json_encode($library['js'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    self::assertStringContainsString('core.js', $js);
    self::assertStringContainsString('map-components/index.js', $js);

    $viewer = $this->library('viewer');
    self::assertFalse($viewer['drupalSettings']['arcgis']['usesCdn']);
    self::assertTrue($viewer['drupalSettings']['arcgis']['available']);
    self::assertStringNotContainsString('js.arcgis.com', $viewer['drupalSettings']['arcgis']['sdkBase']);
    self::assertStringNotContainsString('js.arcgis.com', $viewer['drupalSettings']['arcgis']['assetsPath']);
    self::assertSame([], $viewer['drupalSettings']['arcgis']['integrity']);

    $requirement = $source->requirement();
    self::assertStringContainsString('Site-hosted path', (string) $requirement['value']);
    self::assertStringNotContainsString('missing', (string) $requirement['value']);
  }

  /**
   * Treats an HTTPS base the site hosts as reachable without using the CDN.
   */
  public function testRemoteHttpsBaseOmitsCdn(): void {
    $this->config('arcgis.settings')->set('sdk_base', 'https://maps.example.gov/sdk/5.1')->save();
    $source = $this->container->get('arcgis.sdk_source');
    self::assertFalse($source->usesCdn());
    self::assertTrue($source->allowsInteractiveViews());
    self::assertSame('https://maps.example.gov/sdk/5.1/', $source->baseUrl());
    self::assertStringNotContainsString('js.arcgis.com', $source->baseUrl());
    $this->assertLibraryOmitsCdn($this->library('sdk'));
    $viewer = $this->library('viewer');
    self::assertFalse($viewer['drupalSettings']['arcgis']['usesCdn']);
    self::assertSame('https://maps.example.gov/sdk/5.1/', $viewer['drupalSettings']['arcgis']['sdkBase']);
  }

  /**
   * Leaves the viewer disabled when a local path is set but core.js is absent.
   */
  public function testMissingLocalPathDoesNotFallBackToCdn(): void {
    $this->config('arcgis.settings')->set('sdk_base', '/libraries/missing-sdk-476e')->save();
    $source = $this->container->get('arcgis.sdk_source');
    self::assertFalse($source->usesCdn());
    self::assertFalse($source->isReachable());
    self::assertFalse($source->allowsInteractiveViews());
    self::assertFalse($source->clientSettings()['available']);
    self::assertSame('/libraries/missing-sdk-476e/', $source->baseUrl());
    self::assertStringNotContainsString('js.arcgis.com', $source->baseUrl());

    $library = $this->library('sdk');
    $this->assertLibraryOmitsCdn($library);
    $this->assertLibraryUses($library, '/libraries/missing-sdk-476e/');

    $requirement = $source->requirement();
    $severity = $requirement['severity'];
    self::assertSame(1, $severity instanceof \BackedEnum ? $severity->value : $severity);
    self::assertStringContainsString('js.arcgis.com', (string) $requirement['description']);
    self::assertStringContainsString('missing', (string) $requirement['value']);

    $viewer = $this->library('viewer');
    self::assertFalse($viewer['drupalSettings']['arcgis']['usesCdn']);
    self::assertFalse($viewer['drupalSettings']['arcgis']['available']);
    self::assertStringNotContainsString('js.arcgis.com', $viewer['drupalSettings']['arcgis']['sdkBase']);
  }

  /**
   * Refuses a CDN host when the operator asked for a site-hosted copy.
   */
  public function testCdnHostIsRejectedForSitePath(): void {
    $source = $this->container->get('arcgis.sdk_source');
    self::assertNotNull($source->validate('https://js.arcgis.com/5.1/'));
    self::assertNotNull($source->validate('https://cdn.js.arcgis.com/5.1/'));
    self::assertNotNull($source->validate('https://user:token@maps.example.gov/sdk'));
    self::assertNull($source->validate(''));
    self::assertNull($source->validate('/libraries/arcgis-js-api/5.1'));
    self::assertNull($source->validate('public://arcgis-sdk'));
    self::assertNull($source->validate('https://maps.example.gov/sdk/5.1'));
  }

  /**
   * Writes a stand-in core.js without vendoring Esri files.
   */
  private function writeSdk(string $uri): string {
    $file_system = $this->container->get('file_system');
    self::assertTrue($file_system->prepareDirectory($uri, FileSystemInterface::CREATE_DIRECTORY));
    $path = $file_system->realpath($uri);
    self::assertNotFalse($path);
    file_put_contents($path . '/core.js', '// test stand-in; not the Esri SDK');
    return $uri;
  }

  /**
   * Loads a rebuilt library definition.
   *
   * @return array<string, mixed>
   *   The named library.
   */
  private function library(string $name): array {
    $discovery = $this->container->get('library.discovery');
    // Drupal 10 wraps the cache collector in a separate discovery service.
    if ($discovery instanceof CacheCollectorInterface) {
      $discovery->clear();
    }
    else {
      $discovery->clearCachedDefinitions();
    }
    $library = $discovery->getLibraryByName('arcgis', $name);
    self::assertIsArray($library);
    return $library;
  }

  /**
   * Asserts SDK entries are loaded from the given base.
   *
   * @param array<string, mixed> $library
   *   A library definition.
   * @param string $base
   *   Trailing-slash SDK URL or site path.
   */
  private function assertLibraryUses(array $library, string $base): void {
    $js = json_encode($library['js'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $css = json_encode($library['css'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    self::assertStringContainsString($base . SdkSource::ENTRY, $js);
    self::assertStringContainsString($base . SdkSource::COMPONENTS, $js);
    self::assertStringContainsString('external', $js);
    self::assertStringContainsString($base . SdkSource::THEME, $css);
  }

  /**
   * Asserts no library asset is served from js.arcgis.com.
   *
   * @param array<string, mixed> $library
   *   A library definition.
   */
  private function assertLibraryOmitsCdn(array $library): void {
    $assets = json_encode([
      'js' => $library['js'] ?? [],
      'css' => $library['css'] ?? [],
      'remote' => $library['remote'] ?? NULL,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    self::assertStringNotContainsString('js.arcgis.com', $assets);
  }

}
