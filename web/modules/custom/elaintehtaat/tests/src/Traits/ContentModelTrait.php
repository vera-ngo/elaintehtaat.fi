<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Traits;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\elaintehtaat\Album\OneAlbumPerMedia;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Entity\Licence;
use Drupal\elaintehtaat\Entity\Project;
use Drupal\elaintehtaat\Entity\Video;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;

/**
 * Sets up the site's content model in kernel tests, and creates content in it.
 *
 * @see \Drupal\elaintehtaat\Entity\Album
 * @see \Drupal\elaintehtaat\Entity\Image
 * @see \Drupal\elaintehtaat\Entity\Licence
 * @see \Drupal\elaintehtaat\Entity\Project
 * @see \Drupal\elaintehtaat\Entity\Video
 */
trait ContentModelTrait {

  use ContentTypeCreationTrait;
  use MediaTypeCreationTrait;
  use NodeCreationTrait;

  /**
   * The vocabulary of the species an album documents.
   */
  public const string SPECIES_VOCABULARY = 'species';

  /**
   * The vocabulary of the kinds of production an album documents.
   */
  public const string USE_VOCABULARY = 'use';

  /**
   * Installs the schemas and config the content model needs, then builds it.
   */
  protected function installContentModel(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('media');
    $this->installEntitySchema('taxonomy_term');
    // Saving a node runs the alias hooks.
    $this->installEntitySchema('path_alias');
    $this->installConfig(['system', 'field', 'filter', 'file', 'image', 'media', 'node']);

    // Like the site's own types, none of these carries a body field.
    $this->createContentType(['type' => Project::BUNDLE], create_body: FALSE);
    $this->createContentType(['type' => Album::BUNDLE], create_body: FALSE);
    // A node type that is neither an album nor a project.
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

    $this->createField('node', Album::BUNDLE, 'field_project', 'entity_reference', ['target_type' => 'node']);
    $this->createField('node', Album::BUNDLE, 'field_album_media', 'entity_reference', ['target_type' => 'media'], FieldStorageConfig::CARDINALITY_UNLIMITED);
    $this->createField('node', Album::BUNDLE, 'field_date', 'datetime', ['datetime_type' => 'date']);

    Vocabulary::create(['vid' => Licence::BUNDLE, 'name' => 'Licence'])->save();
    $this->createField('taxonomy_term', Licence::BUNDLE, 'field_licence_link', 'link');
    Vocabulary::create(['vid' => self::SPECIES_VOCABULARY, 'name' => 'Species'])->save();
    Vocabulary::create(['vid' => self::USE_VOCABULARY, 'name' => 'Use'])->save();

    $this->createField('node', Album::BUNDLE, 'field_license', 'entity_reference', ['target_type' => 'taxonomy_term']);
    $this->createField('node', Album::BUNDLE, 'field_species', 'entity_reference', ['target_type' => 'taxonomy_term'], FieldStorageConfig::CARDINALITY_UNLIMITED);
    $this->createField('node', Album::BUNDLE, 'field_use', 'entity_reference', ['target_type' => 'taxonomy_term'], FieldStorageConfig::CARDINALITY_UNLIMITED);

    $this->createField('media', Image::BUNDLE, 'field_caption', 'text', translatable: TRUE);
    $this->createField('media', Image::BUNDLE, 'field_date', 'datetime', ['datetime_type' => 'date']);
    $this->createField('media', Image::BUNDLE, 'field_author', 'string');
    $this->createField('media', Image::BUNDLE, 'field_licence', 'entity_reference', ['target_type' => 'taxonomy_term']);
    $this->createField('media', Video::BUNDLE, 'field_author', 'string', storage_exists: TRUE);
  }

  /**
   * Creates a configurable field, storage included, on one bundle.
   *
   * Fields are created untranslatable, as all of the site's own fields are
   * except the ones holding prose: a translation of an album shares its
   * species, use, project and date with the original.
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
   * Creates a project, published unless $values says otherwise.
   */
  protected function createProject(array $values = []): Project {
    $project = $this->createNode($values + ['type' => Project::BUNDLE, 'title' => 'Fur farming']);
    $this->assertInstanceOf(Project::class, $project);
    return $project;
  }

  /**
   * Creates an album, published and empty unless $values says otherwise.
   *
   * Pass the project, date and media items as field_project, field_date and
   * field_album_media.
   */
  protected function createAlbum(array $values = []): Album {
    $album = $this->createNode($values + ['type' => Album::BUNDLE, 'title' => 'Fox farm']);
    $this->assertInstanceOf(Album::class, $album);
    return $album;
  }

  /**
   * Creates an album of a project, dated $date and holding one image.
   *
   * The image is named $media_name. Pass other album values, such as the
   * status, in $values.
   */
  protected function createAlbumOf(Project $project, string $date, string $media_name = 'Frame', array $values = []): Album {
    return $this->createAlbum($values + [
      'title' => 'Fox farm ' . $date,
      'field_project' => $project,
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
  protected function createTerm(string $vid, string $name): Term {
    $term = Term::create(['vid' => $vid, 'name' => $name]);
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
   * Adds a media item to an album behind the one-album rule's back.
   *
   * Writes the field row straight to the database, the way media ended up in
   * several albums before the rule existed. Only the data table is written, so
   * the album must not be translated or saved again in the test.
   */
  protected function addToAlbumDirectly(Album $album, MediaInterface $media): void {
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
    $this->container->get(EntityTypeManagerInterface::class)->getStorage('node')->resetCache([$album->id()]);
  }

}
