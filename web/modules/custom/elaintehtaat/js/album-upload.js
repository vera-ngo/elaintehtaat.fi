/**
 * @file
 * The drop zone for images and videos on the album form.
 *
 * Each file is sent to the upload endpoint on its own, which creates a
 * published media item and returns its ID. Images are sent a few at a time.
 * Videos go one at a time: the endpoint creates the media and its Bunny video,
 * then the file goes straight to Bunny Stream over TUS.
 *
 * When nothing is uploading any more, the new media IDs are handed to the
 * media library widget the way the media library modal does it, so the items
 * show up at the end of the widget and are saved with the album. Saving the
 * album is blocked from the first file until the hand-off has succeeded.
 *
 * @see \Drupal\elaintehtaat\Hook\AlbumUploadHooks
 * @see \Drupal\elaintehtaat\Controller\AlbumUploadController
 * @see \Drupal\media_library\MediaLibraryFieldWidgetOpener
 */
((Drupal, drupalSettings, once, $) => {
  /**
   * How long to wait for the widget to take the new media, in milliseconds.
   */
  const HAND_OFF_TIMEOUT = 60000;

  let csrfToken = null;

  /**
   * The CSRF token for the upload requests, fetched once per page.
   *
   * @return {Promise<string>}
   *   The token.
   */
  function getCsrfToken() {
    if (!csrfToken) {
      csrfToken = fetch(Drupal.url('session/token'), {
        credentials: 'same-origin',
      }).then((response) => {
        if (!response.ok) {
          throw new Error(Drupal.t('Could not start the upload.'));
        }
        return response.text();
      });
      // Fetch it again next time if it failed.
      csrfToken.catch(() => {
        csrfToken = null;
      });
    }
    return csrfToken;
  }

  /**
   * An upload that failed, with whether sending the file again may succeed.
   */
  class UploadError extends Error {
    constructor(message, retryable = false) {
      super(message);
      this.retryable = retryable;
    }
  }

  /**
   * Posts a form to the upload endpoint and reads its JSON answer.
   *
   * @param {string} url
   *   The endpoint.
   * @param {FormData} body
   *   The request body.
   * @param {function(number, number): void} [onProgress]
   *   Called with the bytes sent and the total while the body is sent.
   *
   * @return {Promise<object>}
   *   The answer of a successful upload. A failed one rejects with an
   *   UploadError.
   */
  async function post(url, body, onProgress) {
    const token = await getCsrfToken();
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', url);
      xhr.setRequestHeader('X-CSRF-Token', token);
      xhr.setRequestHeader('Accept', 'application/json');
      if (onProgress) {
        xhr.upload.addEventListener('progress', (event) => {
          if (event.lengthComputable) {
            onProgress(event.loaded, event.total);
          }
        });
      }
      xhr.addEventListener('load', () => {
        let data = null;
        try {
          data = JSON.parse(xhr.responseText);
        } catch {
          // Not from the endpoint, such as the web server's own error page.
        }
        if (xhr.status >= 200 && xhr.status < 300 && data && data.mid) {
          resolve(data);
        } else if (data && data.error) {
          reject(new UploadError(data.error, Boolean(data.retryable)));
        } else if (xhr.status === 413) {
          reject(
            new UploadError(Drupal.t('The file is larger than the server accepts.')),
          );
        } else if (xhr.status === 403) {
          reject(
            new UploadError(
              Drupal.t('You are not allowed to upload this file. Your session may have ended: reload the page.'),
            ),
          );
        } else {
          reject(
            new UploadError(
              Drupal.t('The upload failed (HTTP @status).', {
                '@status': xhr.status,
              }),
            ),
          );
        }
      });
      xhr.addEventListener('error', () => {
        reject(new UploadError(Drupal.t('The upload failed because of a network error.')));
      });
      xhr.send(body);
    });
  }

  /**
   * One drop zone and the files dropped on it.
   */
  class AlbumUpload {
    /**
     * @param {HTMLElement} root
     *   The drop zone's container.
     * @param {object} settings
     *   The drop zone's settings: the upload URLs keyed by media type, the
     *   widget's ID and how many images to send at the same time.
     */
    constructor(root, settings) {
      this.root = root;
      this.settings = settings;
      this.form = root.closest('form');
      this.input = root.querySelector('.album-upload__input');
      this.list = root.querySelector('.album-upload__files');
      this.status = root.querySelector('.album-upload__status');

      // Every file picked, in the order it was picked.
      this.entries = [];
      this.imageQueue = [];
      this.videoQueue = [];
      // Images to send again once the uploads in flight have settled.
      this.retryQueue = [];
      this.activeImages = 0;
      this.activeVideo = false;
      // Uploaded files whose media the widget does not hold yet.
      this.pending = [];
      this.handingOff = false;
      this.handOffFailed = false;

      this.videosSupported =
        Boolean(settings.urls.video) &&
        Boolean(Drupal.bunnyStream) &&
        Drupal.bunnyStream.isSupported();

      this.retryButton = document.createElement('button');
      this.retryButton.type = 'button';
      this.retryButton.className = 'button album-upload__retry';
      this.retryButton.textContent = Drupal.t('Add to album again');
      this.retryButton.hidden = true;
      this.retryButton.addEventListener('click', () => this.handOff());
      this.status.after(this.retryButton);

      this.input.addEventListener('change', () => {
        this.add(Array.from(this.input.files));
        // Lets the same file be picked again.
        this.input.value = '';
      });
      root.addEventListener('dragover', (event) => {
        event.preventDefault();
        root.classList.add('album-upload--dragover');
      });
      root.addEventListener('dragleave', (event) => {
        if (!root.contains(event.relatedTarget)) {
          root.classList.remove('album-upload--dragover');
        }
      });
      root.addEventListener('drop', (event) => {
        event.preventDefault();
        root.classList.remove('album-upload--dragover');
        this.add(Array.from(event.dataTransfer.files));
      });

      if (this.form) {
        // Catches what the disabled buttons do not, such as Enter in a text
        // field or a button enabled again by other scripts.
        this.form.addEventListener(
          'submit',
          (event) => {
            if (this.isBusy()) {
              event.preventDefault();
              event.stopImmediatePropagation();
              this.setStatus(
                Drupal.t('The album cannot be saved until the uploads have finished and been added to the album.'),
              );
            }
          },
          true,
        );
      }
      window.addEventListener('beforeunload', (event) => {
        if (this.isBusy()) {
          event.preventDefault();
          event.returnValue = '';
        }
      });
    }

    /**
     * Adds files to the queues, or rejects them.
     *
     * @param {File[]} files
     *   The files picked or dropped.
     */
    add(files) {
      files.forEach((file) => {
        const entry = {
          file,
          index: this.entries.length,
          bundle: null,
          mid: null,
          row: this.createRow(file),
        };
        this.entries.push(entry);

        const type = file.type || '';
        if (type.startsWith('image/') && this.settings.urls.image) {
          entry.bundle = 'image';
          this.imageQueue.push(entry);
          this.setState(entry, Drupal.t('Waiting'));
        } else if (type.startsWith('video/') && this.videosSupported) {
          entry.bundle = 'video';
          this.videoQueue.push(entry);
          this.setState(entry, Drupal.t('Waiting'));
        } else if (type.startsWith('video/')) {
          this.fail(entry, Drupal.t('Videos cannot be uploaded here.'));
        } else if (type.startsWith('image/')) {
          this.fail(entry, Drupal.t('Images cannot be uploaded here.'));
        } else {
          this.fail(entry, Drupal.t('Only images and videos can be added.'));
        }
      });
      this.pump();
    }

    /**
     * Starts as many uploads as may run, and hands off when all are done.
     */
    pump() {
      // A retry waits until nothing else is in flight, so the file that took
      // its name first has been saved by then.
      if (this.activeImages === 0 && this.retryQueue.length) {
        this.imageQueue.unshift(...this.retryQueue.splice(0));
      }
      while (
        this.activeImages < this.settings.imageConcurrency &&
        this.imageQueue.length
      ) {
        this.uploadImage(this.imageQueue.shift());
      }
      if (!this.activeVideo && this.videoQueue.length) {
        this.uploadVideo(this.videoQueue.shift());
      }

      if (
        !this.isUploading() &&
        this.pending.length &&
        !this.handingOff &&
        !this.handOffFailed
      ) {
        this.handOff();
      }
      this.update();
    }

    /**
     * Sends one image.
     *
     * @param {object} entry
     *   The file's entry.
     */
    async uploadImage(entry) {
      this.activeImages += 1;
      this.setState(entry, Drupal.t('Uploading'), 0);
      const body = new FormData();
      body.append('file', entry.file, entry.file.name);
      try {
        const data = await post(this.settings.urls.image, body, (sent, total) =>
          this.setState(entry, Drupal.t('Uploading'), sent / total),
        );
        this.uploaded(entry, data);
      } catch (error) {
        if (error.retryable && !entry.retried) {
          entry.retried = true;
          this.setState(entry, Drupal.t('Waiting'));
          this.retryQueue.push(entry);
        } else {
          this.fail(entry, error.message);
        }
      }
      this.activeImages -= 1;
      this.pump();
    }

    /**
     * Creates the media of one video, then sends the file to Bunny Stream.
     *
     * @param {object} entry
     *   The file's entry.
     */
    async uploadVideo(entry) {
      this.activeVideo = true;
      this.setState(entry, Drupal.t('Uploading'), 0);
      const body = new FormData();
      body.append('name', entry.file.name);
      try {
        const data = await post(this.settings.urls.video, body);
        await Drupal.bunnyStream.upload(entry.file, {
          signatureUrl: data.signatureUrl,
          onProgress: (sent, total) =>
            this.setState(entry, Drupal.t('Uploading'), sent / total),
          onRetry: () => this.setState(entry, Drupal.t('Connection lost, retrying')),
        }).promise;
        this.uploaded(entry, data);
      } catch (error) {
        // A video whose file did not reach Bunny stays out of the album.
        this.fail(
          entry,
          error instanceof UploadError
            ? error.message
            : Drupal.t('The video could not be sent to Bunny Stream.'),
        );
      }
      this.activeVideo = false;
      this.pump();
    }

    /**
     * Records a finished upload for the next hand-off.
     *
     * @param {object} entry
     *   The file's entry.
     * @param {object} data
     *   The endpoint's answer.
     */
    uploaded(entry, data) {
      entry.mid = String(data.mid);
      this.pending.push(entry);
      this.setState(entry, Drupal.t('Uploaded'));
    }

    /**
     * Hands the uploaded media to the media library widget.
     *
     * Exactly what the media library modal does: the IDs go into the widget's
     * hidden input, and a mousedown on its hidden button makes the widget add
     * them over AJAX. The IDs are kept until the widget holds them, so a failed
     * hand-off can be repeated.
     */
    handOff() {
      const batch = this.pending
        .slice()
        .sort((a, b) => a.index - b.index);
      const ids = [...new Set(batch.map((entry) => entry.mid))];
      const { widget } = this.settings;
      const value = document.querySelector(
        `[data-media-library-widget-value="${widget}"]`,
      );
      const button = document.querySelector(
        `[data-media-library-widget-update="${widget}"]`,
      );
      if (!value || !button || !ids.length) {
        this.handOffDone(batch, false);
        return;
      }

      this.handingOff = true;
      this.handOffFailed = false;
      this.retryButton.hidden = true;
      batch.forEach((entry) => this.setState(entry, Drupal.t('Adding to the album')));
      this.update();

      const ajax = Drupal.ajax.instances.find(
        (instance) => instance && instance.element === button,
      );
      let timeout = null;
      const finish = () => {
        $(document).off('ajaxComplete.albumUpload');
        clearTimeout(timeout);
        this.handOffDone(batch, this.widgetHolds(ids));
      };
      // Core fires ajaxComplete once the widget's commands have run, or once
      // its request has failed; other requests may complete in between.
      $(document).on('ajaxComplete.albumUpload', () => {
        if (!ajax || !ajax.ajaxing) {
          finish();
        }
      });
      timeout = setTimeout(finish, HAND_OFF_TIMEOUT);

      value.value = ids.join(',');
      $(button).trigger('mousedown');
    }

    /**
     * Ends a hand-off.
     *
     * @param {object[]} batch
     *   The entries handed off.
     * @param {boolean} success
     *   Whether the widget now holds their media.
     */
    handOffDone(batch, success) {
      this.handingOff = false;
      if (success) {
        this.pending = this.pending.filter((entry) => !batch.includes(entry));
        batch.forEach((entry) => {
          entry.row.classList.add('album-upload__file--added');
          this.setState(entry, Drupal.t('Added to the album'));
        });
        this.setStatus('');
        // The widget moves focus to its own button.
        this.input.focus();
      } else {
        this.handOffFailed = true;
        this.retryButton.hidden = false;
        batch.forEach((entry) => this.setState(entry, Drupal.t('Uploaded')));
        this.setStatus(
          Drupal.t('The uploaded files could not be added to the album. Try again with "Add to album again".'),
        );
      }
      this.pump();
    }

    /**
     * Whether the widget holds all the given media IDs.
     *
     * @param {string[]} ids
     *   The media IDs.
     *
     * @return {boolean}
     *   TRUE if every ID has an item in the widget.
     */
    widgetHolds(ids) {
      const held = new Set(
        Array.from(
          document.querySelectorAll(
            `input[name^="${this.settings.widget}[selection]"][name$="[target_id]"]`,
          ),
        ).map((input) => input.value),
      );
      return ids.every((id) => held.has(id));
    }

    /**
     * Whether any file is waiting or uploading.
     *
     * @return {boolean}
     *   TRUE while uploads run.
     */
    isUploading() {
      return Boolean(
        this.activeImages ||
          this.activeVideo ||
          this.imageQueue.length ||
          this.videoQueue.length ||
          this.retryQueue.length,
      );
    }

    /**
     * Whether saving the album would lose an upload.
     *
     * @return {boolean}
     *   TRUE while uploads run or their media is not in the widget yet.
     */
    isBusy() {
      return this.isUploading() || this.handingOff || this.pending.length > 0;
    }

    /**
     * Disables or enables saving the album and updates the summary.
     */
    update() {
      const busy = this.isBusy();
      this.saveButtons().forEach((button) => {
        if (busy && !button.disabled) {
          button.disabled = true;
          button.dataset.albumUploadDisabled = 'true';
        } else if (!busy && button.dataset.albumUploadDisabled) {
          button.disabled = false;
          delete button.dataset.albumUploadDisabled;
        }
      });

      if (this.isUploading()) {
        const accepted = this.entries.filter((entry) => entry.bundle);
        const done = accepted.filter((entry) => entry.mid || entry.failed);
        this.setStatus(
          Drupal.t('Uploaded @done of @total files. The album can be saved once they are all done.', {
            '@done': done.length,
            '@total': accepted.length,
          }),
          'progress',
        );
      } else if (this.status.dataset.kind === 'progress') {
        this.setStatus('');
      }
    }

    /**
     * The buttons that save the album.
     *
     * @return {HTMLElement[]}
     *   The form's action buttons, and buttons outside it that submit it.
     */
    saveButtons() {
      if (!this.form) {
        return [];
      }
      const buttons = Array.from(
        this.form.querySelectorAll(
          '[data-drupal-selector="edit-actions"] input[type="submit"], [data-drupal-selector="edit-actions"] button',
        ),
      );
      if (this.form.id) {
        buttons.push(
          ...document.querySelectorAll(`button[form="${this.form.id}"], input[type="submit"][form="${this.form.id}"]`),
        );
      }
      return buttons;
    }

    /**
     * Marks a file as failed; it is not added to the album.
     *
     * @param {object} entry
     *   The file's entry.
     * @param {string} message
     *   Why it failed.
     */
    fail(entry, message) {
      entry.failed = true;
      entry.row.classList.add('album-upload__file--failed');
      this.setState(entry, message);
    }

    /**
     * Creates the list row of a file.
     *
     * @param {File} file
     *   The file.
     *
     * @return {HTMLElement}
     *   The row, added to the list.
     */
    createRow(file) {
      const row = document.createElement('li');
      row.className = 'album-upload__file';
      const name = document.createElement('span');
      name.className = 'album-upload__name';
      name.textContent = file.name;
      const state = document.createElement('span');
      state.className = 'album-upload__state';
      const progress = document.createElement('progress');
      progress.max = 1;
      progress.hidden = true;
      row.append(name, state, progress);
      this.list.append(row);
      return row;
    }

    /**
     * Shows the state of a file.
     *
     * @param {object} entry
     *   The file's entry.
     * @param {string} text
     *   The state.
     * @param {number} [progress]
     *   The share sent, from 0 to 1, while uploading.
     */
    setState(entry, text, progress) {
      const state = entry.row.querySelector('.album-upload__state');
      const bar = entry.row.querySelector('progress');
      if (progress === undefined) {
        state.textContent = text;
        bar.hidden = true;
      } else {
        state.textContent = `${text} ${Math.round(progress * 100)} %`;
        bar.hidden = false;
        bar.value = progress;
      }
    }

    /**
     * Shows a message about the whole drop zone.
     *
     * @param {string} text
     *   The message, or an empty string for none.
     * @param {string} [kind]
     *   "progress" for the upload count, which goes once uploads end.
     */
    setStatus(text, kind = '') {
      this.status.dataset.kind = kind;
      if (this.status.textContent !== text) {
        this.status.textContent = text;
      }
    }
  }

  /**
   * Attaches the drop zone to the album form.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.elaintehtaatAlbumUpload = {
    attach(context, settings) {
      once('album-upload', '[data-album-upload]', context).forEach((root) => {
        // eslint-disable-next-line no-new
        new AlbumUpload(root, settings.elaintehtaatAlbumUpload);
      });
    },
  };
})(Drupal, drupalSettings, once, jQuery);
