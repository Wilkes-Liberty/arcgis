<?php

declare(strict_types=1);

namespace Drupal\Tests\arcgis_audit_chain\Kernel;

use Drupal\audit_chain\AuditChainLoggerInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies scoped inserts on an independent site without MCP tools.
 *
 * @group arcgis
 */
#[Group('arcgis')]
#[RunTestsInSeparateProcesses]
final class AuditTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'file', 'filter', 'image', 'options', 'text',
    'key', 'encrypt', 'audit_chain', 'arcgis', 'arcgis_audit_chain',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!interface_exists(AuditChainLoggerInterface::class)) {
      $this->markTestSkipped('Audit Chain is optional.');
    }
    parent::setUp();
    $this->installSchema('audit_chain', ['audit_chain_log', 'audit_chain_mutex']);
    $this->container->get('database')->insert('audit_chain_mutex')
      ->fields(['id' => 1, 'locked' => 1])->execute();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user', 'field', 'audit_chain']);
  }

  /**
   * Verifies change evidence, irrelevant operations and metadata minimization.
   */
  public function testAudit(): void {
    $settings = $this->config('arcgis.settings');
    $key = str_repeat('a', 32);
    $catalog = [$key => ['name' => 'sensitive', 'kind' => 'map']];
    $settings->set('catalog', $catalog)->save();
    $settings->save();
    $this->config('system.site')->set('name', 'sensitive')->save();
    $settings->set('autoload', TRUE)->save();
    $catalog[$key]['name'] = 'sensitive update';
    $settings->set('catalog', $catalog)->save();
    $settings->delete();
    $this->assertTrue($settings->isNew());
    $rows = $this->container->get('database')->select('audit_chain_log', 'a')
      ->fields('a')
      ->condition('channel', 'arcgis')
      ->orderBy('id')
      ->execute()->fetchAll();
    $this->assertSame(array_fill(0, 4, 'settings_changed'), array_column($rows, 'operation'));
    $this->assertStringNotContainsString('sensitive', json_encode($rows, JSON_THROW_ON_ERROR));
    $this->assertTrue($this->container->get('audit_chain.logger')->verify()['ok']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('mcp_sentinel'));
    $logger = $this->container->get('audit_chain.logger');
    $metadata = array_map(static fn ($row) => $logger->decodeMetadata($row->metadata), $rows);
    $this->assertSame([1, 0, 0, 0], array_column($metadata, 'added'));
    $this->assertSame([0, 0, 1, 0], array_column($metadata, 'changed'));
    $this->assertSame([0, 0, 0, 1], array_column($metadata, 'removed'));
    $this->assertSame([[], ['autoload'], [], ['autoload']], array_column($metadata, 'policy'));
    $this->assertStringNotContainsString($key, json_encode($metadata, JSON_THROW_ON_ERROR));
    $reordered = [
      str_repeat('b', 32) => ['name' => 'other', 'kind' => 'scene'],
      $key => ['name' => 'sensitive update', 'kind' => 'map'],
    ];
    $this->config('arcgis.settings')->set('catalog', $reordered)->save();
    $afterReorder = (int) $this->container->get('database')
      ->select('audit_chain_log', 'a')
      ->condition('channel', 'arcgis')
      ->countQuery()->execute()->fetchField();
    $this->assertSame(count($rows) + 1, $afterReorder);
    $sameValues = [
      $key => ['name' => 'sensitive update', 'kind' => 'map'],
      str_repeat('b', 32) => ['name' => 'other', 'kind' => 'scene'],
    ];
    $this->config('arcgis.settings')->set('catalog', $sameValues)->save();
    $this->assertSame($afterReorder, (int) $this->container->get('database')
      ->select('audit_chain_log', 'a')
      ->condition('channel', 'arcgis')
      ->countQuery()->execute()->fetchField());
    // Lose the mutex in the isolated fixture to simulate an append failure.
    $database = $this->container->get('database');
    $database->delete('audit_chain_mutex')->condition('id', 1)->execute();
    $this->config('arcgis.settings')->set('interactive', TRUE)->save();
    $this->assertTrue($this->config('arcgis.settings')->get('interactive'));
    $database->insert('audit_chain_mutex')->fields(['id' => 1, 'locked' => 1])->execute();
    $this->assertTrue($this->container->get('module_installer')->uninstall(['arcgis_audit_chain']));
    $this->config('arcgis.settings')->set('catalog', $catalog)->save();
    $this->assertSame($afterReorder, (int) $this->container->get('database')
      ->select('audit_chain_log', 'a')
      ->condition('channel', 'arcgis')
      ->countQuery()->execute()->fetchField());
    // Build the ordinary placement again after removing the optional module.
    $this->config('arcgis.settings')->set('interactive', TRUE)->save();
    $block = $this->container->get('plugin.manager.block')->createInstance('arcgis_item', [
      'portal_id' => $key,
      'alternative' => 'Follow the river trail.',
    ]);
    $build = $block->build();
    $this->assertSame($key, $build['#attributes']['data-arcgis-id']);
    $this->assertContains('arcgis/viewer', $build['#attached']['library']);
    $this->config('arcgis.settings')->set('catalog', [])->save();
    $withdrawn = $block->build();
    $this->assertSame('Follow the river trail.', $withdrawn['#plain_text']);
    $this->assertArrayNotHasKey('#source', $withdrawn);
    $this->assertArrayNotHasKey('#attached', $withdrawn);
  }

}
