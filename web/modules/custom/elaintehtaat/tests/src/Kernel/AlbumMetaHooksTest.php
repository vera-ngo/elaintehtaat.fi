<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Hook\AlbumMetaHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the metadata card of the album page.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumMetaHooksTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The card links to collections and terms, so the routes have to be there.
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * The card holds every fact the album has, in the order of the design.
   */
  public function testCardHoldsAlbumMetadata(): void {
    $collection = $this->createCollection(['title' => 'Pig farms 2022']);
    $licence = $this->createLicence();
    $publisher = $this->createPublisher('Vera', 'https://vera.example/');
    $pig = $this->createTerm(self::SPECIES_VOCABULARY, 'Pig');
    $cow = $this->createTerm(self::SPECIES_VOCABULARY, 'Cow');
    $meat = $this->createTerm(self::USE_VOCABULARY, 'Meat production');
    $album = $this->createAlbum([
      'field_collection' => $collection,
      'field_date' => '2022-05-14',
      'field_license' => $licence,
      'field_publisher' => $publisher,
      'field_species' => [$pig, $cow],
      'field_use' => [$meat],
    ]);

    $card = $this->card($album);

    $this->assertSame('elaintehtaat:meta-card', $card['#component']);
    $this->assertSame([
      [
        'label' => 'Date',
        'items' => [['text' => $this->formatted('2022-05-14')]],
      ],
      [
        'label' => 'Species',
        'items' => [
          ['text' => 'Pig', 'url' => AlbumMetaHooks::browseUrl(AlbumMetaHooks::SPECIES_FACET, (int) $pig->id())],
          ['text' => 'Cow', 'url' => AlbumMetaHooks::browseUrl(AlbumMetaHooks::SPECIES_FACET, (int) $cow->id())],
        ],
      ],
      [
        'label' => 'Use',
        'items' => [
          [
            'text' => 'Meat production',
            'url' => AlbumMetaHooks::browseUrl(AlbumMetaHooks::USE_FACET, (int) $meat->id()),
          ],
        ],
      ],
      [
        'label' => 'Collection',
        'items' => [
          ['text' => 'Pig farms 2022', 'url' => $collection->toUrl()->toString()],
          ['text' => '2022'],
        ],
        'separator' => ' · ',
      ],
      [
        'label' => 'Publisher',
        'items' => [['text' => 'Vera', 'url' => 'https://vera.example/']],
      ],
      [
        'label' => 'License',
        'items' => [[
          'text' => 'CC BY 4.0',
          'chip' => TRUE,
          'url' => 'https://creativecommons.org/licenses/by/4.0/',
          'rel' => 'license',
        ],
        ],
      ],
    ], $card['#props']['rows']);
  }

  /**
   * Terms link to the browse page with the term as the active facet value.
   */
  public function testTermsLinkToBrowsePage(): void {
    $meat = $this->createTerm(self::USE_VOCABULARY, 'Meat production');
    $album = $this->createAlbum(['field_use' => [$meat]]);

    $url = $this->card($album)['#props']['rows'][0]['items'][0]['url'];

    $this->assertStringEndsWith('/selaa?f%5B0%5D=kaytto%3A' . $meat->id(), $url);
  }

  /**
   * The card depends on everything it names.
   */
  public function testCardDependsOnWhatItNames(): void {
    $collection = $this->createCollection();
    $licence = $this->createLicence();
    $species = $this->createTerm(self::SPECIES_VOCABULARY, 'Pig');
    $album = $this->createAlbum([
      'field_collection' => $collection,
      'field_license' => $licence,
      'field_species' => [$species],
    ]);

    $build = $this->buildEntity($album, AlbumMetaHooks::VIEW_MODE);

    $this->assertContains('node:' . $collection->id(), $build['#cache']['tags']);
    $this->assertContains('taxonomy_term:' . $licence->id(), $build['#cache']['tags']);
    $this->assertContains('taxonomy_term:' . $species->id(), $build['#cache']['tags']);
  }

  /**
   * A publisher without a website is plain text.
   */
  public function testPublisherWithoutLink(): void {
    $album = $this->createAlbum(['field_publisher' => $this->createPublisher()]);

    $this->assertSame([
      ['label' => 'Publisher', 'items' => [['text' => 'Vera']]],
    ], $this->card($album)['#props']['rows']);
  }

  /**
   * A licence with nowhere to link to stays a plain chip.
   */
  public function testLicenceWithoutLink(): void {
    $album = $this->createAlbum([
      'field_license' => $this->createLicence('Editorial use only', NULL),
    ]);

    $rows = $this->card($album)['#props']['rows'];

    $this->assertSame([
      ['label' => 'License', 'items' => [['text' => 'Editorial use only', 'chip' => TRUE]]],
    ], $rows);
  }

  /**
   * Fields the album has no value for get no row of their own.
   */
  public function testEmptyFieldsAreLeftOut(): void {
    $collection = $this->createCollection();
    $album = $this->createAlbum(['field_collection' => $collection]);

    // No album date, so nothing dates the collection either.
    $this->assertSame([
      [
        'label' => 'Collection',
        'items' => [['text' => 'Fur farming', 'url' => $collection->toUrl()->toString()]],
        'separator' => ' · ',
      ],
    ], $this->card($album)['#props']['rows']);
  }

  /**
   * An album with nothing to say gets no card at all.
   */
  public function testAlbumWithoutMetadataGetsNoCard(): void {
    $build = $this->buildEntity($this->createAlbum(), AlbumMetaHooks::VIEW_MODE);

    $this->assertArrayNotHasKey(AlbumMetaHooks::EXTRA_FIELD, $build);
  }

  /**
   * The card belongs to the album page, not to listings.
   */
  public function testOtherViewModesAreUntouched(): void {
    $album = $this->createAlbum([
      'field_collection' => $this->createCollection(),
      'field_date' => '2022-05-14',
    ]);

    $build = $this->buildEntity($album, 'teaser');

    $this->assertArrayNotHasKey(AlbumMetaHooks::EXTRA_FIELD, $build);
  }

  /**
   * The card of an album.
   */
  private function card(Album $album): array {
    $build = $this->buildEntity($album, AlbumMetaHooks::VIEW_MODE);
    $this->assertArrayHasKey(AlbumMetaHooks::EXTRA_FIELD, $build);

    return $build[AlbumMetaHooks::EXTRA_FIELD];
  }

  /**
   * A date as the card writes it.
   *
   * A date-only field stores its value at noon UTC, which is the timestamp the
   * card formats.
   *
   * @see \Drupal\Core\Datetime\DrupalDateTime::setDefaultDateTime()
   */
  private function formatted(string $date): string {
    return $this->container->get(DateFormatterInterface::class)
      ->format((int) strtotime($date . ' 12:00:00 UTC'), AlbumMetaHooks::DATE_FORMAT);
  }

}
