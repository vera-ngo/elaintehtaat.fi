<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Routing\RequestContext;
use Drupal\KernelTests\KernelTestBase as CoreKernelTestBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base class for kernel tests.
 */
abstract class KernelTestBase extends CoreKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'path_alias',
    'token',
    'pathauto',
    'search_api',
    // A dependency of the module that its services use: the album upload
    // handlers store files with it.
    'file',
    'elaintehtaat',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // Saving a node runs the alias hooks.
    $this->installEntitySchema('path_alias');
  }

  /**
   * Makes a request to the path the current one, matched to its route.
   *
   * The request is matched the way the HTTP kernel does it, so the route match
   * and the request attributes carry the upcast entities.
   */
  protected function visit(string $path): Request {
    $request = Request::create($path);
    $stack = $this->container->get('request_stack');
    // Kernel test teardown reads the session off the current request.
    $request->setSession($stack->getCurrentRequest()->getSession());
    $stack->push($request);
    $this->container->get(RequestContext::class)->fromRequest($request);
    $processed = $this->container->get('path_processor_manager')->processInbound($path, $request);
    $this->container->get('path.current')->setPath($processed, $request);
    $request->attributes->add($this->container->get('router.no_access_checks')->matchRequest($request));
    $this->container->get('current_route_match')->resetRouteMatch();

    return $request;
  }

}
