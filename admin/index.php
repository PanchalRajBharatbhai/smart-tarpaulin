<?php
require '../config/bootstrap.php';
admin_only();
$adminUser = current_admin();

$tabs = ['dashboard', 'products', 'gallery', 'enquiries', 'reviews', 'analytics', 'settings'];
$tab = $_GET['tab'] ?? 'dashboard';
if (!in_array($tab, $tabs, true)) {
    $tab = 'dashboard';
}

$error = '';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$availableImages = array_map('basename', glob(ROOT . '/assets/images/*.webp') ?: []);
sort($availableImages);

function handle_upload(string $fieldName): ?string
{
    if (empty($_FILES[$fieldName]['tmp_name'])) {
        return null;
    }
    $f = $_FILES[$fieldName];
    if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('File upload error.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    $info = @getimagesize($f['tmp_name']);
    if (!$ext || $f['size'] > 5000000 || !$info || $info[0] < 10 || $info[1] < 10) {
        throw new RuntimeException('Invalid image (JPG, PNG or WebP up to 5 MB).');
    }
    if (!is_dir(ROOT . '/uploads')) {
        mkdir(ROOT . '/uploads', 0755, true);
    }
    // Re-encode through GD into WebP to strip EXIF/metadata and shrink payload
    if (function_exists('imagewebp')) {
        $raw = @file_get_contents($f['tmp_name']);
        $im = $raw ? @imagecreatefromstring($raw) : false;
        if ($im) {
            $w = imagesx($im);
            $h = imagesy($im);
            if ($w > 1600) {
                $nw = 1600;
                $nh = max(1, (int)round($h * $nw / max(1, $w)));
                $scaled = imagecreatetruecolor($nw, $nh);
                imagealphablending($scaled, false);
                imagesavealpha($scaled, true);
                imagecopyresampled($scaled, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                $im = $scaled;
            }
            $rel = 'uploads/' . uid() . '.webp';
            if (@imagewebp($im, ROOT . '/' . $rel, 84)) {
                return $rel;
            }
        }
    }
    $rel = 'uploads/' . uid() . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], ROOT . '/' . $rel)) {
        throw new RuntimeException('Unable to save uploaded image.');
    }
    return $rel;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();
    $action = val('action');
    $id = val('id');

    if ($action === 'logout') {
        unset($_SESSION['admin']);
        session_regenerate_id(true);
        redirect('login.php');
    }

    try {
        if ($action === 'save_product') {
            $name = val('name');
            if (!$name) {
                throw new RuntimeException('Product name is required.');
            }
            $image = val('image');
            if (!preg_match('~^(?:uploads/)?[a-zA-Z0-9_-]+\.(webp|jpg|jpeg|png)$~', $image)) {
                $image = 'waterproof.webp';
            }
            if ($uploaded = handle_upload('photo')) {
                $image = $uploaded;
            }
            $presetColors = array_map('trim', (array)($_POST['preset_colors'] ?? []));
            $customColors = val('custom_colors', 500);
            $mergedColorStr = implode(', ', array_filter(array_merge($presetColors, [$customColors])));
            $parsedColors = $mergedColorStr !== '' ? parse_product_colors($mergedColorStr, val('category') ?: 'General') : [];
            $savedColors = implode(', ', array_map(function ($c) {
                $palette = color_palette();
                return isset($palette[$c['name']]) && strtolower($palette[$c['name']]) === strtolower($c['hex'])
                    ? $c['name']
                    : $c['name'] . ':' . $c['hex'];
            }, $parsedColors));

            $row = [
                'id' => $id ?: uid(),
                'name' => $name,
                'description' => val('description', 3000),
                'category' => val('category') ?: 'General',
                'material' => val('material'),
                'gsm' => val('gsm'),
                'gsm_options' => val('gsm_options', 500),
                'colors' => $savedColors,
                'listed_price' => val('listed_price') ?: 'Quote',
                'brand' => val('brand'),
                'availability' => val('availability') ?: 'Confirm',
                'image' => $image,
                'published' => isset($_POST['published']),
            ];
            store(function (&$d) use ($row) {
                foreach ($d['products'] as &$p) {
                    if ($p['id'] === $row['id']) {
                        $p = array_merge($p, $row);
                        return;
                    }
                }
                $d['products'][] = $row;
            }, true);
            $_SESSION['flash'] = 'Product saved successfully.';
        } elseif ($action === 'save_gallery') {
            $name = val('name');
            if (!$name) {
                throw new RuntimeException('Application title is required.');
            }
            $image = val('image');
            if (!preg_match('~^(?:uploads/)?[a-zA-Z0-9_-]+\.(webp|jpg|jpeg|png)$~', $image)) {
                $image = 'truck.webp';
            }
            if ($uploaded = handle_upload('photo')) {
                $image = $uploaded;
            }
            $row = [
                'id' => $id ?: uid(),
                'name' => $name,
                'description' => val('description', 500),
                'image' => $image,
            ];
            store(function (&$d) use ($row) {
                foreach ($d['gallery'] as &$g) {
                    if ($g['id'] === $row['id']) {
                        $g = array_merge($g, $row);
                        return;
                    }
                }
                $d['gallery'][] = $row;
            }, true);
            $_SESSION['flash'] = 'Gallery item saved.';
        } elseif ($action === 'change_credentials') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newEmail = val('new_email', 160);
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');

            if (!password_verify(substr($currentPassword, 0, 500), $adminUser['password'])) {
                throw new RuntimeException('Current password is incorrect.');
            }
            if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Please enter a valid login email address.');
            }
            if ($newPassword !== '') {
                if (strlen($newPassword) < 12) {
                    throw new RuntimeException('New password must be at least 12 characters.');
                }
                if (!hash_equals($newPassword, $confirmPassword)) {
                    throw new RuntimeException('New password and confirmation do not match.');
                }
            }
            $adminId = $adminUser['id'];
            store(function (&$d) use ($adminId, $newEmail, $newPassword) {
                foreach ($d['admins'] as &$a) {
                    if ($a['id'] !== $adminId && strtolower($a['email']) === strtolower($newEmail)) {
                        throw new RuntimeException('Another admin already uses this email.');
                    }
                }
                foreach ($d['admins'] as &$a) {
                    if ($a['id'] === $adminId) {
                        $a['email'] = $newEmail;
                        if ($newPassword !== '') {
                            $a['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
                        }
                        return;
                    }
                }
            }, true);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['flash'] = $newPassword !== ''
                ? 'Admin login email and password updated successfully.'
                : 'Admin login email updated successfully.';
        } elseif (in_array($action, ['delete_product', 'delete_gallery', 'delete_review', 'approve_review', 'status', 'delete_enquiry', 'settings'], true)) {
            store(function (&$d) use ($action, $id) {
                if ($action === 'delete_product') {
                    $d['products'] = array_values(array_filter($d['products'], fn($p) => $p['id'] !== $id));
                }
                if ($action === 'delete_gallery') {
                    $d['gallery'] = array_values(array_filter($d['gallery'], fn($g) => $g['id'] !== $id));
                }
                if ($action === 'delete_review') {
                    $d['reviews'] = array_values(array_filter($d['reviews'], fn($r) => $r['id'] !== $id));
                }
                if ($action === 'approve_review') {
                    foreach ($d['reviews'] as &$r) {
                        if ($r['id'] === $id) {
                            $r['approved'] = empty($r['approved']);
                        }
                    }
                }
                if ($action === 'status') {
                    $st = val('status');
                    if (in_array($st, ['New', 'Contacted', 'Quoted', 'Closed'], true)) {
                        foreach ($d['enquiries'] as &$enq) {
                            if ($enq['id'] === $id) {
                                $enq['status'] = $st;
                            }
                        }
                    }
                }
                if ($action === 'delete_enquiry') {
                    $d['enquiries'] = array_values(array_filter($d['enquiries'], fn($enq) => $enq['id'] !== $id));
                }
                if ($action === 'settings') {
                    $email = val('email', 160);
                    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('Please enter a valid public contact email or leave it empty.');
                    }
                    foreach (['phone', 'email', 'address', 'hours'] as $k) {
                        $d['settings'][$k] = val($k, 500);
                    }
                }
            }, true);
            $_SESSION['flash'] = 'Changes saved.';
        }
        $redir = 'index.php?tab=' . urlencode($tab);
        if ($tab === 'enquiries' && !empty($_GET['etype'])) {
            $redir .= '&etype=' . urlencode((string)$_GET['etype']);
        }
        redirect($redir);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}

