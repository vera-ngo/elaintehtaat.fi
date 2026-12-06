<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Plugin\search_api\processor;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\elaintehtaat\Album\AlbumLookup;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\media\MediaInterface;
use Drupal\search_api\Attribute\SearchApiProcessor;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Processor\EntityProcessorProperty;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Drupal\search_api\SearchApiException;
use Drupal\search_api\Utility\Utility;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lets media items be indexed by the fields of the albums holding them.
 *
 * Albums reference their media and not the other way round, so a media item
 * cannot reach the species, use or date of its album through any field of its
 * own. This processor adds the albums as one "album" property, which the index
 * then drills into with property paths such as "album:field_species".
 *
 * Only published albums are added: the values feed the public browse page.
 * That is the reason for not using search_api's own "reverse_entity_references"
 * processor, which adds every referencing entity regardless of bundle and
 * status.
 *
 * Media is shown to visitors only when the album it is shown under is
 * published, so the processor also leaves out of the index every item without
 * a published album: media in a draft album or in no album at all, such as a
 * fresh upload whose album has not been saved yet. The media's own status is
 * left to the "entity_status" processor.
 *
 * The property is an entity property rather than a set of flat scalar ones
 * because facets needs it: TranslateEntityProcessor only accepts a facet whose
 * field resolves to an entity reference, and it is what turns the indexed term
 * IDs into labels in the language the page is read in.
 *
 * Nothing re-indexes a media item when its album changes, so the index would
 * go stale without the tracking hooks.
 *
 * @see \Drupal\facets\Plugin\facets\processor\TranslateEntityProcessor::supportsFacet()
 * @see \Drupal\elaintehtaat\Hook\AlbumIndexHooks
 */
#[SearchApiProcessor(
  id: 'elaintehtaat_album_data',
  label: new TranslatableMarkup('Album data'),
  description: new TranslatableMarkup('Lets media items be indexed by the fields of the published albums holding them, and leaves out media without one.'),
  stages: [
    'add_properties' => 0,
    'alter_items' => 0,
  ],
)]
final class AlbumData extends ProcessorPluginBase {

  /**
   * The ID of this processor.
   */
  public const string PLUGIN_ID = 'elaintehtaat_album_data';

  /**
   * The name of the property the albums are added as.
   */
  public const string PROPERTY = 'album';

  /**
   * The entity type the processor adds the albums to.
   */
  public const string DATASOURCE_ENTITY_TYPE = 'media';

  /**
   * Finds the albums of a media item.
   *
   * Not private: DependencySerializationTrait, which plugins use, cannot
   * restore private properties.
   */
  protected AlbumLookup $albumLookup;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    /** @var static $processor */
    $processor = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $processor->albumLookup = $container->get(AlbumLookup::class);

    return $processor;
  }

  /**
   * {@inheritdoc}
   */
  public static function supportsIndex(IndexInterface $index): bool {
    foreach ($index->getDatasources() as $datasource) {
      if ($datasource->getEntityTypeId() === self::DATASOURCE_ENTITY_TYPE) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions(?DatasourceInterface $datasource = NULL): array {
    if ($datasource?->getEntityTypeId() !== self::DATASOURCE_ENTITY_TYPE) {
      return [];
    }

    $property = new EntityProcessorProperty([
      'label' => $this->t('Album'),
      'description' => $this->t('The published album this media item belongs to.'),
      'type' => 'entity:node',
      'processor_id' => $this->getPluginId(),
      // A list of at most one: an item belongs to at most one album, and an
      // unpublished album gives none. Kept a list so the index fields and
      // their stored data stay as they were.
      'is_list' => TRUE,
    ]);
    $property->setEntityTypeId('node');
    // Keeps the field picker to album fields.
    $property->setBundles([Album::BUNDLE]);

    return [self::PROPERTY => $property];
  }

  /**
   * {@inheritdoc}
   */
  public function addFieldValues(ItemInterface $item): void {
    try {
      $media = $item->getOriginalObject()->getValue();
    }
    catch (SearchApiException) {
      return;
    }
    if (!$media instanceof MediaInterface) {
      return;
    }

    $to_extract = $this->albumFields($item);
    if ($to_extract === []) {
      return;
    }

    $langcode = $item->getLanguage();
    $album = $this->publishedAlbumOf($media, $langcode);
    $albums = $album !== NULL ? [$album] : [];

    // A field on the album itself, with nothing nested under it, gets the
    // album entities, the way Views fields want them.
    if (isset($to_extract[''])) {
      foreach ($to_extract[''] as $field) {
        $field->setValues($albums);
      }
      unset($to_extract['']);
    }

    foreach ($albums as $album) {
      $this->getFieldsHelper()->extractFields($album->getTypedData(), $to_extract, $langcode);
    }
  }

  /**
   * {@inheritdoc}
   *
   * Leaves out the items that no published album holds.
   */
  public function alterIndexedItems(array &$items): void {
    foreach ($items as $item_id => $item) {
      try {
        $media = $item->getOriginalObject()->getValue();
      }
      catch (SearchApiException) {
        continue;
      }
      if ($media instanceof MediaInterface && $this->publishedAlbumOf($media, $item->getLanguage()) === NULL) {
        unset($items[$item_id]);
      }
    }
  }

  /**
   * The album holding a media item, if it is published.
   *
   * The status of the indexed translation decides, not any translation's:
   * status is translatable on nodes.
   */
  private function publishedAlbumOf(MediaInterface $media, string $langcode): ?Album {
    $album = $this->albumLookup->albumOf($media, $langcode);

    return $album !== NULL && $album->isPublished() ? $album : NULL;
  }

  /**
   * The fields of the item that read from the album property.
   *
   * @param \Drupal\search_api\Item\ItemInterface $item
   *   The item being indexed.
   *
   * @return array<string, list<\Drupal\search_api\Item\FieldInterface>>
   *   The fields, keyed by the property path below "album" they read, as
   *   extractFields() takes them.
   */
  private function albumFields(ItemInterface $item): array {
    $fields = [];
    foreach ($item->getFields() as $field) {
      if ($field->getDatasourceId() !== $item->getDatasourceId()) {
        continue;
      }
      // With the last argument FALSE the first property is separated off, and
      // the rest of the path may be NULL: that is a field on the album itself.
      [$direct, $nested] = Utility::splitPropertyPath($field->getPropertyPath(), FALSE);
      if ($direct === self::PROPERTY) {
        $fields[(string) $nested][] = $field;
      }
    }

    return $fields;
  }

}
