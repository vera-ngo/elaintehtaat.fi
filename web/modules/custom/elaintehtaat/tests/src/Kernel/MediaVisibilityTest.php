<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Plugin\search_api\processor\AlbumData;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\MediaInterface;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use Drupal\views\Entity\View;
use Drupal\views\ResultRow;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that media is listed only when a published album holds it.
 *
 * A media item is shown to visitors only when it is published and the album
 * it is shown under is published. Album and media pages check that through
 * entity access; these are the listings that have to check it themselves.
 *
 * @see \Drupal\elaintehtaat\Plugin\search_api\processor\AlbumData::alterIndexedItems()
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class MediaVisibilityTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['views', 'language', 'search_api_db'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fi')->save();
    ConfigurableLanguage::createFromLangcode('sv')->save();

    // The site's own view, as it is deployed.
    $file = dirname($this->root) . '/config/sync/views.view.recent_media.yml';
    $values = Yaml::decode((string) file_get_contents($file));
    unset($values['uuid'], $values['_core']);
    View::create($values)->save();

    $this->installEntitySchema('search_api_task');
    $this->installSchema('search_api', ['search_api_item']);
    $this->installConfig(['search_api']);
  }

  /**
   * The recent media lists only published media of published albums.
   */
  public function testRecentMediaListsMediaOfPublishedAlbums(): void {
    $shown = $this->createImageMedia('Shown');
    $hidden = $this->createImageMedia('Hidden', ['status' => 0]);
    $this->createAlbum(['field_album_media' => [$shown, $hidden]]);

    $drafted = $this->createImageMedia('Drafted');
    $this->createAlbum(['status' => 0, 'field_album_media' => [$drafted]]);

    $this->createImageMedia('Orphan');

    $this->assertSame([$shown->id()], $this->recentMedia());
  }

  /**
   * Media of an album only in Finnish is listed whatever the page's language.
   *
   * Most albums are only in Finnish; filtering on the page's content language
   * would hide their media on English and Swedish pages.
   */
  public function testRecentMediaListsMediaOfUntranslatedAlbums(): void {
    $media = $this->createImageMedia('Kehikko', ['langcode' => 'fi']);
    $this->createAlbum(['langcode' => 'fi', 'title' => 'Kettutarha', 'field_album_media' => [$media]]);

    $this->assertSame([$media->id()], $this->recentMedia());
  }

  /**
   * An item is listed once, however many albums and translations it has.
   */
  public function testRecentMediaListsAnItemOnce(): void {
    $media = $this->createImageMedia();
    $album = $this->createAlbum(['field_album_media' => [$media]]);
    $album->addTranslation('fi', ['title' => 'Kettutarha'])->save();
    // Two albums holding the item, as legacy data or a revision revert can.
    $this->addToAlbumDirectly($this->createAlbum(['title' => 'Other']), $media);

    $this->assertSame([$media->id()], $this->recentMedia());
  }

  /**
   * The album's original decides, not a translation of it.
   *
   * The media tiles link to the album as it reads in its original language, so
   * the listing follows the original's status.
   */
  public function testRecentMediaFollowsTheOriginalOfTheAlbum(): void {
    $media = $this->createImageMedia();
    $album = $this->createAlbum(['status' => 0, 'field_album_media' => [$media]]);
    $album->addTranslation('fi', ['title' => 'Kettutarha', 'status' => 1])->save();

    $this->assertSame([], $this->recentMedia());
  }

  /**
   * The media index holds only media of published albums, and follows them.
   */
  public function testIndexLeavesOutMediaWithoutPublishedAlbum(): void {
    $index = $this->createIndex();

    $shown = $this->createImageMedia('Shown');
    $this->createAlbum(['field_album_media' => [$shown]]);
    $drafted = $this->createImageMedia('Drafted');
    $album = $this->createAlbum(['status' => 0, 'field_album_media' => [$drafted]]);
    $this->createImageMedia('Orphan');
    $hidden = $this->createImageMedia('Hidden', ['status' => 0]);
    $this->createAlbum(['field_album_media' => [$hidden]]);

    $index->indexItems();
    $this->assertSame([$shown->id()], $this->indexed($index));

    // Published the plain way, by someone other than the uploader, as the
    // "Publish content" action or a revision revert would.
    $editor = $this->createUser(['access content']);
    $switcher = $this->container->get(AccountSwitcherInterface::class);
    $switcher->switchTo($editor);
    $album = $this->reload($album);
    $album->setPublished()->save();
    $switcher->switchBack();

    $index->indexItems();
    $this->assertEqualsCanonicalizing([$shown->id(), $drafted->id()], $this->indexed($index));

    // Unpublishing takes the media out again.
    $album = $this->reload($album);
    $album->setUnpublished()->save();
    $index->indexItems();
    $this->assertSame([$shown->id()], $this->indexed($index));
  }

  /**
   * The IDs of the media the recent media block lists, in listing order.
   *
   * @return list<string>
   *   The media IDs.
   */
  private function recentMedia(): array {
    $view = Views::getView('recent_media');
    $this->assertNotNull($view);
    $view->setDisplay('block_1');
    $view->execute();

    return array_map(
      static fn (ResultRow $row): string => (string) $row->_entity->id(),
      array_values($view->result),
    );
  }

  /**
   * Creates an index over image media, holding album data, on a DB server.
   */
  private function createIndex(): IndexInterface {
    Server::create([
      'id' => 'test_server',
      'name' => 'Test server',
      'status' => TRUE,
      'backend' => 'search_api_db',
      'backend_config' => ['database' => 'default:default'],
    ])->save();

    return $this->createMediaIndex(
      'media',
      ['name' => ['property_path' => 'name', 'type' => 'string']],
      [AlbumData::PLUGIN_ID => [], 'entity_status' => []],
      ['server' => 'test_server', 'options' => ['index_directly' => FALSE]],
    );
  }

  /**
   * The IDs of the media items an index holds.
   *
   * @return list<string>
   *   The media IDs, one per item, in no particular order.
   */
  private function indexed(IndexInterface $index): array {
    $ids = [];
    foreach ($index->query()->execute()->getResultItems() as $item) {
      $media = $item->getOriginalObject()->getValue();
      $this->assertInstanceOf(MediaInterface::class, $media);
      $ids[] = (string) $media->id();
    }
    sort($ids);

    return $ids;
  }

  /**
   * Loads an album afresh.
   */
  private function reload(Album $album): Album {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache([$album->id()]);
    $album = $storage->load($album->id());
    $this->assertInstanceOf(Album::class, $album);

    return $album;
  }

}
