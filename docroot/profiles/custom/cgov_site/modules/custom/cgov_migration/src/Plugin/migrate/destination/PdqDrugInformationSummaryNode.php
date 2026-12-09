<?php

namespace Drupal\cgov_migration\Plugin\migrate\destination;

use Drupal\Component\Utility\Html;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\migrate\MigrateException;
use Drupal\migrate\Plugin\migrate\destination\DestinationBase;
use Drupal\migrate\Plugin\MigrateIdMapInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Row;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates or updates a PDQ DIS node and its paragraph fields.
 *
 * @MigrateDestination(
 *   id = "pdq_dis_node",
 *   destination_module = "pdq_drug_information_summary"
 * )
 */
class PdqDrugInformationSummaryNode extends DestinationBase implements ContainerFactoryPluginInterface {

  /**
   * The user ID of the PDQ importer account.
   */
  private ?int $pdqImporterUid = NULL;

  /**
   * Drug nodes keyed by their CDR ID.
   *
   * @var array<int, \Drupal\node\NodeInterface>
   */
  private array $drugNodes = [];

  /**
   * {@inheritdoc}
   */
  protected $supportsRollback = TRUE;

  /**
   * Constructs the destination plugin.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    MigrationInterface $migration,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly AliasManagerInterface $aliasManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $migration);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition, ?MigrationInterface $migration = NULL) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $migration,
      $container->get('entity_type.manager'),
      $container->get('database'),
      $container->get('path_alias.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function fields(): array {
    return [
      'cdr_id' => 'CDR ID used to find the existing node',
      'title' => 'Page title',
      'browser_title' => 'Browser title',
      'description' => 'Meta description',
      'site_section_path' => 'Computed path of the parent site section',
      'pretty_url' => 'Pretty URL value',
      'pronunciation' => 'Pronunciation key',
      'audio_id' => 'Pronunciation audio ID',
      'intro_text' => 'Intro text HTML',
      'drug_info_type' => 'single or combo',
      'us_brand_names' => 'US brand names for a single drug',
      'drugs_in_combination' => 'Combination-drug list HTML',
      'fda_url' => 'FDA label URL',
      'body_sections' => 'Body-section paragraph values',
      'related_resources' => 'Related-resource paragraph values',
      'posted_date' => 'Posted date',
      'updated_date' => 'Updated date',
      'reviewed_date' => 'Migration execution date',
      'date_display_mode' => 'Dates selected for display',
      'public_use' => 'Public-use flag',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getIds(): array {
    return [
      'nid' => [
        'type' => 'integer',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function import(Row $row, array $old_destination_id_values = []): array {
    $cdr_id = (int) $row->getDestinationProperty('cdr_id');
    $node_storage = $this->entityTypeManager->getStorage('node');
    $nids = array_values($node_storage->getQuery()
      ->condition('type', 'pdq_drug_information_summary')
      ->condition('field_pdq_cdr_id', $cdr_id)
      ->accessCheck(FALSE)
      ->execute());
    if (count($nids) > 1) {
      throw new MigrateException(sprintf(
        'CDR%d matched %d PDQ DIS nodes; at most one existing node is allowed.',
        $cdr_id,
        count($nids)
      ));
    }

    $is_new = count($nids) === 0;
    if ($is_new) {
      /** @var \Drupal\node\NodeInterface $node */
      $node = $node_storage->create([
        'type' => 'pdq_drug_information_summary',
        'langcode' => 'en',
        'uid' => $this->getPdqImporterUid(),
        'status' => 1,
        'moderation_state' => 'published',
      ]);
    }
    else {
      $nid = (int) reset($nids);
      $revision_id = $node_storage->getLatestRevisionId($nid);
      /** @var \Drupal\node\NodeInterface|null $node */
      $node = $node_storage->loadRevision($revision_id);
      if (!$node instanceof NodeInterface) {
        throw new MigrateException("Unable to load the latest revision of node $nid for CDR$cdr_id.");
      }
    }

    $site_section_path = (string) $row->getDestinationProperty('site_section_path');
    $site_sections = $this->entityTypeManager->getStorage('taxonomy_term')
      ->loadByProperties([
        'vid' => 'cgov_site_sections',
        'computed_path' => $site_section_path,
        'langcode' => $node->language()->getId(),
      ]);
    if (count($site_sections) !== 1) {
      throw new MigrateException(sprintf(
        "Site section '%s' matched %d terms for CDR%d.",
        $site_section_path,
        count($site_sections),
        $cdr_id
      ));
    }
    $site_section = reset($site_sections);

    $transaction = $this->database->startTransaction();
    try {
      $node->setTitle((string) $row->getDestinationProperty('title'));
      $node->set('field_browser_title', $row->getDestinationProperty('browser_title'));
      $node->set('field_page_description', $row->getDestinationProperty('description'));
      $node->set('field_pdq_cdr_id', $cdr_id);
      $node->set('field_site_section', $site_section->id());
      $node->set('field_pretty_url', $row->getDestinationProperty('pretty_url'));
      $node->set('field_pdq_pronunciation_key', $row->getDestinationProperty('pronunciation') ?: NULL);
      $node->set('field_pdq_audio_id', $row->getDestinationProperty('audio_id') ?: NULL);
      $node->set('field_intro_text', [
        'value' => $row->getDestinationProperty('intro_text'),
        'format' => 'simple',
      ]);
      $drug_info_type = (string) $row->getDestinationProperty('drug_info_type');
      $node->set('field_drug_info_type', $drug_info_type);
      if ($drug_info_type === 'combo') {
        $drugs_in_combination = (string) $row->getDestinationProperty('drugs_in_combination');
        $drugs_in_combination = $this->linkCombinationDrugNodes($drugs_in_combination);
        $node->set('field_us_brand_name', NULL);
        $node->set('field_fda_drug_label_url', NULL);
        $node->set('field_drugs_in_combination', $drugs_in_combination === '' ? NULL : [
          'value' => $drugs_in_combination,
          'format' => 'ncids_streamlined_no_headings',
        ]);
      }
      else {
        $brand_names = array_map(
          static fn(string $name): array => ['value' => $name],
          $row->getDestinationProperty('us_brand_names') ?? []
        );
        $fda_url = (string) $row->getDestinationProperty('fda_url');
        $node->set('field_us_brand_name', $brand_names);
        $node->set('field_fda_drug_label_url', $fda_url === '' ? NULL : ['uri' => $fda_url]);
        $node->set('field_drugs_in_combination', NULL);
      }
      $node->set('field_date_posted', $row->getDestinationProperty('posted_date'));
      $node->set('field_date_updated', $row->getDestinationProperty('updated_date'));
      $node->set('field_date_reviewed', $row->getDestinationProperty('reviewed_date'));
      $node->set('field_date_display_mode', $row->getDestinationProperty('date_display_mode'));
      $node->set('field_public_use', (int) $row->getDestinationProperty('public_use'));
      $node->set('field_article_body', $this->createBodySections(
        $row->getDestinationProperty('body_sections') ?? []
      ));
      $node->set('field_related_resources', $this->createRelatedResources(
        $row->getDestinationProperty('related_resources') ?? []
      ));

      $node->setNewRevision(TRUE);
      $node->setRevisionLogMessage($is_new
        ? 'Created PDQ DIS page from XML with NCIDS fields.'
        : 'Migrated PDQ DIS XML to NCIDS fields.');
      $node->save();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw new MigrateException("Unable to migrate CDR$cdr_id: {$e->getMessage()}", 0, $e);
    }
    unset($transaction);

    $nid = (int) $node->id();
    // Recovery is performed from a database backup. Never delete PDQ nodes
    // through Migrate API rollback, regardless of whether this import created
    // or updated them.
    $this->setRollbackAction($row->getIdMap(), MigrateIdMapInterface::ROLLBACK_PRESERVE);
    $node_storage->resetCache([$nid]);
    return [$nid];
  }

  /**
   * Gets the PDQ importer user ID used as the owner of newly created nodes.
   */
  private function getPdqImporterUid(): int {
    if ($this->pdqImporterUid !== NULL) {
      return $this->pdqImporterUid;
    }

    $users = $this->entityTypeManager->getStorage('user')->loadByProperties([
      'name' => 'PDQ',
      'status' => 1,
    ]);
    if (count($users) !== 1) {
      throw new MigrateException(sprintf(
        'Expected exactly one active PDQ importer user; found %d.',
        count($users)
      ));
    }

    $this->pdqImporterUid = (int) reset($users)->id();
    return $this->pdqImporterUid;
  }

  /**
   * Creates unsaved body-section paragraphs for the node save cascade.
   */
  private function createBodySections(array $sections): array {
    $paragraphs = [];
    $paragraph_storage = $this->entityTypeManager->getStorage('paragraph');
    foreach ($sections as $section) {
      $paragraphs[] = $paragraph_storage->create([
        'type' => 'body_section',
        'field_body_section_heading' => [
          'value' => $section['heading'] ?? '',
          'format' => 'simple',
        ],
        'field_body_section_content' => [
          'value' => $this->linkBodyContentNodes((string) ($section['content'] ?? '')),
          'format' => 'ncids_full_html',
        ],
      ]);
    }
    return $paragraphs;
  }

  /**
   * Creates unsaved related-resource paragraphs for the node save cascade.
   */
  private function createRelatedResources(array $resources): array {
    $paragraphs = [];
    $paragraph_storage = $this->entityTypeManager->getStorage('paragraph');
    foreach ($resources as $resource) {
      $title = (string) ($resource['title'] ?? '');
      $url = (string) ($resource['url'] ?? '');
      $target_node = $this->resolveInternalNode($url);
      if ($target_node !== NULL) {
        $paragraphs[] = $paragraph_storage->create([
          'type' => 'cgov_internal_link',
          'field_override_title' => $title,
          'field_internal_link' => [
            'target_id' => $target_node->id(),
          ],
        ]);
      }
      else {
        $paragraphs[] = $paragraph_storage->create([
          'type' => 'cgov_external_link',
          'field_override_title' => $title,
          'field_external_link' => [
            'uri' => $url,
          ],
        ]);
      }
    }
    return $paragraphs;
  }

  /**
   * Converts resolvable body links to Linkit node links.
   */
  private function linkBodyContentNodes(string $html): string {
    if ($html === '' || !str_contains($html, '<a')) {
      return $html;
    }

    $document = Html::load($html);
    $xpath = new \DOMXPath($document);
    /** @var \DOMElement $link */
    foreach ($xpath->query('//a[@href]') as $link) {
      $href = $link->getAttribute('href');
      $target_node = $this->resolveInternalNode($href, TRUE);
      if ($target_node === NULL) {
        continue;
      }

      $parts = parse_url($href);
      $node_href = '/node/' . $target_node->id();
      if (is_array($parts) && array_key_exists('query', $parts)) {
        $node_href .= '?' . $parts['query'];
      }
      if (is_array($parts) && array_key_exists('fragment', $parts)) {
        $node_href .= '#' . $parts['fragment'];
      }
      $link->setAttribute('href', $node_href);
      $link->setAttribute('data-entity-type', 'node');
      $link->setAttribute('data-entity-uuid', $target_node->uuid());
      $link->setAttribute('data-entity-substitution', 'canonical');
    }
    return Html::serialize($document);
  }

  /**
   * Replaces combination-drug CDR markers with Linkit entity attributes.
   */
  private function linkCombinationDrugNodes(string $html): string {
    if ($html === '' || !str_contains($html, 'data-pdq-cdr-id')) {
      return $html;
    }

    $document = Html::load($html);
    $xpath = new \DOMXPath($document);
    /** @var \DOMElement $link */
    foreach ($xpath->query('//a[@data-pdq-cdr-id]') as $link) {
      $cdr_id = (int) $link->getAttribute('data-pdq-cdr-id');
      $drug_node = $this->loadDrugNodeByCdrId($cdr_id);
      $link->setAttribute('href', '/node/' . $drug_node->id());
      $link->setAttribute('data-entity-type', 'node');
      $link->setAttribute('data-entity-uuid', $drug_node->uuid());
      $link->setAttribute('data-entity-substitution', 'canonical');
      $link->removeAttribute('data-pdq-cdr-id');
    }
    return Html::serialize($document);
  }

  /**
   * Loads exactly one PDQ drug node for a CDR ID.
   */
  private function loadDrugNodeByCdrId(int $cdr_id): NodeInterface {
    if (isset($this->drugNodes[$cdr_id])) {
      return $this->drugNodes[$cdr_id];
    }
    if ($cdr_id < 1) {
      throw new MigrateException('A combination-drug link has an invalid CDR ID.');
    }

    $nodes = $this->entityTypeManager->getStorage('node')->loadByProperties([
      'type' => 'pdq_drug_information_summary',
      'field_pdq_cdr_id' => $cdr_id,
    ]);
    $drug_node = count($nodes) === 1 ? reset($nodes) : NULL;
    if (!$drug_node instanceof NodeInterface) {
      throw new MigrateException(sprintf(
        'Combination-drug link CDR%d matched %d PDQ DIS nodes; exactly one is required.',
        $cdr_id,
        count($nodes)
      ));
    }

    return $this->drugNodes[$cdr_id] = $drug_node;
  }

  /**
   * Resolves a relative or Cancer.gov alias to a Drupal node.
   */
  private function resolveInternalNode(string $url, bool $allow_url_options = FALSE): ?NodeInterface {
    $trimmed = trim($url);
    $parts = parse_url($trimmed);
    if (!is_array($parts) || (!$allow_url_options &&
      (isset($parts['query']) || isset($parts['fragment'])))) {
      return NULL;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    $is_relative = $scheme === '' && $host === '' && str_starts_with($trimmed, '/');
    $is_cancer_gov = in_array($scheme, ['http', 'https'], TRUE) &&
      in_array($host, ['cancer.gov', 'www.cancer.gov'], TRUE);
    if (!$is_relative && !$is_cancer_gov) {
      return NULL;
    }

    $path = (string) ($parts['path'] ?? '');
    if ($path === '') {
      return NULL;
    }
    $system_path = $this->aliasManager->getPathByAlias($path, 'en');
    if (!preg_match('#^/node/(\d+)$#D', $system_path, $matches)) {
      return NULL;
    }

    $node_id = (int) $matches[1];
    $node = $this->entityTypeManager->getStorage('node')->load($node_id);
    return $node instanceof NodeInterface ? $node : NULL;
  }

}
