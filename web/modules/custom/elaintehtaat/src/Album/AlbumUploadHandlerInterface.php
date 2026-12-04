<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates media of one type from a file the album form uploads.
 *
 * The upload endpoint does what all types share, such as access to create the
 * media and the JSON response, and hands the rest to the handler of the type.
 *
 * @see \Drupal\elaintehtaat\Album\AlbumUploadHandlers
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 */
interface AlbumUploadHandlerInterface {

  /**
   * Type-specific access, on top of access to create media of the type.
   */
  public function access(AccountInterface $account): AccessResultInterface;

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
