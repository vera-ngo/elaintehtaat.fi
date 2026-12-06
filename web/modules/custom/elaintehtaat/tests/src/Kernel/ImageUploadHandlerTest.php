<?php

declare(strict_types=1);

namespace Drupal\Tests\elaintehtaat\Kernel;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\elaintehtaat\Album\AlbumUploadException;
use Drupal\elaintehtaat\Album\ImageUploadHandler;
use Drupal\elaintehtaat\Entity\Image;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\Tests\elaintehtaat\Kernel\Support\TestFileUploadHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests creating image media from uploaded files.
 *
 * @see \Drupal\elaintehtaat\Album\ImageUploadHandler
 */
#[Group('elaintehtaat')]
#[RunTestsInSeparateProcesses]
class ImageUploadHandlerTest extends ContentModelKernelTestBase {

  /**
   * A real image to upload.
   */
  private const string IMAGE = '/core/tests/fixtures/files/image-test.png';

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->getDefinition('file.upload_handler')->setClass(TestFileUploadHandler::class);
    // Kernel tests lock nothing by default; a held lock is tested here.
    $container->register('lock', DatabaseLockBackend::class)
      ->addArgument(new Reference('database'));
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('search_api_task');
    $this->setUpCurrentUser(permissions: ['access content', 'create image media', 'view media']);
  }

  /**
   * An upload becomes published media owned by the user, its file permanent.
   */
  public function testUpload(): void {
    $media = $this->handler()->handle($this->request('DSC_0042.jpg'))->media;

    $this->assertInstanceOf(Image::class, $media);
    $this->assertTrue($media->isPublished());
    $this->assertSame('DSC_0042', $media->label());
    $this->assertSame($this->container->get('current_user')->id(), $media->getOwnerId());
    $file = $media->getSourceFile();
    $this->assertNotNull($file);
    $this->assertTrue($file->isPermanent());
    $this->assertSame($this->directory() . '/DSC_0042.jpg', $file->getFileUri());
    $this->assertFileExists($file->getFileUri());
  }

  /**
   * A file that is not an allowed image leaves nothing behind.
   */
  #[DataProvider('providerRejected')]
  public function testRejected(?string $name, ?string $contents): void {
    $request = $name === NULL ? Request::create('/', 'POST') : $this->request($name, $contents);

    try {
      $this->handler()->handle($request);
      $this->fail('The upload was accepted.');
    }
    catch (AlbumUploadException $e) {
      $this->assertFalse($e->isRetryable());
      $this->assertNotSame('', $e->getMessage());
    }

    $this->assertSame([], Media::loadMultiple());
    $this->assertSame([], File::loadMultiple());
    $this->assertSame([], glob($this->directory() . '/*') ?: []);
  }

  /**
   * Uploads the handler refuses.
   */
  public static function providerRejected(): array {
    return [
      'no file' => [NULL, NULL],
      'disallowed extension' => ['notes.txt', 'Some notes.'],
      'not an image' => ['fake.jpg', 'Not an image.'],
    ];
  }

  /**
   * A second file of the same name is stored under a new name.
   */
  public function testSameNameTwice(): void {
    $first = $this->handler()->handle($this->request('DSC_0042.jpg'))->media;
    $this->assertInstanceOf(Image::class, $first);
    $first_uri = $first->getSourceFile()?->getFileUri();

    $second = $this->handler()->handle($this->request('DSC_0042.jpg', file_get_contents($this->root . '/core/tests/fixtures/files/image-1.png')))->media;
    $this->assertInstanceOf(Image::class, $second);

    $this->assertSame('DSC_0042', $second->label());
    $second_file = $second->getSourceFile();
    $this->assertNotNull($second_file);
    $this->assertSame($this->directory() . '/DSC_0042_0.jpg', $second_file->getFileUri());

    $first = Media::load($first->id());
    $this->assertInstanceOf(Image::class, $first);
    $first_file = $first->getSourceFile();
    $this->assertNotNull($first_file);
    $this->assertSame($first_uri, $first_file->getFileUri());
    $this->assertNotSame($first_file->id(), $second_file->id());
    $this->assertFileEquals($this->root . self::IMAGE, (string) $first_uri);
  }

  /**
   * An upload whose file name is being written by another gets sent again.
   */
  public function testHeldLockIsRetryable(): void {
    // As another request writing a file of the same name would hold it.
    $other_request = new DatabaseLockBackend($this->container->get('database'));
    $this->assertTrue($other_request->acquire('file:upload:' . Crypt::hashBase64($this->directory() . '/DSC_0042.jpg')));

    try {
      $this->handler()->handle($this->request('DSC_0042.jpg'));
      $this->fail('The upload went through a held lock.');
    }
    catch (AlbumUploadException $e) {
      $this->assertTrue($e->isRetryable());
    }
    $this->assertSame([], Media::loadMultiple());

    // The endpoint tells the browser to send it again.
    $request = $this->request('DSC_0042.jpg');
    $request = Request::create('/album/upload/image', 'POST', files: $request->files->all());
    $kernel = $this->container->get(HttpKernelInterface::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $this->assertSame(Response::HTTP_CONFLICT, $response->getStatusCode(), (string) $response->getContent());
    $data = json_decode((string) $response->getContent(), TRUE, flags: JSON_THROW_ON_ERROR);
    $this->assertTrue($data['retryable']);

    $other_request->releaseAll();
  }

  /**
   * The handler under test.
   */
  private function handler(): ImageUploadHandler {
    return $this->container->get(ImageUploadHandler::class);
  }

  /**
   * A request uploading a file, as the drop zone sends it.
   *
   * @param string $name
   *   The file name the browser sends.
   * @param string|null $contents
   *   The file's contents, or NULL for a real image.
   */
  private function request(string $name, ?string $contents = NULL): Request {
    $path = $this->container->get('file_system')->tempnam('temporary://', 'upload');
    $this->assertNotFalse($path);
    file_put_contents($path, $contents ?? file_get_contents($this->root . self::IMAGE));
    $file = new UploadedFile($this->container->get('file_system')->realpath($path) ?: $path, $name, test: TRUE);

    return Request::create('/', 'POST', files: [ImageUploadHandler::FILE => $file]);
  }

  /**
   * The directory the image field stores this month's uploads in.
   */
  private function directory(): string {
    return 'public://' . $this->container->get('token')->replace('[date:custom:Y]-[date:custom:m]');
  }

}
