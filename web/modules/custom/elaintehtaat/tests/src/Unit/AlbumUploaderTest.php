<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\elaintehtaat\Album\AlbumUploader;
use Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface;
use Drupal\elaintehtaat\Entity\AlbumMedia;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests that the uploader hands each call to the handler of the media type.
 */
#[Group('elaintehtaat')]
class AlbumUploaderTest extends UnitTestCase {

  /**
   * Media is created, and described, by the handler of its type.
   */
  public function testHandlerOfTheType(): void {
    $media = $this->createStub(AlbumMedia::class);
    $media->method('bundle')->willReturn('video');
    $image = $this->handler('image');
    $video = $this->handler('video', $media);

    $uploader = $this->uploader();
    $uploader->addHandler($image);
    $uploader->addHandler($video);

    $this->assertSame($media, $uploader->create('video', new Request()));
    $this->assertSame(['handler' => 'video'], $uploader->response($media));
  }

  /**
   * Types without a handler cannot be uploaded.
   */
  public function testTypeWithoutHandler(): void {
    $uploader = $this->uploader();
    $uploader->addHandler($this->handler('image'));

    $this->expectException(\InvalidArgumentException::class);
    $uploader->create('video', new Request());
  }

  /**
   * Two handlers of the same type are refused.
   */
  public function testTwoHandlersOfOneType(): void {
    $uploader = $this->uploader();
    $uploader->addHandler($this->handler('image'));

    $this->expectException(\LogicException::class);
    $uploader->addHandler($this->handler('image'));
  }

  /**
   * An uploader without handlers.
   */
  private function uploader(): AlbumUploader {
    return new AlbumUploader($this->createStub(EntityTypeManagerInterface::class));
  }

  /**
   * A handler of a media type, which creates the given media.
   *
   * Its response names its type.
   *
   * PHPUnit cannot stub the interface's property, so this is a class.
   */
  private function handler(string $bundle, ?AlbumMedia $media = NULL): AlbumUploadHandlerInterface {
    return new class($bundle, $media ?? $this->createStub(AlbumMedia::class)) implements AlbumUploadHandlerInterface {

      public function __construct(
        public readonly string $bundle,
        private readonly AlbumMedia $media,
      ) {}

      /**
       * {@inheritdoc}
       */
      public function create(Request $request): AlbumMedia {
        return $this->media;
      }

      /**
       * {@inheritdoc}
       */
      public function response(AlbumMedia $media): array {
        return ['handler' => $this->bundle];
      }

    };
  }

}
