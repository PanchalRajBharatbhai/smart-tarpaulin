<?php
$floatImgs = [
    'thumb-waterproof.webp',
    'thumb-rain-poncho.webp',
    'thumb-truck-cover.webp',
    'thumb-farm.webp',
    'thumb-rolls.webp',
    'thumb-pond-lining.webp',
    'thumb-rain-poncho-pack.webp',
    'thumb-warehouse.webp',
    'thumb-construction.webp',
    'thumb-plastic.webp',
];
?>
<div class="admin-bg-float" aria-hidden="true">
    <?php foreach ($floatImgs as $idx => $file): ?>
        <img class="af-img af-<?= $idx + 1 ?>" src="../assets/images/opt/<?= e($file) ?>" alt="" width="240" height="180" loading="eager" decoding="async">
    <?php endforeach; ?>
</div>