$d = data();
$adminUser = current_admin() ?? $adminUser;

function is_product_enquiry(array $r): bool
{
    return ($r['inquiry_type'] ?? '') === 'product' || trim((string)($r['product'] ?? '')) !== '';
}

function enquiry_product_image(array $r, array $d): string
{
    if (!empty($r['product_image'])) {
        return (string)$r['product_image'];
    }
    $pid = (string)($r['product_id'] ?? '');
    $pname = trim((string)($r['product'] ?? ''));
    foreach ($d['products'] as $prod) {
        if (($pid !== '' && $prod['id'] === $pid) || ($pname !== '' && strcasecmp($prod['name'], $pname) === 0)) {
            return $prod['image'];
        }
    }
    foreach ($d['products'] as $prod) {
        if ($pname !== '' && (stripos($prod['name'], $pname) !== false || stripos($pname, $prod['name']) !== false)) {
            return $prod['image'];
        }
    }
    return 'waterproof.webp';
}

function token(): void
{
    echo '<input type="hidden" name="csrf" value="' . e(csrf()) . '">';
}

function action_btn(string $action, string $id, string $label, string $cls = 'btn-sm', bool $confirm = true, string $extraClass = ''): void
{
    $confirmAttr = $confirm ? ' data-confirm="Confirm this action?"' : '';
    echo '<form method="post" class="' . e($extraClass) . '" style="display:inline"' . $confirmAttr . '>';
    token();
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
    echo '<input type="hidden" name="id" value="' . e($id) . '">';
    echo '<button class="' . e($cls) . '">' . e($label) . '</button>';
    echo '</form>';
}

