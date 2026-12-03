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
 *
 * The album media field is optional, so that an album can be saved as an
 * unpublished draft before it has media. Forms and APIs that validate refuse
 * to publish an empty album; code that saves without validating is trusted.
 *
 * @see \Drupal\elaintehtaat\Plugin\Validation\Constraint\PublishedAlbumHasMediaConstraint
 */
final class PublishedAlbumHooks {

  /**
   * Implements hook_entity_bundle_field_info_alter().
   *
   * @param array<string, \Drupal\Core\Field\FieldDefinitionInterface> $fields
   *   The fields of the bundle.
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle.
   */
  #[Hook('entity_bundle_field_info_alter')]
  public function entityBundleFieldInfoAlter(array &$fields, EntityTypeInterface $entity_type, string $bundle): void {
    if ($entity_type->id() !== 'node' || $bundle !== Album::BUNDLE) {
      return;
    }
    $field = $fields[OneAlbumPerMedia::FIELD] ?? NULL;
    if ($field instanceof FieldConfigInterface) {
      $field->addConstraint(PublishedAlbumHasMediaConstraint::PLUGIN_ID);
    }
  }

}
