<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis_mcp\Kernel;

use Drupal\user\Entity\User;
use Drupal\mcp_sentinel\Value\McpPrincipalContext;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies catalog and invocation decisions for a non-admin account.
 *
 * @group arcgis
 */
#[Group('arcgis')]
#[RunTestsInSeparateProcesses]
final class GovernedReadTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'filter', 'text', 'file', 'node',
    'serialization', 'jsonapi', 'tool', 'key', 'image', 'options',
    'path_alias', 'consumers', 'simple_oauth', 'encrypt', 'audit_chain',
    'mcp_sentinel', 'arcgis', 'arcgis_mcp',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!class_exists(McpPrincipalContext::class)) {
      $this->markTestSkipped('The optional MCP Sentinel integration is absent.');
    }
    parent::setUp();
  }

  /**
   * Fail closed before and after a successful read, even on direct execution.
   */
  public function testRead(): void {
    $this->installSchema('audit_chain', ['audit_chain_log', 'audit_chain_mutex']);
    $this->container->get('database')->insert('audit_chain_mutex')
      ->fields(['id' => 1, 'locked' => 1])->execute();
    $this->installSchema('mcp_sentinel', [
      'mcp_sentinel_tenant_resource',
      'mcp_sentinel_kill_block',
      'mcp_sentinel_operator_binding',
      'mcp_sentinel_content_locks',
    ]);
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user', 'field', 'mcp_sentinel']);
    User::create(['uid' => 1, 'name' => 'root', 'status' => 1])->save();
    $role = Role::load('mcp_api') ?? Role::create(['id' => 'mcp_api', 'label' => 'MCP API']);
    $role->grantPermission('access mcp sentinel context')
      ->grantPermission('access content')
      ->save();
    $this->config('mcp_sentinel.settings')->set('governed_role_fallback', TRUE)->save();
    $inputs = ['item_id' => str_repeat('e', 32)];
    $this->config('arcgis.settings')->set('catalog', [
      $inputs['item_id'] => ['name' => 'sensitive', 'kind' => 'scene'],
    ])->save();
    $this->setUpCurrentUser(['roles' => ['mcp_api']]);
    $stack = $this->container->get('request_stack');
    $request = $stack->getCurrentRequest()->duplicate();
    $request->attributes->set(McpPrincipalContext::FIXTURE_ATTRIBUTE, TRUE);
    $request->attributes->set(McpPrincipalContext::CLAIMS_ATTRIBUTE, [
      'iss' => 'https://idp.example/realms/agents',
      'sub' => 'reader',
      'azp' => 'local-test',
      'tenant' => 'test',
    ]);
    $stack->push($request);
    $this->denied($inputs);
    $role->grantPermission('use arcgis mcp')->save();
    $this->denied($inputs);
    $role->grantPermission('view approved arcgis item data')->save();
    $tool = $this->tool($inputs);
    $account = $this->container->get('current_user');
    $this->assertTrue($tool->discoveryAccess($account)->isAllowed());
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $result = $tool->getResult()->getContextValues();
    $this->assertFalse($result['_mcp_sentinel_untrusted_read']['instructions']);
    $this->assertStringNotContainsString('sensitive', json_encode($result, JSON_THROW_ON_ERROR));
    $this->assertSame('scene', $result['kind']);
    $this->assertArrayNotHasKey('name', $result);
    $this->assertArrayNotHasKey('source', $result);
    $mapId = str_repeat('a', 32);
    $this->config('arcgis.settings')->set('catalog', [
      $inputs['item_id'] => ['name' => 'sensitive', 'kind' => 'scene'],
      $mapId => ['name' => 'sensitive map', 'kind' => 'map'],
    ])->save();
    $map = $this->tool(['item_id' => $mapId]);
    $map->execute();
    $this->assertTrue($map->getResultStatus());
    $this->assertSame('map', $map->getResult()->getContextValues()['kind']);
    // Site approval of a static link cannot expand this public map tool.
    $portal = 'https://portal.example.org/enterprise';
    $settings = $this->config('arcgis.settings');
    $settings->set('allowed_portals', [$portal])
      ->set('allowed_kinds', ['map', 'scene', 'feature_layer'])
      ->set('catalog', [
        $inputs['item_id'] => ['name' => 'Regional trail', 'kind' => 'scene', 'portal' => $portal],
        $mapId => [
          'name' => 'Trails',
          'kind' => 'feature_layer',
          'fields' => ['name'],
          'capabilities' => ['query'],
          'max_records' => 200,
          'attribution' => 'County trails',
        ],
      ])->save();
    $enterprise = $this->tool($inputs)->execute();
    $layer = $this->tool(['item_id' => $mapId])->execute();
    $this->assertSame([FALSE, FALSE], [$enterprise->getResultStatus(), $layer->getResultStatus()]);
    $this->assertEmpty($enterprise->getResult()->getContextValues());
    $this->assertEmpty($layer->getResult()->getContextValues());
    $settings->set('catalog', [])->save();
    $this->assertFalse($this->tool($inputs)->execute()->getResultStatus());
    $this->assertFalse($this->tool(['item_id' => $mapId])->execute()->getResultStatus());
    $settings->set('catalog', [$mapId => ['name' => 'Trails', 'kind' => 'map']])->save();
    $role->revokePermission('use arcgis mcp')->save();
    $this->denied($inputs);
    $this->denied(['item_id' => $mapId]);
    $role->grantPermission('use arcgis mcp')->save();
    $profiles = $this->container->get('entity_type.manager')->getStorage('mcp_policy_profile');
    $policy = $this->config('mcp_sentinel.mcp_policy_profile.default');
    $policy->set('allow_read', FALSE)->save();
    $profiles->resetCache();
    $this->denied($inputs);
    $policy->set('allow_read', TRUE)->save();
    $profiles->resetCache();
    $this->config('mcp_sentinel.settings')->set('audit_enabled', FALSE)->save();
    $this->denied($inputs);
    $this->config('mcp_sentinel.settings')->set('audit_enabled', TRUE)->save();
    $account->setAccount(new AnonymousUserSession());
    $this->denied($inputs);
    $stack->pop();
    $this->assertTrue($this->container->get('module_installer')->uninstall(['arcgis_mcp']));
    // Build the ordinary placement again after removing the optional module.
    $this->config('arcgis.settings')->set('interactive', TRUE)->save();
    $block = $this->container->get('plugin.manager.block')->createInstance('arcgis_item', [
      'portal_id' => $mapId,
      'alternative' => 'Follow the river trail.',
    ]);
    $build = $block->build();
    $this->assertSame($mapId, $build['#attributes']['data-arcgis-id']);
    $this->assertContains('arcgis/viewer', $build['#attached']['library']);
    $this->config('arcgis.settings')->set('catalog', [])->save();
    $withdrawn = $block->build();
    $this->assertSame('Follow the river trail.', $withdrawn['#plain_text']);
    $this->assertArrayNotHasKey('#source', $withdrawn);
    $this->assertArrayNotHasKey('#attached', $withdrawn);
  }

  /**
   * A denied call must leave no report in the result.
   */
  private function denied(array $inputs): void {
    $tool = $this->tool($inputs);
    $this->assertFalse($tool->discoveryAccess($this->container->get('current_user'))->isAllowed());
    $this->assertFalse($tool->access());
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertEmpty($tool->getResult()->getContextValues());
  }

  /**
   * Creates a new call without passing an identity in the input.
   */
  private function tool(array $inputs): object {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('arcgis_get_item');
    foreach ($inputs as $name => $value) {
      $tool->setInputValue($name, $value);
    }
    return $tool;
  }

}
