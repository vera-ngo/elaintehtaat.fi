<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\elaintehtaat\Hook\MediaTileHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the media page link added to media tiles.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class MediaTileHooksTest extends ContentModelKernelTestBase {

  /**
   * A tile links to the media page of the published album containing the item.
   */
  public function testTileLinksToMediaPage(): void {
    $media = $this->createImageMedia();
    $album = $this->createAlbum([
      'title' => 'Broiler house',
      'field_album_media' => [$media],
    ]);

    $build = $this->buildEntity($media, MediaTileHooks::VIEW_MODE);

    $this->assertSame('Broiler house', $build['album']['#title']);
    $url = $build['album']['#url'];
    $this->assertSame('elaintehtaat.media_page', $url->getRouteName());
    $this->assertSame([
      'node' => $album->id(),
      'media' => $media->id(),
    ], $url->getRouteParameters());
    $this->assertContains('node_list:album', $build['#cache']['tags']);
    $this->assertContains('node:' . $album->id(), $build['#cache']['tags']);
  }

  /**
   * Inside an album the tile links to that album without looking it up.
   */
  public function testTileInsideAlbumLinksToTheAlbumShown(): void {
    // The reference formatter checks view access on each referenced item.
    $this->setUpCurrentUser(['uid' => 1]);

    $media = $this->createImageMedia();
    $shown = $this->createAlbum([
      'title' => 'First sighting',
      'field_album_media' => [$media],
    ]);

    $tiles = $shown->get('field_album_media')->view([
      'type' => 'entity_reference_entity_view',
      'settings' => ['view_mode' => MediaTileHooks::VIEW_MODE],
    ]);
    $view_builder = $this->container->get('entity_type.manager')->getViewBuilder('media');
    $this->assertInstanceOf(EntityViewBuilder::class, $view_builder);
    $build = $view_builder->build($tiles[0]);

    $this->assertSame('First sighting', $build['album']['#title']);
    $this->assertSame([
      'node' => $shown->id(),
      'media' => $media->id(),
    ], $build['album']['#url']->getRouteParameters());
    // The album is known from the field, so no album lookup has to be cached.
    $this->assertNotContains('node_list:album', $build['#cache']['tags']);
  }

  /**
   * Items outside any published album get no link but stay invalidatable.
   */
  public function testTileWithoutAlbum(): void {
    $orphan = $this->createImageMedia();
    $drafted = $this->createImageMedia();
    $this->createAlbum([
      'title' => 'Draft',
      'status' => 0,
      'field_album_media' => [$drafted],
    ]);

    foreach ([$orphan, $drafted] as $media) {
      $build = $this->buildEntity($media, MediaTileHooks::VIEW_MODE);
      $this->assertArrayNotHasKey('album', $build);
      $this->assertContains('node_list:album', $build['#cache']['tags']);
    }
  }

  /**
   * Only tiles get the link.
   */
  public function testOtherViewModesAreUntouched(): void {
    $media = $this->createImageMedia();
    $this->createAlbum(['field_album_media' => [$media]]);

    $this->assertArrayNotHasKey('album', $this->buildEntity($media, 'default'));
  }

}
