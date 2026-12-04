<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\TypedData\FieldItemDataDefinition;
use Drupal\Core\File\Exception\FileExistsException;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Lock\LockAcquiringException;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\file\Plugin\Field\FieldType\FileItem;
use Drupal\file\Upload\FileUploadHandlerInterface;
use Drupal\file\Upload\FileUploadResult;
use Drupal\file\Upload\FormUploadedFile;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates image media from an image file posted as "file".
 *
 * The file is checked and stored the way the image field itself would: with
 * the field's allowed extensions, size limit and directory, and as an image.
 */
final class ImageUploadHandler implements AlbumUploadHandlerInterface {

  use StringTranslationTrait;

  /**
   * The name of the request's file part.
   */
  public const string FILE = 'file';

  public function __construct(
    private readonly AlbumUploads $uploads,
    private readonly FileUploadHandlerInterface $fileUploadHandler,
    private readonly FileSystemInterface $fileSystem,
    private readonly TypedDataManagerInterface $typedDataManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function access(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowed();
  }

  /**
   * {@inheritdoc}
   */
  public function create(Request $request): AlbumMedia {
    $upload = $request->files->get(self::FILE);
    if (!$upload instanceof UploadedFile) {
      // PHP drops the whole body of a request over post_max_size.
      throw new AlbumUploadException(new TranslatableMarkup('No file was received. It may be larger than the server accepts.'));
    }

    $item = $this->sourceItem();
    $destination = $item->getUploadLocation();
    if (!$this->fileSystem->prepareDirectory($destination, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
      throw new \RuntimeException(sprintf('The upload directory %s could not be created.', $destination));
    }

    try {
      // Rename, not the handler's default Replace: camera file names repeat,
      // and replacing would overwrite the file of another media item.
      $result = $this->fileUploadHandler->handleFileUpload(new FormUploadedFile($upload), $this->validators($item), $destination, FileExists::Rename);
    }
    catch (LockAcquiringException | FileExistsException $e) {
      // Another upload of the same name took the renamed destination first.
      // By the time the file is sent again, that one exists, and this one
      // gets the next free name.
      throw new AlbumUploadException(new TranslatableMarkup('Another file of the same name was being saved at the same time.'), TRUE, $e);
    }

    if ($result->hasViolations()) {
      $this->discard($result);
      throw new AlbumUploadException($this->violationMessages($result));
    }

    return $this->uploads->createImage($result->getFile(), $upload->getClientOriginalName());
  }

  /**
   * {@inheritdoc}
   */
  public function response(AlbumMedia $media): array {
    return [];
  }

  /**
   * An empty item of the image field, to read its upload settings off.
   */
  private function sourceItem(): FileItem {
    $definition = $this->uploads->sourceFieldDefinition(Image::BUNDLE);
    $item = $this->typedDataManager->create(FieldItemDataDefinition::create($definition));
    if (!$item instanceof FileItem) {
      throw new \LogicException('The image media source field is not a file field.');
    }

    return $item;
  }

  /**
   * The upload validators of the image field, as its widget adds them.
   *
   * @return array<string, array<string, mixed>>
   *   The validators, keyed by plugin ID.
   *
   * @see \Drupal\image\Plugin\Field\FieldWidget\ImageWidget::formElement()
   */
  private function validators(FileItem $item): array {
    $validators = $item->getUploadValidators();
    $validators['FileIsImage'] = [];
    $settings = $item->getFieldDefinition()->getSettings();
    if (!empty($settings['max_resolution']) || !empty($settings['min_resolution'])) {
      $validators['FileImageDimensions'] = [
        'maxDimensions' => $settings['max_resolution'] ?? 0,
        'minDimensions' => $settings['min_resolution'] ?? 0,
      ];
    }

    return $validators;
  }

  /**
   * Removes a file the upload handler moved in place but did not save.
   */
  private function discard(FileUploadResult $result): void {
    try {
      $file = $result->getFile();
    }
    catch (\TypeError) {
      // Rejected before a file entity was built: nothing was moved.
      return;
    }
    if ($file->isNew() && file_exists($file->getFileUri())) {
      $this->fileSystem->delete($file->getFileUri());
    }
  }

  /**
   * The violations of a failed upload, as one text for the editor.
   */
  private function violationMessages(FileUploadResult $result): string {
    $messages = [];
    foreach ($result->getViolations() as $violation) {
      $messages[] = strip_tags((string) $violation->getMessage());
    }

    return $messages === [] ? (string) $this->t('The file could not be uploaded.') : implode(' ', array_unique($messages));
  }

}
