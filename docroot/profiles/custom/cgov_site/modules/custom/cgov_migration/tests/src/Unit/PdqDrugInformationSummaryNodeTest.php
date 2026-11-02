<?php

namespace Drupal\Tests\cgov_migration\Unit;

use Drupal\cgov_migration\Plugin\migrate\destination\PdqDrugInformationSummaryNode;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Row;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\user\UserInterface;

/**
 * Tests the PDQ DIS migration destination.
 *
 * @group cgov_migration
 */
class PdqDrugInformationSummaryNodeTest extends UnitTestCase {

  /**
   * Tests that a missing CDR ID creates a published PDQ-owned node.
   */
  public function testCreatesMissingNode(): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn([]);

    $node = $this->createNodeMock(99);
    $node_storage = $this->createMock(RevisionableStorageInterface::class);
    $node_storage->method('getQuery')->willReturn($query);
    $node_storage->expects($this->once())
      ->method('create')
      ->with([
        'type' => 'pdq_drug_information_summary',
        'langcode' => 'en',
        'uid' => 7,
        'status' => 1,
        'moderation_state' => 'published',
      ])
      ->willReturn($node);
    $node_storage->expects($this->once())->method('resetCache')->with([99]);

    $user = $this->createMock(UserInterface::class);
    $user->method('id')->willReturn(7);
    $user_storage = $this->createMock(EntityStorageInterface::class);
    $user_storage->expects($this->once())
      ->method('loadByProperties')
      ->with(['name' => 'PDQ', 'status' => 1])
      ->willReturn([7 => $user]);

