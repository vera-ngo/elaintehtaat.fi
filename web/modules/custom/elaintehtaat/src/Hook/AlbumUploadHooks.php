<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Hook;

use Drupal\Core\Entity\ContentEntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\elaintehtaat\Album\AlbumUploadHandlers;
use Drupal\elaintehtaat\Album\VideoUploadHandler;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\elaintehtaat\Entity\Video;

/**
 * Adds a drop zone for images and videos to the album form.
 *
 * Each dropped file is sent to the upload endpoint on its own, which creates
 * a published media item. The script then hands the new media to the media
 * library widget, as the media library modal does, so the album save stores
 * them like any other item. The form needs no submit handler of its own.
 *
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 */
final class AlbumUploadHooks {

  use StringTranslationTrait;

  /**
   * The album field the uploaded media goes into.
   */
  public const string FIELD = 'field_album_media';

  /**
   * The key of the drop zone in the form, and of its settings.
   */
  public const string KEY = 'album_upload';

  /**
   * How many images are sent at the same time.
   */
  public const int IMAGE_CONCURRENCY = 3;

  /**
   * What the file picker offers, per media type.
   */
  private const array ACCEPT = [
    Image::BUNDLE => 'image/*',
    Video::BUNDLE => 'video/*',
  ];

  public function __construct(
    private readonly AlbumUploadHandlers $handlers,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for the album add and edit forms.
   */
  #[Hook('form_node_album_form_alter')]
  #[Hook('form_node_album_edit_form_alter')]
  public function albumFormAlter(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof ContentEntityFormInterface) {
      return;
    }
    // The media field is shared by all translations, so it is edited only
    // with the original.
    if (!$form_object->getEntity() instanceof Album || !$form_object->isDefaultFormLangcode($form_state)) {
      return;
    }
    if (!isset($form[self::FIELD]) || ($form[self::FIELD]['#access'] ?? TRUE) === FALSE) {
      return;
    }

    $urls = $this->handlers->uploadUrls($this->currentUser);
    if ($urls === []) {
      return;
    }

    $form[self::KEY] = $this->dropZone($urls);
    $form[self::KEY]['#weight'] = ($form[self::FIELD]['#weight'] ?? 0) + 0.001;
  }

  /**
   * The drop zone, for the media types the user may upload.
   *
   * @param array<string, string> $urls
   *   The upload URLs, keyed by media type.
   */
  private function dropZone(array $urls): array {
    $images = isset($urls[Image::BUNDLE]);
    $videos = isset($urls[Video::BUNDLE]);
    $title = match (TRUE) {
      $images && $videos => $this->t('Add images and videos'),
      $videos => $this->t('Add videos'),
      default => $this->t('Add images'),
    };
    $input_id = 'album-upload-input';

    $libraries = ['elaintehtaat/album_upload'];
    if ($videos) {
      $libraries[] = implode('/', VideoUploadHandler::UPLOADER);
    }

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['album-upload'],
        'data-album-upload' => '',
      ],
      '#attached' => [
        'library' => $libraries,
        'drupalSettings' => [
          'elaintehtaatAlbumUpload' => [
            'urls' => $urls,
            // The widget's ID when the field is at the top of the form, as on
            // the album form.
            'widget' => self::FIELD,
            'imageConcurrency' => self::IMAGE_CONCURRENCY,
          ],
        ],
      ],
      'zone' => [
        '#type' => 'html_tag',
        '#tag' => 'label',
        '#attributes' => [
          'for' => $input_id,
          'class' => ['album-upload__zone'],
        ],
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $title,
          '#attributes' => ['class' => ['album-upload__title']],
        ],
        'description' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $this->t('Drop files here or click to choose them. They are added to the end of the album. Write the alt texts and other details afterwards through the edit link of each item.'),
          '#attributes' => ['class' => ['album-upload__description']],
        ],
      ],
      // No name: the files are sent by the script, never with the form.
      'input' => [
        '#type' => 'html_tag',
        '#tag' => 'input',
        '#attributes' => [
          'type' => 'file',
          'id' => $input_id,
          'multiple' => 'multiple',
          'accept' => implode(',', array_intersect_key(self::ACCEPT, $urls)),
          'class' => ['album-upload__input', 'visually-hidden'],
        ],
      ],
      'status' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#value' => '',
        '#attributes' => [
          'class' => ['album-upload__status'],
          'role' => 'status',
          'aria-live' => 'polite',
        ],
      ],
      'files' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        '#value' => '',
        '#attributes' => ['class' => ['album-upload__files']],
      ],
    ];
  }

}
