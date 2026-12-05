<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Render\BubbleableMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tokens and the route entity the meta tags are built from.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class MetatagHooksTest extends ContentModelKernelTestBase {

  /**
   * An album is represented by its first published media item.
   */
  public function testAlbumCover(): void {
    $album = $this->createAlbum([
      'field_album_media' => [
        $this->createImageMedia('Hidden', ['status' => 0]),
        $this->createImageMedia('First'),
        $this->createImageMedia('Second'),
      ],
    ]);

    $this->assertSame('First / First', $this->replace('[node:cover] / [node:cover:name]', ['node' => $album]));
  }

  /**
   * A collection is represented by the cover of its newest album that has one.
   */
  public function testCollectionCover(): void {
    $collection = $this->createCollection();
    $this->createAlbumOf($collection, '2021-01-01', 'Oldest');
    $this->createAlbumOf($collection, '2022-01-01', 'Older');
    $this->createAlbum(['field_collection' => $collection, 'field_date' => '2023-01-01']);

    $metadata = new BubbleableMetadata();
    $this->assertSame('Older', $this->replace('[node:cover:name]', ['node' => $collection], $metadata));
    $this->assertContains('node_list:album', $metadata->getCacheTags());
  }

  /**
   * Nodes that are neither albums nor collections have no cover.
   */
  public function testNoCover(): void {
    $page = $this->createNode(['type' => 'other']);

    $this->assertSame('', $this->replace('[node:cover:name]', ['node' => $page]));
  }

  /**
   * A media page knows its album, and hands Metatag its media item.
   */
  public function testMediaPage(): void {
    $media = $this->createImageMedia('Frame');
    $album = $this->createAlbum(['title' => 'Fox farm', 'field_album_media' => [$media]]);
    // An album that does not hold the item must not be picked.
    $this->createAlbum(['title' => 'Other farm', 'field_album_media' => [$this->createImageMedia('Other')]]);

    $this->visit('/node/' . $album->id() . '/media/' . $media->id());

    $metadata = new BubbleableMetadata();
    $this->assertSame('Fox farm', $this->replace('[current-page:album:title]', [], $metadata));
    $this->assertContains('route', $metadata->getCacheContexts());

    $route_match = $this->container->get('current_route_match');
    $entities = $this->container->get('module_handler')->invokeAll('metatag_route_entity', [$route_match]);
    $this->assertCount(1, $entities);
    $this->assertSame($media->id(), reset($entities)->id());
  }

  /**
   * Replaces tokens, clearing the ones that have no value.
   */
  private function replace(string $text, array $data = [], ?BubbleableMetadata $metadata = NULL): string {
    return (string) $this->container->get('token')->replace($text, $data, ['clear' => TRUE], $metadata ?? new BubbleableMetadata());
  }

}
