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
 * filled later. The album media field is shared by all translations, so
 * it must hold media while any translation is published. Added to the field
 * by OneAlbumPerMediaHooks.
 *
 * @see \Drupal\elaintehtaat\Hook\OneAlbumPerMediaHooks::entityBundleFieldInfoAlter()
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
    public string $message = 'An album needs at least one media item while it is published in any language. Add media, or unpublish the album in every language.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
