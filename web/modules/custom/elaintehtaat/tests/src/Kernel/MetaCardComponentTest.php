<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Render\RendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the meta card component.
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class MetaCardComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * The card renders its rows as the cases expect.
   *
   * @param array $rows
   *   The rows prop.
   * @param list<string> $contains
   *   Markup the card must hold.
   * @param list<string> $not_contains
   *   Markup the card must not hold.
   */
  #[DataProvider('cardProvider')]
  public function testRendersCard(array $rows, array $contains, array $not_contains = []): void {
    $html = $this->renderCard($rows);

    foreach ($contains as $needle) {
      $this->assertStringContainsString($needle, $html);
    }
    foreach ($not_contains as $needle) {
      $this->assertStringNotContainsString($needle, $html);
    }
  }

  /**
   * Rows to render, with the markup expected and not expected in the card.
   */
  public static function cardProvider(): \Generator {
    yield 'rows print their label against their values' => [
      [
        ['label' => 'Date', 'items' => [['text' => '14.5.2022']]],
        ['label' => 'Species', 'items' => [['text' => 'Pig', 'url' => '/taxonomy/term/1']]],
      ],
      [
        'class="meta-card"',
        '<dt>Date</dt>',
        '14.5.2022',
        '<a href="/taxonomy/term/1">Pig</a>',
      ],
    ];
    yield 'values are joined, by a comma unless told otherwise' => [
      [
        ['label' => 'Species', 'items' => [['text' => 'Pig'], ['text' => 'Cow']]],
        ['label' => 'Project', 'items' => [['text' => 'Pig farms'], ['text' => '2022']], 'separator' => ' · '],
      ],
      ['Pig, Cow', 'Pig farms · 2022'],
    ];
    yield 'a chip with a URL links out' => [
      [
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
      ['<a class="meta-card__chip" href="https://creativecommons.org/licenses/by/4.0/" rel="license">CC BY 4.0</a>'],
    ];
    yield 'a chip without a URL stays plain text' => [
      [
        ['label' => 'License', 'items' => [['text' => 'Editorial use only', 'chip' => TRUE]]],
      ],
      ['<span class="meta-card__chip">Editorial use only</span>'],
      ['<a'],
    ];
    yield 'a note qualifies the values of its row' => [
      [
        ['label' => 'Location', 'items' => [['text' => 'Jokioinen']], 'note' => 'Coarse location'],
      ],
      ['<span class="meta-card__note">Coarse location</span>'],
    ];
    yield 'values are escaped' => [
      [
        ['label' => 'Species', 'items' => [['text' => 'Pig <script>']]],
      ],
      [],
      ['<script>'],
    ];
  }

  /**
   * Renders the component with the given rows.
   */
  private function renderCard(array $rows): string {
    $build = [
      '#type' => 'component',
      '#component' => 'elaintehtaat:meta-card',
      '#props' => ['rows' => $rows],
    ];

    return (string) $this->container->get(RendererInterface::class)->renderRoot($build);
  }

}
