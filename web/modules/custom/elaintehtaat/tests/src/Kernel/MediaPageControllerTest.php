<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Url;
use Drupal\elaintehtaat\Controller\MediaPageController;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Entity\Licence;
use Drupal\elaintehtaat\Entity\Collection;
use Drupal\elaintehtaat\Entity\Publisher;
use Drupal\elaintehtaat\Hook\AlbumMetaHooks;
use Drupal\media\MediaInterface;
use Drupal\taxonomy\Entity\Term;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests the media page controller.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class MediaPageControllerTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'breakpoint',
    'responsive_image',
  ];

  /**
   * The collection node.
   */
  protected Collection $collection;

  /**
   * The album node.
   */
  protected Album $album;

  /**
   * The licence term.
   */
  protected Licence $licence;

  /**
   * The publisher term.
   */
  protected Publisher $publisher;

  /**
   * The album's species term.
   */
  protected Term $species;

  /**
   * The album's use term.
   */
  protected Term $use;

  /**
   * The album's media, in album order.
   *
   * @var list<\Drupal\elaintehtaat\Entity\Image>
   */
  protected array $media = [];

  /**
   * An unpublished item of the album.
   */
  protected Image $hidden;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->licence = $this->createLicence();
    $this->publisher = $this->createPublisher('Vera', 'https://vera.example/');
    $this->species = $this->createTerm(self::SPECIES_VOCABULARY, 'Pig');
    $this->use = $this->createTerm(self::USE_VOCABULARY, 'Meat production');

    $this->setUpCurrentUser(permissions: ['access content', 'view media']);

    $this->collection = $this->createCollection(['title' => 'Tehotuotanto']);

    $this->media = [
      $this->createImageMedia('Kuva 1'),
      $this->createImageMedia('Kuva 2', [
        'field_author' => 'Jane Doe',
        'field_licence' => $this->licence,
        'field_publisher' => $this->publisher,
        'field_date' => '2024-03-07',
        'field_caption' => ['value' => 'Emakko häkissä.', 'format' => 'plain_text'],
      ]),
      $this->createImageMedia('Kuva 3'),
    ];
    // Unpublished media is not shown to users without special permissions.
    $this->hidden = $this->createImageMedia('Piilotettu', ['status' => 0]);

    $this->album = $this->createAlbum([
      'title' => 'Sikala 2024',
      'field_collection' => $this->collection,
      'field_species' => [$this->species],
      'field_use' => [$this->use],
      'field_album_media' => [$this->media[0], $this->hidden, $this->media[1], $this->media[2]],
    ]);
  }

  /**
   * Builds the page for the middle item and checks its props.
   */
  public function testBuild(): void {
    $build = $this->controller()->build($this->album, $this->media[1]);

    $this->assertSame('component', $build['#type']);
    $this->assertSame('elaintehtaat:media-page', $build['#component']);

    $props = $build['#props'];
    $this->assertSame(2, $props['position']);
    $this->assertSame(3, $props['total']);
    $this->assertSame($this->mediaUrl($this->media[0]), $props['prev_url']);
    $this->assertSame($this->mediaUrl($this->media[2]), $props['next_url']);
    $this->assertSame($this->album->toUrl()->toString(), $props['close_url']);
    $this->assertSame($this->album->toUrl()->toString(), $props['album_url']);
    $this->assertSame('Sikala 2024', $props['album_title']);
    $this->assertSame('Tehotuotanto', $props['collection_title']);
    $this->assertSame('Jane Doe', $props['author']);
    $this->assertSame('Vera', $props['publisher']);
    $this->assertSame('https://vera.example/', $props['publisher_url']);
    $this->assertSame('Photo: Jane Doe / Vera', $props['attribution']);
    $this->assertSame('Photograph', $props['type_label']);
    $this->assertSame('7.3.2024', $props['date']);
    $this->assertSame('CC BY 4.0', $props['licence_name']);
    $this->assertSame('https://creativecommons.org/licenses/by/4.0/', $props['licence_url']);
    $this->assertSame([[
      'text' => 'Pig',
      'url' => AlbumMetaHooks::browseUrl(AlbumMetaHooks::SPECIES_FACET, (int) $this->species->id()),
    ],
    ], $props['species']);
    $this->assertSame([[
      'text' => 'Meat production',
      'url' => AlbumMetaHooks::browseUrl(AlbumMetaHooks::USE_FACET, (int) $this->use->id()),
    ],
    ], $props['use']);
    $this->assertStringContainsString('image-test.png', $props['download_url']);
    $this->assertSame('image-test.png', $props['download_filename']);

    $this->assertSame('responsive_image', $build['#slots']['image']['#theme']);
    $this->assertSame(MediaPageController::STAGE_STYLE, $build['#slots']['image']['#responsive_image_style_id']);
    $this->assertSame('eager', $build['#slots']['image']['#attributes']['loading']);
    $this->assertSame(MediaPageController::THUMBNAIL_STYLE, $build['#slots']['album_thumbnail']['#style_name']);
    $this->assertStringContainsString('Emakko häkissä.', (string) $this->container->get('renderer')->renderInIsolation($build['#slots']['caption']));

    $this->assertContains('node:' . $this->album->id(), $build['#cache']['tags']);
    $this->assertContains('media:' . $this->media[1]->id(), $build['#cache']['tags']);
    $this->assertContains('taxonomy_term:' . $this->licence->id(), $build['#cache']['tags']);
    $this->assertContains('taxonomy_term:' . $this->publisher->id(), $build['#cache']['tags']);
    $this->assertContains('taxonomy_term:' . $this->species->id(), $build['#cache']['tags']);
    $this->assertContains('taxonomy_term:' . $this->use->id(), $build['#cache']['tags']);
    $this->assertContains('user.permissions', $build['#cache']['contexts']);
  }

  /**
   * Media without a licence of its own show the album's licence.
   */
  public function testAlbumLicenceFallback(): void {
    $album_licence = $this->createLicence('CC BY-NC-ND 4.0', 'https://creativecommons.org/licenses/by-nc-nd/4.0/');
    $unlicensed = $this->createImageMedia('Ilman lisenssiä');
    $licensed = $this->createImageMedia('Lisenssillä', ['field_licence' => $this->licence]);
    $album = $this->createAlbum([
      'field_license' => $album_licence,
      'field_album_media' => [$unlicensed, $licensed],
    ]);
    $controller = $this->controller();

    $build = $controller->build($album, $unlicensed);
    $this->assertSame('CC BY-NC-ND 4.0', $build['#props']['licence_name']);
    $this->assertSame('https://creativecommons.org/licenses/by-nc-nd/4.0/', $build['#props']['licence_url']);
    $this->assertContains('taxonomy_term:' . $album_licence->id(), $build['#cache']['tags']);

    // The media's own licence wins over the album's.
    $own = $controller->build($album, $licensed)['#props'];
    $this->assertSame('CC BY 4.0', $own['licence_name']);
  }

  /**
   * Navigation wraps around at both ends of the album.
   */
  public function testNavigationWraps(): void {
    $controller = $this->controller();

    $first = $controller->build($this->album, $this->media[0])['#props'];
    $this->assertSame(1, $first['position']);
    $this->assertSame($this->mediaUrl($this->media[2]), $first['prev_url']);
    $this->assertSame($this->mediaUrl($this->media[1]), $first['next_url']);

    $last = $controller->build($this->album, $this->media[2])['#props'];
    $this->assertSame(3, $last['position']);
    $this->assertSame($this->mediaUrl($this->media[1]), $last['prev_url']);
    $this->assertSame($this->mediaUrl($this->media[0]), $last['next_url']);
  }

  /**
   * Media without credits of its own is credited to the default publisher.
   */
  public function testUncreditedMedia(): void {
    $props = $this->controller()->build($this->album, $this->media[0])['#props'];

    $this->assertSame('', $props['author']);
    $this->assertSame('', $props['publisher']);
    $this->assertSame('', $props['publisher_url']);
    $this->assertSame('Photo: ' . Publisher::DEFAULT_NAME, $props['attribution']);
    $this->assertSame('', $props['licence_name']);
    $this->assertSame('', $props['licence_url']);
  }

  /**
   * Anonymous media is credited to its publisher alone.
   */
  public function testPublisherWithoutAuthor(): void {
    $media = $this->createImageMedia('Nimetön', ['field_publisher' => $this->createPublisher('Animalia')]);
    $album = $this->createAlbum(['field_album_media' => [$media]]);

    $build = $this->controller()->build($album, $media);
    $props = $build['#props'];
    $this->assertSame('', $props['author']);
    $this->assertSame('Animalia', $props['publisher']);
    $this->assertSame('', $props['publisher_url']);
    $this->assertSame('Photo: Animalia', $props['attribution']);

    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<dt>Publisher</dt>', $html);
    $this->assertStringNotContainsString('<dt>Photographer</dt>', $html);
  }

  /**
   * Media without a publisher of its own is credited to the album's.
   */
  public function testAlbumPublisherFallback(): void {
    $album_publisher = $this->createPublisher('Animalia', 'https://animalia.example/');
    $unpublished = $this->createImageMedia('Albumin julkaisema', ['field_author' => 'Jane Doe']);
    $own = $this->createImageMedia('Oma julkaisija', ['field_publisher' => $this->publisher]);
    $album = $this->createAlbum([
      'field_publisher' => $album_publisher,
      'field_album_media' => [$unpublished, $own],
    ]);
    $controller = $this->controller();

    $build = $controller->build($album, $unpublished);
    $this->assertSame('Animalia', $build['#props']['publisher']);
    $this->assertSame('https://animalia.example/', $build['#props']['publisher_url']);
    $this->assertSame('Photo: Jane Doe / Animalia', $build['#props']['attribution']);
    $this->assertContains('taxonomy_term:' . $album_publisher->id(), $build['#cache']['tags']);

    // The media's own publisher wins over the album's.
    $props = $controller->build($album, $own)['#props'];
    $this->assertSame('Vera', $props['publisher']);
    $this->assertSame('Photo: Vera', $props['attribution']);
  }

  /**
   * Without a publisher anywhere, the default publisher is credited.
   */
  public function testAuthorWithoutPublisher(): void {
    $media = $this->createImageMedia('Kuvaajan', ['field_author' => 'Jane Doe']);
    $album = $this->createAlbum(['field_album_media' => [$media]]);

    $props = $this->controller()->build($album, $media)['#props'];
    $this->assertSame('', $props['publisher']);
    $this->assertSame('Photo: Jane Doe / ' . Publisher::DEFAULT_NAME, $props['attribution']);
  }

  /**
   * Media without a caption renders the album fallback text.
   */
  public function testCaptionFallback(): void {
    $build = $this->controller()->build($this->album, $this->media[0]);
    $this->assertArrayNotHasKey('caption', $build['#slots']);

    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('No separate caption.', $html);
  }

  /**
   * An album with a single item has no previous/next links.
   */
  public function testSingleItem(): void {
    $media = $this->createImageMedia('Yksin');
    $album = $this->createAlbum(['field_album_media' => [$media]]);

    $props = $this->controller()->build($album, $media)['#props'];
    $this->assertSame(1, $props['total']);
    $this->assertSame('', $props['prev_url']);
    $this->assertSame('', $props['next_url']);
  }

  /**
   * Media that is not part of the album is not found.
   */
  public function testMediaNotInAlbum(): void {
    $other = $this->createImageMedia('Muu');
    $this->expectException(NotFoundHttpException::class);
    $this->controller()->build($this->album, $other);
  }

  /**
   * Only albums have media pages, and only for media the user may view.
   */
  public function testAccess(): void {
    $controller = $this->controller();
    $account = $this->container->get('current_user');

    $this->assertTrue($controller->access($this->album, $this->media[0], $account)->isAllowed());
    $this->assertFalse($controller->access($this->collection, $this->media[0], $account)->isAllowed());
    $this->assertFalse($controller->access($this->album, $this->hidden, $account)->isAllowed());
  }

  /**
   * A video shows the player on the stage, video credits and no download.
   */
  public function testVideo(): void {
    $video = $this->createVideoMedia('Video', ['field_author' => 'Jane Doe', 'field_publisher' => $this->publisher]);
    $album = $this->createAlbum(['field_album_media' => [$video, $this->createImageMedia('Kuva videon jälkeen')]]);

    $build = $this->controller()->build($album, $video);
    $props = $build['#props'];
    $this->assertSame('Video', $props['type_label']);
    $this->assertSame('Filmed by', $props['author_label']);
    $this->assertSame('Video: Jane Doe / Vera', $props['attribution']);
    $this->assertSame('', $props['download_url']);

    // The stage is the source field as the default display shows it.
    $this->assertSame('field_media_test', $build['#slots']['image']['#field_name']);
    // The video leads the album, so the album thumbnail is its thumbnail.
    $this->assertSame($video->getThumbnailFile()?->getFileUri(), $build['#slots']['album_thumbnail']['#uri']);

    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('video-Video', $html);
    $this->assertStringContainsString('Filmed by', $html);
  }

  /**
   * Instantiates the controller through the container.
   */
  protected function controller(): MediaPageController {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(MediaPageController::class);
  }

  /**
   * URL of the media page of one album item.
   */
  protected function mediaUrl(MediaInterface $media): string {
    return Url::fromRoute('elaintehtaat.media_page', [
      'node' => $this->album->id(),
      'media' => $media->id(),
    ])->toString();
  }

}
