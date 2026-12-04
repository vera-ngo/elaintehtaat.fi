<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\FunctionalJavascript;

use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Hook\AlbumUploadHooks;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\media\MediaInterface;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests dropping images on the album form and saving them with the album.
 *
 * The drop zone hands the new media to the media library widget through the
 * widget's hidden input and button, which are core internals. This is the
 * test that catches a core update changing them.
 *
 * Needs a WebDriver; CI runs only the unit and kernel suites. Locally, start
 * one on the stack's network and run the test as the web server's user, so
 * the test site's files are writable by PHP-FPM:
 *
 * @code
 * docker run -d --rm --network elaintehtaat_default --name selenium \
 *   --shm-size=2g selenium/standalone-chromium
 * docker compose exec -u www-data -e MINK_DRIVER_ARGS_WEBDRIVER='["chrome",
 *   {"browserName":"chrome","goog:chromeOptions":{"w3c":true,"args":[
 *   "--headless=new","--no-sandbox","--disable-dev-shm-usage"]}},
 *   "http://selenium:4444/wd/hub"]' app vendor/bin/phpunit \
 *   web/modules/custom/elaintehtaat/tests/src/FunctionalJavascript
 * @endcode
 *
 * @see \Drupal\elaintehtaat\Hook\AlbumUploadHooks
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumUploadTest extends WebDriverTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'media',
    'media_library',
    'elaintehtaat',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'claro';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => Album::BUNDLE, 'name' => 'Album']);
    $this->createMediaType('image', ['id' => Image::BUNDLE]);
    FieldStorageConfig::create([
      'field_name' => AlbumUploadHooks::FIELD,
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'cardinality' => FieldStorageConfig::CARDINALITY_UNLIMITED,
      'settings' => ['target_type' => 'media'],
    ])->save();
    FieldConfig::create([
      'field_name' => AlbumUploadHooks::FIELD,
      'entity_type' => 'node',
      'bundle' => Album::BUNDLE,
      'label' => 'Media',
      'settings' => [
        'handler' => 'default:media',
        'handler_settings' => ['target_bundles' => [Image::BUNDLE => Image::BUNDLE]],
      ],
    ])->save();
    $this->container->get('entity_display.repository')
      ->getFormDisplay('node', Album::BUNDLE)
      ->setComponent(AlbumUploadHooks::FIELD, ['type' => 'media_library_widget'])
      ->save();

    // A content editor: no "administer media".
    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'create album content',
      'edit any album content',
      'create image media',
      'view media',
    ]));
  }

  /**
   * Dropped images end up in the widget, in order, and are saved.
   */
  public function testImagesAreAddedToTheAlbum(): void {
    $this->drupalGet('node/add/' . Album::BUNDLE);
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();
    $page->fillField('Title', 'Fox farm');

    $this->pick([
      $this->root . '/core/tests/fixtures/files/image-1.png',
      $this->root . '/core/tests/fixtures/files/image-test.png',
    ]);

    $this->assertTrue(
      $page->waitFor(30, fn () => count($page->findAll('css', '.js-media-library-item')) === 2),
      'Both images reached the widget. Drop zone: ' . $page->find('css', '[data-album-upload]')?->getText(),
    );
    $assert->waitForElement('css', '.album-upload__file--added');
    $this->assertCount(2, $page->findAll('css', '.album-upload__file--added'));
    $save = $page->findButton('Save');
    $this->assertNotNull($save);
    $this->assertFalse($save->hasAttribute('disabled'), 'Saving is possible again.');

    $save->press();
    $assert->pageTextContains('Album Fox farm has been created.');

    $albums = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => 'Fox farm']);
    $album = reset($albums);
    $this->assertInstanceOf(Album::class, $album);
    $this->assertSame(
      ['image-1', 'image-test'],
      array_map(static fn (MediaInterface $media) => $media->label(), $album->getMedia()),
    );
    foreach ($album->getMedia() as $media) {
      $this->assertTrue($media->isPublished());
    }
  }

  /**
   * A file that is not an image is rejected and saving stays possible.
   */
  public function testOtherFilesAreRejected(): void {
    $this->drupalGet('node/add/' . Album::BUNDLE);
    $page = $this->getSession()->getPage();

    $this->pick([$this->root . '/core/tests/fixtures/files/html-1.txt']);

    $this->assertSession()->waitForElement('css', '.album-upload__file--failed');
    $this->assertSession()->elementTextContains('css', '.album-upload__file--failed', 'Only images and videos can be added.');
    $this->assertCount(0, $page->findAll('css', '.js-media-library-item'));
    $this->assertFalse($page->findButton('Save')?->hasAttribute('disabled'));
  }

  /**
   * Picks files in the drop zone's file input, all at once.
   *
   * @param list<string> $paths
   *   The files' paths.
   */
  private function pick(array $paths): void {
    $driver = $this->getSession()->getDriver();
    $xpath = '//input[@id="album-upload-input"]';
    foreach ($paths as $path) {
      $driver->attachFile($xpath, $path);
    }
  }

}
