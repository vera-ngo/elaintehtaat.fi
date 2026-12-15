<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\MediaInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Utility\Utility;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the album data the processor adds to indexed media items.
 *
 * @see \Drupal\elaintehtaat\Plugin\search_api\processor\AlbumData
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumDataProcessorTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language'];

  /**
   * The index the items are built for.
   */
  private IndexInterface $index;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['language']);
    // Saving an index queues a tracking task.
    $this->installEntitySchema('search_api_task');
    ConfigurableLanguage::createFromLangcode('fi')->save();

    $this->index = $this->createMediaIndex('test_media', [
      'album_entity' => ['property_path' => 'album', 'type' => 'string'],
      'album_species' => ['property_path' => 'album:field_species', 'type' => 'integer'],
      'album_title' => ['property_path' => 'album:title', 'type' => 'text'],
      'media_type' => ['property_path' => 'bundle', 'type' => 'string'],
    ]);
  }

  /**
   * An item is indexed with the values of the album holding it.
   */
  public function testValuesOfTheAlbumAreIndexed(): void {
    $pig = $this->createTerm(self::SPECIES_VOCABULARY, 'Pig');
    $fox = $this->createTerm(self::SPECIES_VOCABULARY, 'Fox');

    $media = $this->createImageMedia();
    $album = $this->createAlbum([
      'title' => 'Pig farm',
      'field_album_media' => [$media],
      'field_species' => [$pig, $fox],
    ]);

    $item = $this->itemFor($media);

    $this->assertEqualsCanonicalizing(
      [(int) $pig->id(), (int) $fox->id()],
      $item->getField('album_species')->getValues(),
    );
    $this->assertSame(['Pig farm'], $this->strings($item, 'album_title'));
    // A field on the album itself gets the album entity.
    $this->assertSame(
      [$album->id()],
      array_map(static fn (EntityInterface $entity) => $entity->id(), $item->getField('album_entity')->getValues()),
    );
  }

  /**
   * A video is indexed like an image, with its type to filter on.
   */
  public function testVideoIsIndexedWithItsAlbumAndType(): void {
    $video = $this->createVideoMedia();
    $image = $this->createImageMedia();
    $this->createAlbum(['title' => 'Pig farm', 'field_album_media' => [$video, $image]]);

    $item = $this->itemFor($video);
    $this->assertSame(['Pig farm'], $this->strings($item, 'album_title'));
    $this->assertSame(['video'], $item->getField('media_type')->getValues());
    $this->assertSame(['image'], $this->itemFor($image)->getField('media_type')->getValues());
  }

  /**
   * Items in no published album get no album values.
   */
  public function testNoPublishedAlbumGivesNoValues(): void {
    $drafted = $this->createImageMedia();
    $this->createAlbum([
      'title' => 'Draft',
      'status' => 0,
      'field_album_media' => [$drafted],
      'field_species' => [$this->createTerm(self::SPECIES_VOCABULARY, 'Pig')],
    ]);
    $orphan = $this->createImageMedia('Orphan');

    foreach ([$drafted, $orphan] as $media) {
      $item = $this->itemFor($media);
      $this->assertSame([], $item->getField('album_species')->getValues());
      $this->assertSame([], $item->getField('album_title')->getValues());
      $this->assertSame([], $item->getField('album_entity')->getValues());
    }
  }

  /**
   * Each language is indexed with the album as it reads in that language.
   */
  public function testAlbumIsReadInTheLanguageOfTheItem(): void {
    $media = $this->createImageMedia();
    $album = $this->createAlbum(['title' => 'Pig farm', 'field_album_media' => [$media]]);
    $album->addTranslation('fi', ['title' => 'Lihasikala'])->save();

    $this->assertSame(['Pig farm'], $this->strings($this->itemFor($media, 'en'), 'album_title'));
    $this->assertSame(['Lihasikala'], $this->strings($this->itemFor($media, 'fi'), 'album_title'));
  }

  /**
   * Builds an index item for a media entity.
   *
   * Reading the fields of a fresh item is what runs the processor over it, so
   * nothing has to call addFieldValues() here.
   *
   * @see \Drupal\search_api\Item\Item::getFields()
   */
  private function itemFor(MediaInterface $media, string $langcode = 'en'): ItemInterface {
    $id = Utility::createCombinedId('entity:media', $media->id() . ':' . $langcode);
    $item = $this->container->get('search_api.fields_helper')
      ->createItemFromObject($this->index, $media->getTypedData(), $id);
    // The language of the item decides which album translation is read.
    $item->setLanguage($langcode);
    $item->getFields();

    return $item;
  }

  /**
   * The values of a text field of an item, as strings.
   *
   * @return list<string>
   *   The values.
   */
  private function strings(ItemInterface $item, string $field_id): array {
    return array_map('strval', $item->getField($field_id)->getValues());
  }

}
