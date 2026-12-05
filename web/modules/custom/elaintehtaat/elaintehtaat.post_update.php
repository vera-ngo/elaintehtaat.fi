<?php

/**
 * @file
 * Post update functions for the Eläintehtaat module.
 */

declare(strict_types=1);

use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\ConfigurableLanguageManagerInterface;

/**
 * Rename the project content type to collection, with its field and views.
 */
function elaintehtaat_post_update_rename_projects_to_collections(): string {
  // Drupal cannot rename a bundle or a field, so this moves the data by hand
  // before drush deploy imports the configuration. Afterwards the active
  // configuration matches config/sync, and the import has nothing left to
  // rename: it would otherwise delete the project type and its field and
  // create empty ones. Every step checks what is left for it to do, so that a
  // run that failed halfway can be run again: the update is only recorded as
  // done once it gets to the end.
  $active = \Drupal::service('config.storage');
  $sync = \Drupal::service('config.storage.sync');
  if (!$active->exists('node.type.project') && !$active->exists('field.storage.node.field_project')) {
    return 'Nothing to rename.';
  }

  $database = \Drupal::database();
  $entity_type_manager = \Drupal::entityTypeManager();
  $installed_definitions = \Drupal::service('entity.last_installed_schema.repository')
    ->getLastInstalledFieldStorageDefinitions('node');
  $table_mapping = $entity_type_manager->getStorage('node')->getTableMapping($installed_definitions);
  assert($table_mapping instanceof DefaultTableMapping);

  // 1. Move the project nodes, and the rows of every field they have, to the
  // collection bundle.
  $moved = $database->update('node')
    ->fields(['type' => 'collection'])
    ->condition('type', 'project')
    ->execute();
  $database->update('node_field_data')
    ->fields(['type' => 'collection'])
    ->condition('type', 'project')
    ->execute();
  foreach ($installed_definitions as $definition) {
    if (!$table_mapping->requiresDedicatedTableStorage($definition)) {
      continue;
    }
    $tables = [$table_mapping->getDedicatedDataTableName($definition)];
    if ($definition->isRevisionable()) {
      $tables[] = $table_mapping->getDedicatedRevisionTableName($definition);
    }
    foreach ($tables as $table) {
      $database->update($table)
        ->fields(['bundle' => 'collection'])
        ->condition('bundle', 'project')
        ->execute();
    }
  }

  // 2. Replace the configuration that names projects with config/sync's.
  // Fields are left out: they own tables and are created and deleted through
  // the entity API below.
  $replaced = [
    'node.type.project' => 'node.type.collection',
    'core.base_field_override.node.project.promote' => 'core.base_field_override.node.collection.promote',
    'core.base_field_override.node.project.status' => 'core.base_field_override.node.collection.status',
    'core.base_field_override.node.project.sticky' => 'core.base_field_override.node.collection.sticky',
    'core.entity_form_display.node.project.default' => 'core.entity_form_display.node.collection.default',
    'core.entity_view_display.node.project.card' => 'core.entity_view_display.node.collection.card',
    'core.entity_view_display.node.project.default' => 'core.entity_view_display.node.collection.default',
    'core.entity_view_display.node.project.teaser' => 'core.entity_view_display.node.collection.teaser',
    'language.content_settings.node.project' => 'language.content_settings.node.collection',
    'metatag.metatag_defaults.node__project' => 'metatag.metatag_defaults.node__collection',
    'pathauto.pattern.project' => 'pathauto.pattern.collection',
    'simple_sitemap.bundle_settings.default.node.project' => 'simple_sitemap.bundle_settings.default.node.collection',
    'views.view.projects' => 'views.view.collections',
    'views.view.project_albums' => 'views.view.collection_albums',
    'block.block.elaintehtaat_theme_views_block__project_albums_block_1' => 'block.block.elaintehtaat_theme_views_block__collection_albums_block_1',
    'canvas.component.block.views_block.projects-block_1' => 'canvas.component.block.views_block.collections-block_1',
    'canvas.component.block.views_block.project_albums-block_1' => 'canvas.component.block.views_block.collection_albums-block_1',
    // These keep their names but depend on what is renamed. Replacing them now
    // keeps the deletion of field_project below from cascading into them.
    'core.entity_form_display.node.album.default' => 'core.entity_form_display.node.album.default',
    'core.entity_view_display.node.album.default' => 'core.entity_view_display.node.album.default',
    'core.entity_view_display.node.album.teaser' => 'core.entity_view_display.node.album.teaser',
    'views.view.related_albums' => 'views.view.related_albums',
    'pathauto.pattern.album' => 'pathauto.pattern.album',
    'user.role.content_editor' => 'user.role.content_editor',
    'canvas.folder.9e7dc737-732e-4cf1-a487-410f02cbd029' => 'canvas.folder.9e7dc737-732e-4cf1-a487-410f02cbd029',
  ];
  // Go through the config factory rather than the storage: its events keep the
  // lookup index of config entity queries, which finds the blocks of a theme,
  // up to date, and deleting a configuration also deletes its translations.
  $config_factory = \Drupal::configFactory();
  $language_manager = \Drupal::languageManager();
  assert($language_manager instanceof ConfigurableLanguageManagerInterface);
  foreach ($replaced as $old => $new) {
    $old_config = $config_factory->getEditable($old);
    if ($old !== $new && $old_config->isNew()) {
      // Replaced by an earlier run.
      continue;
    }
    $old_config->delete();
    $config_factory->getEditable($new)->setData($sync->read($new))->save(TRUE);
    foreach ($sync->getAllCollectionNames() as $collection) {
      $data = $sync->createCollection($collection)->read($new);
      if ($data !== FALSE && str_starts_with($collection, 'language.')) {
        $language_manager->getLanguageConfigOverride(substr($collection, 9), $new)
          ->setData($data)
          ->save();
      }
    }
  }
  $config_factory->reset();
  $entity_type_manager->clearCachedDefinitions();
  \Drupal::service('entity_type.bundle.info')->clearCachedBundles();
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();

  // 3. Give collections the description field, then take it off the project
  // bundle. Its rows already moved, so the deletion leaves no data to purge.
  if (!FieldConfig::load('node.collection.field_description')) {
    FieldConfig::create($sync->read('field.field.node.collection.field_description'))->save();
  }
  FieldConfig::load('node.project.field_description')?->delete();

  // 4. Copy field_project into a new field_collection. Deleting the album
  // field also deletes its storage, whose tables are purged on cron.
  if (!FieldStorageConfig::loadByName('node', 'field_collection')) {
    FieldStorageConfig::create($sync->read('field.storage.node.field_collection'))->save();
  }
  if (!FieldConfig::load('node.album.field_collection')) {
    FieldConfig::create($sync->read('field.field.node.album.field_collection'))->save();
  }
  $copied = 0;
  if (isset($installed_definitions['field_project']) && FieldConfig::load('node.album.field_project')) {
    $old_storage = $installed_definitions['field_project'];
    $new_storage = FieldStorageConfig::loadByName('node', 'field_collection');
    $tables = [
      $table_mapping->getDedicatedDataTableName($old_storage) => $table_mapping->getDedicatedDataTableName($new_storage),
      $table_mapping->getDedicatedRevisionTableName($old_storage) => $table_mapping->getDedicatedRevisionTableName($new_storage),
    ];
    foreach ($tables as $old_table => $new_table) {
      // A table an earlier run already copied is not empty.
      if ($database->select($new_table)->countQuery()->execute()->fetchField()) {
        continue;
      }
      $rows = $database->select($old_table, 'f')
        ->fields('f', ['bundle', 'deleted', 'entity_id', 'revision_id', 'langcode', 'delta', 'field_project_target_id']);
      $database->insert($new_table)
        ->fields(['bundle', 'deleted', 'entity_id', 'revision_id', 'langcode', 'delta', 'field_collection_target_id'])
        ->from($rows)
        ->execute();
    }
    $copied = (int) $database->select(reset($tables), 'f')
      ->fields('f', ['entity_id'])
      ->distinct()
      ->countQuery()
      ->execute()
      ->fetchField();
  }
  FieldConfig::load('node.album.field_project')?->delete();

  // 5. Point the front page's projects block at the renamed component. Its
  // versions kept their hashes, so only the component ID and the label of the
  // block, which is hidden but kept, change.
  $components = [
    'block.views_block.projects-block_1' => 'block.views_block.collections-block_1',
    'block.views_block.project_albums-block_1' => 'block.views_block.collection_albums-block_1',
  ];
  $labels = [
    'en' => ['Projects' => 'Collections', 'Project albums' => 'Collection albums'],
    'fi' => ['Projektit' => 'Kokoelmat', 'Projektin albumit' => 'Kokoelman albumit'],
    'sv' => ['Projektit' => 'Kollektioner', 'Projektin albumit' => 'Kollektionens album'],
  ];
  $updated_components = 0;
  foreach (['canvas_page__components', 'canvas_page_revision__components'] as $table) {
    $rows = $database->select($table, 't')
      ->fields('t', ['revision_id', 'langcode', 'delta', 'components_component_id', 'components_inputs'])
      ->condition('components_component_id', array_keys($components), 'IN')
      ->execute();
    foreach ($rows as $row) {
      $inputs = json_decode($row->components_inputs, TRUE);
      $label = $inputs['label'] ?? NULL;
      if (is_string($label) && isset($labels[$row->langcode][$label])) {
        $inputs['label'] = $labels[$row->langcode][$label];
      }
      $database->update($table)
        ->fields([
          'components_component_id' => $components[$row->components_component_id],
          'components_inputs' => json_encode($inputs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ])
        ->condition('revision_id', $row->revision_id)
        ->condition('langcode', $row->langcode)
        ->condition('delta', $row->delta)
        ->execute();
      $updated_components++;
    }
  }

  $entity_type_manager->getStorage('node')->resetCache();
  $entity_type_manager->getStorage('canvas_page')->resetCache();

  return sprintf(
    'Moved %d projects to collections, copied the collection of %d albums and updated %d Canvas components.',
    $moved,
    $copied,
    $updated_components,
  );
}
