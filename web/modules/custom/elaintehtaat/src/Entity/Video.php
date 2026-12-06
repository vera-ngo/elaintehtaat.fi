<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Entity;

use Drupal\bunny_stream\BunnyStreamLibraryInterface;
use Drupal\bunny_stream\BunnyStreamSourceInterface;
use Drupal\bunny_stream\Plugin\media\Source\BunnyStreamSource;

/**
 * Bundle class for video media, hosted on Bunny Stream.
 *
 * @see \Drupal\elaintehtaat\Hook\BundleClassHooks
 */
class Video extends AlbumMedia {

  /**
   * The media type this class is the bundle class of.
   */
  public const string BUNDLE = 'video';

  /**
   * The GUID of the Bunny Stream video, once it has one.
   *
   * @return string|null
   *   The GUID, or NULL when the media has no Bunny video: its source is not
   *   Bunny Stream, the field is empty or the upload is still pending.
   */
  public function getBunnyGuid(): ?string {
    $source = $this->getSource();
    if (!$source instanceof BunnyStreamSource) {
      return NULL;
    }
    $guid = (string) $source->getSourceFieldValue($this);

    return $guid === '' || $guid === BunnyStreamSourceInterface::PENDING_UPLOAD ? NULL : $guid;
  }

  /**
   * The Bunny Stream library the video is in, if its source is Bunny Stream.
   */
  public function getBunnyLibrary(): ?BunnyStreamLibraryInterface {
    $source = $this->getSource();

    return $source instanceof BunnyStreamSource ? $source->getLibrary() : NULL;
  }

  /**
   * The CDN URL of the file the video was uploaded as, if it is on Bunny.
   *
   * Bunny keeps the file only when the library has "Keep original files" on.
   */
  public function getOriginalUrl(): ?string {
    $guid = $this->getBunnyGuid();
    $hostname = (string) $this->getBunnyLibrary()?->get('cdn_hostname');
    if ($guid === NULL || $hostname === '') {
      return NULL;
    }
    if (!preg_match('#^https?://#', $hostname)) {
      $hostname = 'https://' . $hostname;
    }

    return rtrim($hostname, '/') . '/' . $guid . '/original';
  }

}
