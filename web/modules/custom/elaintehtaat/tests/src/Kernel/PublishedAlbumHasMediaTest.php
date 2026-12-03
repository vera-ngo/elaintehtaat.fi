<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\elaintehtaat\Album\OneAlbumPerMedia;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Plugin\Validation\Constraint\PublishedAlbumHasMediaConstraint;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that only an album holding media can be published.
 *
 * @see \Drupal\elaintehtaat\Plugin\Validation\Constraint\PublishedAlbumHasMediaConstraint
 * @see \Drupal\elaintehtaat\Hook\PublishedAlbumHooks
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class PublishedAlbumHasMediaTest extends ContentModelKernelTestBase {

  /**
   * An unpublished album may be empty.
   */
  public function testEmptyDraftIsValid(): void {
    $this->assertFalse($this->isRefused($this->newAlbum(FALSE, [])));
  }

  /**
   * A published album must hold media.
   */
  public function testEmptyPublishedAlbumFailsValidation(): void {
    $this->assertTrue($this->isRefused($this->newAlbum(TRUE, [])));
  }

  /**
   * A published album with media is valid.
   */
  public function testPublishedAlbumWithMediaIsValid(): void {
    $album = $this->newAlbum(TRUE, [$this->createImageMedia()]);

    $this->assertFalse($this->isRefused($album));
  }

  /**
   * A saved draft cannot be published while it is empty, but can once filled.
   */
  public function testPublishingSavedDraft(): void {
    $album = $this->newAlbum(FALSE, []);
    $album->save();

    $album->setPublished();
    $this->assertTrue($this->isRefused($album));

    $album->set(OneAlbumPerMedia::FIELD, [$this->createImageMedia()]);
    $this->assertFalse($this->isRefused($album));
  }

  /**
   * Removing the last media from a published album requires unpublishing it.
   */
  public function testEmptyingPublishedAlbum(): void {
    $album = $this->createAlbum(['field_album_media' => [$this->createImageMedia()]]);

    $album->set(OneAlbumPerMedia::FIELD, []);
    $this->assertTrue($this->isRefused($album));

    $album->setUnpublished();
    $this->assertFalse($this->isRefused($album));
  }

  /**
   * Builds an unsaved album.
   *
   * @param bool $published
   *   Whether the album is published.
   * @param list<\Drupal\media\MediaInterface> $media
   *   The media items of the album.
   */
  private function newAlbum(bool $published, array $media): Album {
    return Album::create([
      'type' => Album::BUNDLE,
      'title' => 'Fox farm',
      'status' => $published,
      OneAlbumPerMedia::FIELD => $media,
    ]);
  }

  /**
   * Whether validation refuses the album for having no media.
   */
  private function isRefused(Album $album): bool {
    foreach ($album->validate()->getByField(OneAlbumPerMedia::FIELD) as $violation) {
      if ($violation->getConstraint() instanceof PublishedAlbumHasMediaConstraint) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
