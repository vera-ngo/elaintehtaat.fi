<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\elaintehtaat\Album\DTO\AlbumUploadResult;
use Drupal\elaintehtaat\Entity\Video;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates video media whose file the browser then sends to Bunny Stream.
 *
 * The video file never passes through Drupal: the request carries only its
 * name. Saving the media creates the Bunny video, and the response tells the
 * browser where to get the signature to upload the file with, over TUS.
 * Bunny Stream refuses the media when its library takes no uploads, which
 * comes out as an AlbumUploadException.
 *
 * A failed upload may still leave behind a Bunny video created when the media
 * was saved: deleting it is left to Bunny Stream.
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
  ) {}

  /**
   * {@inheritdoc}
   */
  public string $bundle {get => Video::BUNDLE;}

  /**
   * {@inheritdoc}
   */
  public function handle(Request $request): AlbumUploadResult {
    $name = trim((string) $request->request->get(self::NAME, ''));
    if ($name === '') {
      throw new AlbumUploadException(new TranslatableMarkup('The name of the video file is missing.'));
    }

    try {
      $media = $this->uploads->createVideo($name);
    }
    catch (EntityStorageException $e) {
      // Bunny Stream logs why it refused.
      throw new AlbumUploadException(new TranslatableMarkup('Bunny Stream could not create the video. Try again later.'), previous: $e);
    }

    return new AlbumUploadResult($media, [
      'signatureUrl' => Url::fromRoute(self::SIGNATURE_ROUTE, ['media' => $media->id()])->toString(),
    ]);
  }

}
