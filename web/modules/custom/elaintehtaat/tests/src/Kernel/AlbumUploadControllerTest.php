<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Core\Access\CsrfRequestHeaderAccessCheck;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Logger\RfcLoggerTrait;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\elaintehtaat\Album\ImageUploadHandler;
use Drupal\media\Entity\Media;
use Drupal\Tests\elaintehtaat\Kernel\Support\TestUploadHandler;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the upload endpoint's own part, with a test handler for images.
 *
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class AlbumUploadControllerTest extends ContentModelKernelTestBase {

  /**
   * The endpoint for images.
   */
  private const string URL = '/album/upload/image';

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->getDefinition(ImageUploadHandler::class)
      ->setClass(TestUploadHandler::class)
      ->setArguments([new Reference('state'), '%app.root%']);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('search_api_task');
  }

  /**
   * Access needs create access to the type, the CSRF header and the handler.
   */
  public function testAccess(): void {
    $editor = $this->createUser(['create image media']);
    $reader = $this->createUser(['view media']);

    $this->assertTrue($this->access($editor, TRUE), 'Allowed with create access and the header.');
    $this->assertFalse($this->access($editor, FALSE), 'Denied without the CSRF header.');
    $this->assertFalse($this->access($reader, TRUE), 'Denied without create access.');

    \Drupal::state()->set(TestUploadHandler::DENY, TRUE);
    $this->assertFalse($this->access($editor, TRUE), 'Denied when the handler denies.');
  }

  /**
   * Only the types uploads can be made of have an endpoint.
   */
  public function testUnknownTypeIsNotFound(): void {
    $this->setUpCurrentUser(permissions: ['create image media']);

    $this->assertSame(Response::HTTP_NOT_FOUND, $this->send('/album/upload/document')->getStatusCode());
  }

  /**
   * A GET request creates nothing.
   *
   * The CSRF header check lets GET through, so the route must not.
   */
  public function testGetIsNotAllowed(): void {
    $this->setUpCurrentUser(permissions: ['create image media']);

    $response = $this->send(self::URL, 'GET', ['outcome' => 'ok']);

    $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
    $this->assertSame([], Media::loadMultiple());
  }

  /**
   * A created item is described, with the handler's own keys.
   */
  public function testSuccess(): void {
    $this->setUpCurrentUser(permissions: ['create image media']);

    $response = $this->send(self::URL, 'POST', ['outcome' => 'ok']);

    $this->assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
    $data = $this->json($response);
    $media = Media::load($data['mid']);
    $this->assertNotNull($media);
    $this->assertSame('Upload', $data['name']);
    $this->assertIsString($data['thumbnailUrl']);
    $this->assertSame('value', $data['extra']);
  }

  /**
   * A reason for the editor is passed on, and whether to send again.
   */
  public function testUploadExceptions(): void {
    $this->setUpCurrentUser(permissions: ['create image media']);

    $response = $this->send(self::URL, 'POST', ['outcome' => 'fail']);
    $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    $this->assertSame(['error' => 'Not this file.', 'retryable' => FALSE], $this->json($response));

    $response = $this->send(self::URL, 'POST', ['outcome' => 'retry']);
    $this->assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
    $this->assertSame(['error' => 'Try again.', 'retryable' => TRUE], $this->json($response));
  }

  /**
   * Any other failure is logged, and the editor gets a generic error.
   */
  public function testOtherExceptions(): void {
    $this->setUpCurrentUser(permissions: ['create image media']);
    $logger = new class() implements LoggerInterface {

      use RfcLoggerTrait;

      /**
       * The messages logged, with their placeholders replaced.
       *
       * @var list<string>
       */
      public array $messages = [];

      /**
       * {@inheritdoc}
       */
      public function log($level, string|\Stringable $message, array $context = []): void {
        $this->messages[] = strtr((string) $message, array_filter($context, 'is_scalar'));
      }

    };
    $this->container->get('logger.factory')->addLogger($logger);

    $response = $this->send(self::URL, 'POST', ['outcome' => 'crash']);

    $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
    $data = $this->json($response);
    $this->assertFalse($data['retryable']);
    $this->assertStringNotContainsString('Internal detail', $data['error']);
    $this->assertStringContainsString('Internal detail.', implode("\n", $logger->messages));
  }

  /**
   * Whether an account may post an image upload.
   *
   * Checked through the access manager, with a session cookie on the request:
   * the CSRF header is only required of requests that carry one.
   */
  private function access(AccountInterface $account, bool $with_header): bool {
    $request = Request::create(self::URL, 'POST');
    $request->setSession($this->container->get('request_stack')->getCurrentRequest()->getSession());
    $session_name = $this->container->get('session_configuration')->getOptions($request)['name'];
    $request->cookies->set($session_name, 'session');
    if ($with_header) {
      $request->headers->set('X-CSRF-Token', $this->container->get('csrf_token')->get(CsrfRequestHeaderAccessCheck::TOKEN_KEY));
    }
    // Routed by hand: the router matches the method of the current request.
    $route_name = 'elaintehtaat.album_upload';
    $request->attributes->add([
      RouteObjectInterface::ROUTE_NAME => $route_name,
      RouteObjectInterface::ROUTE_OBJECT => $this->container->get('router.route_provider')->getRouteByName($route_name),
      'bundle' => 'image',
      '_raw_variables' => new InputBag(['bundle' => 'image']),
    ]);

    return $this->container->get('access_manager')->checkRequest($request, $account);
  }

  /**
   * Sends a request through the HTTP kernel, as the current user.
   */
  private function send(string $url, string $method = 'POST', array $parameters = []): Response {
    $request = Request::create($url, $method, $parameters);
    $kernel = $this->container->get(HttpKernelInterface::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
  }

  /**
   * The decoded JSON body of a response.
   */
  private function json(Response $response): array {
    return json_decode((string) $response->getContent(), TRUE, flags: JSON_THROW_ON_ERROR);
  }

}