$counts = [
    'products' => count($d['products']),
    'gallery' => count($d['gallery']),
    'enquiries' => count($d['enquiries']),
    'reviews' => count($d['reviews']),
];
$publishedCount = count(published($d));
$uniqueVisitors = count(array_unique(array_column($d['visits'], 'visitor')));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e(ucfirst($tab)) ?> · SMART Admin</title>
    <link rel="icon" type="image/webp" href="../assets/images/opt/logo.webp">
    <link rel="stylesheet" href="../assets/css/site.css">
</head>
<body class="admin-body" data-admin-tab="<?= e($tab) ?>">
<?php include __DIR__ . '/bg.php'; ?>
<div class="admin-layout">
    <aside class="admin-side" id="adminSide">
        <div class="admin-side-top">
            <a class="brand-logo" href="index.php"><img src="../assets/images/opt/logo-landscape.webp" width="166" height="48" alt="SMART Tarpaulin"></a>
            <button type="button" id="adminMenu" class="admin-menu-btn" aria-label="Toggle navigation" aria-expanded="false">☰</button>
        </div>
        <div class="admin-nav-drawer" id="adminNav">
            <nav class="admin-nav-list">
                <?php
                $navLabels = [
                    'dashboard' => 'Dashboard',
                    'products' => 'Products',
                    'gallery' => 'Gallery',
                    'enquiries' => 'Enquiries',
                    'reviews' => 'Reviews',
                    'analytics' => 'Analytics',
                    'settings' => 'Settings & Security',
                ];
                foreach ($navLabels as $t => $label):
                    ?>
                    <a class="admin-nav-link <?= $tab === $t ? 'active' : '' ?>" href="?tab=<?= $t ?>">
                        <span><?= e($label) ?></span>
                        <?php if (isset($counts[$t])): ?>
                            <span class="admin-count"><?= $counts[$t] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="admin-side-foot">
                <small style="text-transform:none;letter-spacing:0;color:var(--muted);font-weight:500">Signed in as<br><strong style="color:var(--navy)"><?= e($adminUser['email'] ?? '') ?></strong></small>
                <a class="admin-nav-link" href="../index.php" target="_blank">View live website ↗</a>
                <?php action_btn('logout', '', 'Sign out', 'btn-sm', false, 'no-ajax'); ?>
            </div>
        </div>
    </aside>

    <main class="admin-main" id="adminMain">
        <div class="admin-head">
            <div>
                <small>MAMTA TARPAULIN MANAGEMENT</small>
                <h1><?= e($navLabels[$tab] ?? ucfirst($tab)) ?></h1>
            </div>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                <span class="badge pub" title="Auto-updates via AJAX">● Live AJAX Sync</span>
                <a class="btn outline" href="../index.php" target="_blank">Open Website ↗</a>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="admin-alert"><?= e($flash) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="admin-alert err"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($tab === 'products'):
            $edit = [];
            foreach ($d['products'] as $p) {
                if ($p['id'] === ($_GET['edit'] ?? '')) {
                    $edit = $p;
                }
            }
            $currentImg = $edit['image'] ?? 'waterproof.webp';
            $palette = color_palette();
            $editColors = parse_product_colors($edit['colors'] ?? '', $edit['category'] ?? '');
            $editColorNames = array_map(fn($c) => strtolower($c['name']), $editColors);
            $customColorList = [];
            foreach ($editColors as $ec) {
                if (!isset($palette[$ec['name']])) {
                    $customColorList[] = $ec['name'] . ':' . $ec['hex'];
                }
            }
            $editGsmOpts = $edit['gsm_options'] ?? implode(', ', parse_gsm_options('', (string)($edit['gsm'] ?? ''), (string)($edit['category'] ?? '')));
            ?>
            <div class="admin-panel">
                <h2 style="font-size:22px;margin-top:0"><?= $edit ? 'Edit Product' : 'Add New Product' ?></h2>
                <form method="post" enctype="multipart/form-data" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>">

                    <label>Product Name *
                        <input name="name" required value="<?= e($edit['name'] ?? '') ?>" placeholder="e.g. HDPE Tarpaulin">
                    </label>
                    <label>Category
                        <input name="category" value="<?= e($edit['category'] ?? '') ?>" placeholder="e.g. Waterproof, HDPE, Rainwear">
                    </label>
                    <label>Material
                        <input name="material" value="<?= e($edit['material'] ?? '') ?>" placeholder="e.g. PP, HDPE, LDPE">
                    </label>
                    <label>GSM Range Label
                        <input name="gsm" value="<?= e($edit['gsm'] ?? '') ?>" placeholder="e.g. 70–450 or Lightweight">
                    </label>
                    <label class="full">Selectable GSM / Pack Options (comma-separated, shown as pills on product page)
                        <input name="gsm_options" value="<?= e($editGsmOpts) ?>" placeholder="e.g. 90 GSM, 120 GSM, 200 GSM, 300 GSM, 450 GSM">
                    </label>
                    <div class="full">
                        <span style="display:block;font-size:14px;font-weight:600;margin-bottom:8px">Available Colors (check colors for this product)</span>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:10px">
                            <?php foreach ($palette as $cname => $chex):
                                $checked = in_array(strtolower($cname), $editColorNames, true);
                                ?>
                                <label style="display:inline-flex;align-items:center;gap:7px;padding:7px 12px;border:1px solid var(--border);border-radius:999px;background:var(--surface);font-size:13px;font-weight:500;cursor:pointer">
                                    <input style="width:auto;margin:0" type="checkbox" name="preset_colors[]" value="<?= e($cname) ?>" <?= $checked ? 'checked' : '' ?>>
                                    <span style="width:14px;height:14px;border-radius:50%;background:<?= e($chex) ?>;border:1px solid rgba(0,0,0,0.2);display:inline-block"></span>
                                    <?= e($cname) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <label style="font-size:13px">Extra Custom Colors (optional, comma-separated e.g. <code>Olive:#556b2f, Maroon:#800000</code>)
                            <input name="custom_colors" value="<?= e(implode(', ', $customColorList)) ?>" placeholder="Olive:#556b2f, Maroon:#800000">
                        </label>
                    </div>
                    <label>Listed Price
                        <input name="listed_price" value="<?= e($edit['listed_price'] ?? '') ?>" placeholder="e.g. 90 INR/kg or Request Quote">
                    </label>
                    <label>Availability
                        <input name="availability" value="<?= e($edit['availability'] ?? '') ?>" placeholder="e.g. In stock; confirm">
                    </label>
                    <label>Brand
                        <input name="brand" value="<?= e($edit['brand'] ?? '') ?>" placeholder="SMART">
                    </label>
                    <label>Select Existing Image
                        <select name="image">
                            <?php if (str_starts_with($currentImg, 'uploads/')): ?>
                                <option value="<?= e($currentImg) ?>" selected><?= e($currentImg) ?> (Uploaded)</option>
                            <?php endif; ?>
                            <?php foreach ($availableImages as $imgFile): ?>
                                <option value="<?= e($imgFile) ?>" <?= $currentImg === $imgFile ? 'selected' : '' ?>><?= e($imgFile) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="full">Or Upload New Photo (JPG/PNG/WebP, max 5 MB)
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                    </label>
                    <label class="full">Description
                        <textarea name="description" placeholder="Product overview and intended applications"><?= e($edit['description'] ?? '') ?></textarea>
                    </label>
                    <div class="full" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                        <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600">
                            <input style="width:auto;margin:0" type="checkbox" name="published" <?= !isset($edit['id']) || !empty($edit['published']) ? 'checked' : '' ?>>
                            Published on website
                        </label>
                        <div style="display:flex;gap:10px">
                            <?php if ($edit): ?>
                                <a class="btn outline" href="?tab=products">Cancel</a>
                            <?php endif; ?>
                            <button class="btn">Save Product</button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="admin-panel table-panel">
                <div class="table-hint">← Swipe table left / right →</div>
                <div class="table-scroll">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Image</th>
                        <th>Product</th>
                        <th>Category</th>
                        <th>GSM / Price</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($d['products'] as $p):
                        $pColors = parse_product_colors($p['colors'] ?? '', $p['category'] ?? '');
                        ?>
                        <tr>
                            <td><img class="admin-thumb" loading="lazy" decoding="async" width="68" height="48" src="<?= e(img_opt($p['image'], 'thumb', '../')) ?>" alt="<?= e($p['name']) ?>"></td>
                            <td>
                                <strong><?= e($p['name']) ?></strong><br>
                                <small style="color:var(--muted);text-transform:none;letter-spacing:0"><?= e($p['material'] ?: 'Standard') ?></small>
                                <div style="display:flex;gap:4px;margin-top:4px">
                                    <?php foreach ($pColors as $pc): ?>
                                        <span title="<?= e($pc['name']) ?>" style="width:12px;height:12px;border-radius:50%;background:<?= e($pc['hex']) ?>;border:1px solid rgba(0,0,0,0.2);display:inline-block"></span>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td><?= e($p['category']) ?></td>
                            <td><?= e(($p['gsm'] ?: 'Custom') . ' · ' . ($p['listed_price'] ?: 'Quote')) ?></td>
                            <td><span class="badge <?= !empty($p['published']) ? 'pub' : 'draft' ?>"><?= !empty($p['published']) ? 'Published' : 'Draft' ?></span></td>
                            <td style="white-space:nowrap">
                                <a class="btn-sm" href="?tab=products&edit=<?= e($p['id']) ?>">Edit</a>
                                <?php action_btn('delete_product', $p['id'], 'Delete', 'btn-sm danger'); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>

        <?php elseif ($tab === 'gallery'):
            $editG = [];
            foreach ($d['gallery'] as $g) {
                if ($g['id'] === ($_GET['edit'] ?? '')) {
                    $editG = $g;
                }
            }
            $currGImg = $editG['image'] ?? 'truck.webp';
            ?>
            <div class="admin-panel">
                <h2 style="font-size:22px;margin-top:0"><?= $editG ? 'Edit Application' : 'Add Gallery Application' ?></h2>
                <form method="post" enctype="multipart/form-data" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="save_gallery">
                    <input type="hidden" name="id" value="<?= e($editG['id'] ?? '') ?>">
                    <label>Application Title *
                        <input name="name" required value="<?= e($editG['name'] ?? '') ?>" placeholder="e.g. Farm pond lining">
                    </label>
                    <label>Select Image
                        <select name="image">
                            <?php if (str_starts_with($currGImg, 'uploads/')): ?>
                                <option value="<?= e($currGImg) ?>" selected><?= e($currGImg) ?> (Uploaded)</option>
                            <?php endif; ?>
                            <?php foreach ($availableImages as $imgFile): ?>
                                <option value="<?= e($imgFile) ?>" <?= $currGImg === $imgFile ? 'selected' : '' ?>><?= e($imgFile) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="full">Or Upload Photo
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                    </label>
                    <label class="full">Description
                        <textarea name="description" placeholder="Short caption describing application"><?= e($editG['description'] ?? '') ?></textarea>
                    </label>
                    <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
                        <?php if ($editG): ?><a class="btn outline" href="?tab=gallery">Cancel</a><?php endif; ?>
                        <button class="btn">Save Gallery Item</button>
                    </div>
                </form>
            </div>

            <div class="admin-panel table-panel">
                <div class="table-hint">← Swipe table left / right →</div>
                <div class="table-scroll">
                <table class="admin-table">
                    <thead><tr><th>Image</th><th>Application</th><th>Description</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($d['gallery'] as $g): ?>
                        <tr>
                            <td><img class="admin-thumb" loading="lazy" decoding="async" width="68" height="48" src="<?= e(img_opt($g['image'], 'thumb', '../')) ?>" alt="<?= e($g['name']) ?>"></td>
                            <td><strong><?= e($g['name']) ?></strong></td>
                            <td><?= e($g['description']) ?></td>
                            <td style="white-space:nowrap">
                                <a class="btn-sm" href="?tab=gallery&edit=<?= e($g['id']) ?>">Edit</a>
                                <?php action_btn('delete_gallery', $g['id'], 'Delete', 'btn-sm danger'); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>

        <?php elseif ($tab === 'enquiries'):
            $allEnq = array_reverse($d['enquiries']);
            $productEnq = array_values(array_filter($allEnq, fn($r) => is_product_enquiry($r)));
            $normalEnq = array_values(array_filter($allEnq, fn($r) => !is_product_enquiry($r)));
            $etype = $_GET['etype'] ?? 'all';
            if (!in_array($etype, ['all', 'product', 'normal'], true)) {
                $etype = 'all';
            }
            $renderEnquiryCard = function (array $r, bool $isProd) use ($d): void {
                $stClass = $r['status'] === 'New' ? 'new' : ($r['status'] === 'Quoted' ? 'quoted' : 'pub');
                $pImg = $isProd ? enquiry_product_image($r, $d) : '';
                ?>
                <article class="admin-panel enq-card <?= $isProd ? 'enq-product' : 'enq-normal' ?>">
                    <?php if ($isProd): ?>
                        <div class="enq-media">
                            <img loading="lazy" decoding="async" width="96" height="72" src="<?= e(img_opt($pImg, 'thumb', '../')) ?>" alt="<?= e($r['product'] ?: 'Product') ?>">
                        </div>
                    <?php endif; ?>
                    <div class="enq-body">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
                            <div>
                                <span class="badge <?= $stClass ?>"><?= e($r['status']) ?></span>
                                <span class="badge <?= $isProd ? 'quoted' : 'draft' ?>"><?= $isProd ? 'Product Enquiry' : 'Normal Enquiry' ?></span>
                                <h3 style="display:inline-block;margin:0 0 0 8px"><?= e($r['product'] ?: 'General Enquiry') ?></h3>
                            </div>
                            <small style="color:var(--muted);text-transform:none;letter-spacing:0">Ref: <?= e($r['id']) ?> · <?= e(substr($r['date'] ?? '', 0, 10)) ?></small>
                        </div>
                        <p style="margin:12px 0 6px">
                            <strong><?= e($r['name']) ?></strong><?= !empty($r['company']) ? ' · ' . e($r['company']) : '' ?> ·
                            <a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a> ·
                            <a href="tel:<?= e($r['phone']) ?>"><?= e($r['phone']) ?></a>
                        </p>
                        <?php $locParts = array_filter([$r['city'] ?? '', $r['state'] ?? '', $r['country'] ?? '']); ?>
                        <?php if ($locParts): ?>
                            <p style="margin:4px 0;color:var(--muted)"><strong>Location:</strong> <?= e(implode(', ', $locParts)) ?></p>
                        <?php endif; ?>
                        <?php
                        $specParts = [];
                        if (!empty($r['quantity'])) $specParts[] = '<strong>Quantity:</strong> ' . e($r['quantity']);
                        if (!empty($r['gsm'])) $specParts[] = '<strong>GSM:</strong> ' . e($r['gsm']);
                        if (!empty($r['size'])) $specParts[] = '<strong>Size:</strong> ' . e($r['size']);
                        if ($specParts): ?>
                            <p style="margin:4px 0;color:var(--navy)"><?= implode(' · ', $specParts) ?></p>
                        <?php endif; ?>
                        <p style="color:var(--muted);margin:6px 0 14px"><?= e($r['message']) ?></p>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
                            <form method="post" style="display:inline-flex;gap:8px;align-items:center">
                                <?php token(); ?>
                                <input type="hidden" name="action" value="status">
                                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                                <select name="status" style="width:auto;margin:0;padding:7px 10px">
                                    <?php foreach (['New', 'Contacted', 'Quoted', 'Closed'] as $st): ?>
                                        <option <?= $st === $r['status'] ? 'selected' : '' ?>><?= $st ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn-sm">Update Status</button>
                            </form>
                            <?php action_btn('delete_enquiry', $r['id'], 'Delete', 'btn-sm danger'); ?>
                        </div>
                    </div>
                </article>
                <?php
            };
            ?>
            <div class="shop-bar" style="margin-bottom:22px">
                <div class="cat-pills">
                    <a class="pill <?= $etype === 'all' ? 'active' : '' ?>" href="?tab=enquiries&etype=all">All (<?= count($allEnq) ?>)</a>
                    <a class="pill <?= $etype === 'product' ? 'active' : '' ?>" href="?tab=enquiries&etype=product">Product Enquiries (<?= count($productEnq) ?>)</a>
                    <a class="pill <?= $etype === 'normal' ? 'active' : '' ?>" href="?tab=enquiries&etype=normal">Normal Enquiries (<?= count($normalEnq) ?>)</a>
                </div>
            </div>

            <?php if ($etype === 'all' || $etype === 'product'): ?>
                <div style="margin-bottom:28px">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
                        <h2 style="font-size:20px;margin:0">Product Enquiries (<?= count($productEnq) ?>)</h2>
                    </div>
                    <?php if (empty($productEnq)): ?>
                        <div class="admin-panel"><p style="color:var(--muted);margin:0">No product enquiries yet. Product quote requests will appear here with the product photo.</p></div>
                    <?php else: ?>
                        <?php foreach ($productEnq as $r) $renderEnquiryCard($r, true); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($etype === 'all' || $etype === 'normal'): ?>
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
                        <h2 style="font-size:20px;margin:0">Normal / General Enquiries (<?= count($normalEnq) ?>)</h2>
                    </div>
                    <?php if (empty($normalEnq)): ?>
                        <div class="admin-panel"><p style="color:var(--muted);margin:0">No normal/general enquiries yet.</p></div>
                    <?php else: ?>
                        <?php foreach ($normalEnq as $r) $renderEnquiryCard($r, false); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($tab === 'reviews'): ?>
            <?php if (empty($d['reviews'])): ?>
                <div class="admin-panel"><p style="color:var(--muted);margin:0">No customer reviews submitted yet.</p></div>
            <?php else: ?>
                <?php foreach (array_reverse($d['reviews']) as $r): ?>
                    <article class="admin-panel">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
                            <h3 style="margin:0"><?= e($r['name']) ?> · <span style="color:#e59819"><?= str_repeat('★', (int)$r['rating']) ?></span></h3>
                            <span class="badge <?= !empty($r['approved']) ? 'pub' : 'draft' ?>"><?= !empty($r['approved']) ? 'Published' : 'Pending' ?></span>
                        </div>
                        <p style="color:var(--muted);margin:10px 0 14px"><?= e($r['message']) ?></p>
                        <?php action_btn('approve_review', $r['id'], !empty($r['approved']) ? 'Unpublish' : 'Approve & Publish', 'btn-sm', false); ?>
                        <?php action_btn('delete_review', $r['id'], 'Delete', 'btn-sm danger'); ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>

        <?php elseif ($tab === 'analytics'):
            $byPage = array_count_values(array_column($d['visits'], 'page'));
            arsort($byPage);
            $maxPage = max(array_merge([1], array_values($byPage)));
            $days = array_count_values(array_column($d['visits'], 'day'));
            ksort($days);
            $maxDay = max(array_merge([1], array_values($days)));
            ?>
            <div class="admin-kpis cols-3">
                <div class="kpi-card"><small>Total Page Views</small><h2><?= count($d['visits']) ?></h2></div>
                <div class="kpi-card"><small>Unique Session Visitors</small><h2><?= $uniqueVisitors ?></h2></div>
                <div class="kpi-card"><small>Active Days Tracked</small><h2><?= count($days) ?></h2></div>
            </div>
            <div class="admin-form-grid">
                <div class="admin-panel">
                    <h2 style="font-size:20px;margin-top:0">Traffic by Page</h2>
                    <?php if (!$byPage): ?><p style="color:var(--muted)">No traffic recorded yet.</p><?php endif; ?>
                    <?php foreach ($byPage as $pg => $cnt): ?>
                        <div class="bar-row">
                            <div class="bar-meta"><strong><?= e(ucfirst($pg)) ?></strong><span><?= $cnt ?> views</span></div>
                            <div class="bar-track"><div class="bar-fill" style="width:<?= round(100 * $cnt / $maxPage, 1) ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="admin-panel">
                    <h2 style="font-size:20px;margin-top:0">Daily Page Views (Last 30 Days)</h2>
                    <?php if (!$days): ?><p style="color:var(--muted)">No traffic recorded yet.</p><?php endif; ?>
                    <?php foreach (array_slice($days, -30, 30, true) as $day => $n): ?>
                        <div class="bar-row">
                            <div class="bar-meta"><strong><?= e($day) ?></strong><span><?= $n ?> views</span></div>
                            <div class="bar-track"><div class="bar-fill" style="width:<?= round(100 * $n / $maxDay, 1) ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php elseif ($tab === 'settings'): ?>
            <div class="admin-panel">
                <h2 style="font-size:22px;margin-top:0">Business &amp; Contact Settings</h2>
                <form method="post" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="settings">
                    <label>Phone Number
                        <input name="phone" value="<?= e($d['settings']['phone'] ?? '') ?>">
                    </label>
                    <label>Public Email
                        <input name="email" type="email" value="<?= e($d['settings']['email'] ?? '') ?>" placeholder="sales@mamtatarpaulin.com">
                    </label>
                    <label class="full">Business Hours
                        <input name="hours" value="<?= e($d['settings']['hours'] ?? '') ?>">
                    </label>
                    <label class="full">Address
                        <input name="address" value="<?= e($d['settings']['address'] ?? '') ?>">
                    </label>
                    <div class="full">
                        <button class="btn">Save Contact Settings</button>
                    </div>
                </form>
            </div>

            <div class="admin-panel">
                <small>SECURITY &amp; CREDENTIALS</small>
                <h2 style="font-size:22px;margin:4px 0 8px">Change Admin Login ID &amp; Password</h2>
                <p style="color:var(--muted);font-size:14px;margin-bottom:18px">Update your administrator email address, password (minimum 12 characters), or both. Leave the new password fields blank to keep your current password.</p>
                <form method="post" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="change_credentials">
                    <label>Login Email (Admin ID) *
                        <input type="email" name="new_email" required value="<?= e($adminUser['email'] ?? '') ?>">
                    </label>
                    <label>Current Password *
                        <input type="password" name="current_password" required placeholder="Verify current password">
                    </label>
                    <label>New Password (optional, min 12 chars)
                        <input type="password" name="new_password" minlength="12" placeholder="Leave blank to keep existing">
                    </label>
                    <label>Confirm New Password
                        <input type="password" name="confirm_password" minlength="12" placeholder="Repeat new password">
                    </label>
                    <div class="full">
                        <button class="btn">Update Login Credentials</button>
                    </div>
                </form>
            </div>

        <?php else: /* Dashboard */ ?>
            <div class="admin-kpis">
                <div class="kpi-card"><small>Published Products</small><h2><?= $publishedCount ?> / <?= count($d['products']) ?></h2></div>
                <div class="kpi-card"><small>Gallery Items</small><h2><?= count($d['gallery']) ?></h2></div>
                <div class="kpi-card"><small>Enquiries</small><h2><?= count($d['enquiries']) ?></h2></div>
                <div class="kpi-card"><small>Reviews</small><h2><?= count($d['reviews']) ?></h2></div>
                <div class="kpi-card"><small>Page Views</small><h2><?= count($d['visits']) ?></h2></div>
            </div>

            <div class="admin-form-grid">
                <div class="admin-panel">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
                        <h2 style="font-size:20px;margin:0">Recent Enquiries</h2>
                        <a class="more" href="?tab=enquiries">Manage all →</a>
                    </div>
                    <?php if (empty($d['enquiries'])): ?>
                        <p style="color:var(--muted);margin:0">No enquiries submitted yet.</p>
                    <?php else: ?>
                        <?php foreach (array_slice(array_reverse($d['enquiries']), 0, 5) as $r):
                            $isProd = is_product_enquiry($r);
                            ?>
                            <div style="padding:10px 0;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:10px">
                                <div style="display:flex;align-items:center;gap:10px;min-width:0">
                                    <?php if ($isProd): ?>
                                        <img loading="lazy" decoding="async" width="44" height="34" style="width:44px;height:34px;border-radius:6px;object-fit:cover;flex-shrink:0;border:1px solid var(--border)" src="<?= e(img_opt(enquiry_product_image($r, $d), 'thumb', '../')) ?>" alt="">
                                    <?php endif; ?>
                                    <div>
                                        <strong><?= e($r['product'] ?: 'Normal Enquiry') ?></strong> — <?= e($r['name']) ?>
                                    </div>
                                </div>
                                <span class="badge <?= $isProd ? 'quoted' : 'draft' ?>"><?= e($r['status']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="admin-panel">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
                        <h2 style="font-size:20px;margin:0">Quick Shortcuts</h2>
                        <a class="more" href="?tab=analytics">Analytics →</a>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:10px">
                        <a class="btn" href="?tab=products">+ Add Product</a>
                        <a class="btn outline" href="?tab=gallery">+ Add Gallery Item</a>
                        <a class="btn outline" href="?tab=settings">Change Login / Settings</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>

<script>
(() => {
  const mainEl = document.getElementById('adminMain');
  const sideEl = document.getElementById('adminSide');
  if (!mainEl || !sideEl) return;

  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('#adminMenu');
    if (toggle) {
      const nav = document.getElementById('adminNav');
      if (nav) {
        const isOpen = nav.classList.toggle('open');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      }
      return;
    }
    if (e.target.closest('#adminNav a')) {
      document.getElementById('adminNav')?.classList.remove('open');
      document.getElementById('adminMenu')?.setAttribute('aria-expanded', 'false');
    }
  });

  const swapFromHtml = (html, nextUrl) => {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const nextMain = doc.getElementById('adminMain');
    const nextSide = doc.getElementById('adminSide');
    if (nextMain) mainEl.innerHTML = nextMain.innerHTML;
    if (nextSide) sideEl.innerHTML = nextSide.innerHTML;
    if (nextUrl && nextUrl !== window.location.href) {
      history.replaceState(null, '', nextUrl);
    }
  };

  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!form.closest('#adminMain, #adminSide') || form.classList.contains('no-ajax')) return;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
      e.preventDefault();
      return;
    }
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn) btn.disabled = true;
    try {
      const res = await fetch(window.location.href, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'fetch' }
      });
      const html = await res.text();
      if (res.redirected && res.url.includes('login.php')) {
        window.location.href = res.url;
        return;
      }
      swapFromHtml(html, res.url);
      mainEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch {
      form.submit();
    } finally {
      if (btn) btn.disabled = false;
    }
  });

  // Auto-refresh live tabs via AJAX every 8 seconds when idle
  const liveTabs = ['dashboard', 'enquiries', 'reviews', 'analytics'];
  const tab = document.body.dataset.adminTab || 'dashboard';
  if (liveTabs.includes(tab)) {
    setInterval(async () => {
      if (document.hidden) return;
      const active = document.activeElement;
      if (active && mainEl.contains(active) && ['INPUT', 'SELECT', 'TEXTAREA'].includes(active.tagName)) return;
      try {
        const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'fetch' } });
        if (!res.ok || (res.redirected && res.url.includes('login.php'))) return;
        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nextMain = doc.getElementById('adminMain');
        const nextSide = doc.getElementById('adminSide');
        if (nextMain && nextMain.innerHTML !== mainEl.innerHTML) {
          mainEl.innerHTML = nextMain.innerHTML;
        }
        if (nextSide && nextSide.innerHTML !== sideEl.innerHTML) {
          sideEl.innerHTML = nextSide.innerHTML;
        }
      } catch {}
    }, 8000);
  }
})();
</script>
</body>
</html>
