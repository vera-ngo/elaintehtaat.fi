<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\elaintehtaat\Album\DTO\AlbumUploadResult;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates media of one type from a file the album form uploads.
 *
 * @see \Drupal\elaintehtaat\Album\AlbumUploader
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 */
interface AlbumUploadHandlerInterface {

  // PHP_CodeSniffer 3 thinks interfaces cannot have properties. Remove the
  // ignore below once on PHP_CodeSniffer 4, which dropped the warning:
  // https://github.com/PHPCSStandards/PHP_CodeSniffer/pull/991
  /**
   * The media type the handler creates.
   */
  public string $bundle {get;} // phpcs:ignore Internal.ParseError.InterfaceHasMemberVar

  /**
   * Creates one media item from the request.
   *
   * @return \Drupal\elaintehtaat\Album\DTO\AlbumUploadResult
   *   The media item, with any extra keys for the JSON response about it.
   *
   * @throws \Drupal\elaintehtaat\Album\AlbumUploadException
   *   With a reason to show the editor. No media or file is left behind.
   */
  public function handle(Request $request): AlbumUploadResult;

}
