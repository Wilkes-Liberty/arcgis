<?php

declare(strict_types=1);

namespace Drupal\arcgis\Form;

use Drupal\arcgis\ApprovedItem;
use Drupal\arcgis\LayerContract;
use Drupal\arcgis\PortalBoundary;
use Drupal\arcgis\SdkSource;
use Drupal\arcgis\SupportedTypes;
use Drupal\Core\Config\ConfigBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Manages explicit approvals without fetching user-supplied URLs.
 */
final class CatalogForm extends ConfigFormBase {

  /**
   * Constructs the catalog and display settings form.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected SdkSource $sdkSource,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('arcgis.sdk_source'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'arcgis_catalog';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['arcgis.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $settings = $this->config('arcgis.settings');
    $active = $this->configFactory()->get('arcgis.settings');
    $policy = PortalBoundary::policyFrom($active);
    $catalog = $this->catalogItems($settings);
    $form['help'] = [
      '#markup' => $this->t('<p>Verify each item and its layers while signed out. Check the publisher, terms and accessible alternatives. Place approved items using the ArcGIS block in Block layout or Layout Builder.</p>'),
    ];
    $form['guide'] = [
      '#type' => 'link',
      '#title' => $this->t('ArcGIS placement guide'),
      '#url' => Url::fromRoute('arcgis.guide'),
    ];
    $form['current'] = [
      '#type' => 'item',
      '#title' => $this->t('Current behavior for public Web Maps and Web Scenes'),
      '#plain_text' => $this->viewerSummary(),
      '#description' => $this->t('Enterprise items and feature layers use a description and a source link. Inactive items show only the description. Check the portal and item type before restoring approval.'),
    ];
    $form['items'] = [
      '#type' => 'table',
      '#caption' => $this->t('Approved items'),
      '#header' => [
        $this->t('Source item'),
        $this->t('Item ID'),
        $this->t('Type'),
        $this->t('Portal'),
        $this->t('Remove approval'),
      ],
      '#empty' => $this->t('Add your first public item below.'),
    ];
    foreach ($catalog as $id => $entry) {
      $approved = ApprovedItem::lookup($active, (string) $id);
      $name = is_array($entry) && isset($entry['name']) ? (string) $entry['name'] : (string) $id;
      $kind = is_array($entry) && isset($entry['kind']) ? (string) $entry['kind'] : '';
      // Do not guess a public URL for an inactive Enterprise item.
      $portal = $approved['portal'] ?? NULL;
      $source = $approved['source'] ?? NULL;
      $form['items'][$id]['name'] = $source ? [
        '#type' => 'link',
        '#title' => $name,
        '#attributes' => ['aria-label' => $this->t('@name (@id)', ['@name' => $name, '@id' => $id])],
        '#url' => Url::fromUri($source),
      ] : ['#plain_text' => $name];
      $form['items'][$id]['identifier'] = ['#plain_text' => $id];
      $form['items'][$id]['kind'] = [
        '#plain_text' => $this->kindLabel($kind),
      ];
      if ($portal === NULL) {
        $portal = in_array($kind, $policy['allowed_kinds'], TRUE)
          ? $this->t('Inactive. Check the portal and item details.')
          : $this->t('Inactive. This item type is disabled.');
      }
      elseif (PortalBoundary::isPublicPortal($portal)) {
        $portal = $this->t('ArcGIS Online');
      }
      $form['items'][$id]['portal'] = ['#plain_text' => $portal];
      $form['items'][$id]['remove'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Remove approval for @name (@id)', ['@name' => $name, '@id' => $id]),
        '#title_display' => 'invisible',
        '#description' => $this->t('Save to stop showing this item on the site. Its description stays in place.'),
      ];
    }
    $form['add'] = [
      '#type' => 'details',
      '#title' => $this->t('Approve a public item'),
      '#open' => $catalog === [],
      '#description' => $this->t('Removing approval leaves the text alternative on existing placements. To update an item, select Remove approval and enter the same ID with its new details before saving. Credentials, tokens and unlisted portal addresses are refused.'),
    ];
    $form['add']['identifier'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Item ID'),
      '#maxlength' => 32,
      '#description' => $this->t('Copy the 32 hexadecimal characters after id= on the item page. Do not paste a URL or token.'),
    ];
    $form['add']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Item name'),
      '#description' => $this->t('Use a short, distinct title for the block picker and public source link.'),
    ];
    $form['add']['kind'] = [
      '#type' => 'select',
      '#title' => $this->t('Item type'),
      '#description' => $this->t('Match the type on the public item page. Feature layers need the opt-in below and never load the interactive SDK.'),
      '#options' => [
        SupportedTypes::MAP => $this->t('Web Map'),
        SupportedTypes::SCENE => $this->t('Web Scene'),
        SupportedTypes::FEATURE_LAYER => $this->t('Feature layer'),
      ],
    ];
    $portal_options = [PortalBoundary::PUBLIC_ORIGIN => $this->t('ArcGIS Online (public)')];
    foreach ($policy['allowed_portals'] as $root) {
      $portal_options[$root] = $root;
    }
    $form['add']['portal'] = [
      '#type' => 'select',
      '#title' => $this->t('Portal'),
      '#options' => $portal_options,
      '#default_value' => PortalBoundary::PUBLIC_ORIGIN,
      '#description' => $this->t('Enterprise portal roots must be listed below first. The public SDK is never pointed at an Enterprise item. Credentials are never stored.'),
    ];
    $form['add']['layer'] = [
      '#type' => 'details',
      '#tree' => TRUE,
      '#title' => $this->t('Feature layer review'),
      '#open' => FALSE,
      '#description' => $this->t('Required only for a feature layer. Record the public fields, a query bound and attribution. Editing, downloads, attachments and identity grants are refused.'),
      '#states' => [
        'visible' => [
          ':input[name="kind"]' => ['value' => SupportedTypes::FEATURE_LAYER],
        ],
      ],
    ];
    $form['add']['layer']['fields'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Public fields'),
      '#description' => $this->t('Comma-separated field names that a signed-out visitor may see. Omit contact, credential and identifier columns.'),
    ];
    $form['add']['layer']['capabilities'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Allowed operations'),
      '#tree' => TRUE,
    ];
    $form['add']['layer']['capabilities']['query'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Query'),
      '#description' => $this->t('Confirm that the provider allows signed-out visitors to read matching records only. Verify that editing, downloads and attachments are disabled at the source.'),
      '#return_value' => 'query',
      '#default_value' => 'query',
    ];
    $form['add']['layer']['max_records'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum records'),
      '#description' => $this->t('Enter an integer from 1 through @max. Confirm the provider enforces this limit on signed-out requests. Drupal records the limit for review and does not query the layer.', [
        '@max' => LayerContract::MAX_RECORDS_LIMIT,
      ]),
      // Keep the browser range on the input. Core number validation records
      // its own min/max error first, and Form API ignores a later named error
      // for the same field. Range checks stay in validateFeatureLayer().
      '#attributes' => [
        'min' => 1,
        'max' => LayerContract::MAX_RECORDS_LIMIT,
      ],
      '#default_value' => 200,
    ];
    $form['add']['layer']['attribution'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Attribution'),
      '#description' => $this->t('Plain-text credit for the public dataset.'),
    ];
    $form['boundary'] = [
      '#type' => 'details',
      '#title' => $this->t('Portal boundary'),
      '#open' => TRUE,
      '#description' => $this->t('Leave the list empty to keep public ArcGIS Online as the only portal. Each additional line must be an HTTPS Enterprise portal root with no credentials, query string or token. Clearing the list hides the links for those items and leaves their descriptions visible. Drupal does not store passwords, tokens or refresh grants. When a portal grant expires, remove the root from this list.'),
    ];
    $form['boundary']['allowed_portals'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Allowed Enterprise portal roots'),
      '#default_value' => implode("\n", $policy['allowed_portals']),
      '#description' => $this->t('Enter one HTTPS root per line, such as https://gis.example.org/portal. Save the list before approving items from a new portal.'),
    ];
    $form['boundary']['allowed_kinds'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Item types this site may approve'),
      '#description' => $this->t('Choose at least one type. Clearing a type hides its existing source links and viewers until you select it again. To stop all interactive views, clear Enable interactive views below.'),
      '#tree' => TRUE,
    ];
    $kind_help = [
      SupportedTypes::MAP => $this->t('Public 2D Web Maps. This type is enabled by default.'),
      SupportedTypes::SCENE => $this->t('Public 3D Web Scenes. This type is enabled by default.'),
      SupportedTypes::FEATURE_LAYER => $this->t('Choose this only for public, read-only layers. Visitors get a description, credit and source link.'),
    ];
    foreach ([
      SupportedTypes::MAP => $this->t('Web Map'),
      SupportedTypes::SCENE => $this->t('Web Scene'),
      SupportedTypes::FEATURE_LAYER => $this->t('Feature layer (opt in)'),
    ] as $kind => $title) {
      $form['boundary']['allowed_kinds'][$kind] = [
        '#type' => 'checkbox',
        '#title' => $title,
        '#description' => $kind_help[$kind],
        '#return_value' => $kind,
        '#default_value' => in_array($kind, $policy['allowed_kinds'], TRUE) ? $kind : 0,
      ];
    }
    $form['policy'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Display settings'),
      '#description' => $this->t('Interactive views may contact map and layer providers even when this site hosts the Maps SDK. These settings apply across the site.'),
    ];
    $form['policy']['sdk_base'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Site-hosted Maps SDK'),
      '#default_value' => $settings->get('sdk_base') ?? '',
      '#maxlength' => 2048,
      '#description' => $this->t('Leave empty to load Esri @version files from js.arcgis.com. For a licensed copy you host, enter a path such as /libraries/arcgis-js-api/@version, a public files URI or an HTTPS base URL without credentials. The folder must contain core.js, map components, workers, styles and assets. If the files are unavailable, the description and source link remain without switching to the public CDN.', ['@version' => SdkSource::VERSION]),
    ];
    $help = [
      'interactive' => $this->t('Allow visitors to explore maps and scenes. Clear this to show only the description and source link.'),
      'autoload' => $this->t('Load the view when the page opens. Leave this off to wait for visitors to request it. Individual placements can override this default.'),
      'legend' => $this->t('Explain symbols and colors for layers that provide a legend.'),
      'layers' => $this->t('Show the available map layers so visitors can change which ones are visible.'),
    ];
    $display = $this->displayDefaults();
    foreach ([
      'interactive' => $this->t('Enable interactive views'),
      'autoload' => $this->t('Load automatically unless a block specifies otherwise'),
      'legend' => $this->t('Include a legend'),
      'layers' => $this->t('Include a layer list'),
    ] as $key => $title) {
      $form['policy'][$key] = [
        '#type' => 'checkbox',
        '#title' => $title,
        '#description' => $help[$key],
        '#default_value' => $active->get($key) ?? $display[$key],
      ];
    }
    foreach (['boundary' => ['allowed_portals', 'allowed_kinds'], 'policy' => ['sdk_base', ...array_keys($display)]] as $section => $keys) {
      foreach ($keys as $key) {
        if ($active->hasOverrides($key)) {
          $form[$section][$key]['#disabled'] = TRUE;
          $form[$section][$key]['#description'] = $this->t('Managed outside this form. Contact your site administrator to change this setting.');
        }
      }
    }
    if ($active->hasOverrides('sdk_base')) {
      // The effective URL may be specific to the deployment.
      $form['policy']['sdk_base']['#default_value'] = '';
    }
    return parent::buildForm($form, $form_state);
  }

  /**
   * Describes the saved viewer setting without contacting any provider.
   */
  private function viewerSummary(): TranslatableMarkup {
    $active = $this->configFactory()->get('arcgis.settings');
    if (!$active->get('interactive')) {
      return $this->t('Descriptions and source links only. Interactive views are off.');
    }
    if (!$this->sdkSource->allowsInteractiveViews()) {
      return $this->t('Descriptions and source links only. The server cannot read core.js at the configured path.');
    }
    $source = $this->sdkSource->usesCdn() ? $this->t('the public Esri CDN') : $this->t('the configured SDK location');
    return $active->get('autoload')
      ? $this->t('By default, interactive views load automatically from @source. A block can change when its viewer loads.', ['@source' => $source])
      : $this->t('By default, interactive views load from @source when visitors request them. A block can change when its viewer loads.', ['@source' => $source]);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $portals = $this->parsePortalList((string) $form_state->getValue('allowed_portals'));
    foreach ($portals['errors'] as $message) {
      $form_state->setErrorByName('allowed_portals', $message);
    }
    $form_state->setValue('allowed_portals', $portals['roots']);
    $kinds = array_values(array_filter((array) $form_state->getValue('allowed_kinds')));
    if (!in_array(SupportedTypes::MAP, $kinds, TRUE) && !in_array(SupportedTypes::SCENE, $kinds, TRUE) && !in_array(SupportedTypes::FEATURE_LAYER, $kinds, TRUE)) {
      $form_state->setErrorByName('allowed_kinds][map', $this->t('Select at least one item type.'));
    }
    foreach ($kinds as $kind) {
      if (!SupportedTypes::isCatalogKind((string) $kind)) {
        $form_state->setErrorByName('allowed_kinds][map', $this->t('Choose Web Map, Web Scene or Feature layer.'));
      }
    }
    $form_state->setValue('allowed_kinds', array_values(array_unique($kinds)));

    $sdk_base = trim((string) $form_state->getValue('sdk_base'));
    $sdk_error = $this->sdkSource->validate($sdk_base);
    if ($sdk_error) {
      $form_state->setErrorByName('sdk_base', $sdk_error);
    }
    else {
      $form_state->setValue('sdk_base', $sdk_base);
    }

    $id = strtolower(trim((string) $form_state->getValue('identifier')));
    $name = trim((string) $form_state->getValue('name'));
    $kind = (string) $form_state->getValue('kind');
    $portal = (string) $form_state->getValue('portal');
    if ($id !== '' || $name !== '') {
      if (!PortalBoundary::isPublicItemId($id)) {
        $form_state->setErrorByName('identifier', $this->t('Enter a valid ArcGIS Online item ID.'));
      }
      if ($name === '' || strip_tags($name) !== $name || PortalBoundary::looksLikeSecret($name, $portals['roots'])) {
        $form_state->setErrorByName('name', $this->t('Enter a plain text name.'));
      }
      if (!SupportedTypes::isAllowedKind($kind, $form_state->getValue('allowed_kinds'))) {
        $form_state->setErrorByName('kind', $this->t('Choose a type this site has opted into.'));
      }
      if (!PortalBoundary::isAllowedPortal($portal, $portals['roots'])) {
        $form_state->setErrorByName('portal', $this->t('Choose ArcGIS Online or an allowlisted Enterprise portal root.'));
      }
      if (isset($this->catalogItems($this->config('arcgis.settings'))[$id]) &&
        !$form_state->getValue(['items', $id, 'remove'])) {
        $form_state->setErrorByName('identifier', $this->t('This item is already approved.'));
      }
      if ($kind === SupportedTypes::FEATURE_LAYER && SupportedTypes::isAllowedKind($kind, $form_state->getValue('allowed_kinds'))) {
        $this->validateFeatureLayer($form_state, $name, $portal, $portals['roots']);
      }
      $form_state->setValue('identifier', $id);
      $form_state->setValue('name', $name);
      $form_state->setValue('portal', PortalBoundary::normalizePortalRoot($portal) ?? PortalBoundary::PUBLIC_ORIGIN);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('arcgis.settings');
    $catalog = $this->catalogItems($config);
    foreach (array_keys($catalog) as $id) {
      if ($form_state->getValue(['items', $id, 'remove'])) {
        unset($catalog[$id]);
      }
    }
    $id = (string) $form_state->getValue('identifier');
    $kind = (string) $form_state->getValue('kind');
    $kinds = $form_state->getValue('allowed_kinds');
    if ($id !== '' && PortalBoundary::isPublicItemId($id) && SupportedTypes::isAllowedKind($kind, $kinds)) {
      $row = [
        'name' => $form_state->getValue('name'),
        'kind' => $kind,
      ];
      $portal = (string) $form_state->getValue('portal');
      if ($portal !== '' && $portal !== PortalBoundary::PUBLIC_ORIGIN) {
        $row['portal'] = $portal;
      }
      if ($kind === SupportedTypes::FEATURE_LAYER) {
        $row += $form_state->getValue('layer_entry') ?? [];
      }
      $catalog[$id] = $row;
    }
    $active = $this->configFactory()->get('arcgis.settings');
    foreach (array_keys($this->displayDefaults()) as $key) {
      if (!$active->hasOverrides($key)) {
        $config->set($key, (bool) $form_state->getValue($key));
      }
    }
    foreach (['sdk_base', 'allowed_portals', 'allowed_kinds'] as $key) {
      if (!$active->hasOverrides($key)) {
        $config->set($key, $form_state->getValue($key));
      }
    }
    $config->set('catalog', $catalog)->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Validates feature-layer review fields and records a contract-safe entry.
   *
   * Errors use the nested element keys so inline form errors can name and
   * link each control.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $name
   *   The submitted item name.
   * @param string $portal
   *   The submitted portal root.
   * @param list<string> $allowed_portals
   *   Normalized Enterprise portal roots from this submission.
   *
   * @return void
   *   Errors and the approved layer entry are stored on the form state.
   */
  private function validateFeatureLayer(FormStateInterface $form_state, string $name, string $portal, array $allowed_portals): void {
    $fields = preg_split('/\s*,\s*/', trim((string) $form_state->getValue(['layer', 'fields']))) ?: [];
    $fields = array_values(array_filter($fields, static fn(string $field): bool => $field !== ''));
    $capabilities = array_values(array_filter((array) $form_state->getValue(['layer', 'capabilities'])));
    $max_raw = $form_state->getValue(['layer', 'max_records']);
    if (is_int($max_raw)) {
      $max_records = $max_raw;
    }
    elseif (is_string($max_raw) && ctype_digit($max_raw)) {
      $max_records = (int) $max_raw;
    }
    else {
      $max_records = 0;
    }
    $attribution = trim((string) $form_state->getValue(['layer', 'attribution']));
    $layer_valid = TRUE;

    if ($fields === []) {
      $form_state->setErrorByName('layer][fields', $this->t('Enter comma-separated public field names that a signed-out visitor may see.'));
      $layer_valid = FALSE;
    }
    if ($capabilities !== ['query']) {
      $form_state->setErrorByName('layer][capabilities][query', $this->t('Enable Query. Editing, downloads and attachments are refused.'));
      $layer_valid = FALSE;
    }
    if ($max_records < 1 || $max_records > LayerContract::MAX_RECORDS_LIMIT) {
      $form_state->setErrorByName('layer][max_records', $this->t('Enter a maximum between 1 and @max records. This bound limits how many rows a public query may return.', [
        '@max' => LayerContract::MAX_RECORDS_LIMIT,
      ]));
      $layer_valid = FALSE;
    }
    if ($attribution === '' || strip_tags($attribution) !== $attribution) {
      $form_state->setErrorByName('layer][attribution', $this->t('Enter plain-text attribution for the public dataset.'));
      $layer_valid = FALSE;
    }
    if (!$layer_valid) {
      return;
    }

    $decision = LayerContract::evaluate([
      'kind' => SupportedTypes::FEATURE_LAYER,
      'name' => $name,
      'portal' => $portal,
      'fields' => $fields,
      'capabilities' => $capabilities,
      'max_records' => $max_records,
      'attribution' => $attribution,
    ], [
      'allowed_portals' => $allowed_portals,
      'allowed_kinds' => $form_state->getValue('allowed_kinds'),
    ]);
    if (empty($decision['supported'])) {
      $this->setLayerContractError($form_state, (string) $decision['reason']);
      return;
    }
    $form_state->setValue('layer_entry', [
      'fields' => $decision['fields'],
      'capabilities' => $decision['capabilities'],
      'max_records' => $decision['max_records'],
      'attribution' => $decision['attribution'],
    ]);
  }

  /**
   * Attaches a remaining LayerContract refusal to the closest named input.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $reason
   *   The LayerContract refusal reason.
   *
   * @return void
   *   The named field error is stored on the form state.
   */
  private function setLayerContractError(FormStateInterface $form_state, string $reason): void {
    switch ($reason) {
      case 'Feature layers are disabled until an administrator opts in on the ArcGIS settings form.':
        $form_state->setErrorByName('kind', $this->t('Choose a type this site has opted into.'));
        break;

      case 'Layers that require identity, credentials or a private portal cannot be approved.':
      case 'The layer portal is missing, unapproved or not an HTTPS portal root.':
        $form_state->setErrorByName('portal', $this->t('Choose ArcGIS Online or an allowlisted Enterprise portal root.'));
        break;

      case 'A feature layer must declare a maximum record count between 1 and 2000.':
        $form_state->setErrorByName('layer][max_records', $this->t('Enter a maximum between 1 and @max records. This bound limits how many rows a public query may return.', [
          '@max' => LayerContract::MAX_RECORDS_LIMIT,
        ]));
        break;

      case 'A feature layer must include plain-text attribution for the public dataset.':
        $form_state->setErrorByName('layer][attribution', $this->t('Enter plain-text attribution for the public dataset.'));
        break;

      case 'Editing, download, attachment or unbounded query capabilities are not allowed.':
        $form_state->setErrorByName('layer][capabilities][query', $this->t('Enable Query. Editing, downloads and attachments are refused.'));
        break;

      default:
        $form_state->setErrorByName('layer][fields', $this->t('Enter comma-separated public field names that a signed-out visitor may see.'));
        break;
    }
  }

  /**
   * Returns approved catalog rows, or an empty list when settings are missing.
   *
   * @param \Drupal\Core\Config\ConfigBase $settings
   *   The ArcGIS settings object, which may have no stored values.
   *
   * @return array<string, mixed>
   *   Catalog entries keyed by item ID.
   */
  private function catalogItems(ConfigBase $settings): array {
    $catalog = $settings->get('catalog');
    return is_array($catalog) ? $catalog : [];
  }

  /**
   * Returns display defaults that match config/install/arcgis.settings.yml.
   *
   * @return array{interactive: bool, autoload: bool, legend: bool, layers: bool}
   *   Site-wide viewer defaults used when arcgis.settings is missing.
   */
  private function displayDefaults(): array {
    return [
      'interactive' => TRUE,
      'autoload' => FALSE,
      'legend' => TRUE,
      'layers' => TRUE,
    ];
  }

  /**
   * Parses and validates Enterprise portal roots from the textarea.
   *
   * @return array{roots: list<string>, errors: list<\Drupal\Core\StringTranslation\TranslatableMarkup>}
   *   Normalized roots and any refusal messages.
   */
  private function parsePortalList(string $raw): array {
    $roots = [];
    $errors = [];
    foreach (preg_split('/\R/', $raw) ?: [] as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      if (PortalBoundary::containsSecret(['value' => $line]) && !PortalBoundary::isAllowedPortal($line, [$line])) {
        $errors[] = $this->t('Portal roots cannot include credentials, tokens or non-HTTPS hosts.');
        continue;
      }
      $root = PortalBoundary::normalizePortalRoot($line);
      if ($root === NULL) {
        $errors[] = $this->t('Each portal root must be an HTTPS host with an optional path and no query string.');
        continue;
      }
      if (PortalBoundary::isPublicPortal($root)) {
        continue;
      }
      $roots[] = $root;
    }
    return ['roots' => array_values(array_unique($roots)), 'errors' => $errors];
  }

  /**
   * Returns the translated catalog type label.
   */
  private function kindLabel(string $kind): TranslatableMarkup|string {
    switch ($kind) {
      case SupportedTypes::MAP:
        return $this->t('Web Map');

      case SupportedTypes::SCENE:
        return $this->t('Web Scene');

      case SupportedTypes::FEATURE_LAYER:
        return $this->t('Feature layer');

      default:
        return $kind;
    }
  }

}
