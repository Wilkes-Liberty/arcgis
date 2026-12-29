<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis\Kernel;

use Drupal\Core\Render\HtmlResponse;
use Drupal\csp\Csp;
use Drupal\csp\Event\PolicyAlterEvent;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the sources added to a Content Security Policy.
 *
 * @group arcgis
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[Group('arcgis')]
final class CspSourcesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['arcgis', 'csp', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['arcgis', 'csp', 'system']);
  }

  /**
   * Withholds viewer capabilities on pages without a viewer.
   */
  public function testOtherPagesGetNoViewerSources(): void {
    $policy = $this->policy(['core/drupal'], ['default-src' => ["'self'"]]);
    self::assertStringNotContainsString('*.arcgis.com', $policy);
    self::assertStringNotContainsString('unsafe-inline', $policy);
    self::assertStringNotContainsString('wasm-unsafe-eval', $policy);
    self::assertStringNotContainsString('blob:', $policy);
  }

  /**
   * Extends a restrictive fallback without discarding the site's sources.
   */
  public function testViewerExtendsDefaultSource(): void {
    $policy = $this->policy(['arcgis/viewer'], ['default-src' => ["'self'"]]);
    self::assertStringContainsString("default-src 'self';", $policy);
    self::assertMatchesRegularExpression("#script-src [^;]*'self'[^;]*https://js\.arcgis\.com/5\.1\.27/#", $policy);
    self::assertMatchesRegularExpression("#script-src [^;]*'wasm-unsafe-eval'#", $policy);
    self::assertMatchesRegularExpression('#worker-src [^;]*blob:#', $policy);
    self::assertMatchesRegularExpression('#connect-src [^;]*https://\*\.arcgis\.com#', $policy);
    self::assertMatchesRegularExpression('#connect-src [^;]*blob:#', $policy);
    self::assertStringNotContainsString("'unsafe-eval'", $policy);
    self::assertDoesNotMatchRegularExpression("#style-src [^;]*'unsafe-inline'#", $policy);
  }

  /**
   * Does not enable directives that the site leaves unrestricted.
   */
  public function testUnsetDirectivesStayUnset(): void {
    $policy = $this->policy(['arcgis/viewer'], ['object-src' => ["'none'"]]);
    self::assertStringNotContainsString('connect-src', $policy);
    self::assertStringNotContainsString('worker-src', $policy);
    self::assertStringNotContainsString('img-src', $policy);
  }

  /**
   * Keeps the public CDN out of the script policy for a hosted copy.
   */
  public function testHostedSdkOmitsPublicCdn(): void {
    $settings = $this->config('arcgis.settings');
    $settings->set('sdk_base', 'https://maps.example.gov/sdk/5.1')->save();
    $policy = $this->policy(['arcgis/viewer'], ['default-src' => ["'none'"]]);
    self::assertStringContainsString('https://maps.example.gov/sdk/5.1/', $policy);
    self::assertStringNotContainsString('js.arcgis.com', $policy);

    // Interactive views are off when local files are missing.
    $settings->set('sdk_base', '/libraries/missing-sdk')->save();
    $policy = $this->policy(['arcgis/viewer'], ['default-src' => ["'none'"]]);
    self::assertStringNotContainsString('js.arcgis.com', $policy);
    self::assertStringNotContainsString('*.arcgis.com', $policy);
    self::assertStringNotContainsString('wasm-unsafe-eval', $policy);
  }

  /**
   * Runs the policy event for a page and returns the header value.
   *
   * @param list<string> $libraries
   *   Libraries attached to the page.
   * @param array<string, list<string>> $directives
   *   Directives the site enables.
   */
  private function policy(array $libraries, array $directives): string {
    $settings = $this->config('csp.settings');
    $values = [];
    foreach ($directives as $name => $sources) {
      $values[$name] = [
        'base' => $sources === ["'none'"] ? 'none' : 'self',
      ];
    }
    $settings->set('enforce', ['enable' => TRUE, 'directives' => $values])->save();
    $policy = new Csp();
    $policy->reportOnly(FALSE);
    $response = new HtmlResponse();
    $response->setAttachments(['library' => $libraries]);
    $this->container->get('event_dispatcher')->dispatch(new PolicyAlterEvent($policy, $response), 'csp.policy_alter');
    return $policy->getHeaderValue();
  }

}