    $destination = $this->createDestination($node_storage, $user_storage);
    $this->assertSame([99], $destination->import($this->createRow()));
  }

  /**
   * Tests that an existing CDR ID updates its latest revision.
   */
  public function testUpdatesExistingNode(): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn([42]);

    $node = $this->createNodeMock(42);
    $node_storage = $this->createMock(RevisionableStorageInterface::class);
    $node_storage->method('getQuery')->willReturn($query);
    $node_storage->expects($this->never())->method('create');
    $node_storage->expects($this->once())->method('getLatestRevisionId')->with(42)->willReturn(84);
    $node_storage->expects($this->once())->method('loadRevision')->with(84)->willReturn($node);
    $node_storage->expects($this->once())->method('resetCache')->with([42]);

    $user_storage = $this->createMock(EntityStorageInterface::class);
    $user_storage->expects($this->never())->method('loadByProperties');

    $destination = $this->createDestination($node_storage, $user_storage);
    $this->assertSame([42], $destination->import($this->createRow()));
  }

  /**
   * Tests conversion of combination CDR markers to Linkit entity links.
   */
  public function testLinksCombinationDrugsToNodes(): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn([]);

    $field_values = [];
    $node = $this->createNodeMock(99, $field_values);
    $linked_node = $this->createMock(NodeInterface::class);
    $linked_node->method('id')->willReturn(5306);
    $linked_node->method('uuid')->willReturn('11111111-2222-3333-4444-555555555555');

    $node_storage = $this->createMock(RevisionableStorageInterface::class);
    $node_storage->method('getQuery')->willReturn($query);
    $node_storage->method('create')->willReturn($node);
    $node_storage->method('loadByProperties')->with([
      'type' => 'pdq_drug_information_summary',
      'field_pdq_cdr_id' => 12345,
    ])->willReturn([5306 => $linked_node]);

    $user = $this->createMock(UserInterface::class);
    $user->method('id')->willReturn(7);
    $user_storage = $this->createMock(EntityStorageInterface::class);
    $user_storage->method('loadByProperties')->willReturn([7 => $user]);

    $destination = $this->createDestination($node_storage, $user_storage);
    $destination->import($this->createRow([
      'drug_info_type' => 'combo',
      'drugs_in_combination' => '<ul><li><a href="/drug/a" data-pdq-cdr-id="12345">Drug A</a></li></ul>',
    ]));

    $html = $field_values['field_drugs_in_combination']['value'];
    $this->assertStringContainsString('href="/node/5306"', $html);
    $this->assertStringContainsString('data-entity-type="node"', $html);
    $this->assertStringContainsString('data-entity-uuid="11111111-2222-3333-4444-555555555555"', $html);
    $this->assertStringContainsString('data-entity-substitution="canonical"', $html);
    $this->assertStringNotContainsString('data-pdq-cdr-id', $html);
  }

  /**
   * Tests internal related resources with an external fallback.
   */
  public function testCreatesInternalAndExternalRelatedResources(): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn([]);

    $node = $this->createNodeMock(99);
    $linked_node = $this->createMock(NodeInterface::class);
    $linked_node->method('id')->willReturn(42);
    $node_storage = $this->createMock(RevisionableStorageInterface::class);
    $node_storage->method('getQuery')->willReturn($query);
    $node_storage->method('create')->willReturn($node);
    $node_storage->method('load')->with(42)->willReturn($linked_node);

    $user = $this->createMock(UserInterface::class);
    $user->method('id')->willReturn(7);
    $user_storage = $this->createMock(EntityStorageInterface::class);
    $user_storage->method('loadByProperties')->willReturn([7 => $user]);

    $paragraph_values = [];
    $paragraph_storage = $this->createMock(EntityStorageInterface::class);
    $paragraph_storage->method('create')->willReturnCallback(
      function (array $values) use (&$paragraph_values): ParagraphInterface {
        $paragraph_values[] = $values;
        return $this->createMock(ParagraphInterface::class);
      }
    );
    $alias_manager = $this->createMock(AliasManagerInterface::class);
    $alias_manager->method('getPathByAlias')
      ->with('/internal-resource', 'en')
      ->willReturn('/node/42');

    $destination = $this->createDestination(
      $node_storage,
      $user_storage,
      $paragraph_storage,
      $alias_manager
    );
    $destination->import($this->createRow([
      'related_resources' => [
        ['title' => 'Internal', 'url' => 'https://www.cancer.gov/internal-resource'],
        ['title' => 'External', 'url' => 'https://example.org/resource'],
      ],
    ]));

    $this->assertSame('cgov_internal_link', $paragraph_values[0]['type']);
    $this->assertSame(42, $paragraph_values[0]['field_internal_link']['target_id']);
    $this->assertSame('cgov_external_link', $paragraph_values[1]['type']);
    $this->assertSame('https://example.org/resource', $paragraph_values[1]['field_external_link']['uri']);
  }

  /**
   * Tests the node, relative, and absolute precedence for body links.
   */
  public function testLinksBodyContentToAvailableNodes(): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn([]);

    $node = $this->createNodeMock(99);
    $linked_node = $this->createMock(NodeInterface::class);
    $linked_node->method('id')->willReturn(42);
    $linked_node->method('uuid')->willReturn('11111111-2222-3333-4444-555555555555');
    $node_storage = $this->createMock(RevisionableStorageInterface::class);
    $node_storage->method('getQuery')->willReturn($query);
    $node_storage->method('create')->willReturn($node);
    $node_storage->method('load')->with(42)->willReturn($linked_node);

    $user = $this->createMock(UserInterface::class);
    $user->method('id')->willReturn(7);
    $user_storage = $this->createMock(EntityStorageInterface::class);
    $user_storage->method('loadByProperties')->willReturn([7 => $user]);

    $paragraph_values = [];
    $paragraph_storage = $this->createMock(EntityStorageInterface::class);
    $paragraph_storage->method('create')->willReturnCallback(
      function (array $values) use (&$paragraph_values): ParagraphInterface {
        $paragraph_values[] = $values;
        return $this->createMock(ParagraphInterface::class);
      }
    );
    $alias_manager = $this->createMock(AliasManagerInterface::class);
    $alias_manager->method('getPathByAlias')->willReturnMap([
      ['/internal-resource', 'en', '/node/42'],
      ['/missing-resource', 'en', '/missing-resource'],
    ]);

    $destination = $this->createDestination(
      $node_storage,
      $user_storage,
      $paragraph_storage,
      $alias_manager
    );
    $destination->import($this->createRow([
      'body_sections' => [
        [
          'heading' => 'Resources',
          'content' => '<p><a href="/internal-resource?type=drug#results">Internal</a> <a href="/missing-resource">Relative</a> <a href="https://example.org/resource">External</a></p>',
        ],
      ],
    ]));

    $html = $paragraph_values[0]['field_body_section_content']['value'];
    $this->assertStringContainsString('href="/node/42?type=drug#results"', $html);
    $this->assertStringContainsString('data-entity-type="node"', $html);
    $this->assertStringContainsString('data-entity-uuid="11111111-2222-3333-4444-555555555555"', $html);
    $this->assertStringContainsString('data-entity-substitution="canonical"', $html);
    $this->assertStringContainsString('href="/missing-resource"', $html);
    $this->assertStringContainsString('href="https://example.org/resource"', $html);
  }

  /**
   * Creates the destination plugin with mocked entity storage.
   */
  private function createDestination(
    RevisionableStorageInterface $node_storage,
    EntityStorageInterface $user_storage,
    ?EntityStorageInterface $paragraph_storage = NULL,
    ?AliasManagerInterface $alias_manager = NULL,
  ): PdqDrugInformationSummaryNode {
    $term = $this->createMock(TermInterface::class);
    $term->method('id')->willReturn(5);
    $term_storage = $this->createMock(EntityStorageInterface::class);
    $term_storage->method('loadByProperties')->willReturn([5 => $term]);
    $paragraph_storage ??= $this->createMock(EntityStorageInterface::class);
    $alias_manager ??= $this->createMock(AliasManagerInterface::class);

    $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_type_manager->method('getStorage')->willReturnCallback(
      static fn(string $entity_type) => match ($entity_type) {
        'node' => $node_storage,
        'user' => $user_storage,
        'taxonomy_term' => $term_storage,
        'paragraph' => $paragraph_storage,
      }
    );

    return new PdqDrugInformationSummaryNode(
      [],
      'pdq_dis_node',
      [],
      $this->createMock(MigrationInterface::class),
      $entity_type_manager,
      $this->createMock(Connection::class),
      $alias_manager,
    );
  }

  /**
   * Creates a node mock suitable for destination writes.
   */
  private function createNodeMock(int $nid, ?array &$field_values = NULL): NodeInterface {
    $language = $this->createMock(LanguageInterface::class);
    $language->method('getId')->willReturn('en');

    $node = $this->createMock(NodeInterface::class);
    $node->method('language')->willReturn($language);
    $node->method('setTitle')->willReturnSelf();
    $node->method('set')->willReturnCallback(
      function (string $field_name, mixed $value) use ($node, &$field_values): NodeInterface {
        if ($field_values !== NULL) {
          $field_values[$field_name] = $value;
        }
        return $node;
      }
    );
    $node->method('id')->willReturn($nid);
    $node->expects($this->once())->method('setNewRevision')->with(TRUE);
    $node->expects($this->once())->method('setRevisionLogMessage');
    $node->expects($this->once())->method('save');
    return $node;
  }

  /**
   * Creates a processed migration row for a single drug.
   */
  private function createRow(array $overrides = []): Row {
    $row = new Row(['cdr_id' => 487488], ['cdr_id' => ['type' => 'integer']]);
    $values = [
      'cdr_id' => 487488,
      'title' => 'Imatinib Mesylate',
      'browser_title' => 'Imatinib Mesylate',
      'description' => 'Description.',
      'site_section_path' => '/about-cancer/treatment/drugs',
      'pretty_url' => 'imatinibmesylate',
      'pronunciation' => 'pronunciation',
      'audio_id' => '706105',
      'intro_text' => '<p>Description.</p>',
      'drug_info_type' => 'single',
      'us_brand_names' => ['Gleevec'],
      'drugs_in_combination' => '',
      'fda_url' => 'https://example.org/label',
      'body_sections' => [],
      'related_resources' => [],
      'posted_date' => '2006-10-05',
      'updated_date' => '2025-01-09',
      'reviewed_date' => '2026-10-26',
      'date_display_mode' => ['posted', 'updated'],
      'public_use' => 0,
    ];
    $values = array_replace($values, $overrides);
    foreach ($values as $property => $value) {
      $row->setDestinationProperty($property, $value);
    }
    return $row;
  }

}
