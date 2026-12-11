<?php
require_once '../config/bootstrap.php';
require_once ROOT . '/config/mailer.php';
admin_only();
$adminUser = current_admin();

$tabs = ['dashboard', 'products', 'gallery', 'enquiries', 'reviews', 'analytics', 'settings'];
$tab = $_GET['tab'] ?? 'dashboard';
if (!in_array($tab, $tabs, true)) {
    $tab = 'dashboard';
}

if ($tab === 'enquiries' && ($_GET['export'] ?? '') === 'csv') {
    $allRows = array_reverse(data()['enquiries']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="smart-tarpaulin-enquiries-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Ref ID', 'Date', 'Status', 'Type', 'Name', 'Company', 'Email', 'Phone', 'City', 'State', 'Country', 'Product', 'GSM', 'Size', 'Quantity', 'Message'], ',', '"', '');
    foreach ($allRows as $r) {
        $type = (($r['inquiry_type'] ?? '') === 'product' || trim((string)($r['product'] ?? '')) !== '') ? 'Product' : 'General';
        fputcsv($out, array_map('csv_cell', [
            $r['id'] ?? '',
            $r['date'] ?? '',
            $r['status'] ?? 'New',
            $type,
            $r['name'] ?? '',
            $r['company'] ?? '',
            $r['email'] ?? '',
            $r['phone'] ?? '',
            $r['city'] ?? '',
            $r['state'] ?? '',
            $r['country'] ?? '',
            $r['product'] ?? '',
            $r['gsm'] ?? '',
            $r['size'] ?? '',
            $r['quantity'] ?? '',
            $r['message'] ?? '',
        ]), ',', '"', '');
    }
    fclose($out);
    exit;
}

$error = '';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$availableImages = [];
foreach (['webp', 'jpg', 'jpeg', 'png'] as $extPat) {
    foreach (glob(ROOT . '/assets/images/*.' . $extPat) ?: [] as $fp) {
        $availableImages[] = basename($fp);
    }
}
$availableImages = array_values(array_unique($availableImages));
natcasesort($availableImages);
$availableImages = array_values($availableImages);

if (!function_exists('is_valid_media_ref')) {
function is_valid_media_ref(string $path): bool
{
    $p = trim(str_replace('\\', '/', $path));
    if ($p === '' || str_contains($p, '..') || str_contains($p, "\0")) {
        return false;
    }
    if (str_starts_with($p, 'uploads/')) {
        $base = basename($p);
        return $p === 'uploads/' . $base
            && preg_match('/^[a-zA-Z0-9_-]+\.(webp|jpg|jpeg|png)$/i', $base) === 1
            && is_file(ROOT . '/' . $p);
    }
    $base = basename($p);
    return $p === $base
        && preg_match('/^[^\/\\\\]+\.(webp|jpg|jpeg|png)$/i', $base) === 1
        && is_file(ROOT . '/assets/images/' . $base);
}
}

if (!function_exists('store_uploaded_image')) {
function store_uploaded_image(string $tmpName, int $errorCode, int $size): string
{
    if ($errorCode !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('File upload failed (error code ' . $errorCode . ').');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpName);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    $info = @getimagesize($tmpName);
    if (!$ext || $size <= 0 || $size > 5242880 || !$info || $info[0] < 10 || $info[1] < 10) {
        throw new RuntimeException('Invalid image (only JPG, PNG, or WebP up to 5 MB allowed).');
    }
    if (!is_dir(ROOT . '/uploads')) {
        mkdir(ROOT . '/uploads', 0755, true);
    }
    $rel = null;
    if (function_exists('imagewebp')) {
        $raw = @file_get_contents($tmpName);
        $im = $raw ? @imagecreatefromstring($raw) : false;
        if ($im) {
            if (function_exists('imagepalettetotruecolor') && !imageistruecolor($im)) {
                @imagepalettetotruecolor($im);
            }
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
            $candidate = 'uploads/' . uid() . '.webp';
            if (@imagewebp($im, ROOT . '/' . $candidate, 84)) {
                $rel = $candidate;
            }
        }
    }
    if ($rel === null) {
        $candidate = 'uploads/' . uid() . '.' . $ext;
        if (!move_uploaded_file($tmpName, ROOT . '/' . $candidate)) {
            throw new RuntimeException('Unable to save uploaded image.');
        }
        $rel = $candidate;
    }
    // Pre-generate card & thumb WebP variants so public & admin pages render immediately
    img_opt($rel, 'card');
    img_opt($rel, 'thumb');
    return $rel;
}
}

if (!function_exists('handle_upload')) {
function handle_upload(string $fieldName): ?string
{
    if (empty($_FILES[$fieldName]['tmp_name'])) {
        if (!empty($_FILES[$fieldName]['error']) && (int)$_FILES[$fieldName]['error'] !== UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Image upload exceeds server limit or failed.');
        }
        return null;
    }
    $f = $_FILES[$fieldName];
    return store_uploaded_image((string)$f['tmp_name'], (int)($f['error'] ?? UPLOAD_ERR_OK), (int)($f['size'] ?? 0));
}
}

if (!function_exists('handle_multi_upload')) {
function handle_multi_upload(string $fieldName, int $maxFiles = 12): array
{
    if (empty($_FILES[$fieldName]['name']) || !is_array($_FILES[$fieldName]['name'])) {
        return [];
    }
    $files = $_FILES[$fieldName];
    $count = count($files['name']);
    if ($count > $maxFiles) {
        throw new RuntimeException("You can upload up to {$maxFiles} images at once.");
    }
    $saved = [];
    for ($i = 0; $i < $count; $i++) {
        $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        $tmp = (string)($files['tmp_name'][$i] ?? '');
        if ($err === UPLOAD_ERR_NO_FILE || $tmp === '') {
            continue;
        }
        $saved[] = store_uploaded_image($tmp, $err, (int)($files['size'][$i] ?? 0));
    }
    return $saved;
}
}

if (!function_exists('cleanup_unused_uploads')) {
function cleanup_unused_uploads(array $removedPaths, array $d): void
{
    if (!$removedPaths) {
        return;
    }
    $inUse = [];
    foreach ($d['products'] as $p) {
        if (!empty($p['image'])) $inUse[(string)$p['image']] = true;
        foreach ((array)($p['images'] ?? []) as $im) {
            $inUse[(string)$im] = true;
        }
    }
    foreach ($d['gallery'] as $g) {
        if (!empty($g['image'])) $inUse[(string)$g['image']] = true;
    }
    foreach ($removedPaths as $rel) {
        if (!str_starts_with($rel, 'uploads/') || isset($inUse[$rel])) {
            continue;
        }
        $abs = ROOT . '/' . $rel;
        if (is_file($abs)) @unlink($abs);
        $stem = pathinfo(basename($rel), PATHINFO_FILENAME);
        foreach (['card', 'thumb', 'split'] as $v) {
            $opt = ROOT . '/uploads/opt/' . $v . '-' . $stem . '.webp';
            if (is_file($opt)) @unlink($opt);
        }
    }
}
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $error = 'Uploaded payload exceeds the server post_max_size limit. Try uploading fewer or smaller images.';
    } else {
    check_csrf();
    $action = val('action');
    $id = val('id');

    if ($action === 'logout') {
        unset($_SESSION['admin'], $_SESSION['admin_last_active']);
        session_regenerate_id(true);
        redirect('login.php');
    }

    try {
        if ($action === 'save_product') {
            $name = val('name', 140);
            if (!$name) {
                throw new RuntimeException('Product name is required.');
            }

            $kept = [];
            foreach ((array)($_POST['existing_images'] ?? []) as $exImg) {
                $exImg = trim((string)$exImg);
                if (is_valid_media_ref($exImg)) {
                    $kept[] = $exImg;
                }
            }
            $uploadedList = handle_multi_upload('photos', 12);
            if ($legacySingle = handle_upload('photo')) {
                $uploadedList[] = $legacySingle;
            }

            $allImages = array_values(array_unique(array_merge($kept, $uploadedList)));

            // Apply primary banner selection (newly uploaded primary index, set_new_primary checkbox, or existing order)
            $newPrimaryIdx = isset($_POST['new_primary_index']) ? (int)$_POST['new_primary_index'] : -1;
            $primaryPick = '';
            if ($newPrimaryIdx >= 0 && isset($uploadedList[$newPrimaryIdx])) {
                $primaryPick = $uploadedList[$newPrimaryIdx];
            } elseif (!empty($_POST['set_new_primary']) && !empty($uploadedList[0])) {
                $primaryPick = $uploadedList[0];
            } else {
                $postedPrimary = trim((string)($_POST['primary_image'] ?? ''));
                if ($postedPrimary !== '' && in_array($postedPrimary, $allImages, true)) {
                    $primaryPick = $postedPrimary;
                }
            }

            if ($primaryPick !== '') {
                $allImages = array_values(array_unique(array_merge([$primaryPick], $allImages)));
            }

            if (!$allImages) {
                $fallbackImg = trim((string)($_POST['image'] ?? 'waterproof.webp'));
                $allImages = [is_valid_media_ref($fallbackImg) ? $fallbackImg : 'waterproof.webp'];
            }
            $image = $allImages[0];

            $gsmArr = array_values(array_unique(array_filter(array_map(
                fn($g) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$g)), 0, 60, 'UTF-8'),
                (array)($_POST['gsm_options_arr'] ?? [])
            ), fn($g) => $g !== '')));
            $gsmOptionsStr = $gsmArr ? mb_substr(implode(', ', $gsmArr), 0, 400, 'UTF-8') : val('gsm_options', 400);

            $presetColors = array_map('trim', (array)($_POST['preset_colors'] ?? []));
            $customColorItems = array_map('trim', (array)($_POST['custom_color_items'] ?? []));
            $customColors = val('custom_colors', 400);
            $mergedColorStr = implode(', ', array_filter(array_merge($presetColors, $customColorItems, [$customColors])));
            $parsedColors = $mergedColorStr !== '' ? parse_product_colors($mergedColorStr, val('category', 60) ?: 'General') : [];
            $savedColors = implode(', ', array_map(function ($c) {
                $palette = color_palette();
                return isset($palette[$c['name']]) && strtolower($palette[$c['name']]) === strtolower($c['hex'])
                    ? $c['name']
                    : $c['name'] . ':' . $c['hex'];
            }, $parsedColors));

            $row = [
                'id' => $id ?: uid(),
                'name' => $name,
                'description' => val('description', 2500),
                'category' => val('category', 60) ?: 'General',
                'material' => val('material', 80),
                'gsm' => val('gsm', 60),
                'gsm_options' => $gsmOptionsStr,
                'colors' => $savedColors,
                'listed_price' => val('listed_price', 80) ?: 'Quote',
                'brand' => val('brand', 80),
                'availability' => val('availability', 120) ?: 'Confirm',
                'image' => $image,
                'images' => $allImages,
                'published' => isset($_POST['published']),
            ];

            $removedUploads = [];
            $latestData = store(function (&$d) use ($row, &$removedUploads) {
                foreach ($d['products'] as &$p) {
                    if ($p['id'] === $row['id']) {
                        $prevImgs = array_unique(array_merge([(string)($p['image'] ?? '')], (array)($p['images'] ?? [])));
                        $removedUploads = array_diff($prevImgs, $row['images']);
                        $p = array_merge($p, $row);
                        return $d;
                    }
                }
                $d['products'][] = $row;
                return $d;
            }, true);
            cleanup_unused_uploads($removedUploads, $latestData);
            $_SESSION['flash'] = 'Product saved with ' . count($allImages) . ' image(s).';
        } elseif ($action === 'save_gallery') {
            $name = val('name', 120);
            if (!$name) {
                throw new RuntimeException('Application title is required.');
            }
            $image = trim((string)($_POST['image'] ?? 'truck.webp'));
            if (!is_valid_media_ref($image)) {
                $image = 'truck.webp';
            }
            if ($uploaded = handle_upload('photo')) {
                $image = $uploaded;
            }
            $row = [
                'id' => $id ?: uid(),
                'name' => $name,
                'description' => val('description', 400),
                'image' => $image,
            ];
            $removedUploads = [];
            $latestData = store(function (&$d) use ($row, &$removedUploads) {
                foreach ($d['gallery'] as &$g) {
                    if ($g['id'] === $row['id']) {
                        if (!empty($g['image']) && $g['image'] !== $row['image']) {
                            $removedUploads[] = (string)$g['image'];
                        }
                        $g = array_merge($g, $row);
                        return $d;
                    }
                }
                $d['gallery'][] = $row;
                return $d;
            }, true);
            cleanup_unused_uploads($removedUploads, $latestData);
            $_SESSION['flash'] = 'Gallery item saved.';
        } elseif ($action === 'save_brevo') {
            $newKey = trim(val('brevo_api_key', 220));
            $fromEmail = safe_email((string)($_POST['brevo_from_email'] ?? ''), 160);
            $fromName = val('brevo_from_name', 100) ?: 'SMART Tarpaulin';
            $notifyEmailRaw = trim((string)($_POST['admin_notify_email'] ?? ''));
            $notifyEmail = $notifyEmailRaw === '' ? '' : safe_email($notifyEmailRaw, 160);
            $ackEnabled = isset($_POST['brevo_ack_enabled']) ? '1' : '0';

            if ($fromEmail === '') {
                throw new RuntimeException('Please enter a valid Brevo verified Sender Email address.');
            }
            if ($notifyEmailRaw !== '' && $notifyEmail === '') {
                throw new RuntimeException('Admin Notification Email is invalid.');
            }

            store(function (&$d) use ($newKey, $fromEmail, $fromName, $notifyEmail, $ackEnabled) {
                if ($newKey !== '') {
                    $d['settings']['brevo_api_key'] = $newKey;
                }
                $d['settings']['brevo_from_email'] = $fromEmail;
                $d['settings']['brevo_from_name'] = $fromName;
                $d['settings']['admin_notify_email'] = $notifyEmail;
                $d['settings']['brevo_ack_enabled'] = $ackEnabled;
            }, true);
            $_SESSION['flash'] = 'Brevo transactional mail settings saved.';
        } elseif ($action === 'test_brevo') {
            rate('brevo_test', 10, 5, 15, (string)$adminUser['id']);
            $toEmail = safe_email((string)($_POST['test_to_email'] ?? $adminUser['email']), 160);
            if ($toEmail === '') {
                throw new RuntimeException('Please enter a valid recipient email for the test mail.');
            }
            $dLatest = data();
            if (!BrevoMailer::isConfigured($dLatest)) {
                throw new RuntimeException('Save your Brevo API Key and Sender Email first.');
            }
            $html = mail_tpl_security_notice('Brevo Email Test Successful', 'Your SMART Tarpaulin transactional email integration with Brevo v3 API is working properly.');
            $ok = BrevoMailer::sendSync($toEmail, 'SMART Admin', 'Test Email — SMART Tarpaulin Brevo Setup', $html, null, ['test-email'], $dLatest);
            if (!$ok) {
                throw new RuntimeException('Brevo test failed: ' . (BrevoMailer::$lastError ?: 'Unknown API error'));
            }
            $_SESSION['flash'] = 'Test email sent successfully to ' . $toEmail . '.';
        } elseif ($action === 'request_email_change') {
            rate('admin_email_change_req', 3, 5, 15, (string)$adminUser['id']);
            $currentPassword = mb_substr((string)($_POST['current_password'] ?? ''), 0, 128, 'UTF-8');
            $newEmail = safe_email((string)($_POST['new_email'] ?? ''), 160);

            if (!password_verify($currentPassword, (string)$adminUser['password'])) {
                throw new RuntimeException('Current password is incorrect.');
            }
            if ($newEmail === '') {
                throw new RuntimeException('Please enter a valid new email address.');
            }
            if (strtolower($newEmail) === strtolower((string)$adminUser['email'])) {
                throw new RuntimeException('New email address is the same as your current login email.');
            }
            $dCheck = data();
            foreach ($dCheck['admins'] as $a) {
                if ($a['id'] !== $adminUser['id'] && strtolower((string)$a['email']) === strtolower($newEmail)) {
                    throw new RuntimeException('Another administrator already uses this email.');
                }
            }

            if (BrevoMailer::isConfigured($dCheck)) {
                $issued = otp_issue($newEmail, 'email_change', 10, 5, 15);
                if (!$issued['ok']) {
                    throw new RuntimeException($issued['message']);
                }
                if (!BrevoMailer::sendEmailChangeOtp($newEmail, (string)$issued['otp'], $dCheck)) {
                    throw new RuntimeException('Could not send OTP to ' . $newEmail . '. ' . (BrevoMailer::$lastError ?: 'Check Brevo configuration.'));
                }
                $_SESSION['pending_admin_email'] = $newEmail;
                $_SESSION['flash'] = 'A 6-digit verification OTP has been sent to ' . $newEmail . '. Enter it below to confirm your email change.';
            } else {
                $oldEmail = (string)$adminUser['email'];
                $adminId = $adminUser['id'];
                store(function (&$d) use ($adminId, $newEmail) {
                    foreach ($d['admins'] as &$a) {
                        if ($a['id'] === $adminId) {
                            $a['email'] = $newEmail;
                            return;
                        }
                    }
                }, true);
                unset($_SESSION['pending_admin_email']);
                session_regenerate_id(true);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['flash'] = 'Admin login email updated to ' . $newEmail . '. (Tip: configure Brevo below to enable 6-digit OTP verification for future email changes.)';
            }
        } elseif ($action === 'confirm_email_change') {
            $pendingEmail = (string)($_SESSION['pending_admin_email'] ?? '');
            $otp = preg_replace('/\D+/', '', val('otp', 10));
            if ($pendingEmail === '') {
                throw new RuntimeException('No pending email change request found. Please start again.');
            }
            $verify = otp_verify($pendingEmail, 'email_change', $otp, 5, 15);
            if (!$verify['ok']) {
                throw new RuntimeException($verify['message']);
            }
            $oldEmail = (string)$adminUser['email'];
            $adminId = $adminUser['id'];
            store(function (&$d) use ($adminId, $pendingEmail) {
                foreach ($d['admins'] as &$a) {
                    if ($a['id'] !== $adminId && strtolower((string)$a['email']) === strtolower($pendingEmail)) {
                        throw new RuntimeException('Another administrator already uses this email.');
                    }
                }
                foreach ($d['admins'] as &$a) {
                    if ($a['id'] === $adminId) {
                        $a['email'] = $pendingEmail;
                        return;
                    }
                }
            }, true);
            unset($_SESSION['pending_admin_email']);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            BrevoMailer::sendSecurityNotice(
                $oldEmail,
                'Admin Login Email Changed',
                "Your SMART Tarpaulin Admin login email was changed from {$oldEmail} to {$pendingEmail}.",
                data()
            );
            $_SESSION['flash'] = 'Admin login email verified and updated to ' . $pendingEmail . '.';
        } elseif ($action === 'cancel_email_change') {
            unset($_SESSION['pending_admin_email']);
            $_SESSION['flash'] = 'Pending email change cancelled.';
        } elseif ($action === 'change_password' || $action === 'change_credentials') {
            rate('admin_pw_change', 2, 5, 15, (string)$adminUser['id']);
            $currentPassword = mb_substr((string)($_POST['current_password'] ?? ''), 0, 128, 'UTF-8');
            $newPassword = mb_substr((string)($_POST['new_password'] ?? ''), 0, 128, 'UTF-8');
            $confirmPassword = mb_substr((string)($_POST['confirm_password'] ?? ''), 0, 128, 'UTF-8');

            if (!password_verify($currentPassword, (string)$adminUser['password'])) {
                throw new RuntimeException('Current password is incorrect.');
            }
            if (strlen($newPassword) < 12 || strlen($newPassword) > 128) {
                throw new RuntimeException('New password must be between 12 and 128 characters.');
            }
            if (!hash_equals($newPassword, $confirmPassword)) {
                throw new RuntimeException('New password and confirmation do not match.');
            }
            $adminId = $adminUser['id'];
            store(function (&$d) use ($adminId, $newPassword) {
                foreach ($d['admins'] as &$a) {
                    if ($a['id'] === $adminId) {
                        $a['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
                        return;
                    }
                }
            }, true);
            rate_limit_reset('admin_login', (string)$adminUser['email']);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            BrevoMailer::sendSecurityNotice(
                (string)$adminUser['email'],
                'Admin Password Updated',
                'Your SMART Tarpaulin Admin password was updated from Settings & Security.',
                data()
            );
            $_SESSION['flash'] = 'Admin password updated successfully.';
        } elseif (in_array($action, ['delete_product', 'delete_gallery', 'delete_review', 'approve_review', 'status', 'delete_enquiry', 'settings'], true)) {
            $removedUploads = [];
            $latestData = store(function (&$d) use ($action, $id, &$removedUploads) {
                if ($action === 'delete_product') {
                    foreach ($d['products'] as $p) {
                        if ($p['id'] === $id) {
                            $removedUploads = array_unique(array_merge([(string)($p['image'] ?? '')], (array)($p['images'] ?? [])));
                        }
                    }
                    $d['products'] = array_values(array_filter($d['products'], fn($p) => $p['id'] !== $id));
                }
                if ($action === 'delete_gallery') {
                    foreach ($d['gallery'] as $g) {
                        if ($g['id'] === $id && !empty($g['image'])) {
                            $removedUploads[] = (string)$g['image'];
                        }
                    }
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
                    $email = trim((string)($_POST['email'] ?? ''));
                    $cleanEmail = $email === '' ? '' : safe_email($email, 160);
                    if ($email !== '' && $cleanEmail === '') {
                        throw new RuntimeException('Please enter a valid public contact email or leave it empty.');
                    }
                    $d['settings']['phone'] = val('phone', 30);
                    $d['settings']['email'] = $cleanEmail;
                    $d['settings']['hours'] = val('hours', 160);
                    $d['settings']['address'] = val('address', 300);
                }
                return $d;
            }, true);
            cleanup_unused_uploads($removedUploads, $latestData);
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
}

$d = data();
$adminUser = current_admin() ?? $adminUser;

if (!function_exists('is_product_enquiry')) {
function is_product_enquiry(array $r): bool
{
    return ($r['inquiry_type'] ?? '') === 'product' || trim((string)($r['product'] ?? '')) !== '';
}
}

if (!function_exists('enquiry_product_image')) {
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
}

if (!function_exists('token')) {
function token(): void
{
    echo '<input type="hidden" name="csrf" value="' . e(csrf()) . '">';
}
}

if (!function_exists('action_btn')) {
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
    <link rel="stylesheet" href="../<?= e(asset_v('assets/css/site.css')) ?>">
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
            $showProdForm = !empty($edit) || isset($_GET['new']) || (($_POST['action'] ?? '') === 'save_product' && $error !== '');
            if ($showProdForm):
                $currentImg = $edit['image'] ?? '';
                $editImages = $edit ? product_gallery_list($edit) : [];
                $palette = color_palette();
                $editColors = $edit ? parse_product_colors($edit['colors'] ?? '', $edit['category'] ?? '') : parse_product_colors('', 'General');
                $editColorNames = array_map(fn($c) => strtolower($c['name']), $editColors);
                $customColorsArr = [];
                foreach ($editColors as $ec) {
                    if (!isset($palette[$ec['name']])) {
                        $customColorsArr[] = $ec;
                    }
                }
                $presetGsmChoices = [
                    '70 GSM', '90 GSM', '120 GSM', '150 GSM', '200 GSM', '250 GSM', '300 GSM', '450 GSM',
                    'Single Retail Pouch', 'Bulk Pack (25 pcs)', 'Wholesale (100+ pcs)', 'Custom Branding', 'Custom GSM',
                ];
                $selectedGsmList = $edit
                    ? parse_gsm_options($edit['gsm_options'] ?? '', (string)($edit['gsm'] ?? ''), (string)($edit['category'] ?? ''))
                    : ['90 GSM', '120 GSM', '200 GSM', '300 GSM'];
                $selectedGsmLower = array_map('strtolower', $selectedGsmList);
                $customGsmList = array_values(array_filter($selectedGsmList, fn($g) => !in_array(strtolower($g), array_map('strtolower', $presetGsmChoices), true)));
                $prodCats = array_values(array_unique(array_filter(array_merge(
                    ['Waterproof', 'Plastic', 'Fabric', 'HDPE', 'Transport', 'Rainwear', 'Agriculture', 'Industrial'],
                    array_column($d['products'], 'category')
                ))));
                ?>
                <div class="admin-panel" id="productFormCard">
                    <div class="admin-panel-head">
                        <div>
                            <small><?= $edit ? 'EDITING PRODUCT' : 'NEW PRODUCT' ?></small>
                            <h2 style="font-size:22px;margin:2px 0 0"><?= $edit ? 'Edit: ' . e($edit['name']) : 'Add New Product' ?></h2>
                        </div>
                        <a class="btn outline admin-ajax-nav" href="?tab=products">← Back to Products</a>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="admin-form-grid" id="productForm">
                        <?php token(); ?>
                        <input type="hidden" name="action" value="save_product">
                        <input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>">
                        <input type="hidden" name="new_primary_index" id="prodNewPrimaryIdx" value="-1">

                        <label>Product Name *
                            <input name="name" required minlength="2" maxlength="140" value="<?= e($edit['name'] ?? '') ?>" placeholder="e.g. HDPE Tarpaulin">
                        </label>
                        <label>Category
                            <input name="category" list="adminCatList" maxlength="60" value="<?= e($edit['category'] ?? '') ?>" placeholder="Select or type category">
                            <datalist id="adminCatList">
                                <?php foreach ($prodCats as $pc): ?>
                                    <option value="<?= e($pc) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </label>
                        <label>Material
                            <input name="material" list="adminMatList" maxlength="80" value="<?= e($edit['material'] ?? '') ?>" placeholder="Select or type material (PP, HDPE, LDPE)">
                            <datalist id="adminMatList">
                                <option value="PP"></option>
                                <option value="HDPE"></option>
                                <option value="100% Waterproof LDPE"></option>
                                <option value="PVC Coated"></option>
                            </datalist>
                        </label>
                        <label>GSM Range Label
                            <input name="gsm" maxlength="60" value="<?= e($edit['gsm'] ?? '') ?>" placeholder="e.g. 70–450 or Lightweight">
                        </label>

                        <div class="full builder-box">
                            <div class="admin-panel-head" style="margin-bottom:8px">
                                <div>
                                    <small>SELECTABLE OPTIONS (PILLS ON PRODUCT PAGE)</small>
                                    <h3 style="margin:2px 0 0;font-size:15px">GSM Grades &amp; Pack Options</h3>
                                </div>
                                <span class="badge pub" id="gsmSelectedCount"><?= count($selectedGsmList) ?> selected</span>
                            </div>
                            <div class="chip-grid" id="gsmPresetGrid">
                                <?php foreach ($presetGsmChoices as $opt):
                                    $isSel = in_array(strtolower($opt), $selectedGsmLower, true);
                                    ?>
                                    <label class="sel-chip <?= $isSel ? 'is-active' : '' ?>">
                                        <input type="checkbox" name="gsm_options_arr[]" value="<?= e($opt) ?>" <?= $isSel ? 'checked' : '' ?>>
                                        <span><?= e($opt) ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <?php foreach ($customGsmList as $cOpt): ?>
                                    <label class="sel-chip is-active is-custom">
                                        <input type="checkbox" name="gsm_options_arr[]" value="<?= e($cOpt) ?>" checked>
                                        <span><?= e($cOpt) ?></span>
                                        <button type="button" class="chip-rm" title="Remove">×</button>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="chip-adder">
                                <input type="text" id="customGsmInput" maxlength="50" placeholder="Add custom option (e.g. 500 GSM or 50 pcs Box)">
                                <button type="button" id="btnAddGsmChip" class="btn-sm">+ Add Option</button>
                            </div>
                        </div>

                        <div class="full builder-box">
                            <div class="admin-panel-head" style="margin-bottom:8px">
                                <div>
                                    <small>COLOR SWATCHES</small>
                                    <h3 style="margin:2px 0 0;font-size:15px">Select Available Colors</h3>
                                </div>
                                <span class="badge quoted" id="colorSelectedCount"><?= count($editColors) ?> selected</span>
                            </div>
                            <div class="chip-grid" id="colorPresetGrid">
                                <?php foreach ($palette as $cname => $chex):
                                    $checked = in_array(strtolower($cname), $editColorNames, true);
                                    ?>
                                    <label class="sel-chip color-chip <?= $checked ? 'is-active' : '' ?>">
                                        <input type="checkbox" name="preset_colors[]" value="<?= e($cname) ?>" <?= $checked ? 'checked' : '' ?>>
                                        <i class="swatch-dot" style="background:<?= e($chex) ?>"></i>
                                        <span><?= e($cname) ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <?php foreach ($customColorsArr as $cc): ?>
                                    <label class="sel-chip color-chip is-active is-custom">
                                        <input type="checkbox" name="custom_color_items[]" value="<?= e($cc['name'] . ':' . $cc['hex']) ?>" checked>
                                        <i class="swatch-dot" style="background:<?= e($cc['hex']) ?>"></i>
                                        <span><?= e($cc['name']) ?></span>
                                        <button type="button" class="chip-rm" title="Remove color">×</button>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="color-adder">
                                <input type="color" id="customColorHex" value="#556b2f" aria-label="Pick custom color">
                                <input type="text" id="customColorName" maxlength="40" placeholder="Custom color name (e.g. Olive Green)">
                                <button type="button" id="btnAddColorChip" class="btn-sm">+ Add Custom Color</button>
                            </div>
                        </div>

                        <label>Listed Price
                            <input name="listed_price" maxlength="80" value="<?= e($edit['listed_price'] ?? '') ?>" placeholder="e.g. 90 INR/kg or Request Quote">
                        </label>
                        <label>Availability
                            <input name="availability" list="adminAvailList" maxlength="120" value="<?= e($edit['availability'] ?? '') ?>" placeholder="e.g. In stock; bulk &amp; retail">
                            <datalist id="adminAvailList">
                                <option value="In stock; bulk & retail orders"></option>
                                <option value="Listed in stock; reconfirm"></option>
                                <option value="Confirm"></option>
                                <option value="Made to order"></option>
                            </datalist>
                        </label>
                        <label class="full">Brand
                            <input name="brand" maxlength="80" value="<?= e($edit['brand'] ?? 'SMART') ?>" placeholder="SMART">
                        </label>

                        <div class="full media-manager-box">
                            <div class="admin-panel-head" style="margin-bottom:10px">
                                <div>
                                    <small>PRODUCT GALLERY &amp; PRIMARY BANNER</small>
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
                                            <img src="<?= e(img_opt($imgPath, 'thumb', '../')) ?>" alt="Product image <?= $idx + 1 ?>">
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
                            <p id="prodEmptyMediaHint" class="media-empty-hint" <?= $editImages ? 'hidden' : '' ?>>No product images selected yet. Drag &amp; drop photos below or pick from the visual library.</p>

                            <div class="upload-dropzone" id="prodDropzone" tabindex="0" role="button" aria-label="Upload multiple product images">
                                <div class="dz-icon">☁</div>
                                <strong>Click to Upload or Drag &amp; Drop Multiple Product Images</strong>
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

                        <label class="full">
                            <span class="field-head-row">
                                <span>Description (max 2500 chars)</span>
                                <span class="char-count" data-for="pDesc"><?= mb_strlen((string)($edit['description'] ?? ''), 'UTF-8') ?> / 2500</span>
                            </span>
                            <textarea id="pDesc" name="description" maxlength="2500" placeholder="Product overview and intended applications"><?= e($edit['description'] ?? '') ?></textarea>
                        </label>
                        <div class="full" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                            <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600">
                                <input style="width:auto;margin:0" type="checkbox" name="published" <?= !isset($edit['id']) || !empty($edit['published']) ? 'checked' : '' ?>>
                                Published on website
                            </label>
                            <div style="display:flex;gap:10px;flex-wrap:wrap">
                                <a class="btn outline admin-ajax-nav" href="?tab=products">Cancel</a>
                                <button class="btn"><?= $edit ? 'Update Product' : 'Create Product' ?></button>
                            </div>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <div class="admin-panel table-panel">
                    <div class="admin-table-bar">
                        <div class="admin-panel-head" style="margin-bottom:0">
                            <div>
                                <h2 style="font-size:18px;margin:0">Catalogue Products (<?= count($d['products']) ?>)</h2>
                            </div>
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                                <input type="search" class="admin-table-filter" data-target="#productsTable tbody tr" maxlength="80" placeholder="Search product, category, GSM...">
                                <a class="btn admin-ajax-nav" href="?tab=products&new=1">+ Add New Product</a>
                            </div>
                        </div>
                    </div>
                    <div class="table-scroll">
                    <table class="admin-table responsive-table" id="productsTable">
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
                            $pImgCount = count(product_gallery_list($p));
                            ?>
                            <tr>
                                <td data-label="Image"><img class="admin-thumb" loading="lazy" decoding="async" width="68" height="48" src="<?= e(img_opt($p['image'], 'thumb', '../')) ?>" alt="<?= e($p['name']) ?>"></td>
                                <td data-label="Product">
                                    <strong><?= e($p['name']) ?></strong><br>
                                    <small style="color:var(--muted);text-transform:none;letter-spacing:0"><?= e($p['material'] ?: 'Standard') ?> · <?= $pImgCount ?> photos</small>
                                    <div style="display:flex;gap:4px;margin-top:4px;flex-wrap:wrap">
                                        <?php foreach ($pColors as $pc): ?>
                                            <span title="<?= e($pc['name']) ?>" style="width:12px;height:12px;border-radius:50%;background:<?= e($pc['hex']) ?>;border:1px solid rgba(0,0,0,0.2);display:inline-block"></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td data-label="Category"><?= e($p['category']) ?></td>
                                <td data-label="GSM / Price"><?= e(($p['gsm'] ?: 'Custom') . ' · ' . ($p['listed_price'] ?: 'Quote')) ?></td>
                                <td data-label="Status"><span class="badge <?= !empty($p['published']) ? 'pub' : 'draft' ?>"><?= !empty($p['published']) ? 'Published' : 'Draft' ?></span></td>
                                <td data-label="Actions" class="td-actions">
                                    <div class="td-actions-wrap">
                                        <a class="btn-sm admin-ajax-nav" href="?tab=products&edit=<?= e($p['id']) ?>">Edit</a>
                                        <?php action_btn('delete_product', $p['id'], 'Delete', 'btn-sm danger'); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            <?php endif; ?>

        <?php elseif ($tab === 'gallery'):
            $editG = [];
            foreach ($d['gallery'] as $g) {
                if ($g['id'] === ($_GET['edit'] ?? '')) {
                    $editG = $g;
                }
            }
            $showGalForm = !empty($editG) || isset($_GET['new']) || (($_POST['action'] ?? '') === 'save_gallery' && $error !== '');
            if ($showGalForm):
                $currGImg = $editG['image'] ?? 'truck.webp';
                ?>
                <div class="admin-panel" id="galleryFormCard">
                    <div class="admin-panel-head">
                        <div>
                            <small><?= $editG ? 'EDITING APPLICATION' : 'NEW GALLERY APPLICATION' ?></small>
                            <h2 style="font-size:22px;margin:2px 0 0"><?= $editG ? 'Edit: ' . e($editG['name']) : 'Add Gallery Application' ?></h2>
                        </div>
                        <a class="btn outline admin-ajax-nav" href="?tab=gallery">← Back to Gallery</a>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="admin-form-grid" id="galleryForm">
                        <?php token(); ?>
                        <input type="hidden" name="action" value="save_gallery">
                        <input type="hidden" name="id" value="<?= e($editG['id'] ?? '') ?>">
                        <input type="hidden" name="image" id="galImageInput" value="<?= e($currGImg) ?>">

                        <label class="full">Application Title *
                            <input name="name" required minlength="2" maxlength="120" value="<?= e($editG['name'] ?? '') ?>" placeholder="e.g. Farm pond lining">
                        </label>

                        <div class="full media-manager-box">
                            <div class="gal-upload-split">
                                <div class="gal-preview-box">
                                    <small>Selected Application Image</small>
                                    <img id="galPreviewImg" src="<?= e(img_opt($currGImg, 'card', '../')) ?>" alt="Gallery preview">
                                    <span class="gal-selected-name" id="galSelectedLabel"><?= e($currGImg) ?></span>
                                </div>
                                <div class="gal-dz-col">
                                    <div class="upload-dropzone" id="galDropzone" tabindex="0" role="button" aria-label="Upload gallery application image">
                                        <div class="dz-icon">☁</div>
                                        <strong>Drag &amp; drop a photo here, or click to upload</strong>
                                        <span>JPG, PNG or WebP (max 5 MB · auto-optimized to WebP)</span>
                                    </div>
                                    <input type="file" name="photo" id="galPhotoInput" accept="image/jpeg,image/png,image/webp" hidden>
                                    <div id="galNewStatus" class="gal-new-status" style="display:none">
                                        <span id="galNewName"></span>
                                        <button type="button" id="galClearBtn" class="btn-sm danger">Remove</button>
                                    </div>
                                </div>
                            </div>

                            <details class="asset-picker-wrap">
                                <summary>Or choose from existing website image library (<?= count($availableImages) ?> assets)</summary>
                                <div class="asset-picker-grid" id="galAssetGrid">
                                    <?php foreach ($availableImages as $imgFile): ?>
                                        <button type="button" class="asset-tile <?= $currGImg === $imgFile ? 'is-selected' : '' ?>" data-file="<?= e($imgFile) ?>" data-preview="<?= e(img_opt($imgFile, 'card', '../')) ?>" title="Select <?= e($imgFile) ?>">
                                            <img loading="lazy" decoding="async" src="<?= e(img_opt($imgFile, 'thumb', '../')) ?>" alt="<?= e($imgFile) ?>">
                                            <span><?= e($imgFile) ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        </div>

                        <label class="full">
                            <span class="field-head-row">
                                <span>Description (max 400 chars)</span>
                                <span class="char-count" data-for="gDesc"><?= mb_strlen((string)($editG['description'] ?? ''), 'UTF-8') ?> / 400</span>
                            </span>
                            <textarea id="gDesc" name="description" maxlength="400" placeholder="Short caption describing application"><?= e($editG['description'] ?? '') ?></textarea>
                        </label>
                        <div class="full" style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap">
                            <a class="btn outline admin-ajax-nav" href="?tab=gallery">Cancel</a>
                            <button class="btn"><?= $editG ? 'Update Gallery Item' : 'Save Gallery Item' ?></button>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <div class="admin-panel table-panel">
                    <div class="admin-table-bar">
                        <div class="admin-panel-head" style="margin-bottom:0">
                            <div>
                                <h2 style="font-size:18px;margin:0">Applications Gallery (<?= count($d['gallery']) ?>)</h2>
                            </div>
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                                <input type="search" class="admin-table-filter" data-target="#galleryTable tbody tr" maxlength="80" placeholder="Search applications...">
                                <a class="btn admin-ajax-nav" href="?tab=gallery&new=1">+ Add Application</a>
                            </div>
                        </div>
                    </div>
                    <div class="table-scroll">
                    <table class="admin-table responsive-table" id="galleryTable">
                        <thead><tr><th>Image</th><th>Application</th><th>Description</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($d['gallery'] as $g): ?>
                            <tr>
                                <td data-label="Image"><img class="admin-thumb" loading="lazy" decoding="async" width="68" height="48" src="<?= e(img_opt($g['image'], 'thumb', '../')) ?>" alt="<?= e($g['name']) ?>"></td>
                                <td data-label="Application"><strong><?= e($g['name']) ?></strong></td>
                                <td data-label="Description"><?= e($g['description']) ?></td>
                                <td data-label="Actions" class="td-actions">
                                    <div class="td-actions-wrap">
                                        <a class="btn-sm admin-ajax-nav" href="?tab=gallery&edit=<?= e($g['id']) ?>">Edit</a>
                                        <?php action_btn('delete_gallery', $g['id'], 'Delete', 'btn-sm danger'); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            <?php endif; ?>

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
            <div class="shop-bar" style="margin-bottom:22px;flex-wrap:wrap;gap:12px">
                <div class="cat-pills">
                    <a class="pill <?= $etype === 'all' ? 'active' : '' ?>" href="?tab=enquiries&etype=all">All (<?= count($allEnq) ?>)</a>
                    <a class="pill <?= $etype === 'product' ? 'active' : '' ?>" href="?tab=enquiries&etype=product">Product Enquiries (<?= count($productEnq) ?>)</a>
                    <a class="pill <?= $etype === 'normal' ? 'active' : '' ?>" href="?tab=enquiries&etype=normal">Normal Enquiries (<?= count($normalEnq) ?>)</a>
                </div>
                <div class="shop-controls" style="flex-wrap:wrap">
                    <input type="search" class="admin-table-filter" data-target=".enq-card" maxlength="80" placeholder="Filter by name, email, product, ref..." style="width:220px;margin:0;padding:8px 12px;border-radius:999px">
                    <a class="btn-sm" href="?tab=enquiries&export=csv" download>Export CSV ↓</a>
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

        <?php elseif ($tab === 'settings'):
            $brevoCfg = BrevoMailer::settings($d);
            $brevoReady = BrevoMailer::isConfigured($d);
            $hasStoredBrevoKey = trim((string)($d['settings']['brevo_api_key'] ?? '')) !== '' || $brevoCfg['api_key'] !== '';
            $maskedKey = $hasStoredBrevoKey ? str_repeat('•', 12) . substr($brevoCfg['api_key'], -4) : '';
            $pendingEmail = (string)($_SESSION['pending_admin_email'] ?? '');
            $senderDomainWarn = $brevoCfg['from_email'] !== '' && preg_match('/@(gmail|yahoo|hotmail|outlook)\./i', $brevoCfg['from_email']);
            ?>
            <div class="admin-panel">
                <small>PUBLIC CONTACT DETAILS</small>
                <h2 style="font-size:22px;margin:4px 0 14px">Business &amp; Contact Settings</h2>
                <form method="post" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="settings">
                    <label>Phone Number
                        <input name="phone" maxlength="30" value="<?= e($d['settings']['phone'] ?? '') ?>" placeholder="+91 8306419365">
                    </label>
                    <label>Public Email
                        <input name="email" type="email" maxlength="160" value="<?= e($d['settings']['email'] ?? '') ?>" placeholder="sales@mamtatarpaulin.com">
                    </label>
                    <label class="full">Business Hours
                        <input name="hours" maxlength="160" value="<?= e($d['settings']['hours'] ?? '') ?>" placeholder="Mon–Sat, 10 AM–7 PM">
                    </label>
                    <label class="full">Address
                        <input name="address" maxlength="300" value="<?= e($d['settings']['address'] ?? '') ?>">
                    </label>
                    <div class="full">
                        <button class="btn">Save Contact Settings</button>
                    </div>
                </form>
            </div>

            <div class="admin-panel">
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:10px">
                    <div>
                        <small>TRANSACTIONAL EMAIL (BREVO API v3)</small>
                        <h2 style="font-size:22px;margin:4px 0 4px">Email Delivery &amp; Anti-Spam Configuration</h2>
                    </div>
                    <span class="badge <?= $brevoReady ? 'pub' : 'new' ?>"><?= $brevoReady ? '● Brevo Active' : 'Not Configured' ?></span>
                </div>
                <p style="color:var(--muted);font-size:14px;margin-bottom:16px">Configure Brevo to deliver instant enquiry/quote notifications, customer confirmation emails, and Admin OTP security codes reliably without spam blocking.</p>
                <?php if ($senderDomainWarn): ?>
                    <div class="admin-alert err" style="font-size:13px">
                        <strong>Deliverability Warning:</strong> Using a free webmail sender (<code>@gmail.com</code> / <code>@yahoo.com</code>) can cause spam filtering or Brevo rejection. Use a verified domain sender (e.g. <code>noreply@yourdomain.com</code>).
                    </div>
                <?php endif; ?>
                <form method="post" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="save_brevo">
                    <label>Brevo API Key <?= $hasStoredBrevoKey ? '(saved: ' . e($maskedKey) . ')' : '' ?>
                        <input type="password" name="brevo_api_key" maxlength="220" autocomplete="off" placeholder="<?= $hasStoredBrevoKey ? 'Leave blank to keep existing API key' : 'xkeysib-...' ?>">
                    </label>
                    <label>Verified Sender Email *
                        <input type="email" name="brevo_from_email" required maxlength="160" value="<?= e($brevoCfg['from_email']) ?>" placeholder="noreply@mamtatarpaulin.com">
                    </label>
                    <label>Sender Display Name
                        <input type="text" name="brevo_from_name" maxlength="100" value="<?= e($brevoCfg['from_name']) ?>" placeholder="SMART Tarpaulin">
                    </label>
                    <label>Admin Lead Notification Email
                        <input type="email" name="admin_notify_email" maxlength="160" value="<?= e($brevoCfg['notify_email']) ?>" placeholder="Defaults to Admin &amp; Public email">
                    </label>
                    <div class="full" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                        <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600">
                            <input style="width:auto;margin:0" type="checkbox" name="brevo_ack_enabled" <?= $brevoCfg['ack_enabled'] ? 'checked' : '' ?>>
                            Send automatic confirmation email to customers on enquiry
                        </label>
                        <button class="btn">Save Brevo Settings</button>
                    </div>
                </form>

                <?php if ($brevoReady): ?>
                    <form method="post" style="margin-top:18px;padding-top:16px;border-top:1px solid var(--border);display:flex;flex-wrap:wrap;gap:10px;align-items:center">
                        <?php token(); ?>
                        <input type="hidden" name="action" value="test_brevo">
                        <input type="email" name="test_to_email" required maxlength="160" value="<?= e($adminUser['email'] ?? '') ?>" placeholder="Recipient email for test" style="max-width:280px;margin:0">
                        <button class="btn outline">Send Test Email →</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="admin-panel">
                <small>ACCOUNT IDENTITY</small>
                <h2 style="font-size:22px;margin:4px 0 8px">Change Admin Login Email</h2>
                <p style="color:var(--muted);font-size:14px;margin-bottom:18px">
                    Current Login ID: <strong style="color:var(--navy)"><?= e($adminUser['email'] ?? '') ?></strong>.
                    <?= $brevoReady ? 'Changing your email sends a 6-digit verification OTP to your new email address.' : 'Verify your current password to update your login email.' ?>
                </p>

                <?php if ($pendingEmail !== ''): ?>
                    <div class="admin-alert" style="margin-bottom:16px">
                        Verification code sent to <strong><?= e($pendingEmail) ?></strong> (valid for 10 minutes).
                    </div>
                    <form method="post" class="admin-form-grid">
                        <?php token(); ?>
                        <input type="hidden" name="action" value="confirm_email_change">
                        <label>New Email Address
                            <input type="email" value="<?= e($pendingEmail) ?>" disabled style="background:var(--surface)">
                        </label>
                        <label>6-Digit Verification OTP *
                            <input class="otp-input" type="text" name="otp" required minlength="6" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="000000">
                        </label>
                        <div class="full" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
                            <button class="btn">Verify OTP &amp; Update Email →</button>
                        </div>
                    </form>
                    <form method="post" style="margin-top:10px">
                        <?php token(); ?>
                        <input type="hidden" name="action" value="cancel_email_change">
                        <button class="btn-sm">Cancel Pending Change</button>
                    </form>
                <?php else: ?>
                    <form method="post" class="admin-form-grid">
                        <?php token(); ?>
                        <input type="hidden" name="action" value="request_email_change">
                        <label>New Login Email (Admin ID) *
                            <input type="email" name="new_email" required maxlength="160" autocomplete="email" placeholder="new-admin@mamtatarpaulin.com">
                        </label>
                        <label>Current Password *
                            <div class="pw-field">
                                <input type="password" name="current_password" required maxlength="128" autocomplete="current-password" placeholder="Verify current password">
                                <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                            </div>
                        </label>
                        <div class="full">
                            <button class="btn"><?= $brevoReady ? 'Send Verification OTP →' : 'Update Login Email' ?></button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div class="admin-panel">
                <small>PASSWORD SECURITY</small>
                <h2 style="font-size:22px;margin:4px 0 8px">Change Admin Password</h2>
                <p style="color:var(--muted);font-size:14px;margin-bottom:18px">Choose a strong password between 12 and 128 characters. Updating your password resets any active login lockouts.</p>
                <form method="post" class="admin-form-grid">
                    <?php token(); ?>
                    <input type="hidden" name="action" value="change_password">
                    <label class="full">Current Password *
                        <div class="pw-field">
                            <input type="password" name="current_password" required maxlength="128" autocomplete="current-password" placeholder="Enter current password">
                            <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                        </div>
                    </label>
                    <label>New Password (12–128 chars) *
                        <div class="pw-field">
                            <input type="password" name="new_password" required minlength="12" maxlength="128" autocomplete="new-password" placeholder="Minimum 12 characters">
                            <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                        </div>
                    </label>
                    <label>Confirm New Password *
                        <div class="pw-field">
                            <input type="password" name="confirm_password" required minlength="12" maxlength="128" autocomplete="new-password" placeholder="Repeat new password">
                            <button type="button" class="pw-toggle" aria-label="Show password">Show</button>
                        </div>
                    </label>
                    <div class="full">
                        <button class="btn">Update Admin Password</button>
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
                    <div class="admin-panel-head">
                        <h2 style="font-size:20px;margin:0">Recent Enquiries</h2>
                        <a class="more" href="?tab=enquiries">Manage all →</a>
                    </div>
                    <?php if (empty($d['enquiries'])): ?>
                        <p style="color:var(--muted);margin:0">No enquiries submitted yet.</p>
                    <?php else: ?>
                        <?php foreach (array_slice(array_reverse($d['enquiries']), 0, 5) as $r):
                            $isProd = is_product_enquiry($r);
                            $stClass = $r['status'] === 'New' ? 'new' : ($r['status'] === 'Quoted' ? 'quoted' : 'pub');
                            ?>
                            <div class="recent-enq-row">
                                <div class="recent-enq-meta">
                                    <?php if ($isProd): ?>
                                        <img loading="lazy" decoding="async" width="44" height="34" class="recent-enq-img" src="<?= e(img_opt(enquiry_product_image($r, $d), 'thumb', '../')) ?>" alt="">
                                    <?php endif; ?>
                                    <div class="recent-enq-text">
                                        <strong><?= e($r['product'] ?: 'Normal Enquiry') ?></strong>
                                        <span><?= e($r['name']) ?></span>
                                    </div>
                                </div>
                                <span class="badge <?= $stClass ?>"><?= e($r['status']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2 style="font-size:20px;margin:0">Quick Shortcuts</h2>
                        <a class="more" href="?tab=analytics">Analytics →</a>
                    </div>
                    <div class="shortcut-btns">
                        <a class="btn" href="?tab=products">+ Add Product</a>
                        <a class="btn outline" href="?tab=gallery">+ Add Gallery Item</a>
                        <a class="btn outline" href="?tab=enquiries&export=csv">Export Enquiries CSV</a>
                        <a class="btn outline" href="?tab=settings">Brevo &amp; Security Settings</a>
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

  let queuedProdFiles = [];
  let newPrimaryIdx = -1;

  const formatBytes = (b) => {
    if (!b) return '0 B';
    const k = 1024;
    const s = ['B', 'KB', 'MB'];
    const i = Math.floor(Math.log(b) / Math.log(k));
    return (b / Math.pow(k, i)).toFixed(1) + ' ' + s[i];
  };

  const syncCharCount = (el) => {
    if (!el?.id) return;
    const counter = document.querySelector(`.char-count[data-for="${el.id}"]`);
    if (!counter) return;
    const max = el.getAttribute('maxlength') || '';
    counter.textContent = max ? `${el.value.length} / ${max}` : `${el.value.length}`;
    counter.classList.toggle('near-limit', max && el.value.length >= (+max * 0.9));
  };

  const syncChipCounts = () => {
    const gGrid = document.getElementById('gsmPresetGrid');
    const gCnt = document.getElementById('gsmSelectedCount');
    if (gGrid && gCnt) {
      const n = gGrid.querySelectorAll('input[type="checkbox"]:checked').length;
      gCnt.textContent = `${n} selected`;
    }
    const cGrid = document.getElementById('colorPresetGrid');
    const cCnt = document.getElementById('colorSelectedCount');
    if (cGrid && cCnt) {
      const n = cGrid.querySelectorAll('input[type="checkbox"]:checked').length;
      cCnt.textContent = `${n} selected`;
    }
    document.querySelectorAll('.sel-chip').forEach((chip) => {
      const cb = chip.querySelector('input[type="checkbox"]');
      if (cb) chip.classList.toggle('is-active', cb.checked);
    });
  };

  const syncPrimaryHighlights = () => {
    const existingGrid = document.getElementById('prodExistingGrid');
    const emptyHint = document.getElementById('prodEmptyMediaHint');
    const newPrimaryInput = document.getElementById('prodNewPrimaryIdx');
    if (newPrimaryInput) newPrimaryInput.value = String(newPrimaryIdx);
    if (!existingGrid) return;
    const cards = Array.from(existingGrid.querySelectorAll('.media-card'));
    if (emptyHint) emptyHint.hidden = cards.length > 0;
    cards.forEach((c, idx) => {
      const isPrim = newPrimaryIdx < 0 && idx === 0;
      c.classList.toggle('is-primary', isPrim);
      const idxBadge = c.querySelector('.media-idx-badge');
      if (idxBadge) idxBadge.textContent = `Gallery #${idx + 1}`;
      const pBtn = c.querySelector('.mc-primary');
      if (pBtn) pBtn.textContent = isPrim ? '✓ Primary Banner' : '★ Set as Primary';
    });
  };

  const renderProdNewPreviews = () => {
    const previews = document.getElementById('prodNewPreviews');
    const badge = document.getElementById('prodNewBadge');
    const clearBtn = document.getElementById('prodClearNewBtn');
    const input = document.getElementById('prodPhotosInput');

    if (input) {
      try {
        const dt = new DataTransfer();
        queuedProdFiles.forEach((f) => dt.items.add(f));
        input.files = dt.files;
      } catch {}
    }

    if (badge) {
      if (queuedProdFiles.length) {
        const total = queuedProdFiles.reduce((a, f) => a + f.size, 0);
        badge.textContent = `${queuedProdFiles.length} New (${formatBytes(total)})`;
        badge.style.display = 'inline-flex';
        if (clearBtn) clearBtn.style.display = 'inline-flex';
      } else {
        badge.style.display = 'none';
        if (clearBtn) clearBtn.style.display = 'none';
        newPrimaryIdx = -1;
      }
    }

    if (!previews) return;
    previews.innerHTML = '';
    queuedProdFiles.forEach((file, idx) => {
      const card = document.createElement('div');
      card.className = 'media-card media-card-new' + (newPrimaryIdx === idx ? ' is-primary' : '');
      const img = document.createElement('img');
      img.alt = file.name;
      const badgeEl = document.createElement('span');
      badgeEl.className = 'media-primary-badge';
      badgeEl.textContent = newPrimaryIdx === idx ? 'New Primary' : `New · ${formatBytes(file.size)}`;
      badgeEl.style.display = 'inline-block';
      if (newPrimaryIdx !== idx) badgeEl.style.background = '#075985';

      const actions = document.createElement('div');
      actions.className = 'media-card-actions';

      const pBtn = document.createElement('button');
      pBtn.type = 'button';
      pBtn.className = 'mc-btn';
      pBtn.textContent = '★ Primary';
      pBtn.title = 'Use this new image as Primary Banner';
      pBtn.onclick = () => {
        newPrimaryIdx = (newPrimaryIdx === idx) ? -1 : idx;
        renderProdNewPreviews();
        syncPrimaryHighlights();
      };

      const dBtn = document.createElement('button');
      dBtn.type = 'button';
      dBtn.className = 'mc-btn mc-del';
      dBtn.textContent = '×';
      dBtn.title = 'Remove';
      dBtn.onclick = () => {
        queuedProdFiles.splice(idx, 1);
        if (newPrimaryIdx === idx) newPrimaryIdx = -1;
        else if (newPrimaryIdx > idx) newPrimaryIdx--;
        renderProdNewPreviews();
        syncPrimaryHighlights();
      };

      actions.appendChild(pBtn);
      actions.appendChild(dBtn);
      card.appendChild(img);
      card.appendChild(badgeEl);
      card.appendChild(actions);
      previews.appendChild(card);

      const reader = new FileReader();
      reader.onload = (ev) => { img.src = ev.target.result; };
      reader.readAsDataURL(file);
    });
    syncPrimaryHighlights();
  };

  const addProdFiles = (fileList) => {
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    Array.from(fileList || []).forEach((f) => {
      if (!allowed.includes(f.type) && !/\.(jpe?g|png|webp)$/i.test(f.name)) {
        alert(`"${f.name}" is not a supported image (JPG, PNG, WebP only).`);
        return;
      }
      if (f.size > 5242880) {
        alert(`"${f.name}" exceeds the 5 MB per-image limit.`);
        return;
      }
      if (queuedProdFiles.length >= 12) {
        alert('Maximum 12 new images can be uploaded at once.');
        return;
      }
      if (!queuedProdFiles.some((cur) => cur.name === f.name && cur.size === f.size)) {
        queuedProdFiles.push(f);
      }
    });
    renderProdNewPreviews();
  };

  const initAdminMedia = (resetQueue = true) => {
    if (resetQueue) {
      queuedProdFiles = [];
      newPrimaryIdx = -1;
    }
    document.querySelectorAll('textarea[maxlength]').forEach(syncCharCount);
    syncChipCounts();
    syncPrimaryHighlights();

    const prodDz = document.getElementById('prodDropzone');
    const prodInput = document.getElementById('prodPhotosInput');
    if (prodDz && prodInput && !prodDz.dataset.bound) {
      prodDz.dataset.bound = '1';
      prodDz.addEventListener('click', () => {
        prodInput.value = '';
        prodInput.click();
      });
      prodDz.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          prodInput.value = '';
          prodInput.click();
        }
      });
      ['dragenter', 'dragover', 'dragleave', 'drop'].forEach((ev) => {
        prodDz.addEventListener(ev, (e) => { e.preventDefault(); e.stopPropagation(); });
      });
      ['dragenter', 'dragover'].forEach((ev) => {
        prodDz.addEventListener(ev, () => prodDz.classList.add('is-dragover'));
      });
      ['dragleave', 'drop'].forEach((ev) => {
        prodDz.addEventListener(ev, () => prodDz.classList.remove('is-dragover'));
      });
      prodDz.addEventListener('drop', (e) => addProdFiles(e.dataTransfer?.files));
      prodInput.addEventListener('change', () => addProdFiles(prodInput.files));
    }

    const galDz = document.getElementById('galDropzone');
    const galInput = document.getElementById('galPhotoInput');
    const galImg = document.getElementById('galPreviewImg');
    const galSel = document.getElementById('galImageSelect');
    const galStatus = document.getElementById('galNewStatus');
    const galName = document.getElementById('galNewName');
    const galClear = document.getElementById('galClearBtn');

    const previewGalFile = (file) => {
      if (!file) return;
      if (file.size > 5242880) {
        alert(`"${file.name}" exceeds the 5 MB size limit.`);
        return;
      }
      try {
        const dt = new DataTransfer();
        dt.items.add(file);
        if (galInput) galInput.files = dt.files;
      } catch {}
      if (galName) galName.textContent = `${file.name} (${formatBytes(file.size)})`;
      if (galStatus) galStatus.style.display = 'flex';
      const reader = new FileReader();
      reader.onload = (ev) => { if (galImg) galImg.src = ev.target.result; };
      reader.readAsDataURL(file);
    };

    if (galDz && galInput && !galDz.dataset.bound) {
      galDz.dataset.bound = '1';
      galDz.addEventListener('click', () => { galInput.value = ''; galInput.click(); });
      galDz.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); galInput.value = ''; galInput.click(); }
      });
      ['dragenter', 'dragover', 'dragleave', 'drop'].forEach((ev) => {
        galDz.addEventListener(ev, (e) => { e.preventDefault(); e.stopPropagation(); });
      });
      ['dragenter', 'dragover'].forEach((ev) => galDz.addEventListener(ev, () => galDz.classList.add('is-dragover')));
      ['dragleave', 'drop'].forEach((ev) => galDz.addEventListener(ev, () => galDz.classList.remove('is-dragover')));
      galDz.addEventListener('drop', (e) => {
        if (e.dataTransfer?.files?.[0]) previewGalFile(e.dataTransfer.files[0]);
      });
      galInput.addEventListener('change', () => {
        if (galInput.files?.[0]) previewGalFile(galInput.files[0]);
      });
      galSel?.addEventListener('change', () => {
        const opt = galSel.selectedOptions[0];
        if (opt?.dataset.preview && galImg && (!galInput.files || !galInput.files.length)) {
          galImg.src = opt.dataset.preview;
        }
      });
      galClear?.addEventListener('click', () => {
        galInput.value = '';
        if (galStatus) galStatus.style.display = 'none';
        const opt = galSel?.selectedOptions[0];
        if (opt?.dataset.preview && galImg) galImg.src = opt.dataset.preview;
      });
    }
  };

  document.addEventListener('input', (e) => {
    if (e.target?.matches?.('textarea[maxlength]')) syncCharCount(e.target);
    const inp = e.target.closest('.admin-table-filter');
    if (!inp) return;
    const q = inp.value.trim().toLowerCase();
    const sel = inp.dataset.target;
    if (!sel) return;
    document.querySelectorAll(sel).forEach((row) => {
      const txt = row.textContent.toLowerCase();
      row.hidden = q !== '' && !txt.includes(q);
    });
  });

  document.addEventListener('change', (e) => {
    if (e.target.closest('.sel-chip')) syncChipCounts();
  });

  document.addEventListener('click', async (e) => {
    const rmChip = e.target.closest('.chip-rm');
    if (rmChip) {
      e.preventDefault();
      e.stopPropagation();
      rmChip.closest('.sel-chip')?.remove();
      syncChipCounts();
      return;
    }

    const addGsmBtn = e.target.closest('#btnAddGsmChip');
    if (addGsmBtn) {
      const inp = document.getElementById('customGsmInput');
      const grid = document.getElementById('gsmPresetGrid');
      const val = (inp?.value || '').trim().slice(0, 50);
      if (!val || !grid) return;
      const existing = Array.from(grid.querySelectorAll('input[type="checkbox"]')).find((c) => c.value.toLowerCase() === val.toLowerCase());
      if (existing) {
        existing.checked = true;
      } else {
        const lbl = document.createElement('label');
        lbl.className = 'sel-chip is-active is-custom';
        lbl.innerHTML = `<input type="checkbox" name="gsm_options_arr[]" checked><span></span><button type="button" class="chip-rm" title="Remove">×</button>`;
        lbl.querySelector('input').value = val;
        lbl.querySelector('span').textContent = val;
        grid.appendChild(lbl);
      }
      inp.value = '';
      syncChipCounts();
      return;
    }

    const addColorBtn = e.target.closest('#btnAddColorChip');
    if (addColorBtn) {
      const nameInp = document.getElementById('customColorName');
      const hexInp = document.getElementById('customColorHex');
      const grid = document.getElementById('colorPresetGrid');
      const cname = (nameInp?.value || '').trim().replace(/[:,]/g, ' ').slice(0, 40);
      const hex = (hexInp?.value || '#0f5cc0').trim();
      if (!cname || !grid) {
        nameInp?.focus();
        return;
      }
      const existing = Array.from(grid.querySelectorAll('input[type="checkbox"]')).find((c) => c.value.split(':')[0].toLowerCase() === cname.toLowerCase());
      if (existing) {
        existing.checked = true;
      } else {
        const lbl = document.createElement('label');
        lbl.className = 'sel-chip color-chip is-active is-custom';
        lbl.innerHTML = `<input type="checkbox" name="custom_color_items[]" checked><i class="swatch-dot"></i><span></span><button type="button" class="chip-rm" title="Remove color">×</button>`;
        lbl.querySelector('input').value = `${cname}:${hex}`;
        lbl.querySelector('.swatch-dot').style.background = hex;
        lbl.querySelector('span').textContent = cname;
        grid.appendChild(lbl);
      }
      nameInp.value = '';
      syncChipCounts();
      return;
    }

    const clearNew = e.target.closest('#prodClearNewBtn');
    if (clearNew) {
      queuedProdFiles = [];
      newPrimaryIdx = -1;
      renderProdNewPreviews();
      return;
    }

    const prodTile = e.target.closest('#prodAssetGrid .asset-tile');
    if (prodTile) {
      const grid = document.getElementById('prodExistingGrid');
      const val = prodTile.dataset.file;
      const thumb = prodTile.dataset.thumb;
      if (!grid || !val) return;
      if (grid.querySelector(`.media-card[data-path="${CSS.escape(val)}"]`)) {
        return;
      }
      const card = document.createElement('div');
      card.className = 'media-card';
      card.dataset.path = val;
      card.innerHTML = `<input type="hidden" name="existing_images[]" value=""><div class="media-card-top"><span class="media-primary-badge">★ Primary</span><span class="media-idx-badge">Gallery</span><button type="button" class="mc-top-del" title="Remove image">×</button></div><div class="media-card-img"><img alt=""></div><div class="media-card-actions"><button type="button" class="mc-btn mc-primary" title="Set as Primary Banner">★ Set as Primary</button><div class="mc-move-pair"><button type="button" class="mc-btn mc-left" title="Move Left">‹</button><button type="button" class="mc-btn mc-right" title="Move Right">›</button></div></div>`;
      card.querySelector('input').value = val;
      card.querySelector('img').src = thumb;
      card.querySelector('img').alt = val;
      grid.appendChild(card);
      syncPrimaryHighlights();
      return;
    }

    const galTile = e.target.closest('#galAssetGrid .asset-tile');
    if (galTile) {
      const imgInput = document.getElementById('galImageInput');
      const galImg = document.getElementById('galPreviewImg');
      const galLabel = document.getElementById('galSelectedLabel');
      const fileInp = document.getElementById('galPhotoInput');
      const galStatus = document.getElementById('galNewStatus');
      if (fileInp) fileInp.value = '';
      if (galStatus) galStatus.style.display = 'none';
      if (imgInput) imgInput.value = galTile.dataset.file || '';
      if (galImg && galTile.dataset.preview) galImg.src = galTile.dataset.preview;
      if (galLabel) galLabel.textContent = galTile.dataset.file || '';
      document.querySelectorAll('#galAssetGrid .asset-tile').forEach((t) => t.classList.remove('is-selected'));
      galTile.classList.add('is-selected');
      return;
    }

    const mediaBtn = e.target.closest('#prodExistingGrid .mc-btn, #prodExistingGrid .mc-top-del');
    if (mediaBtn) {
      const card = mediaBtn.closest('.media-card');
      const grid = document.getElementById('prodExistingGrid');
      if (!card || !grid) return;
      if (mediaBtn.classList.contains('mc-primary')) {
        newPrimaryIdx = -1;
        grid.insertBefore(card, grid.firstElementChild);
        renderProdNewPreviews();
      } else if (mediaBtn.classList.contains('mc-left') && card.previousElementSibling) {
        grid.insertBefore(card, card.previousElementSibling);
      } else if (mediaBtn.classList.contains('mc-right') && card.nextElementSibling) {
        grid.insertBefore(card.nextElementSibling, card);
      } else if (mediaBtn.classList.contains('mc-top-del')) {
        card.remove();
      }
      syncPrimaryHighlights();
      return;
    }

    const ajaxNav = e.target.closest('a.admin-ajax-nav');
    if (ajaxNav && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
      e.preventDefault();
      try {
        const res = await fetch(ajaxNav.href, { headers: { 'X-Requested-With': 'fetch' } });
        if (!res.ok) { window.location.href = ajaxNav.href; return; }
        const html = await res.text();
        if (res.redirected && res.url.includes('login.php')) {
          window.location.href = res.url;
          return;
        }
        swapFromHtml(html, ajaxNav.href);
        const targetCard = document.getElementById('productFormCard') || document.getElementById('galleryFormCard') || mainEl;
        targetCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch {
        window.location.href = ajaxNav.href;
      }
      return;
    }

    const pwToggle = e.target.closest('.pw-toggle');
    if (pwToggle) {
      const inp = pwToggle.previousElementSibling;
      if (inp) {
        const isPw = inp.type === 'password';
        inp.type = isPw ? 'text' : 'password';
        pwToggle.textContent = isPw ? 'Hide' : 'Show';
      }
      return;
    }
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
    initAdminMedia(true);
  };

  initAdminMedia(true);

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
    const fd = new FormData(form);
    if (form.id === 'productForm' && queuedProdFiles.length > 0) {
      fd.delete('photos[]');
      queuedProdFiles.forEach((f) => fd.append('photos[]', f));
    }
    try {
      const res = await fetch(window.location.href, {
        method: 'POST',
        body: fd,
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
