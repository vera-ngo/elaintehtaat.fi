<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\elaintehtaat\Album\AlbumUploader;
use Drupal\elaintehtaat\Album\AlbumUploadHandlerInterface;
use Drupal\elaintehtaat\Album\DTO\AlbumUploadResult;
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
   * Media is created by the handler of its type.
   */
  public function testHandlerOfTheType(): void {
    $image = $this->handler('image');
    $video = $this->handler('video');

    $uploader = $this->uploader();
    $uploader->addHandler($image);
    $uploader->addHandler($video);

    $this->assertSame(['handler' => 'video'], $uploader->handle('video', new Request())->data);
  }

  /**
   * Types without a handler cannot be uploaded.
   */
  public function testTypeWithoutHandler(): void {
    $uploader = $this->uploader();
    $uploader->addHandler($this->handler('image'));

    $this->expectException(\InvalidArgumentException::class);
    $uploader->handle('video', new Request());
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
   * A handler of a media type, whose result names its type.
   *
   * PHPUnit cannot stub the interface's property, so this is a class.
   */
  private function handler(string $bundle): AlbumUploadHandlerInterface {
    return new class($bundle, $this->createStub(AlbumMedia::class)) implements AlbumUploadHandlerInterface {

      public function __construct(
        public readonly string $bundle,
        private readonly AlbumMedia $media,
      ) {}

      /**
       * {@inheritdoc}
       */
      public function handle(Request $request): AlbumUploadResult {
        return new AlbumUploadResult($this->media, ['handler' => $this->bundle]);
      }

    };
  }

}
