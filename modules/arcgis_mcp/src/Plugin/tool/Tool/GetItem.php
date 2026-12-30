<?php

declare(strict_types=1);

namespace Drupal\arcgis_mcp\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\arcgis\ApprovedItem;
use Drupal\arcgis\PortalBoundary;
use Drupal\arcgis\SupportedTypes;
use Drupal\mcp_sentinel\Plugin\tool\Tool\McpEntityToolTrait;
use Drupal\mcp_sentinel\Plugin\tool\Tool\McpGovernedToolBase;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Checks a public item against the local catalog.
 */
#[Tool(
  id: 'arcgis_get_item',
  label: new TranslatableMarkup('ArcGIS · get item'),
  description: new TranslatableMarkup('Check a public map or scene against the local approved catalog without contacting the portal.'),
  operation: ToolOperation::Read,
  permission: 'use arcgis mcp,view approved arcgis item data',
  input_definitions: [
    'item_id' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Approved item ID'),
      description: new TranslatableMarkup('Approved item ID.'),
      required: TRUE,
      constraints: ['Regex' => ['pattern' => '/^[a-f0-9]{32}$/D']],
    ),
  ],
  output_definitions: [
    'kind' => new OutputDefinition(
      'string',
      new TranslatableMarkup('Kind'),
      new TranslatableMarkup('Kind.'),
    ),
    'interactive' => new OutputDefinition(
      'boolean',
      new TranslatableMarkup('Interactive'),
      new TranslatableMarkup('Interactive.'),
    ),
    'autoload' => new OutputDefinition(
      'boolean',
      new TranslatableMarkup('Autoload'),
      new TranslatableMarkup('Autoload.'),
    ),
    'layers' => new OutputDefinition(
      'boolean',
      new TranslatableMarkup('Layers'),
      new TranslatableMarkup('Layers.'),
    ),
    'legend' => new OutputDefinition(
      'boolean',
      new TranslatableMarkup('Legend'),
      new TranslatableMarkup('Legend.'),
    ),
  ],
)]
final class GetItem extends McpGovernedToolBase {

  use McpEntityToolTrait;

  /**
   * The configuration factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->configFactory = $container->get('config.factory');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkGovernedDiscoveryAccess(AccountInterface $account): AccessResultInterface {
    return $this->checkGovernedAccess([], $account);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkGovernedAccess(array $values, AccountInterface $account): AccessResultInterface {
    $profile = $this->governancePolicyResolver?->resolve($account);
    if (!$profile?->allowsRead()) {
      return AccessResult::forbidden()->setCacheMaxAge(0);
    }
    return AccessResult::allowedIfHasPermissions($account, [
      'use arcgis mcp',
      'view approved arcgis item data',
    ])->setCacheMaxAge(0);
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $refusal = ExecutableResult::failure($this->t('This report is unavailable.'));
    try {
      // Direct Tool API execution can omit the discovery and access steps.
      if (!$this->checkAccess($values, $this->currentUser)) {
        return $refusal;
      }
      $profile = $this->governancePolicyResolver?->resolve($this->currentUser);
      if (!$profile || !$this->governanceExfiltrationGuard || !$this->governanceRateLimiter) {
        return $refusal;
      }
      if ($limited = $this->checkRateLimit($profile, $this->getPluginId())) {
        return $limited;
      }
      if (!is_string($values['item_id'] ?? NULL) || !preg_match('/^[a-f0-9]{32}$/D', $values['item_id'])) {
        return $refusal;
      }
      $report = $this->report($values);
      if ($report === NULL) {
        return $refusal;
      }
      $size = strlen(json_encode($report, JSON_THROW_ON_ERROR));
      if ($size > 8192 || $this->governanceExfiltrationGuard->exceedsResponseSizeCap($size, $profile)) {
        return $refusal;
      }
      return ExecutableResult::success($this->t('Report available.'), $report);
    }
    catch (\Throwable $exception) {
      // Never relay the exception text, identifiers or source content.
      $this->logger->warning('Report unavailable (@type).', ['@type' => get_class($exception)]);
      return $refusal;
    }
  }

  /**
   * Returns only the approved report fields.
   */
  private function report(array $values): ?array {
    $policy = $this->configFactory->get('arcgis.settings');
    $item = ApprovedItem::lookup($policy, $values['item_id']);
    // The catalog can also contain link-only entries outside this tool's scope.
    if (!$item || !SupportedTypes::isInteractiveKind($item['kind'])
      || !PortalBoundary::isPublicPortal($item['portal'])) {
      return NULL;
    }
    return [
      'kind' => $item['kind'],
      'interactive' => (bool) $policy->get('interactive'),
      'autoload' => (bool) $policy->get('autoload'),
      'layers' => (bool) $policy->get('layers'),
      'legend' => (bool) $policy->get('legend'),
    ];
  }

}
