<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\Entity\EntityViewMode;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\elaintehtaat\Album\OneAlbumPerMedia;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Entity\Licence;
use Drupal\elaintehtaat\Entity\Collection;
use Drupal\elaintehtaat\Entity\Publisher;
use Drupal\elaintehtaat\Entity\Video;
use Drupal\elaintehtaat\Hook\MediaTileHooks;
use Drupal\elaintehtaat\Plugin\search_api\processor\AlbumData;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\IndexInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Base class for kernel tests that run on the site's content model.
 *
 * Sets up the content model and creates content in it. List only the modules
 * a test needs beyond the content model in its own $modules: the lists of the
 * whole class hierarchy are enabled.
 *
 * @see \Drupal\elaintehtaat\Entity\Album
 * @see \Drupal\elaintehtaat\Entity\Image
 * @see \Drupal\elaintehtaat\Entity\Licence
 * @see \Drupal\elaintehtaat\Entity\Collection
 * @see \Drupal\elaintehtaat\Entity\Publisher
 * @see \Drupal\elaintehtaat\Entity\Video
 */
abstract class ContentModelKernelTestBase extends KernelTestBase {

  use ContentTypeCreationTrait;
  use MediaTypeCreationTrait;
  use NodeCreationTrait;
  use UserCreationTrait;

  /**
   * The vocabulary of the species an album documents.
   */
  public const string SPECIES_VOCABULARY = 'species';

