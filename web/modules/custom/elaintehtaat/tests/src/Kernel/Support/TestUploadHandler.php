<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel\Support;

use Drupal\elaintehtaat\Album\AlbumUploadException;
use Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Symfony\Component\HttpFoundation\Request;

/**
 * An upload handler that does what the test tells it to.
 *
 * The request's "outcome" field picks what create() does: "ok" creates an
 * image media item, "fail" and "retry" throw an AlbumUploadException that is
 * not or is retryable, and "crash" throws some other exception.
 */
final class TestUploadHandler implements AlbumUploadHandlerInterface {

  public function __construct(
    private readonly string $root,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function bundle(): string {
    return Image::BUNDLE;
  }

  /**
   * {@inheritdoc}
   */
  public function create(Request $request): AlbumMedia {
    return match ($request->request->get('outcome', 'ok')) {
      'fail' => throw new AlbumUploadException('Not this file.'),
      'retry' => throw new AlbumUploadException('Try again.', TRUE),
      'crash' => throw new \RuntimeException('Internal detail.'),
      default => $this->image(),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function response(AlbumMedia $media): array {
    return ['extra' => 'value'];
  }

  /**
   * Creates an image media item.
   */
  private function image(): Image {
    $uri = 'public://upload.png';
    copy($this->root . '/core/tests/fixtures/files/image-test.png', $uri);
    $file = File::create(['uri' => $uri]);
    $file->save();
    $media = Media::create([
      'bundle' => Image::BUNDLE,
      'name' => 'Upload',
      'field_media_image' => ['target_id' => $file->id(), 'alt' => ''],
    ]);
    $media->save();
    assert($media instanceof Image);

    return $media;
  }

}
