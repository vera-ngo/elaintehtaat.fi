<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Hook;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\elaintehtaat\Album\OneAlbumPerMedia;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Plugin\Validation\Constraint\PublishedAlbumHasMediaConstraint;

/**
 * Lets an album be published only when it holds media.
 */
final class PublishedAlbumHooks {

  /**
   * Implements hook_entity_bundle_field_info_alter().
   */
  #[Hook('entity_bundle_field_info_alter')]
  public function entityBundleFieldInfoAlter(array &$fields, EntityTypeInterface $entity_type, string $bundle): void {
    $field = $fields[OneAlbumPerMedia::FIELD] ?? NULL;
    if ($entity_type->id() === 'node' && $bundle === Album::BUNDLE && $field instanceof FieldConfigInterface) {
      $field->addConstraint(PublishedAlbumHasMediaConstraint::PLUGIN_ID);
    }
  }

}
