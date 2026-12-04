<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Hook\AlbumUploadHooks;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the drop zone on the album form.
 *
 * @see \Drupal\elaintehtaat\Hook\AlbumUploadHooks
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumUploadFormTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language'];

  /**
   * The permissions of an editor who may add and edit albums.
   */
  private const array ALBUM_PERMISSIONS = [
    'access content',
    'create album content',
    'edit any album content',
    'view media',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('search_api_task');
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fi')->save();
    // The site uses the media library widget; any widget puts the field on
    // the form.
    $this->container->get('entity_display.repository')
      ->getFormDisplay('node', Album::BUNDLE)
      ->setComponent(AlbumUploadHooks::FIELD, ['type' => 'entity_reference_autocomplete'])
      ->save();
  }

  /**
   * Editors get the drop zone on the add and edit forms, for images.
   *
   * Videos in the test are not on Bunny Stream, so they cannot be uploaded.
   */
  public function testDropZoneForEditors(): void {
    $this->setUpCurrentUser(permissions: [...self::ALBUM_PERMISSIONS, 'create image media', 'create video media']);

    foreach (['add' => $this->newAlbum(), 'edit' => $this->createAlbum()] as $form => $album) {
      $build = $this->form($album);
      $this->assertArrayHasKey(AlbumUploadHooks::KEY, $build, "The $form form has the drop zone.");
      $zone = $build[AlbumUploadHooks::KEY];
      $settings = $zone['#attached']['drupalSettings']['elaintehtaatAlbumUpload'];
      $this->assertSame(['image' => '/album/upload/image'], $settings['urls']);
      $this->assertSame(AlbumUploadHooks::FIELD, $settings['widget']);
      $this->assertSame(['elaintehtaat/album_upload'], $zone['#attached']['library']);
      $this->assertSame('image/*', $zone['input']['#attributes']['accept']);
      $this->assertGreaterThan($build[AlbumUploadHooks::FIELD]['#weight'], $zone['#weight'], 'The drop zone follows the media field.');
    }
  }

  /**
   * Who may not create media gets no drop zone.
   */
  public function testNoDropZoneWithoutMediaAccess(): void {
    $this->setUpCurrentUser(permissions: self::ALBUM_PERMISSIONS);

    $this->assertArrayNotHasKey(AlbumUploadHooks::KEY, $this->form($this->createAlbum()));
  }

  /**
   * A translation shares its media with the original: no drop zone there.
   */
  public function testNoDropZoneOnTranslations(): void {
    $this->setUpCurrentUser(permissions: [...self::ALBUM_PERMISSIONS, 'create image media']);
    $album = $this->createAlbum();
    $translation = $album->addTranslation('fi', ['title' => 'Kettutarha']);

    // The language the translation route gives the form.
    $this->assertArrayNotHasKey(AlbumUploadHooks::KEY, $this->form($translation, 'fi'));
  }

  /**
   * Builds the album form for an album.
   *
   * @param \Drupal\elaintehtaat\Entity\Album $album
   *   The album.
   * @param string|null $langcode
   *   The language to edit the album in, or NULL for the page's.
   */
  private function form(Album $album, ?string $langcode = NULL): array {
    $additions = $langcode === NULL ? [] : ['storage' => ['langcode' => $langcode]];

    return $this->container->get('entity.form_builder')->getForm($album, 'default', $additions);
  }

}
