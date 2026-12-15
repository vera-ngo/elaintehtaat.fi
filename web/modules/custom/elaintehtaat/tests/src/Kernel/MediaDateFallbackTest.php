<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\elaintehtaat\Plugin\search_api\processor\AlbumData;
use Drupal\media\MediaInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Utility\Utility;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the date media is indexed with: its own, else its album's.
 *
 * The browse page's year facet and date sort read this field. Bulk uploaded
 * media has no date of its own until an editor fills one in, and would
 * otherwise be left out of every year.
 *
 * The field is read from the media index in config/sync, so the test covers
 * the configuration that is deployed. It is an aggregated field of type
 * "last" over the album's date and the item's own: search_api's config schema
 * sorts the aggregated properties by name on save, which puts
 * "album:field_date" before "field_date", so the item's own date is the last
 * one whenever it has one. "first" would let the album's date win.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class MediaDateFallbackTest extends ContentModelKernelTestBase {

  /**
   * The ID of the index field holding the date.
   */
  private const string FIELD = 'date';

  /**
   * The index the items are built for.
   */
  private IndexInterface $index;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Saving an index queues a tracking task.
    $this->installEntitySchema('search_api_task');

    $config = Yaml::decode((string) file_get_contents($this->root . '/../config/sync/search_api.index.media.yml'));
    $this->index = $this->createMediaIndex(
      'test_media',
      // Aggregated fields belong to no datasource: keep the helper from
      // adding one.
      [self::FIELD => $config['field_settings'][self::FIELD] + ['datasource_id' => NULL]],
      [AlbumData::PLUGIN_ID => [], 'aggregated_field' => []],
    );
  }

  /**
   * An item's own date wins over its album's.
   */
  public function testOwnDateIsIndexed(): void {
    $media = $this->createImageMedia(values: ['field_date' => '2024-03-07']);
    $this->createAlbum(['field_album_media' => [$media], 'field_date' => '2026-12-07']);

    $this->assertSame(['2024-03-07'], $this->indexedDates($media));
  }

  /**
   * An item without a date of its own gets its album's date.
   */
  public function testAlbumDateIsTheFallback(): void {
    $media = $this->createImageMedia();
    $this->createAlbum(['field_album_media' => [$media], 'field_date' => '2026-12-07']);

    $this->assertSame(['2026-12-07'], $this->indexedDates($media));
  }

  /**
   * An item without a date in an album without one gets no date.
   */
  public function testNoDateAnywhereGivesNone(): void {
    $media = $this->createImageMedia();
    $this->createAlbum(['field_album_media' => [$media]]);

    $this->assertSame([], $this->indexedDates($media));
  }

  /**
   * The dates an item is indexed with, as Y-m-d in UTC.
   *
   * @return list<string>
   *   The dates.
   */
  private function indexedDates(MediaInterface $media): array {
    $id = Utility::createCombinedId('entity:media', $media->id() . ':en');
    $item = $this->container->get('search_api.fields_helper')
      ->createItemFromObject($this->index, $media->getTypedData(), $id);
    $item->setLanguage('en');

    return array_map(
      static fn (int|string $timestamp): string => gmdate('Y-m-d', (int) $timestamp),
      $item->getField(self::FIELD)->getValues(),
    );
  }

}
