<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Unit;

use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\Core\Routing\RoutingEvents;
use Drupal\elaintehtaat\Routing\CanvasPageTranslationRouteSubscriber;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Tests that canvas page translation routes become admin routes.
 */
#[Group('elaintehtaat')]
class CanvasPageTranslationRouteSubscriberTest extends UnitTestCase {

  /**
   * Only the canvas page translation routes are altered.
   */
  public function testAlterRoutes(): void {
    $collection = new RouteCollection();
    $collection->add('entity.canvas_page.content_translation_overview', new Route('/page/{canvas_page}/translations', [], [], ['_admin_route' => FALSE]));
    $collection->add('entity.canvas_page.content_translation_add', new Route('/page/{canvas_page}/translations/add', [], [], ['_admin_route' => FALSE]));
    $collection->add('entity.canvas_page.canonical', new Route('/page/{canvas_page}', [], [], ['_admin_route' => FALSE]));
    $collection->add('entity.node.content_translation_overview', new Route('/node/{node}/translations', [], [], ['_admin_route' => FALSE]));

    (new CanvasPageTranslationRouteSubscriber())->onAlterRoutes(new RouteBuildEvent($collection));

    $this->assertTrue($collection->get('entity.canvas_page.content_translation_overview')->getOption('_admin_route'));
    $this->assertTrue($collection->get('entity.canvas_page.content_translation_add')->getOption('_admin_route'));
    $this->assertFalse($collection->get('entity.canvas_page.canonical')->getOption('_admin_route'));
    $this->assertFalse($collection->get('entity.node.content_translation_overview')->getOption('_admin_route'));
  }

  /**
   * The subscriber runs after content translation's own subscriber.
   */
  public function testPriority(): void {
    $events = CanvasPageTranslationRouteSubscriber::getSubscribedEvents();
    $this->assertLessThan(-210, $events[RoutingEvents::ALTER][1]);
  }

}