  /**
   * The vocabulary of the kinds of production an album documents.
   */
  public const string USE_VOCABULARY = 'use';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'filter',
    'text',
    'file',
    'image',
    'datetime',
    'node',
    'media',
    // Stands in for Bunny Stream as the source of the video media type.
    'media_test_source',
    'taxonomy',
    'link',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('node');
    // Saving an existing node rebuilds its access records.
    $this->installSchema('node', ['node_access']);
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('media');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['system', 'field', 'filter', 'file', 'image', 'media', 'node']);

    // Like the site's own types, none of these carries a body field.
    $this->createContentType(['type' => Collection::BUNDLE], create_body: FALSE);
    $this->createContentType(['type' => Album::BUNDLE], create_body: FALSE);
    // A node type that is neither an album nor a collection.
    $this->createContentType(['type' => 'other'], create_body: FALSE);
    $this->createMediaType('image', ['id' => Image::BUNDLE]);
    $video_type = $this->createMediaType('test', ['id' => Video::BUNDLE]);
    // Like the Bunny player on the site, the default display shows the source.
    EntityViewDisplay::create([
      'targetEntityType' => 'media',
      'bundle' => Video::BUNDLE,
      'mode' => 'default',
      'status' => TRUE,
    ])->setComponent($video_type->getSource()->getSourceFieldDefinition($video_type)->getName(), ['type' => 'string'])->save();
    // The tile media is listed in.
    EntityViewMode::create([
      'id' => 'media.' . MediaTileHooks::VIEW_MODE,
      'label' => 'Tile',
      'targetEntityType' => 'media',
    ])->save();
    EntityViewDisplay::create([
      'targetEntityType' => 'media',
      'bundle' => Image::BUNDLE,
      'mode' => MediaTileHooks::VIEW_MODE,
      'status' => TRUE,
    ])->save();

    $this->createField('node', Album::BUNDLE, 'field_collection', 'entity_reference', ['target_type' => 'node']);
    $this->createField('node', Album::BUNDLE, 'field_album_media', 'entity_reference', ['target_type' => 'media'], FieldStorageConfig::CARDINALITY_UNLIMITED);
    $this->createField('node', Album::BUNDLE, 'field_date', 'datetime', ['datetime_type' => 'date']);

    Vocabulary::create(['vid' => Licence::BUNDLE, 'name' => 'Licence'])->save();
    $this->createField('taxonomy_term', Licence::BUNDLE, 'field_licence_link', 'link');
    Vocabulary::create(['vid' => Publisher::BUNDLE, 'name' => 'Publisher'])->save();
    $this->createField('taxonomy_term', Publisher::BUNDLE, 'field_publisher_link', 'link');
    Vocabulary::create(['vid' => self::SPECIES_VOCABULARY, 'name' => 'Species'])->save();
    Vocabulary::create(['vid' => self::USE_VOCABULARY, 'name' => 'Use'])->save();

    $this->createField('node', Album::BUNDLE, 'field_license', 'entity_reference', ['target_type' => 'taxonomy_term']);
    $this->createField('node', Album::BUNDLE, 'field_publisher', 'entity_reference', ['target_type' => 'taxonomy_term']);
    $this->createField('node', Album::BUNDLE, 'field_species', 'entity_reference', ['target_type' => 'taxonomy_term'], FieldStorageConfig::CARDINALITY_UNLIMITED);
    $this->createField('node', Album::BUNDLE, 'field_use', 'entity_reference', ['target_type' => 'taxonomy_term'], FieldStorageConfig::CARDINALITY_UNLIMITED);

    $this->createField('media', Image::BUNDLE, 'field_caption', 'text', translatable: TRUE);
    $this->createField('media', Image::BUNDLE, 'field_date', 'datetime', ['datetime_type' => 'date']);
    $this->createField('media', Image::BUNDLE, 'field_author', 'string');
    $this->createField('media', Image::BUNDLE, 'field_licence', 'entity_reference', ['target_type' => 'taxonomy_term']);
    $this->createField('media', Video::BUNDLE, 'field_author', 'string', storage_exists: TRUE);
    $this->createField('media', Image::BUNDLE, 'field_publisher', 'entity_reference', ['target_type' => 'taxonomy_term']);
    $this->createField('media', Video::BUNDLE, 'field_publisher', 'entity_reference', storage_exists: TRUE);
  }

  /**
   * Creates a configurable field, storage included, on one bundle.
   *
   * Fields are created untranslatable, as all of the site's own fields are
   * except the ones holding prose: a translation of an album shares its
   * species, use, collection and date with the original.
   */
  protected function createField(string $entity_type, string $bundle, string $name, string $type, array $settings = [], int $cardinality = 1, bool $translatable = FALSE, bool $storage_exists = FALSE): void {
    if (!$storage_exists) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => $entity_type,
        'type' => $type,
        'cardinality' => $cardinality,
        'settings' => $settings,
      ])->save();
    }
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $entity_type,
      'bundle' => $bundle,
      'translatable' => $translatable,
    ])->save();
  }

  /**
   * Creates a collection, published unless $values says otherwise.
   */
  protected function createCollection(array $values = []): Collection {
    $collection = $this->createNode($values + ['type' => Collection::BUNDLE, 'title' => 'Fur farming']);
    $this->assertInstanceOf(Collection::class, $collection);
    return $collection;
  }

  /**
   * Creates an album, published and empty unless $values says otherwise.
   *
   * Pass the collection, date and media items as field_collection, field_date
   * and field_album_media.
   */
  protected function createAlbum(array $values = []): Album {
    $album = $this->createNode($values + ['type' => Album::BUNDLE, 'title' => 'Fox farm']);
    $this->assertInstanceOf(Album::class, $album);
    return $album;
  }

  /**
   * Builds an unsaved album, published and empty unless $values says otherwise.
   */
  protected function newAlbum(array $values = []): Album {
    return Album::create($values + ['type' => Album::BUNDLE, 'title' => 'Fox farm']);
  }

  /**
   * Creates an album of a collection, dated $date and holding one image.
   *
   * The image is named $media_name. Pass other album values, such as the
   * status, in $values.
   */
  protected function createAlbumOf(Collection $collection, string $date, string $media_name = 'Frame', array $values = []): Album {
    return $this->createAlbum($values + [
      'title' => 'Fox farm ' . $date,
      'field_collection' => $collection,
      'field_date' => $date,
      'field_album_media' => [$this->createImageMedia($media_name)],
    ]);
  }

  /**
   * Creates a published image media item backed by a copy of a core test image.
   *
   * The name doubles as the image's alt text. Pass other media values, such as
   * the status or the site's own media fields, in $values.
   */
  protected function createImageMedia(string $name = 'Frame', array $values = []): Image {
    $uri = 'public://image-test.png';
    $this->assertNotFalse(@copy($this->root . '/core/tests/fixtures/files/image-test.png', $uri));
    $file = File::create(['uri' => $uri, 'status' => 1]);
    $file->save();

    $media = Media::create($values + [
      'bundle' => Image::BUNDLE,
      'name' => $name,
      'status' => 1,
      'field_media_image' => ['target_id' => $file->id(), 'alt' => $name],
    ]);
    $media->save();
    $this->assertInstanceOf(Image::class, $media);
    return $media;
  }

  /**
   * Creates a published video media item.
   *
   * Pass other media values, such as the status or field_author, in $values.
   */
  protected function createVideoMedia(string $name = 'Clip', array $values = []): Video {
    $media = Media::create($values + [
      'bundle' => Video::BUNDLE,
      'name' => $name,
      'status' => 1,
      'field_media_test' => 'video-' . $name,
    ]);
    $media->save();
    $this->assertInstanceOf(Video::class, $media);
    return $media;
  }

  /**
   * Creates a term in one of the site's vocabularies.
   */
  protected function createTerm(string $vid, string $name, ?string $langcode = NULL): Term {
    $values = ['vid' => $vid, 'name' => $name];
    if ($langcode !== NULL) {
      $values['langcode'] = $langcode;
    }
    $term = Term::create($values);
    $term->save();
    return $term;
  }

  /**
   * Creates a licence term, with a link to the licence unless told otherwise.
   */
  protected function createLicence(string $name = 'CC BY 4.0', ?string $uri = 'https://creativecommons.org/licenses/by/4.0/'): Licence {
    $licence = Term::create([
      'vid' => Licence::BUNDLE,
      'name' => $name,
      'field_licence_link' => $uri === NULL ? [] : ['uri' => $uri],
    ]);
    $licence->save();
    $this->assertInstanceOf(Licence::class, $licence);
    return $licence;
  }

  /**
   * Creates a publisher term, with a link to its website if one is given.
   */
  protected function createPublisher(string $name = Publisher::DEFAULT_NAME, ?string $uri = NULL): Publisher {
    $publisher = Term::create([
      'vid' => Publisher::BUNDLE,
      'name' => $name,
      'field_publisher_link' => $uri === NULL ? [] : ['uri' => $uri],
    ]);
    $publisher->save();
    $this->assertInstanceOf(Publisher::class, $publisher);
    return $publisher;
  }

  /**
   * Adds a media item to an album behind the one-album rule's back.
   *
   * Writes the field row straight to the database, the way media ended up in
   * several albums before the rule existed. Only the data table is written, so
   * the album must not be translated or saved again in the test.
   *
   * @return \Drupal\elaintehtaat\Entity\Album
   *   The album, loaded again so that it holds the media item.
   */
  protected function addToAlbumDirectly(Album $album, MediaInterface $media): Album {
    $table = $this->container->get(OneAlbumPerMedia::class)->table();
    $this->assertNotNull($table);
    [$table, $column] = $table;
    $this->container->get('database')->insert($table)->fields([
      'bundle' => Album::BUNDLE,
      'deleted' => 0,
      'entity_id' => $album->id(),
      'revision_id' => $album->getRevisionId(),
      'langcode' => $album->language()->getId(),
      'delta' => $album->get('field_album_media')->count(),
      $column => $media->id(),
    ])->execute();
    $storage = $this->container->get(EntityTypeManagerInterface::class)->getStorage('node');
    $storage->resetCache([$album->id()]);
    $album = $storage->load($album->id());
    $this->assertInstanceOf(Album::class, $album);

    return $album;
  }

  /**
   * Builds an entity's render array the way the page would, running its hooks.
   */
  protected function buildEntity(EntityInterface $entity, string $view_mode = 'full'): array {
    $view_builder = $this->container->get(EntityTypeManagerInterface::class)->getViewBuilder($entity->getEntityTypeId());
    $this->assertInstanceOf(EntityViewBuilder::class, $view_builder);
    return $view_builder->build($view_builder->view($entity, $view_mode));
  }

  /**
   * Creates an index over image media.
   *
   * @param string $id
   *   The index ID.
   * @param array<string, array{property_path: string, type: string}> $fields
   *   The index fields, keyed by field ID.
   * @param array<string, array> $processors
   *   The processor settings.
   * @param array $values
   *   Other values of the index, such as the server.
   */
  protected function createMediaIndex(string $id, array $fields, array $processors = [AlbumData::PLUGIN_ID => []], array $values = []): IndexInterface {
    $field_settings = [];
    foreach ($fields as $field_id => $field) {
      $field_settings[$field_id] = $field + ['label' => $field_id, 'datasource_id' => 'entity:media'];
    }
    $index = Index::create($values + [
      'id' => $id,
      'name' => $id,
      'field_settings' => $field_settings,
      'datasource_settings' => [
        'entity:media' => [
          'bundles' => ['default' => FALSE, 'selected' => [Image::BUNDLE, Video::BUNDLE]],
          'languages' => ['default' => TRUE, 'selected' => []],
        ],
      ],
      'processor_settings' => $processors,
      'tracker_settings' => ['default' => []],
    ]);
    $index->save();

    return $index;
  }

}
