<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Plugin\Validation\Constraint;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the PublishedAlbumHasMedia constraint.
 */
final class PublishedAlbumHasMediaConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof PublishedAlbumHasMediaConstraint);
    if (!$value instanceof FieldItemListInterface || !$value->isEmpty()) {
      return;
    }
    $album = $value->getEntity();
    if (!$album instanceof NodeInterface) {
      return;
    }
    // The media field is not translatable: every translation shares it, and
    // its entity is always the original. Check every translation's status,
    // not only the original's.
    foreach (array_keys($album->getTranslationLanguages()) as $langcode) {
      if ($album->getTranslation($langcode)->isPublished()) {
        $this->context->addViolation($constraint->message);
        return;
      }
    }
  }

}
