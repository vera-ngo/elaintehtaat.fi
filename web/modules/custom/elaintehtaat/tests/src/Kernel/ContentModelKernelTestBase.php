<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Tests\elaintehtaat\Traits\ContentModelTrait;

/**
 * Base class for kernel tests that run on the site's content model.
 *
 * List only the modules a test needs beyond the content model in its own
 * $modules: the lists of the whole class hierarchy are enabled.
 */
abstract class ContentModelKernelTestBase extends KernelTestBase {

  use ContentModelTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'file',
    'image',
    'datetime',
    'node',
    'media',
    // Stands in for Bunny Stream as the source of the video media type.
    'media_test_source',
    'taxonomy',
    'link',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installContentModel();
  }

}
