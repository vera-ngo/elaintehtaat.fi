<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel\Support;

use Drupal\Core\File\FileExists;
use Drupal\file\Upload\FileUploadHandler;
use Drupal\file\Upload\UploadedFileInterface;

/**
 * Core's file upload handler, able to move files a test made.
 *
 * Core moves form uploads with move_uploaded_file(), which refuses any file
 * that did not come in with an HTTP request. Everything else is core's.
 */
final class TestFileUploadHandler extends FileUploadHandler {

  /**
   * {@inheritdoc}
   */
  protected function moveUploadedFile(UploadedFileInterface $uploadedFile, string $uri): bool {
    return (bool) $this->fileSystem->move($uploadedFile->getRealPath(), $uri, FileExists::Error);
  }

}
