<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Licence;
use Drupal\elaintehtaat\Entity\Project;
use Drupal\media\MediaInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the bundle classes and the readings on them.
 *
 * The content model helpers assert that the site's own bundles get their
 * classes.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class BundleClassTest extends ContentModelKernelTestBase {

  /**
   * Bundles without a class of their own keep the core one.
   */
  public function testOtherBundlesKeepTheCoreClass(): void {
    $other = $this->createNode(['type' => 'other']);

    $this->assertNotInstanceOf(Album::class, $other);
    $this->assertNotInstanceOf(Project::class, $other);
    $this->assertNotInstanceOf(Licence::class, $this->createTerm(self::SPECIES_VOCABULARY, 'Fox'));
  }

  /**
   * An album is represented by its first item.
   */
  public function testAlbumCover(): void {
    $first = $this->createImageMedia('First');
    $album = $this->createAlbum(['field_album_media' => [$first, $this->createImageMedia('Second')]]);

    $this->assertSame($first->id(), $album->getCover()?->id());
  }

  /**
   * Entities without values of their own read as empty rather than failing.
   */
  public function testEntitiesWithoutValues(): void {
    $album = $this->createAlbum();
    $this->assertNull($album->getProject());
    $this->assertNull($album->getDate());
    $this->assertNull($album->getYear());
    $this->assertNull($album->getCover());
    $this->assertSame([], $album->getMedia());
    $this->assertSame([], $album->getViewableMedia());

    $media = $this->createImageMedia();
    $this->assertNull($media->getCaption());
    $this->assertNull($media->getYear());
    $this->assertSame('', $media->getAuthor());
    $this->assertNull($media->getLicence());
  }

  /**
   * A licence links to its terms when it has a link, and reads NULL when not.
   */
  public function testLicenceUrl(): void {
    $this->assertSame(
      'https://creativecommons.org/licenses/by/4.0/',
      $this->createLicence()->getUrl()?->toString(),
    );
    $this->assertNull($this->createLicence('All rights reserved', NULL)->getUrl());
  }

  /**
   * Media the user may not view is left out, and its cacheability collected.
   */
  public function testAlbumViewableMedia(): void {
    $this->setUpCurrentUser(permissions: ['view media']);
    $visible = $this->createImageMedia('Kuva');
    $hidden = $this->createImageMedia('Piilotettu', ['status' => 0]);

    $album = $this->createAlbum(['field_album_media' => [$hidden, $visible]]);

    $cache = new CacheableMetadata();
    $items = $album->getViewableMedia($cache);

    $this->assertSame(
      [$visible->id()],
      array_map(static fn (MediaInterface $item): ?string => $item->id(), $items),
    );
    $this->assertContains('user.permissions', $cache->getCacheContexts());
  }

}
