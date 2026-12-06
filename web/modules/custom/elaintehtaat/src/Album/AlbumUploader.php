<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates album media of the types that have an upload handler.
 *
 * The upload endpoint and the album form go through the uploader, which hands
 * each call to the handler of the media type. Who may upload is up to media
 * create access alone; a handler refuses what it cannot take by throwing an
 * AlbumUploadException. A handler registers itself by being tagged
 * elaintehtaat.album_upload_handler, and handles the media type its bundle()
 * method returns.
 *
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 * @see \Drupal\elaintehtaat\Hook\AlbumUploadHooks
 */
final class AlbumUploader {

  /**
   * The upload endpoint's route.
   */
  public const string ROUTE = 'elaintehtaat.album_upload';

  /**
   * The handlers, keyed by media type.
   *
   * @var array<string, \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface>
   */
  private array $handlers = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Adds a handler: called by the service collector for each tagged service.
   *
   * @throws \LogicException
   *   If another handler already handles the handler's media type.
   */
  public function addHandler(AlbumUploadHandlerInterface $handler): void {
    $bundle = $handler->bundle();
    if (isset($this->handlers[$bundle])) {
      throw new \LogicException(sprintf('Media type "%s" has two upload handlers: %s and %s.', $bundle, $this->handlers[$bundle]::class, $handler::class));
    }
    $this->handlers[$bundle] = $handler;
  }

  /**
   * Creates one media item of a type from the request.
   *
   * @throws \Drupal\elaintehtaat\Album\AlbumUploadException
   *   With a reason to show the editor.
   * @throws \InvalidArgumentException
   *   If uploads cannot be made of the type.
   *
   * @see \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface::create()
   */
  public function create(string $bundle, Request $request): AlbumMedia {
    return $this->handler($bundle)->create($request);
  }

  /**
   * Extra keys for the JSON response about a created media item.
   *
   * @return array<string, mixed>
   *   The keys and values to add.
   *
   * @see \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface::response()
   */
  public function response(AlbumMedia $media): array {
    return $this->handler($media->bundle())->response($media);
  }

  /**
   * The upload URLs of the media types the account may upload.
   *
   * @return array<string, string>
   *   The URLs, keyed by media type.
   */
  public function uploadUrls(AccountInterface $account): array {
    $access = $this->entityTypeManager->getAccessControlHandler('media');
    $urls = [];
    foreach (array_keys($this->handlers) as $bundle) {
      if ($access->createAccess($bundle, $account)) {
        $urls[$bundle] = Url::fromRoute(self::ROUTE, ['bundle' => $bundle])->toString();
      }
    }

    return $urls;
  }

  /**
   * The handler of a media type.
   *
   * @throws \InvalidArgumentException
   *   If uploads cannot be made of the type.
   */
  private function handler(string $bundle): AlbumUploadHandlerInterface {
    return $this->handlers[$bundle] ?? throw new \InvalidArgumentException(sprintf('Uploads cannot be made of media type "%s".', $bundle));
  }

}
