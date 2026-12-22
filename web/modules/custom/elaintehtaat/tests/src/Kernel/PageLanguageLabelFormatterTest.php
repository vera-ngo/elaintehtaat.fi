<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\elaintehtaat\Entity\Album;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the label formatter that follows the page's language.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class PageLanguageLabelFormatterTest extends ContentModelKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'content_translation',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fi')->save();

    $translation_manager = $this->container->get('content_translation.manager');
    $translation_manager->setEnabled('node', Album::BUNDLE, TRUE);
    $translation_manager->setEnabled('taxonomy_term', self::SPECIES_VOCABULARY, TRUE);
    // Enabling translation adds content_translation's fields to the entity
    // types, which the tables installed above do not have yet.
    $this->container->get('entity_type.bundle.info')->clearCachedBundles();
    $field_manager = $this->container->get('entity_field.manager');
    $field_manager->clearCachedFieldDefinitions();
    $update_manager = $this->container->get('entity.definition_update_manager');
    foreach (['node', 'taxonomy_term'] as $entity_type_id) {
      foreach ($field_manager->getFieldStorageDefinitions($entity_type_id) as $name => $definition) {
        if ($definition->getProvider() === 'content_translation') {
          $update_manager->installFieldStorageDefinition($name, $entity_type_id, 'content_translation', $definition);
        }
      }
    }

    $this->container->get(EntityDisplayRepositoryInterface::class)
      ->getViewDisplay('node', Album::BUNDLE, 'teaser')
      ->setComponent('field_species', [
        'type' => 'elaintehtaat_page_language_label',
        'settings' => ['link' => FALSE],
      ])
      ->save();

    $this->setUpCurrentUser(permissions: ['access content']);
  }

  /**
   * A Finnish-only album names its translated term in the page's language.
   */
  public function testLabelFollowsThePageLanguage(): void {
    $pig = $this->createTerm(self::SPECIES_VOCABULARY, 'Sika', 'fi');
    $pig->addTranslation('en', ['name' => 'Pig'])->save();
    $album = $this->createAlbum(['langcode' => 'fi', 'field_species' => [$pig]]);

    $build = $this->buildEntity($album, 'teaser');

    $this->assertSame('Pig', $build['field_species'][0]['#plain_text']);
    $this->assertContains('taxonomy_term:' . $pig->id(), $build['field_species'][0]['#cache']['tags']);
    $this->assertContains('languages:language_content', $build['field_species'][0]['#cache']['contexts']);
  }

}
