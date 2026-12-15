<?php

/**
 * @file
 * Deploy hooks for the Eläintehtaat module.
 */

declare(strict_types=1);

use Drupal\search_api\IndexInterface;

/**
 * Translate the browse and projects page paths to English and Swedish.
 */
function elaintehtaat_deploy_translate_view_paths(): string {
  // The view paths are Finnish; the other languages get an alias of their own.
  $aliases = [
    '/selaa' => ['en' => '/browse', 'sv' => '/bladdra'],
    '/projektit' => ['en' => '/projects', 'sv' => '/projekt'],
  ];

  $created = _elaintehtaat_create_path_aliases($aliases);
  return sprintf('Created %d view path aliases.', $created);
}

/**
 * Translate the albums page path and move "About us" after its menu link.
 */
function elaintehtaat_deploy_albums_page(): string {
  $created = _elaintehtaat_create_path_aliases([
    '/albumit' => ['en' => '/albums', 'sv' => '/album'],
  ]);

  $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  // Projects, albums, then "About us": the albums link, which the view
  // provides, has weight 0, which "About us" had too.
  foreach ($storage->loadByProperties(['uuid' => '67202b1d-287f-4c1f-8d6d-aca5ae089c3f']) as $about) {
    $about->set('weight', 1)->save();
  }

  return sprintf('Created %d albums page path aliases.', $created);
}

/**
 * Delete the hand-made browse menu link that the browse view now provides.
 */
function elaintehtaat_deploy_browse_menu_link(): string {
  $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  $ids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('menu_name', 'main')
    ->condition('link.uri', [
      'internal:/selaa',
      'internal:/browse',
      'internal:/bladdra',
      'route:view.browse.page_1',
    ], 'IN')
    ->execute();
  $storage->delete($storage->loadMultiple($ids));

  return sprintf('Deleted %d browse menu links.', count($ids));
}

/**
 * Delete the Flickr images that have no named photographer.
 */
function elaintehtaat_deploy_delete_uncredited_flickr_images(array &$sandbox): string {
  // The images listed in data/flickr-images-to-delete.txt have no
  // photographer, or an anonymous one. Their albums lose them, an album left
  // without media is deleted, and then the media and files go. Deleting a file
  // also deletes it and its image style derivatives from the bucket.
  $entity_type_manager = \Drupal::entityTypeManager();
  $storages = [
    'albums' => $entity_type_manager->getStorage('node'),
    'media' => $entity_type_manager->getStorage('media'),
    'files' => $entity_type_manager->getStorage('file'),
  ];

  if (!isset($sandbox['queue'])) {
    $lines = file(__DIR__ . '/data/flickr-images-to-delete.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $uris = [];
    foreach ($lines as $line) {
      if (!str_starts_with($line, '#')) {
        $uris[] = 'public://flickr/' . trim($line);
      }
    }

    $fids = $storages['files']->getQuery()
      ->accessCheck(FALSE)
      ->condition('uri', $uris, 'IN')
      ->execute();
    $mids = $fids ? $storages['media']->getQuery()
      ->accessCheck(FALSE)
      ->condition('bundle', 'image')
      ->condition('field_media_image.target_id', $fids, 'IN')
      ->execute() : [];
    $nids = $mids ? $storages['albums']->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'album')
      ->condition('field_album_media.target_id', $mids, 'IN')
      ->execute() : [];

    // Albums first, so that no album refers to deleted media, then the media,
    // then the files the media used.
    $sandbox['queue'] = [
      'albums' => array_values($nids),
      'media' => array_values($mids),
      'files' => array_values($fids),
    ];
    $sandbox['mids'] = array_fill_keys($mids, TRUE);
    $sandbox['total'] = count($nids) + count($mids) + count($fids);
    $sandbox['done'] = 0;
    $sandbox['counts'] = [
      'albums deleted' => 0,
      'albums updated' => 0,
      'media' => 0,
      'files' => 0,
    ];
  }

  foreach ($sandbox['queue'] as $type => $ids) {
    if (!$ids) {
      continue;
    }
    $batch = array_splice($sandbox['queue'][$type], 0, 50);
    $entities = $storages[$type]->loadMultiple($batch);

    if ($type === 'albums') {
      /** @var \Drupal\node\NodeInterface $album */
      foreach ($entities as $album) {
        // Drop references to media that is already gone, too.
        $items = $album->get('field_album_media');
        $items->filter(fn ($item) => !isset($sandbox['mids'][$item->target_id]) && $item->entity);
        if ($items->isEmpty()) {
          $album->delete();
          $sandbox['counts']['albums deleted']++;
          continue;
        }
        $album->setNewRevision();
        $album->setRevisionCreationTime(\Drupal::time()->getRequestTime());
        $album->setRevisionUserId(1);
        $album->setRevisionLogMessage('Removed the images that have no named photographer.');
        $album->save();
        $sandbox['counts']['albums updated']++;
      }
    }
    else {
      $storages[$type]->delete($entities);
      $sandbox['counts'][$type] += count($entities);
    }

    $sandbox['done'] += count($batch);
    break;
  }

  $sandbox['#finished'] = $sandbox['total'] ? $sandbox['done'] / $sandbox['total'] : 1;
  if ($sandbox['#finished'] < 1) {
    return '';
  }

  $counts = $sandbox['counts'];
  return sprintf(
    'Deleted %d albums, %d media and %d files; removed images from %d albums.',
    $counts['albums deleted'],
    $counts['media'],
    $counts['files'],
    $counts['albums updated'],
  );
}

