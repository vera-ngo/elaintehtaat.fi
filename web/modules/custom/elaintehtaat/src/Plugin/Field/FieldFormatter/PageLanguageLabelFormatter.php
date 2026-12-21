<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceLabelFormatter;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Shows the labels of referenced entities in the page's language.
 *
 * Core shows referenced entities in the language of the referring entity. An
 * album only in Finnish would then name its translated terms in Finnish on the
 * Swedish page too.
 *
 * @see \Drupal\Core\Entity\Entity\EntityViewDisplay::buildMultiple()
 */
#[FieldFormatter(
  id: 'elaintehtaat_page_language_label',
  label: new TranslatableMarkup('Label (page language)'),
  description: new TranslatableMarkup("Display the label of the referenced entities in the page's language."),
  field_types: [
    'entity_reference',
  ],
)]
final class PageLanguageLabelFormatter extends EntityReferenceLabelFormatter {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    // Without a langcode the entity repository takes the content language of
    // the page and adds its cache context.
    return parent::viewElements($items, '');
  }

}
