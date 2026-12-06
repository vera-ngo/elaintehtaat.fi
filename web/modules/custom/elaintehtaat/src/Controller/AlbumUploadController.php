<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Error;
use Drupal\elaintehtaat\Album\AlbumUploadException;
use Drupal\elaintehtaat\Album\AlbumUploader;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\image\ImageStyleInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates media item from a file the album form uploads.
 *
 * The media is created published.
 *
 * Every response is JSON of one of two shapes:
 * - success: {mid, name, thumbnailUrl} and the type's own keys
 * - failure: {error, retryable}, with HTTP 409 when sending the same file
 *   again may succeed, 422 for any other reason the editor can be told, and
 *   500 for anything else.
 *
 * @see \Drupal\elaintehtaat\Album\AlbumUploader
 */
final class AlbumUploadController implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  /**
   * The image style of the thumbnails in the response.
   */
  public const string THUMBNAIL_STYLE = 'media_library';

  public function __construct(
    private readonly AlbumUploader $uploader,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Creates the media item and describes it.
   */
  public function upload(string $bundle, Request $request): JsonResponse {
    try {
      $result = $this->uploader->handle($bundle, $request);
    }
    catch (AlbumUploadException $e) {
      $status = $e->isRetryable() ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY;
      return $this->error($e->getReason(), $status, $e->isRetryable());
    }
    catch (\Throwable $e) {
      Error::logException($this->loggerFactory->get('elaintehtaat'), $e);
      return $this->error((string) $this->t('The file could not be uploaded because of an error on the server.'), Response::HTTP_INTERNAL_SERVER_ERROR, FALSE);
    }

    $media = $result->media;
    return new JsonResponse([
      'mid' => (int) $media->id(),
      'name' => (string) $media->label(),
      'thumbnailUrl' => $this->thumbnailUrl($media),
    ] + $result->data);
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
