<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel\Support;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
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
 * not or is retryable, and "crash" throws some other exception. Access is
 * denied while the state key DENY is set.
 */
final class TestUploadHandler implements AlbumUploadHandlerInterface {

  /**
   * The state key that makes the handler deny access.
   */
  public const string DENY = 'elaintehtaat_test.upload_deny';

  public function __construct(
    private readonly StateInterface $state,
    private readonly string $root,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function access(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf(!$this->state->get(self::DENY, FALSE));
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
