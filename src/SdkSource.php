<?php

declare(strict_types=1);

namespace Drupal\arcgis;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Resolves the Maps SDK base used by viewers and sibling modules.
 *
 * The module never ships Esri files. An empty setting keeps the public CDN.
 * A configured path or HTTPS base is the only source: missing files do not
 * fall back to js.arcgis.com.
 */
final class SdkSource {

  use StringTranslationTrait;

  /**
   * Exact release. Esri updates the files at /5.1/ with each patch release.
   */
  public const VERSION = '5.1.27';
  public const CDN_ORIGIN = 'https://js.arcgis.com';
  public const CDN_BASE = 'https://js.arcgis.com/' . self::VERSION . '/';
  public const ENTRY = 'core.js';
  public const COMPONENTS = 'map-components/index.js';
  public const THEME = 'esri/themes/light/main.css';

  /**
   * Hashes of the public CDN files the viewer requests by name.
   *
   * Update these with VERSION. scripts/check-sdk-integrity.sh compares them
   * with the published files. Modules those files import are not covered.
   */
  public const INTEGRITY = [
    self::ENTRY => 'sha384-k+wKVOVTSXYTdOVBY5Asdb3tCx/tNF4jq9LKjYv5TNLJRx7zHBjwdsMBW2bB5aDc',
    self::COMPONENTS => 'sha384-KPJvMQGkMVGsUYMO5/2OojTsMPy20clWDIyy3QWdqN4JMkidtXRI3eof43OYDqfF',
    self::THEME => 'sha384-6wfxWTbHEly+Tavvgpa1VR5+mIVZzUEq0B2/PgAp9bCrhdjLVEebhOxNuDQFvbif',
  ];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly FileSystemInterface $fileSystem,
    private readonly string $appRoot,
  ) {}

  /**
   * Returns the stored setting with surrounding whitespace removed.
   */
  public function configuredPath(): string {
    return trim((string) $this->configFactory->get('arcgis.settings')->get('sdk_base'));
  }

  /**
   * Reports whether the public CDN remains the active source.
   */
  public function usesCdn(): bool {
    return $this->configuredPath() === '';
  }

  /**
   * Returns the trailing-slash URL the browser should import.
   */
  public function baseUrl(): string {
    $path = $this->configuredPath();
    if ($path === '') {
      return self::CDN_BASE;
    }
    if (str_starts_with($path, 'public://')) {
      $url = $this->fileUrlGenerator->generateAbsoluteString(rtrim($path, '/') . '/');
      return rtrim($url, '/') . '/';
    }
    return rtrim($path, '/') . '/';
  }

  /**
   * Returns settings shared with arcgis/viewer and models_3d_arcgis.
   *
   * @return array{sdkBase: string, assetsPath: string, usesCdn: bool, available: bool, integrity: array<string, string>}
   *   Browser configuration for one SDK session per page.
   */
  public function clientSettings(): array {
    $base = $this->baseUrl();
    return [
      'sdkBase' => $base,
      'assetsPath' => $this->usesCdn() ? '' : $base,
      'usesCdn' => $this->usesCdn(),
      'available' => $this->allowsInteractiveViews(),
      'integrity' => $this->usesCdn() ? self::INTEGRITY : [],
    ];
  }

  /**
   * Reports whether a local path's core.js is readable from this host.
   *
   * HTTPS bases on another host cannot be confirmed here. The public CDN
   * is treated as reachable.
   */
  public function isReachable(): bool {
    if ($this->usesCdn()) {
      return TRUE;
    }
    if ($this->isRemoteHttps($this->configuredPath())) {
      return TRUE;
    }
    $file = $this->entryFile();
    return $file !== NULL && is_file($file) && is_readable($file);
  }

  /**
   * Reports whether a placement may attach the interactive viewer.
   *
   * A missing local copy must not load js.arcgis.com.
   */
  public function allowsInteractiveViews(): bool {
    return $this->usesCdn() || $this->isReachable();
  }

  /**
   * Builds the dynamic arcgis/sdk library definition.
   *
   * @return array<string, array<string, mixed>>
   *   Library info keyed by library name.
   */
  public function libraries(): array {
    $base = $this->baseUrl();
    $js = [
      'type' => 'external',
      'minified' => TRUE,
      'attributes' => ['type' => 'module'],
    ];
    $library = [
      'version' => self::VERSION,
      'license' => [
        'name' => 'Esri Master License Agreement',
        'url' => self::CDN_BASE . 'LICENSE.txt',
        'gpl-compatible' => FALSE,
      ],
      'js' => [
        $base . self::ENTRY => $js,
        $base . self::COMPONENTS => $js,
      ],
      'css' => [
        'component' => [
          $base . self::THEME => [
            'type' => 'external',
            'minified' => TRUE,
          ],
        ],
      ],
    ];
    if ($this->usesCdn()) {
      $library['remote'] = self::CDN_ORIGIN;
      foreach ([self::ENTRY, self::COMPONENTS] as $file) {
        $library['js'][$base . $file]['attributes'] += $this->integrityAttributes($file);
      }
      $library['css']['component'][$base . self::THEME]['attributes'] = $this->integrityAttributes(self::THEME);
    }
    return ['sdk' => $library];
  }

  /**
   * Returns a Status report row for the active SDK source.
   *
   * @return array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, value: \Drupal\Core\StringTranslation\TranslatableMarkup, description: \Drupal\Core\StringTranslation\TranslatableMarkup, severity: int|\Drupal\Core\Extension\Requirement\RequirementSeverity}
   *   A hook_requirements() entry.
   */
  public function requirement(): array {
    if ($this->usesCdn()) {
      return [
        'title' => $this->t('ArcGIS Maps SDK'),
        'value' => $this->t('Public CDN (@url)', ['@url' => self::CDN_BASE]),
        'description' => $this->t('Interactive views load Esri 5.1 SDK files from js.arcgis.com. Set a site-hosted path under Configuration, Media, ArcGIS to keep requests on this host. The module does not redistribute the SDK.'),
        'severity' => $this->severityOk(),
      ];
    }
    $base = $this->baseUrl();
    if ($this->isRemoteHttps($this->configuredPath())) {
      return [
        'title' => $this->t('ArcGIS Maps SDK'),
        'value' => $this->t('Site-hosted URL (@url)', ['@url' => $base]),
        'description' => $this->t('Library definitions and the viewer import this HTTPS base. Confirm core.js, map components, workers and assets are reachable from the browser. Missing files do not fall back to js.arcgis.com.'),
        'severity' => $this->severityOk(),
      ];
    }
    if ($this->isReachable()) {
      return [
        'title' => $this->t('ArcGIS Maps SDK'),
        'value' => $this->t('Site-hosted path (@url)', ['@url' => $base]),
        'description' => $this->t('core.js is readable. Workers and assets load from this base. Review CSP, MIME types and the operator license decision in the site-hosted SDK notes.'),
        'severity' => $this->severityOk(),
      ];
    }
    return [
      'title' => $this->t('ArcGIS Maps SDK'),
      'value' => $this->t('Site-hosted path missing (@url)', ['@url' => $base]),
      'description' => $this->t('The configured path does not contain a readable core.js. Interactive views stay off. The text alternative and source link remain. Drupal will not load js.arcgis.com.'),
      'severity' => $this->severityWarning(),
    ];
  }

  /**
   * Validates an administrator-supplied SDK base.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|null
   *   A refusal message, or NULL when the value may be stored.
   */
  public function validate(string $value): ?TranslatableMarkup {
    $value = trim($value);
    if ($value === '') {
      return NULL;
    }
    if (str_contains($value, '\\') || strpbrk($value, " \t\n\r") !== FALSE) {
      return $this->t('Enter a site path, a public files URI, or an HTTPS base with no spaces.');
    }
    if (str_starts_with($value, 'public://')) {
      if (strpbrk($value, '?#') !== FALSE || preg_match('/\.\.|\/\/$/', $value)) {
        return $this->t('Enter a public files URI with no query string or parent segments.');
      }
      return NULL;
    }
    if (str_starts_with($value, '/')) {
      if (!preg_match('#\A/(?:[A-Za-z0-9._~-]+/)*[A-Za-z0-9._~-]+/?\z#', $value)) {
        return $this->t('Enter a root-relative path such as /libraries/arcgis-js-api/5.1.');
      }
      return NULL;
    }
    $parts = parse_url($value);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
      return $this->t('Enter a root-relative path, a public files URI, or an HTTPS base.');
    }
    if (!empty($parts['user']) || !empty($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
      return $this->t('The SDK base cannot include credentials, query strings or fragments.');
    }
    $host = strtolower((string) $parts['host']);
    if ($host === PortalBoundary::SDK_HOST || str_ends_with($host, '.' . PortalBoundary::SDK_HOST)) {
      return $this->t('Leave the field empty to use the public CDN. A site-hosted path cannot point at js.arcgis.com.');
    }
    if (filter_var($host, FILTER_VALIDATE_IP) || !preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/', $host)) {
      return $this->t('Enter an HTTPS host name, not an IP address.');
    }
    return NULL;
  }

  /**
   * Returns the attributes that make a browser verify a public CDN file.
   *
   * @return array{integrity: string, crossorigin: string}
   *   HTML attributes for a script or stylesheet element.
   */
  private function integrityAttributes(string $file): array {
    return ['integrity' => self::INTEGRITY[$file], 'crossorigin' => 'anonymous'];
  }

  /**
   * Returns the local filesystem path of core.js, when one applies.
   */
  private function entryFile(): ?string {
    $path = $this->configuredPath();
    if ($path === '' || $this->isRemoteHttps($path)) {
      return NULL;
    }
    if (str_starts_with($path, 'public://')) {
      $uri = rtrim($path, '/') . '/' . self::ENTRY;
      $resolved = $this->fileSystem->realpath($uri);
      return $resolved !== FALSE ? $resolved : NULL;
    }
    return $this->appRoot . rtrim($path, '/') . '/' . self::ENTRY;
  }

  /**
   * Reports an HTTPS base that is not a local filesystem path.
   */
  private function isRemoteHttps(string $path): bool {
    return str_starts_with($path, 'https://');
  }

  /**
   * Returns the OK status used by hook_requirements().
   */
  private function severityOk(): int|RequirementSeverity {
    return enum_exists(RequirementSeverity::class) ? RequirementSeverity::OK : 0;
  }

  /**
   * Returns the warning status used by hook_requirements().
   */
  private function severityWarning(): int|RequirementSeverity {
    return enum_exists(RequirementSeverity::class) ? RequirementSeverity::Warning : 1;
  }

}
