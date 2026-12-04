<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\elaintehtaat\Album\AlbumUploads;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests creating the media of files uploaded to an album.
 *
 * @see \Drupal\elaintehtaat\Album\AlbumUploads
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumUploadsTest extends ContentModelKernelTestBase {

  /**
   * The permissions of a content editor that matter here.
   *
   * Without "administer media", which lets the media reference selection
   * accept unpublished media.
   */
  private const array EDITOR_PERMISSIONS = [
    'access content',
    'view media',
    'create image media',
    'create album content',
    'edit any album content',
  ];

  /**
   * An image upload becomes published media with only its file and a name.
   */
  public function testCreateImage(): void {
    $editor = $this->setUpCurrentUser(permissions: self::EDITOR_PERMISSIONS);
    $file = $this->uploadedFile();

    $media = $this->uploads()->createImage($file, 'DSC_0042.jpg');

    $this->assertFalse($media->isNew());
    $this->assertTrue($media->isPublished());
    $this->assertSame('DSC_0042', $media->label());
    $this->assertSame($editor->id(), $media->getOwnerId());
    $this->assertSame('en', $media->language()->getId());
    $this->assertSame($file->id(), $media->getSourceFile()?->id());
    $this->assertSame('', $media->getSourceItem()?->get('alt')->getValue());
    $this->assertNull($media->getCaption());
    $this->assertSame('', $media->getAuthor());
    $this->assertNull($media->getLicence());
    $this->assertTrue($media->get('field_date')->isEmpty());

    $file = File::load($file->id());
    $this->assertInstanceOf(FileInterface::class, $file);
    $this->assertTrue($file->isPermanent());
  }

  /**
   * The media name is the file name without its extension.
   */
  #[DataProvider('providerFileNames')]
  public function testNameFromFileName(string $file_name, string $name): void {
    $this->assertSame($name, AlbumUploads::nameFromFileName($file_name));
  }

  /**
   * File names and the media names they give.
   */
  public static function providerFileNames(): array {
    return [
      'extension dropped' => ['DSC_0042.jpg', 'DSC_0042'],
      'only the last extension' => ['archive.tar.gz', 'archive.tar'],
      'nothing but an extension' => ['.jpg', '.jpg'],
      'no extension' => ['README', 'README'],
      'too long' => [str_repeat('ä', 300) . '.jpg', str_repeat('ä', AlbumUploads::NAME_LENGTH)],
    ];
  }

  /**
   * An editor can save an album holding fresh uploads.
   *
   * The media reference selection accepts only published media from users
   * without "administer media", so this would fail if uploads were drafts.
   */
  public function testAlbumWithUploadsValidatesForEditors(): void {
    $this->setUpCurrentUser(permissions: self::EDITOR_PERMISSIONS);

    $first = $this->uploads()->createImage($this->uploadedFile(), 'first.jpg');
    $album = $this->newAlbum(['status' => 0, 'field_album_media' => [$first]]);
    $this->assertCount(0, $album->validate(), 'A new album holding an upload validates.');
    $album->save();

    $second = $this->uploads()->createImage($this->uploadedFile(), 'second.jpg');
    $album->get('field_album_media')->appendItem($second);
    $album->setPublished();
    $this->assertCount(0, $album->validate(), 'An album given another upload validates.');
    $album->save();

    $this->assertSame([$first->id(), $second->id()], array_map(
      static fn (MediaInterface $media) => $media->id(),
      $album->getMedia(),
    ));
  }

  /**
   * The service under test.
   */
  private function uploads(): AlbumUploads {
    return $this->container->get(AlbumUploads::class);
  }

  /**
   * A temporary file, as the upload handler leaves it.
   *
   * Owned by the current user: a temporary file can be referenced only by its
   * owner.
   */
  private function uploadedFile(): FileInterface {
    $uri = 'public://upload-' . $this->randomMachineName() . '.png';
    $this->assertNotFalse(copy($this->root . '/core/tests/fixtures/files/image-test.png', $uri));
    $file = File::create(['uri' => $uri, 'status' => 0, 'uid' => $this->container->get('current_user')->id()]);
    $file->save();

    return $file;
  }

}
