<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A published album holds at least one media item.
 *
 * An unpublished album may be empty, so that it can be saved as a draft and
 * filled later. Added to the album media field by PublishedAlbumHooks.
 *
 * @see \Drupal\elaintehtaat\Hook\PublishedAlbumHooks
 */
#[Constraint(
  id: self::PLUGIN_ID,
  label: new TranslatableMarkup('Published album has media', [], ['context' => 'Validation']),
)]
final class PublishedAlbumHasMediaConstraint extends SymfonyConstraint {

  /**
   * The plugin ID.
   */
  public const string PLUGIN_ID = 'PublishedAlbumHasMedia';

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'An album needs at least one media item before it can be published. Add media, or save the album unpublished.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
