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
    $request = new Request();

    $video = $this->createMock(AlbumUploadHandlerInterface::class);
    $video->method('bundle')->willReturn('video');
    $video->expects($this->once())->method('create')->with($request)->willReturn($media);
    $video->expects($this->once())->method('response')->with($media)->willReturn(['extra' => 'value']);
    $image = $this->createMock(AlbumUploadHandlerInterface::class);
    $image->method('bundle')->willReturn('image');
    $image->expects($this->never())->method('create');
    $image->expects($this->never())->method('response');

    $uploader = $this->uploader();
    $uploader->addHandler($image);
    $uploader->addHandler($video);

    $this->assertSame($media, $uploader->create('video', $request));
    $this->assertSame(['extra' => 'value'], $uploader->response($media));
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
   * A handler of a media type.
   */
  private function handler(string $bundle): AlbumUploadHandlerInterface {
    $handler = $this->createStub(AlbumUploadHandlerInterface::class);
    $handler->method('bundle')->willReturn($bundle);

    return $handler;
  }

}
