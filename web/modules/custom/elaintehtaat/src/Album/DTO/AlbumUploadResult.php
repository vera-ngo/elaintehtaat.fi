<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album\DTO;

use Drupal\elaintehtaat\Entity\AlbumMedia;

/**
 * A media item created from an upload, and what to tell the browser about it.
 *
 * @see \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface::handle()
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 */
final readonly class AlbumUploadResult {

  /**
   * Constructs an upload result.
   *
   * @param \Drupal\elaintehtaat\Entity\AlbumMedia $media
   *   The created media item.
   * @param array<string, mixed> $data
   *   Extra keys for the JSON response about the media item.
   */
  public function __construct(
    public AlbumMedia $media,
    public array $data = [],
  ) {}

}
