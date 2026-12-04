<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\bunny_stream\BunnyStreamLibraryInterface;
use Drupal\bunny_stream\Plugin\media\Source\BunnyStreamSource;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\elaintehtaat\Entity\Video;
use Drupal\media\MediaTypeInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates video media whose file the browser then sends to Bunny Stream.
 *
 * The video file never passes through Drupal: the request carries only its
 * name. Saving the media creates the Bunny video, and the response tells the
 * browser where to get the signature to upload the file with, over TUS.
 *
 * @see \Drupal\bunny_stream\Hook\BunnyStreamEntityHooks::mediaPresave()
 * @see \Drupal\bunny_stream\Controller\UploadController::signature()
 */
final class VideoUploadHandler implements AlbumUploadHandlerInterface {

  /**
   * The name of the request field holding the video's file name.
   */
  public const string NAME = 'name';

  /**
   * The route the browser gets the upload signature from.
   */
  public const string SIGNATURE_ROUTE = 'bunny_stream.media_upload_signature';

  /**
   * The Bunny Stream JavaScript library the browser uploads the file with.
   */
  public const array UPLOADER = ['bunny_stream', 'uploader'];

  public function __construct(
    private readonly AlbumUploads $uploads,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LibraryDiscoveryInterface $libraryDiscovery,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Allowed when the Bunny Stream library of the video type takes uploads,
   * and Bunny Stream is recent enough to have the uploader the browser needs.
   */
  public function access(AccountInterface $account): AccessResultInterface {
    [$module, $library] = self::UPLOADER;
    if (!$this->moduleHandler->moduleExists($module) || $this->libraryDiscovery->getLibraryByName($module, $library) === FALSE) {
      return AccessResult::forbidden('Bunny Stream is not installed or has no uploader library.');
    }
    $type = $this->entityTypeManager->getStorage('media_type')->load(Video::BUNDLE);
    if (!$type instanceof MediaTypeInterface) {
      return AccessResult::forbidden('There is no video media type.');
    }
    $library = $this->library($type);
    $access = AccessResult::allowedIf($library?->isUploadAllowed() === TRUE)
      ->addCacheableDependency($type);
    if ($library !== NULL) {
      $access->addCacheableDependency($library);
    }

    return $access;
  }

  /**
   * {@inheritdoc}
   */
  public function create(Request $request): AlbumMedia {
    $name = trim((string) $request->request->get(self::NAME, ''));
    if ($name === '') {
      throw new AlbumUploadException(new TranslatableMarkup('The name of the video file is missing.'));
    }

    try {
      return $this->uploads->createVideo($name);
    }
    catch (EntityStorageException $e) {
      // Bunny Stream logs why it refused.
      throw new AlbumUploadException(new TranslatableMarkup('Bunny Stream could not create the video. Try again later.'), previous: $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function response(AlbumMedia $media): array {
    return [
      'signatureUrl' => Url::fromRoute(self::SIGNATURE_ROUTE, ['media' => $media->id()])->toString(),
    ];
  }

  /**
   * The Bunny Stream library of the video type, if it has one.
   */
  private function library(MediaTypeInterface $type): ?BunnyStreamLibraryInterface {
    $source = $type->getSource();

    return $source instanceof BunnyStreamSource ? $source->getLibrary() : NULL;
  }

}
