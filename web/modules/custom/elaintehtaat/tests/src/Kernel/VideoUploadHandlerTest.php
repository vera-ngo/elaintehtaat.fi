<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\elaintehtaat\Album\AlbumUploadException;
use Drupal\elaintehtaat\Album\AlbumUploadHandlers;
use Drupal\elaintehtaat\Album\VideoUploadHandler;
use Drupal\elaintehtaat\Entity\Video;
use Drupal\media\Entity\Media;
use Drupal\Tests\bunny_stream\Traits\ApiFixtureTrait;
use Drupal\Tests\bunny_stream\Traits\BunnyMediaTestTrait;
use Drupal\Tests\bunny_stream\Traits\HttpClientMockTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests creating video media whose file goes to Bunny Stream.
 *
 * Runs on a real Bunny Stream media type and library, with Bunny's API
 * mocked, rather than on the content model's stand-in video type.
 *
 * @see \Drupal\elaintehtaat\Album\VideoUploadHandler
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class VideoUploadHandlerTest extends KernelTestBase {

  use ApiFixtureTrait;
  use BunnyMediaTestTrait;
  use HttpClientMockTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'image',
    'media',
    'bunny_stream',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Services keep the client they were created with, so mock it first.
    $this->mockHttpClient();
    $this->setUpBunnyMedia();
    $this->setUpCurrentUser(permissions: ['create video media', 'edit own video media']);
  }

  /**
   * An upload becomes published video media holding its new Bunny video.
   */
  public function testCreate(): void {
    $this->mockHttpClient($this->getFixtureResponse('createVideo'));

    $media = $this->handler()->create($this->request('Kissa leikkii.mp4'));

    $this->assertInstanceOf(Video::class, $media);
    $this->assertFalse($media->isNew());
    $this->assertTrue($media->isPublished());
    $this->assertSame('Kissa leikkii', $media->label());
    $this->assertSame($this->container->get('current_user')->id(), $media->getOwnerId());
    $this->assertSame('video-guid', $media->getSource()->getSourceFieldValue($media));
    $title = json_decode((string) $this->getLastHttpRequest()->getBody(), TRUE, flags: JSON_THROW_ON_ERROR)['title'];
    $this->assertSame('Kissa leikkii', $title, 'The Bunny video is titled with the media name.');

    $this->assertSame(
      ['signatureUrl' => '/media/' . $media->id() . '/upload/signature'],
      $this->handler()->response($media),
    );
  }

  /**
   * When Bunny refuses the video, the editor is told and no media is left.
   */
  public function testBunnyFailureLeavesNoMedia(): void {
    $this->mockHttpClient(new Response(500, body: '{"Message": "Internal error"}'));

    try {
      $this->handler()->create($this->request('Kissa leikkii.mp4'));
      $this->fail('The video was created.');
    }
    catch (AlbumUploadException $e) {
      $this->assertFalse($e->isRetryable());
    }
    $this->assertSame([], Media::loadMultiple());
  }

  /**
   * A request without the file name creates nothing.
   */
  public function testMissingName(): void {
    $this->expectException(AlbumUploadException::class);
    $this->handler()->create($this->request(''));
  }

  /**
   * Videos can be uploaded only to a library that takes uploads.
   */
  public function testAccessFollowsTheLibrary(): void {
    $account = $this->container->get('current_user');
    $handlers = $this->container->get(AlbumUploadHandlers::class);

    $this->assertTrue($this->handler()->access($account)->isAllowed());
    $this->assertArrayHasKey(Video::BUNDLE, $handlers->uploadUrls($account));

    $this->disallowUploads();
    $this->assertFalse($this->handler()->access($account)->isAllowed());
    $this->assertArrayNotHasKey(Video::BUNDLE, $handlers->uploadUrls($account));
  }

  /**
   * The handler under test.
   */
  private function handler(): VideoUploadHandler {
    return $this->container->get(VideoUploadHandler::class);
  }

  /**
   * A request as the drop zone sends it for a video: only the file name.
   */
  private function request(string $name): Request {
    return Request::create('/', 'POST', [VideoUploadHandler::NAME => $name]);
  }

}
