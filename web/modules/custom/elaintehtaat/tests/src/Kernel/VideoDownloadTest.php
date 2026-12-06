<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\bunny_stream\BunnyStreamSourceInterface;
use Drupal\bunny_stream\Entity\BunnyStreamLibrary;
use Drupal\elaintehtaat\Controller\MediaPageController;
use Drupal\elaintehtaat\Entity\Video;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the download link of a video, to its original file on Bunny's CDN.
 *
 * Runs on a real Bunny Stream video type, in place of the content model's
 * stand-in.
 *
 * @see \Drupal\elaintehtaat\Entity\Video::getOriginalUrl()
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class VideoDownloadTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'bunny_stream',
  ];

  /**
   * The GUID of the test video.
   */
  private const string GUID = '11111111-1111-4111-8111-111111111111';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    MediaType::load(Video::BUNDLE)?->delete();
    BunnyStreamLibrary::create([
      'id' => '12345',
      'label' => 'Test library',
      'cdn_hostname' => 'vz-12345.b-cdn.net',
    ])->save();
    $this->createMediaType('bunny_stream', [
      'id' => Video::BUNDLE,
      'label' => 'Video',
      // Saving the media fetches no thumbnail from Bunny.
      'queue_thumbnail_downloads' => TRUE,
      'source_configuration' => ['library' => '12345'],
    ]);

    $this->setUpCurrentUser(permissions: ['access content', 'view media']);
  }

  /**
   * The media page links to the original file on the CDN.
   */
  public function testMediaPageLink(): void {
    $video = $this->createBunnyVideo(self::GUID);
    $album = $this->createAlbum(['field_album_media' => [$video]]);

    $build = $this->container->get('class_resolver')
      ->getInstanceFromDefinition(MediaPageController::class)
      ->build($album, $video);

    $this->assertSame('https://vz-12345.b-cdn.net/' . self::GUID . '/original', $build['#props']['download_url']);
    // The page changes along with the library's CDN hostname.
    $this->assertContains('config:bunny_stream.bunny_stream_library.12345', $build['#cache']['tags']);
  }

  /**
   * A hostname given with its scheme and a trailing slash is used as is.
   */
  public function testHostnameWithScheme(): void {
    BunnyStreamLibrary::load('12345')?->set('cdn_hostname', 'http://cdn.example/')->save();

    $this->assertSame('http://cdn.example/' . self::GUID . '/original', $this->createBunnyVideo(self::GUID)->getOriginalUrl());
  }

  /**
   * A video without a Bunny video yet, or a library without a CDN, has none.
   */
  public function testNoOriginal(): void {
    $video = $this->createBunnyVideo(self::GUID);
    // Set after saving, since saving a pending upload creates a Bunny video.
    $video->set($this->sourceField(), BunnyStreamSourceInterface::PENDING_UPLOAD);
    $this->assertNull($video->getOriginalUrl());

    BunnyStreamLibrary::load('12345')?->set('cdn_hostname', '')->save();
    $this->assertNull($this->createBunnyVideo(self::GUID)->getOriginalUrl());
  }

  /**
   * Creates a published Bunny video media item with the video's metadata.
   */
  private function createBunnyVideo(string $guid): Video {
    $media = Media::create([
      'bundle' => Video::BUNDLE,
      'name' => 'Video',
      'status' => 1,
      // Metadata given along with the video is not fetched from Bunny.
      $this->sourceField() => ['value' => $guid, 'width' => 1920, 'height' => 1080],
    ]);
    $media->save();
    $this->assertInstanceOf(Video::class, $media);

    return $media;
  }

  /**
   * The name of the source field of the video type.
   */
  private function sourceField(): string {
    $type = MediaType::load(Video::BUNDLE);
    $this->assertNotNull($type);

    return $type->getSource()->getSourceFieldDefinition($type)->getName();
  }

}
