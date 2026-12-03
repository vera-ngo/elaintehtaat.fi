<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\elaintehtaat\Album\OneAlbumPerMedia;
use Drupal\elaintehtaat\Entity\Album;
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
   * The message of the violation.
   */
  private const string MESSAGE = 'An album needs at least one media item before it can be published. Add media, or save the album unpublished.';

  /**
   * An unpublished album may be empty.
   */
  public function testEmptyDraftIsValid(): void {
    $this->assertSame([], $this->messages($this->newAlbum(FALSE, [])));
  }

  /**
   * A published album must hold media.
   */
  public function testEmptyPublishedAlbumFailsValidation(): void {
    $this->assertSame([self::MESSAGE], $this->messages($this->newAlbum(TRUE, [])));
  }

  /**
   * A published album with media is valid.
   */
  public function testPublishedAlbumWithMediaIsValid(): void {
    $album = $this->newAlbum(TRUE, [$this->createImageMedia()]);

    $this->assertSame([], $this->messages($album));
  }

  /**
   * A saved draft cannot be published while it is empty, but can once filled.
   */
  public function testPublishingSavedDraft(): void {
    $album = $this->newAlbum(FALSE, []);
    $album->save();

    $album->setPublished();
    $this->assertSame([self::MESSAGE], $this->messages($album));

    $album->set(OneAlbumPerMedia::FIELD, [$this->createImageMedia()]);
    $this->assertSame([], $this->messages($album));
  }

  /**
   * Removing the last media from a published album requires unpublishing it.
   */
  public function testEmptyingPublishedAlbum(): void {
    $album = $this->createAlbum(['field_album_media' => [$this->createImageMedia()]]);

    $album->set(OneAlbumPerMedia::FIELD, []);
    $this->assertSame([self::MESSAGE], $this->messages($album));

    $album->setUnpublished();
    $this->assertSame([], $this->messages($album));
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
   * The violation messages on the album media field, without markup.
   *
   * @return list<string>
   *   The messages.
   */
  private function messages(Album $album): array {
    $messages = [];
    foreach ($album->validate()->getByField(OneAlbumPerMedia::FIELD) as $violation) {
      $messages[] = strip_tags((string) $violation->getMessage());
    }

    return $messages;
  }

}
