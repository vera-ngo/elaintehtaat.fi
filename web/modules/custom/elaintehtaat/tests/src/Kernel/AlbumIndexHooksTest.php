<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\media\MediaInterface;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that editing an album marks its media for re-indexing.
 *
 * @see \Drupal\elaintehtaat\Hook\AlbumIndexHooks
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumIndexHooksTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['search_api_db'];

  /**
   * The index that holds album data.
   */
  private IndexInterface $index;

  /**
   * An index over the same media that does not hold album data.
   */
  private IndexInterface $plainIndex;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('search_api_task');
    $this->installSchema('search_api', ['search_api_item']);
    // The datasource reads tracking_page_size off it when it tracks items.
    $this->installConfig(['search_api']);

    // An index with no enabled server disables itself on save.
    Server::create([
      'id' => 'test_server',
      'name' => 'Test server',
      'status' => TRUE,
      'backend' => 'search_api_db',
      'backend_config' => ['database' => 'default:default'],
    ])->save();

    $fields = ['album_species' => ['property_path' => 'album:field_species', 'type' => 'integer']];
    $values = [
      'server' => 'test_server',
      // The test asserts what the hooks track, not what reaches the server.
      'options' => ['index_directly' => FALSE],
    ];
    $this->index = $this->createMediaIndex('album_media', $fields, values: $values);
    $this->plainIndex = $this->createMediaIndex('plain_media', $fields, [], $values);
  }

  /**
   * Creating an album marks the items it holds as changed.
   */
  public function testInsertMarksTheAlbumsMedia(): void {
    $media = $this->createImageMedia();
    // Tracked too, so the assertion shows it is left alone.
    $this->createImageMedia('Other');
    $this->indexEverything();

    $this->createAlbum(['field_album_media' => [$media]]);

    $this->assertChanged($media);
  }

  /**
   * Editing an album marks its items, including the ones taken out of it.
   */
  public function testUpdateMarksAddedAndRemovedMedia(): void {
    $kept = $this->createImageMedia('Kept');
    $removed = $this->createImageMedia('Removed');
    $added = $this->createImageMedia('Added');
    $album = $this->createAlbum(['field_album_media' => [$kept, $removed]]);
    $this->indexEverything();

    $album->set('field_album_media', [$kept, $added]);
    $album->save();

    $this->assertChanged($kept, $removed, $added);
  }

  /**
   * Deleting an album marks every item it held.
   */
  public function testDeleteMarksTheAlbumsMedia(): void {
    $media = $this->createImageMedia();
    // Tracked too, so the assertion shows it is left alone.
    $this->createImageMedia('Other');
    $album = $this->createAlbum(['field_album_media' => [$media]]);
    $this->indexEverything();

    $album->delete();

    $this->assertChanged($media);
  }

  /**
   * An index without the processor is left alone.
   */
  public function testIndexWithoutTheProcessorIsLeftAlone(): void {
    $media = $this->createImageMedia();
    $this->indexEverything();

    $this->createAlbum(['field_album_media' => [$media]]);

    $this->assertSame(0, $this->plainIndex->getTrackerInstance()->getRemainingItemsCount());
  }

  /**
   * Asserts that exactly the given items of the album index await re-indexing.
   */
  private function assertChanged(MediaInterface ...$changed): void {
    $this->assertEqualsCanonicalizing(
      array_map(static fn (MediaInterface $media): string => 'entity:media/' . $media->id() . ':en', $changed),
      $this->index->getTrackerInstance()->getRemainingItems(),
    );
  }

  /**
   * Marks every tracked item of both indexes as indexed.
   */
  private function indexEverything(): void {
    foreach ([$this->index, $this->plainIndex] as $index) {
      $tracker = $index->getTrackerInstance();
      $remaining = $tracker->getRemainingItems();
      if ($remaining) {
        $tracker->trackItemsIndexed($remaining);
      }
    }
  }

}
