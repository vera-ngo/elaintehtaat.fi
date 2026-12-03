<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\elaintehtaat\Album\OneAlbumPerMedia;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Plugin\Validation\Constraint\OneAlbumPerMediaConstraint;
use Drupal\elaintehtaat\Plugin\Validation\Constraint\PublishedAlbumHasMediaConstraint;
use Drupal\media_library\MediaLibraryState;
use Drupal\node\NodeInterface;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;

/**
 * Keeps every media item in at most one album.
 *
 * - Forms and APIs that validate get a violation on the album media field.
 * - Code that saves an album without validating gets an exception, except
 *   for a revision revert, which always goes through.
 * - The media library opened from an album hides media other albums hold and
 *   media the album's widget already holds.
 * - The status report lists media still in several albums from before.
 *
 * It also attaches the rule that a published album holds media, which lives
 * on the same field.
 *
 * @see \Drupal\elaintehtaat\Album\OneAlbumPerMedia
 */
final class OneAlbumPerMediaHooks {

  use StringTranslationTrait;

  /**
   * The opener the media library widget uses.
   */
  private const string WIDGET_OPENER = 'media_library.opener.field_widget';

  /**
   * The opener parameter that names the media the widget already holds.
   */
  private const string SELECTED_PARAMETER = 'elaintehtaat_selected';

  /**
   * How many media items the status report names.
   */
  private const int REPORT_LIMIT = 20;

  /**
   * The revert forms of node revisions, which save without validating.
   */
  private const array REVERT_FORMS = [
    'node_revision_revert_confirm',
    'node_revision_revert_translation_confirm',
  ];

  /**
   * IDs of the albums a revert form is about to save, as keys.
   *
   * @var array<string, true>
   */
  private static array $reverting = [];

  public function __construct(
    private readonly OneAlbumPerMedia $rule,
    private readonly Connection $database,
  ) {}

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
      $field->addConstraint(OneAlbumPerMediaConstraint::PLUGIN_ID);
      $field->addConstraint(PublishedAlbumHasMediaConstraint::PLUGIN_ID);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for node entities.
   */
  #[Hook('node_presave')]
  public function nodePresave(NodeInterface $node): void {
    if ($node->bundle() !== Album::BUNDLE) {
      return;
    }
    if (!$node->isNew() && isset(self::$reverting[(string) $node->id()])) {
      // A revert goes through even if it brings back media another album has
      // taken since; the status report lists the media until it is resolved.
      unset(self::$reverting[(string) $node->id()]);
      return;
    }
    $violations = $this->rule->violations($node, $node->getOriginal());
    if ($violations === []) {
      return;
    }

    $parts = [];
    foreach ($violations as $media_id => $album_id) {
      $parts[] = $album_id === NULL
        ? sprintf('media %s is in the album more than once', $media_id)
        : sprintf('media %s is already in album %s', $media_id, $album_id);
    }
    throw new \LogicException(sprintf(
      'A media item belongs to at most one album. Album %s not saved: %s.',
      $node->isNew() ? '(new)' : $node->id(),
      implode('; ', $parts),
    ));
  }

  /**
   * Implements hook_form_alter().
   *
   * Lets the node revision revert forms save an album against the rule.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    if (in_array($form_id, self::REVERT_FORMS, TRUE)) {
      array_unshift($form['#submit'], [self::class, 'allowRevert']);
    }
  }

  /**
   * Submit handler that runs before a revert form saves the revision.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function allowRevert(array &$form, FormStateInterface $form_state): void {
    $revision = $form_state->getBuildInfo()['args'][0] ?? NULL;
    if ($revision instanceof NodeInterface && $revision->bundle() === Album::BUNDLE) {
      self::$reverting[(string) $revision->id()] = TRUE;
    }
  }

  /**
   * Implements hook_field_widget_single_element_WIDGET_TYPE_form_alter().
   *
   * Tells the media library which media the album's widget already holds, as
   * the form stands, so the library can hide it.
   *
   * @param array<string, mixed> $element
   *   The widget element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $context
   *   The widget context.
   */
  #[Hook('field_widget_single_element_media_library_widget_form_alter')]
  public function mediaLibraryWidgetFormAlter(array &$element, FormStateInterface $form_state, array $context): void {
    $items = $context['items'] ?? NULL;
    $state = $element['open_button']['#media_library_state'] ?? NULL;
    if (
      !$items instanceof FieldItemListInterface
      || !$state instanceof MediaLibraryState
      || $items->getEntity()->getEntityTypeId() !== 'node'
      || $items->getEntity()->bundle() !== Album::BUNDLE
      || $items->getName() !== OneAlbumPerMedia::FIELD
    ) {
      return;
    }
    $selected = array_unique(array_filter(array_map(
      static fn (mixed $id): string => (string) $id,
      array_column($items->getValue(), 'target_id'),
    )));
    if ($selected === []) {
      return;
    }

    // The opener parameters are part of the state's tamper-proof hash, so the
    // state is built anew rather than changed.
    $element['open_button']['#media_library_state'] = MediaLibraryState::create(
      $state->getOpenerId(),
      $state->getAllowedTypeIds(),
      $state->getSelectedTypeId(),
      $state->getAvailableSlots(),
      $state->getOpenerParameters() + [self::SELECTED_PARAMETER => implode(',', $selected)],
    );
  }

