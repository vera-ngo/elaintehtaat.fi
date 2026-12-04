<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\bunny_stream\BunnyStreamSourceInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Entity\Video;
use Drupal\file\FileInterface;
use Drupal\media\MediaTypeInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Creates the media items of files uploaded to an album.
 *
 * The media is created published with only its file and a name: the editor
 * fills in the alt text, caption, author and date afterwards. Visitors see it
 * only once a published album holds it.
 *
 * @see \Drupal\elaintehtaat\Plugin\search_api\processor\AlbumData::alterIndexedItems()
 */
final class AlbumUploads {

  /**
   * The longest media name the name field takes.
   */
  public const int NAME_LENGTH = 255;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * Creates one published image media item from an uploaded file.
   *
   * @param \Drupal\file\FileInterface $file
   *   The uploaded file, saved and temporary. The media save makes it
   *   permanent.
   * @param string $file_name
   *   The file name as the browser sent it, which names the media. The file
   *   itself may have been renamed to keep it apart from another of the name.
   *
   * @throws \Drupal\elaintehtaat\Album\AlbumUploadException
   *   If the media does not validate. The file is deleted then.
   */
  public function createImage(FileInterface $file, string $file_name): Image {
    $media = $this->newMedia(Image::BUNDLE, $file_name, [
      'target_id' => $file->id(),
      // Written by the editor afterwards; the media form requires it then.
      'alt' => '',
    ]);
    if (!$media instanceof Image) {
      throw new \LogicException('Image media does not have the Image bundle class.');
    }

    $violations = $media->validate();
    if ($violations->count() > 0) {
      $file->delete();
      throw new AlbumUploadException($this->messages($violations));
    }
    $media->save();

    return $media;
  }

  /**
   * Creates one published video media item whose Bunny video awaits its file.
   *
   * Saving the media creates the video in Bunny Stream, titled with the media
   * name. The browser then sends the file straight to Bunny.
   *
   * @param string $file_name
   *   The file name as the browser sent it, which names the media.
   *
   * @throws \Drupal\elaintehtaat\Album\AlbumUploadException
   *   If the media does not validate.
   * @throws \Drupal\Core\Entity\EntityStorageException
   *   If Bunny Stream refused to create the video. No media is saved then.
   */
  public function createVideo(string $file_name): Video {
    $media = $this->newMedia(Video::BUNDLE, $file_name, BunnyStreamSourceInterface::PENDING_UPLOAD);
    if (!$media instanceof Video) {
      throw new \LogicException('Video media does not have the Video bundle class.');
    }

    $violations = $media->validate();
    if ($violations->count() > 0) {
      throw new AlbumUploadException($this->messages($violations));
    }
    $media->save();

    return $media;
  }

  /**
   * The source field of a media type, which holds the uploaded file.
   */
  public function sourceFieldDefinition(string $bundle): FieldDefinitionInterface {
    $type = $this->entityTypeManager->getStorage('media_type')->load($bundle);
    if (!$type instanceof MediaTypeInterface) {
      throw new \LogicException(sprintf('There is no media type "%s".', $bundle));
    }
    $definition = $type->getSource()->getSourceFieldDefinition($type);
    if ($definition === NULL) {
      throw new \LogicException(sprintf('The media type "%s" has no source field.', $bundle));
    }

    return $definition;
  }

  /**
   * The media name for a file name: the name without its extension.
   *
   * "DSC_0042.jpg" gives "DSC_0042". A name that is nothing but an extension,
   * such as ".jpg", is kept whole rather than left empty.
   */
  public static function nameFromFileName(string $file_name): string {
    $name = pathinfo($file_name, PATHINFO_FILENAME);
    if ($name === '') {
      $name = $file_name;
    }

    return mb_substr($name, 0, self::NAME_LENGTH);
  }

  /**
   * Builds an unsaved, published media item owned by the current user.
   *
   * The language is left to its default, the site's default language, which
   * is also what albums get: the media library modal does the same.
   */
  private function newMedia(string $bundle, string $file_name, mixed $source_value): AlbumMedia {
    $media = $this->entityTypeManager->getStorage('media')->create([
      'bundle' => $bundle,
      'name' => self::nameFromFileName($file_name),
      'uid' => $this->currentUser->id(),
      'status' => 1,
      $this->sourceFieldDefinition($bundle)->getName() => $source_value,
    ]);
    if (!$media instanceof AlbumMedia) {
      throw new \LogicException(sprintf('Media of type "%s" is not album media.', $bundle));
    }

    return $media;
  }

  /**
   * The messages of validation violations, as one text for the editor.
   */
  private function messages(ConstraintViolationListInterface $violations): string {
    $messages = [];
    foreach ($violations as $violation) {
      $messages[] = strip_tags((string) $violation->getMessage());
    }

    return implode(' ', array_unique($messages));
  }

}
