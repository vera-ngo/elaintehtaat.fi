<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Entity\Video;

/**
 * The upload handlers of the media types an album takes uploads of.
 *
 * Tells the upload endpoint which handler a type has, and the album form which
 * types the user may upload, so the two agree. Two types do not need tagged
 * services; collect them as services if a third comes.
 *
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 * @see \Drupal\elaintehtaat\Hook\AlbumUploadHooks
 */
final readonly class AlbumUploadHandlers {

  /**
   * The upload endpoint's route.
   */
  public const string ROUTE = 'elaintehtaat.album_upload';

  /**
   * The media types uploads can be made of.
   */
  public const array BUNDLES = [Image::BUNDLE, Video::BUNDLE];

  /**
   * Constructs the set of upload handlers.
   *
   * @param \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface $image
   *   The handler of images: the ImageUploadHandler service.
   * @param \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface $video
   *   The handler of videos: the VideoUploadHandler service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private AlbumUploadHandlerInterface $image,
    private AlbumUploadHandlerInterface $video,
    private EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * The handler of a media type.
   *
   * @throws \InvalidArgumentException
   *   If uploads cannot be made of the type.
   */
  public function get(string $bundle): AlbumUploadHandlerInterface {
    return match ($bundle) {
      Image::BUNDLE => $this->image,
      Video::BUNDLE => $this->video,
      default => throw new \InvalidArgumentException(sprintf('Uploads cannot be made of media type "%s".', $bundle)),
    };
  }

  /**
   * Whether the account may upload media of a type.
   *
   * The same checks as the upload route's: create access to the media type,
   * then whatever the type's handler requires.
   */
  public function access(string $bundle, AccountInterface $account): AccessResultInterface {
    return $this->entityTypeManager->getAccessControlHandler('media')
      ->createAccess($bundle, $account, [], TRUE)
      ->andIf($this->get($bundle)->access($account));
  }

  /**
   * The upload URLs of the media types the account may upload.
   *
   * @return array<string, string>
   *   The URLs, keyed by media type.
   */
  public function uploadUrls(AccountInterface $account): array {
    $urls = [];
    foreach (self::BUNDLES as $bundle) {
      if ($this->access($bundle, $account)->isAllowed()) {
        $urls[$bundle] = Url::fromRoute(self::ROUTE, ['bundle' => $bundle])->toString();
      }
    }

    return $urls;
  }

}