/**
 * Credit all albums to the default publisher, Vera.
 */
function elaintehtaat_deploy_media_publisher(array &$sandbox): string {
  // Albums without a publisher get Vera; their media name none of their own
  // and so are credited to it. Vera was entered as the author of the media it
  // published anonymously; those authors are cleared, as Vera is the publisher
  // and not the author.
  // The album publisher field names this term as its default value.
  $uuid = '6f135746-04bc-4368-b0df-fed29aed25b4';
  $name = 'Vera';
  $entity_type_manager = \Drupal::entityTypeManager();
  $storages = [
    'albums' => $entity_type_manager->getStorage('node'),
    'media' => $entity_type_manager->getStorage('media'),
  ];

  if (!isset($sandbox['queue'])) {
    $term_storage = $entity_type_manager->getStorage('taxonomy_term');
    $terms = $term_storage->loadByProperties(['uuid' => $uuid]);
    $publisher = reset($terms);
    if (!$publisher) {
      $publisher = $term_storage->create([
        'uuid' => $uuid,
        'vid' => 'publisher',
        'name' => $name,
      ]);
      $publisher->save();
    }

    $sandbox['publisher'] = (int) $publisher->id();
    $sandbox['queue'] = [
      'albums' => array_values($storages['albums']->getQuery()
        ->accessCheck(FALSE)
        ->condition('type', 'album')
        ->notExists('field_publisher')
        ->sort('nid')
        ->execute()),
      // The author field is case-insensitive; surrounding spaces are left for
      // the check below.
      'media' => array_values($storages['media']->getQuery()
        ->accessCheck(FALSE)
        ->condition('bundle', ['image', 'video'], 'IN')
        ->condition('field_author', '%' . $name . '%', 'LIKE')
        ->sort('mid')
        ->execute()),
    ];
    $sandbox['total'] = count($sandbox['queue']['albums']) + count($sandbox['queue']['media']);
    $sandbox['done'] = 0;
    $sandbox['counts'] = ['albums' => 0, 'authors' => 0];
  }

  foreach ($sandbox['queue'] as $type => $ids) {
    if (!$ids) {
      continue;
    }
    $batch = array_splice($sandbox['queue'][$type], 0, 50);
    /** @var \Drupal\Core\Entity\ContentEntityInterface&\Drupal\Core\Entity\SynchronizableInterface $entity */
    foreach ($storages[$type]->loadMultiple($batch) as $entity) {
      if ($type === 'albums') {
        $entity->set('field_publisher', $sandbox['publisher']);
        $sandbox['counts']['albums']++;
      }
      elseif (mb_strtolower(trim((string) $entity->get('field_author')->value)) === mb_strtolower($name)) {
        $entity->set('field_author', NULL);
        $sandbox['counts']['authors']++;
      }
      else {
        continue;
      }
      // Leave the changed time and the revisions be: no one edited these.
      $entity->setSyncing(TRUE);
      $entity->save();
    }

    $sandbox['done'] += count($batch);
    break;
  }

  $sandbox['#finished'] = $sandbox['total'] ? $sandbox['done'] / $sandbox['total'] : 1;
  if ($sandbox['#finished'] < 1) {
    return '';
  }

  return sprintf(
    'Credited %d albums to %s; cleared %d media authors that named it.',
    $sandbox['counts']['albums'],
    $name,
    $sandbox['counts']['authors'],
  );
}

