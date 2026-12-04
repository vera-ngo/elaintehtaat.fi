<?php

declare(strict_types=1);

namespace Drupal\elaintehtaat\Album;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * An upload to an album failed for a reason the editor can be told.
 *
 * The reason is shown to the editor next to the file, so it is translated and
 * free of internals. The exception message is the reason untranslated, for
 * logs.
 *
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 */
final class AlbumUploadException extends \RuntimeException {

  /**
   * Why the upload failed, for the editor.
   */
  private readonly string $reason;

  /**
   * Constructs an exception about an upload.
   *
   * @param string|\Stringable $reason
   *   Why the upload failed, for the editor: translatable markup, or text
   *   that is translated already.
   * @param bool $retryable
   *   Whether sending the same file again may succeed, as after a name
   *   collision between uploads running side by side.
   * @param \Throwable|null $previous
   *   The exception that caused this one, if any.
   */
  public function __construct(
    string|\Stringable $reason,
    private readonly bool $retryable = FALSE,
    ?\Throwable $previous = NULL,
  ) {
    $this->reason = (string) $reason;
    $message = $reason instanceof TranslatableMarkup
      ? strtr($reason->getUntranslatedString(), array_map('strval', $reason->getArguments()))
      : (string) $reason;
    parent::__construct($message, 0, $previous);
  }

  /**
   * Why the upload failed, for the editor, in the user's language.
   */
  public function getReason(): string {
    return $this->reason;
  }

  /**
   * Whether sending the same file again may succeed.
   */
  public function isRetryable(): bool {
    return $this->retryable;
  }

}
