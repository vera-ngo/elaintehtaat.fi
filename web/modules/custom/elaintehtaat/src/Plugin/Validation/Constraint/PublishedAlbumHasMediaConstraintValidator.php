<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Plugin\Validation\Constraint;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\elaintehtaat\Entity\Album;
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
    if (!$value instanceof FieldItemListInterface) {
      return;
    }
    $album = $value->getEntity();
    if (!$album instanceof NodeInterface || $album->bundle() !== Album::BUNDLE) {
      return;
    }
    if ($album->isPublished() && $value->isEmpty()) {
      $this->context->addViolation($constraint->message);
    }
  }

}
