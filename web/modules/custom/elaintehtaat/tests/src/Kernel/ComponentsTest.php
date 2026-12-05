<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the module's single-directory components.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class ComponentsTest extends KernelTestBase {

  /**
   * The component renders its props as the cases expect.
   *
   * @param string $component
   *   The component ID.
   * @param array $props
   *   The props.
   * @param list<string> $contains
   *   Markup the component must render.
   * @param list<string> $not_contains
   *   Markup the component must not render.
   */
  #[DataProvider('componentProvider')]
  public function testRendersComponent(string $component, array $props, array $contains, array $not_contains = []): void {
    $build = ['#type' => 'component', '#component' => $component, '#props' => $props];
    $html = (string) $this->container->get(RendererInterface::class)->renderRoot($build);

    foreach ($contains as $needle) {
      $this->assertStringContainsString($needle, $html);
    }
    foreach ($not_contains as $needle) {
      $this->assertStringNotContainsString($needle, $html);
    }
  }

  /**
   * Props to render, with the markup expected and not expected.
   */
  public static function componentProvider(): \Generator {
    yield 'text: formatted text with style and tone classes' => [
      'elaintehtaat:text',
      [
        'text' => Markup::create('<p>Hei <strong>maailma</strong></p>'),
        'style' => 'lede',
        'tone' => 'muted',
      ],
      ['class="text text--lede text--tone-muted"', '<p>Hei <strong>maailma</strong></p>'],
    ];
    yield 'meta card: rows print their label against their values' => [
      'elaintehtaat:meta-card',
      [
        'rows' => [
          ['label' => 'Date', 'items' => [['text' => '14.5.2022']]],
          ['label' => 'Species', 'items' => [['text' => 'Pig', 'url' => '/taxonomy/term/1']]],
        ],
      ],
      ['class="meta-card"', '<dt>Date</dt>', '14.5.2022', '<a href="/taxonomy/term/1">Pig</a>'],
    ];
    yield 'meta card: values are joined, by a comma unless told otherwise' => [
      'elaintehtaat:meta-card',
      [
        'rows' => [
          ['label' => 'Species', 'items' => [['text' => 'Pig'], ['text' => 'Cow']]],
          ['label' => 'Collection', 'items' => [['text' => 'Pig farms'], ['text' => '2022']], 'separator' => ' · '],
        ],
      ],
      ['Pig, Cow', 'Pig farms · 2022'],
    ];
    yield 'meta card: a chip with a URL links out' => [
      'elaintehtaat:meta-card',
      [
        'rows' => [
          [
            'label' => 'License',
            'items' => [
              [
                'text' => 'CC BY 4.0',
                'url' => 'https://creativecommons.org/licenses/by/4.0/',
                'rel' => 'license',
                'chip' => TRUE,
              ],
            ],
          ],
        ],
      ],
      ['<a class="meta-card__chip" href="https://creativecommons.org/licenses/by/4.0/" rel="license">CC BY 4.0</a>'],
    ];
    yield 'meta card: a chip without a URL stays plain text' => [
      'elaintehtaat:meta-card',
      ['rows' => [['label' => 'License', 'items' => [['text' => 'Editorial use only', 'chip' => TRUE]]]]],
      ['<span class="meta-card__chip">Editorial use only</span>'],
      ['<a'],
    ];
    yield 'meta card: a note qualifies the values of its row' => [
      'elaintehtaat:meta-card',
      ['rows' => [['label' => 'Location', 'items' => [['text' => 'Jokioinen']], 'note' => 'Coarse location']]],
      ['<span class="meta-card__note">Coarse location</span>'],
    ];
    yield 'meta card: values are escaped' => [
      'elaintehtaat:meta-card',
      ['rows' => [['label' => 'Species', 'items' => [['text' => 'Pig <script>']]]]],
      [],
      ['<script>'],
    ];
  }

}