  /**
   * Implements hook_views_query_alter().
   *
   * Hides from the media library, when it is opened from an album's media
   * field, media held by other albums and media the album's widget already
   * holds. Media the album held when last saved but no longer does in the
   * form is offered again.
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if ($view->id() !== 'media_library' || !str_starts_with((string) $view->current_display, 'widget') || !$query instanceof Sql) {
      return;
    }
    try {
      $state = MediaLibraryState::fromRequest($view->getRequest());
    }
    catch (\InvalidArgumentException) {
      // A preview in the Views UI has no media library state.
      return;
    }
    $parameters = $state->getOpenerParameters();
    if (
      $state->getOpenerId() !== self::WIDGET_OPENER
      || ($parameters['entity_type_id'] ?? NULL) !== 'node'
      || ($parameters['bundle'] ?? NULL) !== Album::BUNDLE
      || ($parameters['field_name'] ?? NULL) !== OneAlbumPerMedia::FIELD
    ) {
      return;
    }

    $table = $this->rule->table();
    if ($table === NULL) {
      return;
    }
    [$table, $column] = $table;
    $held = $this->database->select($table, 'held')
      ->fields('held', [$column])
      ->condition('held.bundle', Album::BUNDLE)
      ->condition('held.deleted', 0);
    if (!empty($parameters['entity_id'])) {
      $held->condition('held.entity_id', $parameters['entity_id'], '<>');
    }
    // The condition takes a subquery as its value, which the Views query
    // passes on to the database layer untouched.
    $id_field = $view->storage->get('base_table') . '.mid';
    // @phpstan-ignore argument.type
    $query->addWhere('', $id_field, $held, 'NOT IN');

    $selected = array_filter(explode(',', (string) ($parameters[self::SELECTED_PARAMETER] ?? '')));
    if ($selected !== []) {
      $query->addWhere('', $id_field, array_values($selected), 'NOT IN');
    }
  }

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $media = $this->rule->mediaInSeveralAlbums();
    if ($media === []) {
      return [
        'elaintehtaat_one_album_per_media' => [
          'title' => $this->t('Media in several albums'),
          'value' => $this->t('None'),
          'severity' => RequirementSeverity::OK,
        ],
      ];
    }

    $items = [];
    foreach (array_slice($media, 0, self::REPORT_LIMIT, TRUE) as $media_id => $album_ids) {
      $links = array_map(
        static fn (string $id): string => Url::fromRoute('entity.node.edit_form', ['node' => $id])->toString(),
        $album_ids,
      );
      $items[] = $this->t('Media @media: @albums', [
        '@media' => $media_id,
        '@albums' => implode(', ', $links),
      ]);
    }

    return [
      'elaintehtaat_one_album_per_media' => [
        'title' => $this->t('Media in several albums'),
        'value' => $this->formatPlural(count($media), '1 media item', '@count media items'),
        'description' => [
          'intro' => [
            '#markup' => $this->t('A media item belongs to at most one album. Remove each of these from all albums but one, or duplicate the media if both albums need it.'),
          ],
          'list' => [
            '#theme' => 'item_list',
            '#items' => $items,
          ],
        ],
        'severity' => RequirementSeverity::Warning,
      ],
    ];
  }

}
