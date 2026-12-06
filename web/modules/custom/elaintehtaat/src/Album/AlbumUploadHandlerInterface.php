<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\elaintehtaat\Entity\AlbumMedia;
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
   * @throws \Drupal\elaintehtaat\Album\AlbumUploadException
   *   With a reason to show the editor. No media or file is left behind,
   *   except a Bunny video created when the media was saved: deleting those
   *   is left to Bunny Stream.
   */
  public function create(Request $request): AlbumMedia;

  /**
   * Extra keys for the JSON response about a created media item.
   *
   * @return array<string, mixed>
   *   The keys and values to add.
   */
  public function response(AlbumMedia $media): array;

}
