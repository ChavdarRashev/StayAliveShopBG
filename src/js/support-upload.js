/**
 * Attach files to a support message: previews, remove, progress bar and retry.
 *
 * Works on every <form class="js-attach-form"> that contains
 *   input[type=file][name="attachments[]"], .js-attach-list, .js-attach-progress, .js-attach-error.
 *
 * With files chosen the form is sent with XMLHttpRequest (ajax=1) so that the progress can be
 * shown and, when the server refuses something or the network fails, the typed text and the
 * chosen files stay on the page and the button simply tries again. Without files the form is
 * submitted the normal way. Photos are reduced first by compressImage() (image-compression.js);
 * the server checks everything again, so this script only makes things nicer.
 *
 * Texts can be replaced (the administration is in Bulgarian) with window.SUPPORT_UPLOAD_TEXTS.
 */
(function () {
    'use strict';

    var MAX_FILES = 5;
    var MAX_IMAGE_BYTES = 20 * 1024 * 1024;
    var MAX_PDF_BYTES = 10 * 1024 * 1024;

    var defaults = {
        tooMany: 'You can attach up to 5 files.',
        badType: 'is not allowed. Use JPG, PNG, WEBP, HEIC, HEIF or PDF.',
        tooLarge: 'is too large.',
        preparing: 'Preparing photos...',
        uploading: 'Uploading...',
        failed: 'Sending failed. Your text and files are kept: press the button to try again.',
        remove: 'Remove'
    };
    var texts = Object.assign({}, defaults, window.SUPPORT_UPLOAD_TEXTS || {});

    function isImage(file) {
        return /^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) || /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name);
    }

    function isPdf(file) {
        return file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
    }

    function sizeLabel(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function init(form) {
        var input = form.querySelector('input[type="file"][name="attachments[]"]');
        var list = form.querySelector('.js-attach-list');
        var progress = form.querySelector('.js-attach-progress');
        var bar = progress ? progress.querySelector('.progress-bar') : null;
        var errorBox = form.querySelector('.js-attach-error');
        var submit = form.querySelector('button[type="submit"]');
        if (!input || !list) {
            return;
        }

        var items = [];   // { file, url, element }
        var busy = 0;     // photos being prepared
        var sending = false;

        function showError(lines) {
            if (!errorBox) {
                return;
            }
            errorBox.textContent = '';
            (Array.isArray(lines) ? lines : [lines]).forEach(function (line) {
                var p = document.createElement('div');
                p.textContent = line;
                errorBox.appendChild(p);
            });
            errorBox.hidden = false;
        }

        function clearError() {
            if (errorBox) {
                errorBox.hidden = true;
                errorBox.textContent = '';
            }
        }

        function setBusy(state) {
            if (submit) {
                submit.disabled = state;
            }
        }

        function removeItem(item) {
            var index = items.indexOf(item);
            if (index !== -1) {
                items.splice(index, 1);
            }
            if (item.url) {
                URL.revokeObjectURL(item.url);
            }
            item.element.remove();
            clearError();
        }

        function renderItem(file) {
            var item = { file: file, url: null, element: document.createElement('div') };
            item.element.className = 'border rounded p-1 d-flex align-items-center gap-2';
            item.element.style.maxWidth = '100%';

            var thumb;
            if (isImage(file)) {
                item.url = URL.createObjectURL(file);
                thumb = document.createElement('img');
                thumb.src = item.url;
                thumb.alt = '';
                thumb.style.cssText = 'width:56px;height:56px;object-fit:cover;';
                thumb.className = 'rounded';
                thumb.onerror = function () {
                    // A format the browser cannot show (HEIC): a label instead of the picture
                    var badge = document.createElement('span');
                    badge.className = 'badge text-bg-secondary';
                    badge.textContent = 'IMG';
                    thumb.replaceWith(badge);
                };
            } else {
                thumb = document.createElement('span');
                thumb.className = 'badge text-bg-secondary';
                thumb.textContent = 'PDF';
            }

            var label = document.createElement('span');
            label.className = 'fs-sm text-break';
            label.textContent = file.name + ' (' + sizeLabel(file.size) + ')';

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn-close ms-1';
            button.setAttribute('aria-label', texts.remove);
            button.title = texts.remove;
            button.addEventListener('click', function () {
                if (!sending) {
                    removeItem(item);
                }
            });

            item.element.append(thumb, label, button);
            list.appendChild(item.element);
            items.push(item);
        }

        async function addFiles(fileList) {
            clearError();
            var problems = [];
            var chosen = Array.prototype.slice.call(fileList);

            busy++;
            setBusy(true);
            if (errorBox && chosen.some(isImage)) {
                errorBox.textContent = texts.preparing;
                errorBox.hidden = false;
                errorBox.className = errorBox.className.replace('text-danger', 'text-secondary');
            }

            for (var i = 0; i < chosen.length; i++) {
                var file = chosen[i];

                if (items.length >= MAX_FILES) {
                    problems.push(texts.tooMany);
                    break;
                }
                if (!isImage(file) && !isPdf(file)) {
                    problems.push('"' + file.name + '" ' + texts.badType);
                    continue;
                }
                if (file.size > (isPdf(file) ? MAX_PDF_BYTES : MAX_IMAGE_BYTES)) {
                    problems.push('"' + file.name + '" ' + texts.tooLarge);
                    continue;
                }

                if (isImage(file) && typeof compressImage === 'function') {
                    try {
                        file = await compressImage(file);
                    } catch (error) {
                        // keep the original, the server reduces it
                    }
                }
                renderItem(file);
            }

            busy--;
            if (busy === 0) {
                setBusy(false);
            }
            if (errorBox) {
                errorBox.className = errorBox.className.replace('text-secondary', 'text-danger');
            }
            clearError();
            if (problems.length) {
                showError(problems);
            }
        }

        input.addEventListener('change', function () {
            var files = input.files ? Array.prototype.slice.call(input.files) : [];
            input.value = ''; // the list below is the truth; the same file may be chosen again
            if (files.length) {
                addFiles(files);
            }
        });

        function send() {
            clearError();
            sending = true;
            setBusy(true);
            if (progress) {
                progress.hidden = false;
                bar.style.width = '0%';
            }

            var data = new FormData(form);
            data.delete('attachments[]');
            items.forEach(function (item) {
                data.append('attachments[]', item.file, item.file.name);
            });
            data.set('ajax', '1');

            // ajax=1 also in the address: when the request is larger than the server allows, PHP
            // drops the whole body, and the address is the only place where the server can still see it
            var url = form.getAttribute('action') || window.location.href;
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';

            var xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            xhr.setRequestHeader('Accept', 'application/json');

            xhr.upload.addEventListener('progress', function (event) {
                if (event.lengthComputable && bar) {
                    bar.style.width = Math.round((event.loaded / event.total) * 100) + '%';
                }
            });

            function fail(lines) {
                sending = false;
                setBusy(false);
                if (progress) {
                    progress.hidden = true;
                }
                showError(lines);
            }

            xhr.addEventListener('load', function () {
                var answer = null;
                try {
                    answer = JSON.parse(xhr.responseText);
                } catch (error) {
                    answer = null;
                }

                if (answer && answer.ok && answer.redirect) {
                    // Same page + only a #hash: the browser would just scroll, not reload,
                    // and the form would stay in its "sent" state. Force a real reload.
                    var target = new URL(answer.redirect, window.location.href);
                    var here = new URL(window.location.href);
                    if (target.origin === here.origin && target.pathname === here.pathname
                        && target.search === here.search) {
                        window.location.hash = target.hash;
                        window.location.reload();
                    } else {
                        window.location.href = target.href;
                    }
                    return;
                }
                if (answer && answer.errors && answer.errors.length) {
                    fail(answer.errors);
                } else if (answer && answer.message) {
                    fail(answer.message);
                } else {
                    fail(texts.failed);
                }
            });
            xhr.addEventListener('error', function () { fail(texts.failed); });
            xhr.addEventListener('abort', function () { fail(texts.failed); });

            xhr.send(data);
        }

        // Registered after the page's own submit handlers (they may cancel with a question)
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented || sending) {
                event.preventDefault();
                return;
            }
            if (busy > 0) {
                event.preventDefault();
                return;
            }
            if (items.length === 0) {
                return; // no files: the form is sent the normal way
            }
            event.preventDefault();
            send();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form.js-attach-form').forEach(init);
    });
})();
