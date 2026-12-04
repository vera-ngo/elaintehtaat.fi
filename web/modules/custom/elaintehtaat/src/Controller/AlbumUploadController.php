<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Controller;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Error;
use Drupal\elaintehtaat\Album\AlbumUploadException;
use Drupal\elaintehtaat\Album\AlbumUploadHandlers;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\image\ImageStyleInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates one media item from a file the album form uploads.
 *
 * The album form sends each file in a request of its own and hands the media
 * IDs it gets back to the media library widget. The media is created
 * published: it is shown only once a published album holds it.
 *
 * Every response is JSON of one of two shapes, so the drop zone handles them
 * all the same way:
 * - success: {mid, name, thumbnailUrl} and the type's own keys
 * - failure: {error, retryable}, with HTTP 409 when sending the same file
 *   again may succeed, 422 for any other reason the editor can be told, and
 *   500 for anything else, which is logged.
 *
 * @see \Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface
 */
final class AlbumUploadController implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  /**
   * The image style of the thumbnails in the response.
   */
  public const string THUMBNAIL_STYLE = 'media_library';

  public function __construct(
    private readonly AlbumUploadHandlers $handlers,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Checks the access of the type's handler.
   *
   * Access to create media of the type is checked by the route.
   */
  public function access(string $bundle, AccountInterface $account): AccessResultInterface {
    return $this->handlers->get($bundle)->access($account);
  }

  /**
   * Creates the media item and describes it.
   */
  public function upload(string $bundle, Request $request): JsonResponse {
    $handler = $this->handlers->get($bundle);
    try {
      $media = $handler->create($request);
    }
    catch (AlbumUploadException $e) {
      $status = $e->isRetryable() ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY;
      return $this->error($e->getReason(), $status, $e->isRetryable());
    }
    catch (\Throwable $e) {
      Error::logException($this->loggerFactory->get('elaintehtaat'), $e);
      return $this->error((string) $this->t('The file could not be uploaded because of an error on the server.'), Response::HTTP_INTERNAL_SERVER_ERROR, FALSE);
    }

    return new JsonResponse([
      'mid' => (int) $media->id(),
      'name' => (string) $media->label(),
      'thumbnailUrl' => $this->thumbnailUrl($media),
    ] + $handler->response($media));
  }

  /**
   * A JSON error response.
   */
  private function error(string $message, int $status, bool $retryable): JsonResponse {
    return new JsonResponse(['error' => $message, 'retryable' => $retryable], $status);
  }

  /**
   * The URL of a small version of the media's thumbnail, if it has one.
   */
  private function thumbnailUrl(AlbumMedia $media): ?string {
    $file = $media->getThumbnailFile();
    if ($file === NULL) {
      return NULL;
    }
    $style = $this->entityTypeManager->getStorage('image_style')->load(self::THUMBNAIL_STYLE);
    if ($style instanceof ImageStyleInterface && $style->supportsUri($file->getFileUri())) {
      return $this->fileUrlGenerator->transformRelative($style->buildUrl($file->getFileUri()));
    }

    return $this->fileUrlGenerator->generateString($file->getFileUri());
  }

}
