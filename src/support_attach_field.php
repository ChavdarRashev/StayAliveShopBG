<?php

declare(strict_types=1);

/**
 * The "attach files" part of a public support form. Included INSIDE a
 * <form class="js-attach-form" enctype="multipart/form-data"> for logged-in customers only.
 * js/support-upload.js turns it into a list of previews with a progress bar; without
 * JavaScript the plain file input still works and the server does the whole processing.
 */
?>
<div class="mb-3">
    <label for="attachments" class="form-label">
        Снимки или PDF <span class="text-secondary">(по желание, до 5 файла)</span>
    </label>
    <input type="file" class="form-control" id="attachments" name="attachments[]" multiple
           accept="image/*,.heic,.heif,.pdf,application/pdf">
    <div class="form-text">JPG, PNG, WEBP, HEIC, HEIF или PDF. Снимките се смаляват автоматично.</div>
    <div class="js-attach-list d-flex flex-wrap gap-2 mt-2"></div>
    <div class="js-attach-progress progress mt-2" style="height: 6px;" hidden>
        <div class="progress-bar bg-warning" role="progressbar" style="width: 0%"></div>
    </div>
    <div class="js-attach-error text-danger fs-sm mt-2" role="alert" hidden></div>
</div>