/**
 * Move the projects page aliases and menu links to the collections page.
 */
function elaintehtaat_deploy_collections_page(): string {
  // The view's path changed from /projektit to /kokoelmat.
  $entity_type_manager = \Drupal::entityTypeManager();
  $alias_storage = $entity_type_manager->getStorage('path_alias');
  $aliases = ['en' => '/collections', 'sv' => '/kollektioner'];
  $moved = 0;
  foreach ($alias_storage->loadByProperties(['path' => '/projektit']) as $alias) {
    $langcode = $alias->language()->getId();
    if (isset($aliases[$langcode])) {
      $alias->setPath('/kokoelmat')->setAlias($aliases[$langcode])->save();
      $moved++;
    }
    else {
      $alias->delete();
    }
  }
  $created = _elaintehtaat_create_path_aliases(['/kokoelmat' => $aliases]);

  $titles = [
    'en' => ['Projects' => 'Collections'],
    'fi' => ['Projektit' => 'Kokoelmat'],
    'sv' => ['Projektit' => 'Kollektioner', 'Projekt' => 'Kollektioner'],
  ];
  $links = 0;
  $link_storage = $entity_type_manager->getStorage('menu_link_content');
  /** @var \Drupal\menu_link_content\MenuLinkContentInterface $link */
  foreach ($link_storage->loadByProperties(['link.uri' => 'internal:/projektit']) as $link) {
    foreach (array_keys($link->getTranslationLanguages()) as $langcode) {
      $translation = $link->getTranslation($langcode);
      $translation->set('link', ['uri' => 'internal:/kokoelmat'] + $translation->get('link')->first()->getValue());
      $title = $translation->getTitle();
      if (isset($titles[$langcode][$title])) {
        $translation->set('title', $titles[$langcode][$title]);
      }
    }
    $link->save();
    $links++;
  }

  return sprintf('Moved %d and created %d collections page aliases; updated %d menu links.', $moved, $created, $links);
}

/**
 * Re-index media, which is now indexed only while a published album holds it.
 *
 * Items already in the index stay there until they are indexed again: this
 * drops published media that is in no album, or only in a draft album.
 */
function elaintehtaat_deploy_reindex_media_without_album(): string {
  $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load('media');
  if (!$index instanceof IndexInterface || !$index->status()) {
    return 'No enabled media index to re-index.';
  }
  $index->reindex();

  return 'Queued the media index for re-indexing.';
}

/**
 * Re-index media, whose indexed date now falls back to its album's date.
 *
 * Items already in the index keep their old, possibly empty, date until they
 * are indexed again; until then the browse page's year filter misses them.
 */
function elaintehtaat_deploy_reindex_media_dates(): string {
  $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load('media');
  if (!$index instanceof IndexInterface || !$index->status()) {
    return 'No enabled media index to re-index.';
  }
  $index->reindex();

  return 'Queued the media index for re-indexing.';
}

/**
 * Re-index media, now that the index holds videos and each item's media type.
 *
 * Saving the index tracks the videos, but images already in the index lack
 * the media type until they are indexed again, so the browse page's type
 * filter would miss them.
 */
function elaintehtaat_deploy_reindex_media_types(): string {
  $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load('media');
  if (!$index instanceof IndexInterface || !$index->status()) {
    return 'No enabled media index to re-index.';
  }
  $index->reindex();

  return 'Queued the media index for re-indexing.';
}

/**
 * Creates the path aliases that do not exist yet.
 *
 * @param array<string, array<string, string>> $aliases
 *   The aliases, keyed by system path and then by language code.
 *
 * @return int
 *   The number of aliases created.
 */
function _elaintehtaat_create_path_aliases(array $aliases): int {
  $storage = \Drupal::entityTypeManager()->getStorage('path_alias');
  $created = 0;
  foreach ($aliases as $path => $translations) {
    foreach ($translations as $langcode => $alias) {
      if ($storage->loadByProperties(['path' => $path, 'langcode' => $langcode])) {
        continue;
      }
      $storage->create([
        'path' => $path,
        'alias' => $alias,
        'langcode' => $langcode,
      ])->save();
      $created++;
    }
  }
  return $created;
}
