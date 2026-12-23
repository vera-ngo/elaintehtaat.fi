<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Routing\RouteMatch;
use Drupal\elaintehtaat\Controller\MediaPageController;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Hook\AlbumMetaHooks;
use Drupal\elaintehtaat\Hook\FallbackLanguageHooks;
use Drupal\elaintehtaat\Hook\MediaTileHooks;
use Drupal\elaintehtaat\Language\FallbackLanguage;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests the lang attribute on content shown in place of a missing translation.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class FallbackLanguageTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'content_translation',
    // The media page shows the image in a responsive image style.
    'breakpoint',
    'responsive_image',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fi')->save();
    // The language module adds its path processor, which puts the language
    // prefix on links, only to a container built for a multilingual site.
    $this->container->get('kernel')->rebuildContainer();

    $translation_manager = $this->container->get('content_translation.manager');
    $translation_manager->setEnabled('node', Album::BUNDLE, TRUE);
    $translation_manager->setEnabled('media', Image::BUNDLE, TRUE);
    // Enabling translation adds content_translation's fields to the entity
    // types, which the tables installed above do not have yet.
    $this->container->get('entity_type.bundle.info')->clearCachedBundles();
    $field_manager = $this->container->get('entity_field.manager');
    $field_manager->clearCachedFieldDefinitions();
    $update_manager = $this->container->get('entity.definition_update_manager');
    foreach (['node', 'media'] as $entity_type_id) {
      foreach ($field_manager->getFieldStorageDefinitions($entity_type_id) as $name => $definition) {
        if ($definition->getProvider() === 'content_translation') {
          $update_manager->installFieldStorageDefinition($name, $entity_type_id, 'content_translation', $definition);
        }
      }
    }

    $this->container->get(EntityDisplayRepositoryInterface::class)
      ->getViewDisplay('media', Image::BUNDLE, MediaTileHooks::VIEW_MODE)
      ->setComponent('field_caption', ['type' => 'text_default'])
      // An untranslatable text field.
      ->setComponent('field_author', ['type' => 'string'])
      ->save();

    $this->setUpCurrentUser(permissions: ['access content', 'view media']);
  }

  /**
   * The text fields of a Finnish-only album on an English page are marked.
   */
  public function testFallbackFieldsGetLang(): void {
    $album = $this->createAlbum(['title' => 'Kettutarha', 'langcode' => 'fi']);

    // The full view mode leaves the title to the page title.
    $build = $this->buildEntity($album, 'teaser');

    $this->assertSame('fi', $build['title']['#attributes']['lang']);
    $this->assertContains(FallbackLanguage::CACHE_CONTEXT, $build['#cache']['contexts']);
    // The author and the date are translatable too, but not text.
    $this->assertArrayNotHasKey('#attributes', $build['uid']);
    $this->assertArrayNotHasKey('#attributes', $build['created']);
  }

  /**
   * An album with a translation in the page's language is not marked.
   */
  public function testTranslatedEntityGetsNoLang(): void {
    $album = $this->createAlbum(['title' => 'Kettutarha', 'langcode' => 'fi']);
    $album->addTranslation('en', ['title' => 'Fox farm'])->save();

    $build = $this->buildEntity($album);

    $this->assertArrayNotHasKey('lang', $build['title']['#attributes'] ?? []);
    // The context is there either way, so a cached build cannot leak between
    // languages.
    $this->assertContains(FallbackLanguage::CACHE_CONTEXT, $build['#cache']['contexts']);
  }

  /**
   * The page title of a Finnish-only entity is marked on its own page.
   */
  public function testPageTitle(): void {
    $finnish = $this->createAlbum(['langcode' => 'fi']);
    $english = $this->createAlbum(['langcode' => 'en']);
    $media = $this->createImageMedia('Kuva', ['langcode' => 'fi']);
    $route = new Route('/node/{node}');

    $variables = $this->preprocessPageTitle(new RouteMatch('entity.node.canonical', $route, ['node' => $finnish]));
    $this->assertSame('fi', $variables['title_attributes']['lang']);

    $variables = $this->preprocessPageTitle(new RouteMatch('entity.node.canonical', $route, ['node' => $english]));
    $this->assertArrayNotHasKey('lang', $variables['title_attributes']);

    $variables = $this->preprocessPageTitle(new RouteMatch('elaintehtaat.media_page', new Route('/node/{node}/media/{media}'), [
      'node' => $english,
      'media' => $media,
    ]));
    $this->assertSame('fi', $variables['title_attributes']['lang']);

    $variables = $this->preprocessPageTitle(new RouteMatch('user.login', new Route('/user/login')));
    $this->assertArrayNotHasKey('lang', $variables['title_attributes']);
  }

  /**
   * The album link on a tile is marked when the album is only in Finnish.
   */
  public function testTileAlbumLink(): void {
    $media = $this->createImageMedia('Kuva', [
      'langcode' => 'fi',
      'field_caption' => ['value' => 'Kettu häkissä.', 'format' => 'plain_text'],
      'field_author' => 'Jane Doe',
    ]);
    $this->createAlbum(['title' => 'Kettutarha', 'langcode' => 'fi', 'field_album_media' => [$media]]);

    $build = $this->buildEntity($media, MediaTileHooks::VIEW_MODE);

    $this->assertSame('fi', $build['album']['#attributes']['lang']);
    $this->assertSame('fi', $build['field_caption']['#attributes']['lang']);
    // An untranslatable field is language neutral.
    $this->assertArrayHasKey('field_author', $build);
    $this->assertArrayNotHasKey('#attributes', $build['field_author']);
  }

  /**
   * The media page marks the caption, album title and collection title.
   */
  public function testMediaPage(): void {
    $media = $this->createImageMedia('Kuva', [
      'langcode' => 'fi',
      'field_caption' => ['value' => 'Kettu häkissä.', 'format' => 'plain_text'],
    ]);
    $collection = $this->createCollection(['langcode' => 'en']);
    $album = $this->createAlbum([
      'title' => 'Kettutarha',
      'langcode' => 'fi',
      'field_collection' => $collection,
      'field_album_media' => [$media],
    ]);
    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(MediaPageController::class);

    $build = $controller->build($album, $media);

    $this->assertSame('fi', $build['#props']['album_lang']);
    $this->assertSame('', $build['#props']['collection_lang']);
    $this->assertSame('fi', $build['#slots']['caption']['#attributes']['lang']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<span class="media-page__album-title" lang="fi">Kettutarha</span>', $html);
    $this->assertStringContainsString('<span class="media-page__album-collection faint">Fur farming</span>', $html);
  }

  /**
   * Links to a Finnish-only entity stay on the page's language.
   *
   * Core links an entity in its own language, so the album card on the
   * English albums page linked to the Finnish site.
   */
  public function testLinksStayInPageLanguage(): void {
    $collection = $this->createCollection(['langcode' => 'fi']);
    $media = $this->createImageMedia('Kuva', ['langcode' => 'fi']);
    $album = $this->createAlbum([
      'title' => 'Kettutarha',
      'langcode' => 'fi',
      'field_collection' => $collection,
      'field_album_media' => [$media],
    ]);
    $album_path = '/node/' . $album->id();
    $collection_path = '/node/' . $collection->id();
    // The Finnish site has a prefix in the test, so a link that left the page
    // language would start with it.
    $this->assertSame('/fi' . $album_path, $album->toUrl()->toString());

    $build = $this->buildEntity($album, 'teaser');
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    // The title link the album card is stretched over. Core's "Read more"
    // link still points to the Finnish site, but the site's teaser templates
    // do not print it.
    $this->assertStringContainsString('<a href="' . $album_path . '" rel="bookmark">', $html);

    $build = $this->buildEntity($album, AlbumMetaHooks::VIEW_MODE);
    $rows = $build[AlbumMetaHooks::EXTRA_FIELD]['#props']['rows'];
    $collection_row = array_find($rows, static fn (array $row): bool => $row['label'] === 'Collection');
    $this->assertSame($collection_path, $collection_row['items'][0]['url']);
    $this->assertContains(FallbackLanguage::CACHE_CONTEXT, $build['#cache']['contexts']);

    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(MediaPageController::class);
    $props = $controller->build($album, $media)['#props'];
    $this->assertSame($album_path, $props['album_url']);
    $this->assertSame($album_path, $props['close_url']);
  }

  /**
   * A translated entity links to its translation, as core links it.
   */
  public function testTranslatedEntityLinksToTranslation(): void {
    $album = $this->createAlbum(['title' => 'Kettutarha', 'langcode' => 'fi']);
    $album->addTranslation('en', ['title' => 'Fox farm'])->save();

    $build = $this->buildEntity($album, 'teaser');
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringContainsString('<a href="/node/' . $album->id() . '" rel="bookmark">', $html);
    $this->assertStringContainsString('Fox farm', $html);
  }

  /**
   * Runs the page title preprocess hook on the page of a route.
   */
  private function preprocessPageTitle(RouteMatch $route_match): array {
    $hooks = new FallbackLanguageHooks(
      $this->container->get(FallbackLanguage::class),
      $this->container->get(EntityRepositoryInterface::class),
      $route_match,
    );
    $variables = ['title_attributes' => []];
    $hooks->preprocessPageTitle($variables);
    return $variables;
  }

}
