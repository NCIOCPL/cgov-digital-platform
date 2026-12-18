<?php

/**
 * @file
 * Post update functions for Cgov Core.
 */

use Drupal\field\Entity\FieldStorageConfig;

/**
 * Enable new theme: stable9.
 */
function cgov_core_post_update_install_stable9() {
  // Remove classy and stable.
  /** @var \Drupal\Core\Extension\ThemeInstallerInterface $theme_installer */
  $theme_installer = \Drupal::service('theme_installer');
  $theme_installer->install(['stable9']);
}

/**
 * Uninstall old themes: stable.
 */
function cgov_core_post_update_uninstall_stable() {
  // Remove classy and stable.
  /**@var \Drupal\Core\Extension\ThemeHandlerInterface $theme_handler */
  $theme_handler = \Drupal::service('theme_handler');
  /** @var \Drupal\Core\Extension\ThemeInstallerInterface $theme_installer */
  $theme_installer = \Drupal::service('theme_installer');
  if ($theme_handler->themeExists('stable')) {
    $theme_installer->uninstall(['stable']);
  }
}

/**
 * Updates citation content to use ncids_streamlined_no_headings.
 */
function cgov_core_post_update_citation_content_streamlined_format(): string {
  $db = \Drupal::database();
  $bundle = 'cgov_citation';
  $old_format = 'streamlined';
  $new_format = 'ncids_streamlined_no_headings';

  $base_count = $db->update('paragraph__field_citation_content')
    ->fields(['field_citation_content_format' => $new_format])
    ->condition('bundle', $bundle)
    ->condition('field_citation_content_format', $old_format)
    ->execute();

  $revision_count = $db->update('paragraph_revision__field_citation_content')
    ->fields(['field_citation_content_format' => $new_format])
    ->condition('bundle', $bundle)
    ->condition('field_citation_content_format', $old_format)
    ->execute();

  return "Updated text formats on $base_count paragraphs and $revision_count paragraph revisions.";
}

/**
 * Remove Cancer Type Home Page content and configuration, then uninstall CTHP.
 */
function cgov_core_post_update_retire_01_cthp(array &$sandbox): void {
  $cards = [
    'cgov_cthp_block_card',
    'cgov_cthp_feature_card_external',
    'cgov_cthp_feature_card_internal',
    'cgov_cthp_guide_card',
    'cgov_cthp_overview_card',
    'cgov_cthp_raw_html_card',
    'cgov_cthp_research_card',
    'cgov_cthp_video_card',
  ];
  if (_cgov_core_delete_retired_content_batch('node', ['cgov_cthp']) ||
    _cgov_core_delete_retired_content_batch('paragraph', $cards)) {
    $sandbox['#finished'] = 0;
    return;
  }

  _cgov_core_remove_retired_node_type('cgov_cthp', 'cthp_url');
  _cgov_core_delete_retired_config_entities('paragraphs_type', $cards);
  _cgov_core_delete_unused_field_storages([
    'node.field_audience',
    'node.field_audience_toggle',
    'node.field_cthp_cards',
    'paragraph.field_cthp_block_card_content',
    'paragraph.field_cthp_card_theme',
    'paragraph.field_cthp_card_title',
    'paragraph.field_cthp_featured_content',
    'paragraph.field_cthp_featured_url',
    'paragraph.field_cthp_guide_card_desc',
    'paragraph.field_cthp_override_description',
    'paragraph.field_cthp_overview_card_text',
    'paragraph.field_cthp_pdq_link_heading',
    'paragraph.field_cthp_pdq_links',
    'paragraph.field_cthp_research_page',
    'paragraph.field_cthp_target_link',
    'paragraph.field_cthp_video',
    'paragraph.field_cthp_view_more_info',
  ]);
  if (\Drupal::moduleHandler()->moduleExists('cgov_cthp')) {
    \Drupal::service('module_installer')->uninstall(['cgov_cthp'], FALSE);
  }
  $sandbox['#finished'] = 1;
}

/**
 * Remove Cancer Research content and configuration, then uninstall the module.
 */
function cgov_core_post_update_retire_02_cancer_research(array &$sandbox): void {
  if (_cgov_core_delete_retired_content_batch('node', ['cgov_cancer_research'])) {
    $sandbox['#finished'] = 0;
    return;
  }

  _cgov_core_remove_retired_node_type('cgov_cancer_research', 'cancer_research_url');
  _cgov_core_delete_retired_config_entities('entity_view_mode', [
    'node.cthp_research_card',
    'paragraph.cancer_research_list_item',
    'paragraph.cthp_research_card_list_item',
  ]);
  _cgov_core_delete_unused_field_storages(['node.field_selected_research']);
  if (\Drupal::moduleHandler()->moduleExists('cgov_cancer_research')) {
    \Drupal::service('module_installer')->uninstall(['cgov_cancer_research'], FALSE);
  }
  $sandbox['#finished'] = 1;
}

/**
 * Deletes one batch of content and returns whether another pass is needed.
 */
function _cgov_core_delete_retired_content_batch(string $entity_type, array $bundles): bool {
  $manager = \Drupal::entityTypeManager();
  if (!$manager->hasDefinition($entity_type)) {
    return FALSE;
  }
  $storage = $manager->getStorage($entity_type);
  $ids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('type', $bundles, 'IN')
    ->range(0, 50)
    ->execute();
  if (!$ids) {
    return FALSE;
  }
  $storage->delete($storage->loadMultiple($ids));
  return TRUE;
}

/**
 * Deletes the bundle and any surviving bundle-specific configuration.
 */
function _cgov_core_remove_retired_node_type(string $bundle, string $pattern): void {
  _cgov_core_delete_retired_config_entities('node_type', [$bundle]);
  _cgov_core_delete_retired_config_entities('pathauto_pattern', [$pattern]);
  _cgov_core_delete_retired_config_entities('metatag_defaults', ['node__' . $bundle]);
  \Drupal::configFactory()->getEditable('simple_sitemap.bundle_settings.default.node.' . $bundle)->delete();
}

/**
 * Deletes any of the specified configuration entities that still exist.
 */
function _cgov_core_delete_retired_config_entities(string $entity_type, array $ids): void {
  $manager = \Drupal::entityTypeManager();
  if ($manager->hasDefinition($entity_type)) {
    $storage = $manager->getStorage($entity_type);
    $storage->delete($storage->loadMultiple($ids));
  }
}

/**
 * Removes leftover field storages only when no bundle uses them.
 */
function _cgov_core_delete_unused_field_storages(array $ids): void {
  foreach (FieldStorageConfig::loadMultiple($ids) as $storage) {
    if (!$storage->getBundles()) {
      $storage->delete();
    }
  }
}
