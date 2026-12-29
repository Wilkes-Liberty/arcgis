<?php

declare(strict_types=1);

namespace Drupal\arcgis\EventSubscriber;

use Drupal\arcgis\SdkSource;
use Drupal\Core\Asset\LibraryDependencyResolverInterface;
use Drupal\Core\Render\AttachmentsInterface;
use Drupal\csp\Event\PolicyAlterEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the viewer's sources to a policy built by the optional CSP module.
 *
 * The CSP module already allows the SDK host on every page, because it reads
 * all library definitions. The other sources are added only where a page
 * attaches the viewer. Directives the site has not enabled, directly or
 * through a fallback, stay absent.
 */
final class CspSources implements EventSubscriberInterface {

  /**
   * Esri hosts for public items, basemaps, elevation, fonts and symbols.
   */
  public const SERVICE_HOSTS = [
    'https://*.arcgis.com',
    'https://*.arcgisonline.com',
  ];

  public function __construct(
    private readonly SdkSource $sdkSource,
    private readonly LibraryDependencyResolverInterface $libraryDependencyResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // The CspEvents class is unavailable when the CSP module is absent. Run
    // late so that fallback directives already hold the site's own sources.
    return ['csp.policy_alter' => ['onPolicyAlter', -10]];
  }

  /**
   * Extends the enabled directives on a page that attaches the viewer.
   */
  public function onPolicyAlter(PolicyAlterEvent $event): void {
    $response = $event->getResponse();
    if (!$response instanceof AttachmentsInterface || !$this->sdkSource->allowsInteractiveViews()) {
      return;
    }
    $libraries = $this->libraryDependencyResolver->getLibrariesWithDependencies($response->getAttachments()['library'] ?? []);
    if (!in_array('arcgis/viewer', $libraries, TRUE)) {
      return;
    }
    $base = $this->sdkSource->baseUrl();
    $sdk = str_starts_with($base, '/') ? "'self'" : $base;
    $sources = [
      'script-src' => [$sdk, "'wasm-unsafe-eval'"],
      'script-src-elem' => [$sdk],
      'style-src' => [$sdk],
      'style-src-elem' => [$sdk],
      'style-src-attr' => ["'unsafe-inline'"],
      'font-src' => [$sdk],
      'worker-src' => ['blob:'],
      // The SDK fetches models that models_3d_arcgis passes as blob: URLs.
      'connect-src' => [$sdk, 'blob:', ...self::SERVICE_HOSTS],
      'img-src' => [$sdk, 'data:', 'blob:', ...self::SERVICE_HOSTS],
    ];
    $policy = $event->getPolicy();
    foreach ($sources as $directive => $values) {
      $policy->fallbackAwareAppendIfEnabled($directive, $values);
    }
  }

}
