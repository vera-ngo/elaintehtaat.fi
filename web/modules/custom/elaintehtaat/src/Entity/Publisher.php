<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Entity;

use Drupal\Core\Url;
use Drupal\link\LinkItemInterface;
use Drupal\taxonomy\Entity\Term;

/**
 * Bundle class for publisher terms.
 *
 * A publisher is the organisation that publishes media, and is credited for it
 * after the author, if any.
 *
 * @see \Drupal\elaintehtaat\Hook\BundleClassHooks
 */
class Publisher extends Term {

  /**
   * The vocabulary this class is the bundle class of.
   */
  public const string BUNDLE = 'publisher';

  /**
   * Name of the publisher credited when neither media nor its album names one.
   */
  public const string DEFAULT_NAME = 'Vera';

  /**
   * The publisher's website, if it has one.
   */
  public function getUrl(): ?Url {
    if (!$this->hasField('field_publisher_link')) {
      return NULL;
    }
    $link = $this->get('field_publisher_link')->first();

    return $link instanceof LinkItemInterface && !$link->isEmpty() ? $link->getUrl() : NULL;
  }

}
