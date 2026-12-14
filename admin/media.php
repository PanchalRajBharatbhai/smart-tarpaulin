<?php defined('SMART_DASHBOARD') || exit; ?>
<input type="hidden" name="new_primary_index" id="prodNewPrimaryIdx" value="-1">
<div class="full media-manager-box">
    <div class="admin-panel-head" style="margin-bottom:10px">
        <div>
            <small>IMAGES &amp; COVER</small>
            <h3 style="margin:2px 0 0;font-size:16px">Upload Multiple Images &amp; Switch Primary Cover</h3>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span id="prodNewBadge" class="badge quoted" style="display:none">0 New Selected</span>
            <button type="button" id="prodClearNewBtn" class="btn-sm danger" style="display:none">Clear New</button>
        </div>
    </div>

    <div id="prodExistingGrid" class="media-grid">
        <?php foreach ($editImages as $idx => $imgPath): ?>
            <div class="media-card <?= $idx === 0 ? 'is-primary' : '' ?>" data-path="<?= e($imgPath) ?>">
                <input type="hidden" name="existing_images[]" value="<?= e($imgPath) ?>">
                <div class="media-card-top">
                    <span class="media-primary-badge">★ Primary</span>
                    <span class="media-idx-badge">Gallery #<?= $idx + 1 ?></span>
                    <button type="button" class="mc-top-del" title="Remove image">×</button>
                </div>
                <div class="media-card-img">
                    <img src="<?= e(img_opt($imgPath, 'thumb', '../')) ?>" alt="Image <?= $idx + 1 ?>">
                </div>
                <div class="media-card-actions">
                    <button type="button" class="mc-btn mc-primary" title="Set as Primary Banner">★ Set as Primary</button>
                    <div class="mc-move-pair">
                        <button type="button" class="mc-btn mc-left" title="Move Left">‹</button>
                        <button type="button" class="mc-btn mc-right" title="Move Right">›</button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p id="prodEmptyMediaHint" class="media-empty-hint" <?= $editImages ? 'hidden' : '' ?>>No images selected yet. Drag &amp; drop photos below or pick from the visual library.</p>

    <div class="upload-dropzone" id="prodDropzone" tabindex="0" role="button" aria-label="Upload multiple images">
        <div class="dz-icon">☁</div>
        <strong>Click to Upload or Drag &amp; Drop Multiple Images</strong>
        <span>PNG, JPG or WebP (max 5 MB each · up to 12 images · auto-optimized to WebP)</span>
    </div>
    <input type="file" name="photos[]" id="prodPhotosInput" multiple accept="image/jpeg,image/png,image/webp" hidden>

    <label class="primary-new-toggle">
        <input style="width:auto;margin:0" type="checkbox" name="set_new_primary" value="1" <?= empty($editImages) ? 'checked' : '' ?>>
        <span>Set first newly uploaded image as Primary (Main Cover Image)</span>
    </label>

    <div id="prodNewPreviews" class="media-grid media-new-grid"></div>

    <details class="asset-picker-wrap">
        <summary>Or choose from existing website image library (<?= count($availableImages) ?> assets)</summary>
        <div class="asset-picker-grid" id="prodAssetGrid">
            <?php foreach ($availableImages as $imgFile): ?>
                <button type="button" class="asset-tile" data-file="<?= e($imgFile) ?>" data-thumb="<?= e(img_opt($imgFile, 'thumb', '../')) ?>" title="Add <?= e($imgFile) ?>">
                    <img loading="lazy" decoding="async" src="<?= e(img_opt($imgFile, 'thumb', '../')) ?>" alt="<?= e($imgFile) ?>">
                    <span><?= e($imgFile) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </details>
</div>

<div class="full media-manager-box media-downloads">
    <label for="brochures">Public brochures and specification sheets</label>
    <small>Up to 5 PDFs, 5 MB each. Visitors can download these files when the item is public.</small>
    <input type="file" id="brochures" name="documents[]" accept="application/pdf,.pdf" multiple>
    <?php foreach ($documents as $doc): ?>
        <label>
            <input type="checkbox" name="remove_documents[]" value="<?= e($doc['id']) ?>">
            Remove <?= e($doc['name']) ?>
        </label>
    <?php endforeach; ?>
</div>
