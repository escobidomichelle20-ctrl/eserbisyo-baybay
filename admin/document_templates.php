<?php
session_start();
require '../database/db.php';
require_once '../database/document_template_helpers.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$allowed_merge_fields = [
    'resident_name',
    'resident_id',
    'purok',
    'date',
    'purpose',
    'document_type',
    'request_ref',
];
$form_template = [
    'id' => 0,
    'document_type' => '',
    'heading' => '',
    'body_text' => '',
    'version' => 1,
];
$form_error = '';
$branding_error = '';
$branding_submitted = false;
$display_officials = [];
$branding_logo_path = 'assets/img/barangay-baybay-seal.png';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_branding') {
    $branding_submitted = true;
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    $official_names = $_POST['official_name'] ?? null;
    $official_roles = $_POST['official_role'] ?? null;
    $branding_officials = [];
    $branding_rows_valid = false;
    $clear_logo = (string) ($_POST['clear_logo'] ?? '') === '1';
    $logo_file = $_FILES['barangay_logo'] ?? null;
    $has_logo_upload = is_array($logo_file)
        && (int) ($logo_file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $new_logo_path = null;
    $new_logo_absolute_path = null;

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    ) {
        $branding_error = 'Your session expired. Refresh the page and try again.';
    } elseif (
        !is_array($official_names)
        || !is_array($official_roles)
        || count($official_names) !== count($official_roles)
        || count($official_names) > 20
    ) {
        $branding_error = 'Provide up to 20 valid barangay officials.';
    } else {
        $official_names = array_values($official_names);
        $official_roles = array_values($official_roles);
        $branding_rows_valid = true;
        foreach ($official_names as $index => $official_name) {
            $official_role = $official_roles[$index] ?? null;
            if (!is_string($official_name) || !is_string($official_role)) {
                $branding_error = 'Each official must have a valid name and position.';
                break;
            }
            $name = trim($official_name);
            $role = trim($official_role);
            if ($name === '' && $role === '') {
                continue;
            }
            $branding_officials[] = ['name' => $name, 'role' => $role];
            if (
                $name === ''
                || strlen($name) > 150
                || $role === ''
                || strlen($role) > 100
            ) {
                $branding_error = 'Each official needs a name (up to 150 characters) and position (up to 100 characters).';
                break;
            }
        }
        if ($branding_error === '' && !$branding_officials) {
            $branding_error = 'Enter at least one barangay official.';
        }
    }

    if ($branding_error === '' && $clear_logo && $has_logo_upload) {
        $branding_error = 'Choose either a new logo or the original seal, not both.';
    }

    if ($branding_error === '' && $has_logo_upload) {
        $upload_error = (int) ($logo_file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($upload_error !== UPLOAD_ERR_OK) {
            $branding_error = $upload_error === UPLOAD_ERR_INI_SIZE
                || $upload_error === UPLOAD_ERR_FORM_SIZE
                ? 'The logo file is too large. Choose an image no larger than 5 MB.'
                : 'The logo upload failed. Choose an image and try again.';
        } else {
            $temporary_path = (string) ($logo_file['tmp_name'] ?? '');
            $file_size = (int) ($logo_file['size'] ?? 0);
            $allowed_image_types = [
                'image/png' => ['extension' => 'png', 'image_type' => IMAGETYPE_PNG],
                'image/jpeg' => ['extension' => 'jpg', 'image_type' => IMAGETYPE_JPEG],
                'image/webp' => ['extension' => 'webp', 'image_type' => IMAGETYPE_WEBP],
            ];
            $file_info = $temporary_path !== '' && is_file($temporary_path)
                ? new finfo(FILEINFO_MIME_TYPE)
                : null;
            $mime_type = $file_info ? $file_info->file($temporary_path) : false;
            $image_info = $mime_type && isset($allowed_image_types[$mime_type])
                ? getimagesize($temporary_path)
                : false;

            if (
                $file_size < 1
                || $file_size > 5 * 1024 * 1024
                || !is_uploaded_file($temporary_path)
                || !isset($allowed_image_types[$mime_type])
                || $image_info === false
                || $image_info[2] !== $allowed_image_types[$mime_type]['image_type']
                || $image_info[0] > 6000
                || $image_info[1] > 6000
                || $image_info[0] * $image_info[1] > 24000000
            ) {
                $branding_error = 'Choose a valid PNG, JPEG, or WebP logo up to 5 MB and 24 megapixels.';
            } else {
                $logo_directory = dirname(__DIR__) . '/assets/uploads/document_templates';
                if (
                    !is_dir($logo_directory)
                    && !mkdir($logo_directory, 0750, true)
                    && !is_dir($logo_directory)
                ) {
                    $branding_error = 'The logo upload directory could not be created.';
                } else {
                    $logo_filename = 'barangay-logo-' . bin2hex(random_bytes(16))
                        . '.' . $allowed_image_types[$mime_type]['extension'];
                    $new_logo_absolute_path = $logo_directory . '/' . $logo_filename;
                    if (!move_uploaded_file($temporary_path, $new_logo_absolute_path)) {
                        $branding_error = 'The logo file could not be saved. Please try again.';
                        $new_logo_absolute_path = null;
                    } else {
                        $new_logo_path = 'assets/uploads/document_templates/' . $logo_filename;
                    }
                }
            }
        }
    }

    if ($branding_error === '') {
        $transaction_started = false;
        try {
            $conn->begin_transaction();
            $transaction_started = true;

            if ($has_logo_upload || $clear_logo) {
                $logo_path_to_save = $clear_logo ? null : $new_logo_path;
                $save_logo = $conn->prepare(
                    'UPDATE document_template_branding
                     SET barangay_logo_path = ?
                     WHERE id = 1'
                );
                $save_logo->bind_param('s', $logo_path_to_save);
                $save_logo->execute();
                if ($save_logo->affected_rows === 0) {
                    $settings = $conn->query(
                        'SELECT id FROM document_template_branding WHERE id = 1'
                    );
                    if (!$settings->fetch_assoc()) {
                        throw new RuntimeException('The document letterhead settings have not been initialized.');
                    }
                }
            }

            $conn->query('DELETE FROM document_template_officials');
            $save_official = $conn->prepare(
                'INSERT INTO document_template_officials
                    (official_name, role_title, sort_order, is_active)
                 VALUES (?, ?, ?, 1)'
            );
            foreach ($branding_officials as $index => $official) {
                $official_name = $official['name'];
                $official_role = $official['role'];
                $sort_order = $index + 1;
                $save_official->bind_param('ssi', $official_name, $official_role, $sort_order);
                $save_official->execute();
            }

            $conn->commit();
            $transaction_started = false;
            header('Location: document_templates.php?branding_saved=1');
            exit();
        } catch (Throwable $error) {
            if ($transaction_started) {
                $conn->rollback();
            }
            if (
                $new_logo_absolute_path !== null
                && is_file($new_logo_absolute_path)
                && !unlink($new_logo_absolute_path)
            ) {
                error_log('Unable to remove an uncommitted document template logo upload.');
            }
            error_log('Unable to save document letterhead settings: ' . $error->getMessage());
            $branding_error = 'Letterhead settings could not be saved. Please try again.';
        }
    }

    if ($branding_submitted && $branding_error !== '' && $branding_rows_valid) {
        $display_officials = $branding_officials;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_template') {
    $template_id_input = (string) ($_POST['template_id'] ?? '0');
    $template_id = filter_var($template_id_input, FILTER_VALIDATE_INT);
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    $form_template = [
        'id' => $template_id && $template_id > 0 ? $template_id : 0,
        'document_type' => trim((string) ($_POST['document_type'] ?? '')),
        'heading' => trim((string) ($_POST['heading'] ?? '')),
        'body_text' => trim((string) ($_POST['body_text'] ?? '')),
        'version' => 1,
    ];

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    ) {
        $form_error = 'Your session expired. Refresh the page and try again.';
    } elseif ($template_id === false || $template_id < 0) {
        $form_error = 'Select a valid template to save.';
    } elseif (
        $form_template['document_type'] === ''
        || strlen($form_template['document_type']) > 100
        || $form_template['heading'] === ''
        || strlen($form_template['heading']) > 150
        || $form_template['body_text'] === ''
        || strlen($form_template['body_text']) > 12000
    ) {
        $form_error = 'Enter a document type, heading, and body. The body must be no more than 12,000 bytes.';
    } else {
        preg_match_all('/\{\{\s*([^{}]+?)\s*\}\}/', $form_template['body_text'], $matches);
        $unknown_fields = array_diff(array_unique(array_map('trim', $matches[1])), $allowed_merge_fields);
        if ($unknown_fields) {
            $form_error = 'Unsupported merge field(s): ' . implode(', ', $unknown_fields);
        }
    }

    if ($form_error === '') {
        try {
            if ($form_template['id'] > 0) {
                $save = $conn->prepare(
                    'UPDATE document_templates
                     SET document_type = ?, heading = ?, body_text = ?,
                         version = version + 1, is_active = 1
                     WHERE id = ?'
                );
                $save->bind_param(
                    'sssi',
                    $form_template['document_type'],
                    $form_template['heading'],
                    $form_template['body_text'],
                    $form_template['id']
                );
                $save->execute();
                if ($save->affected_rows === 0) {
                    $exists = $conn->prepare('SELECT id FROM document_templates WHERE id = ?');
                    $exists->bind_param('i', $form_template['id']);
                    $exists->execute();
                    if (!$exists->get_result()->fetch_assoc()) {
                        throw new RuntimeException('The template being edited no longer exists.');
                    }
                }
            } else {
                $save = $conn->prepare(
                    'INSERT INTO document_templates (document_type, heading, body_text)
                     VALUES (?, ?, ?)'
                );
                $save->bind_param(
                    'sss',
                    $form_template['document_type'],
                    $form_template['heading'],
                    $form_template['body_text']
                );
                $save->execute();
            }

            header('Location: document_templates.php?saved=1');
            exit();
        } catch (mysqli_sql_exception $error) {
            error_log('Unable to save document template: ' . $error->getMessage());
            $form_error = $error->getCode() === 1062
                ? 'A template for this document type already exists. Edit that template instead.'
                : 'The template could not be saved. Please try again.';
        } catch (Throwable $error) {
            error_log('Unable to save document template: ' . $error->getMessage());
            $form_error = 'The template could not be saved. Please try again.';
        }
    }
}

$templates = [];
$page_error = '';
try {
    $template_result = $conn->query(
        'SELECT id, document_type, heading, body_text, version, updated_at
         FROM document_templates WHERE is_active = 1
         ORDER BY document_type'
    );
    while ($template = $template_result->fetch_assoc()) {
        $templates[] = $template;
    }

    $saved_officials = documentTemplateOfficials($conn);
    $branding_logo_path = documentTemplateLogoPath($conn);
    if (!$branding_submitted || $branding_error === '' || !$branding_rows_valid) {
        $display_officials = $saved_officials;
    }

    if (
        $_SERVER['REQUEST_METHOD'] !== 'POST'
        && isset($_GET['edit'])
    ) {
        $edit_id = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
        if (!$edit_id || $edit_id < 1) {
            $page_error = 'Select a valid template to edit.';
        } else {
            $lookup = $conn->prepare(
                'SELECT id, document_type, heading, body_text, version
                 FROM document_templates WHERE id = ? AND is_active = 1'
            );
            $lookup->bind_param('i', $edit_id);
            $lookup->execute();
            $selected_template = $lookup->get_result()->fetch_assoc();
            if ($selected_template) {
                $form_template = $selected_template;
            } else {
                $page_error = 'That template was not found or is no longer active.';
            }
        }
    }
} catch (Throwable $error) {
    error_log('Unable to load document templates: ' . $error->getMessage());
    $page_error = 'Document templates and letterhead settings could not be loaded. Check that the required database migrations have been applied.';
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$letterhead = documentTemplateLetterhead();
$preview_signatories = documentTemplateSignatories($display_officials);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Document Templates - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f0f9ff; color: #1f2937; font: 15px Arial, sans-serif; }
        header { padding: 18px max(20px, calc((100% - 1180px) / 2)); background: #dcfce7; }
        header h1 { margin: 0 0 5px; font-size: 23px; }
        header p { margin: 0; color: #52605a; }
        main { max-width: 1180px; margin: 24px auto; padding: 0 18px 30px; }
        .top-actions { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        a, button { cursor: pointer; }
        .button-link, button { display: inline-block; border: 1px solid #075985; border-radius: 7px; padding: 10px 14px; background: #0369a1; color: #fff; font-weight: 700; text-decoration: none; }
        .button-link:hover, button:hover { background: #075985; }
        .layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, .9fr); gap: 18px; align-items: start; }
        .panel { padding: 20px; border: 1px solid #d5e0da; border-radius: 14px; background: white; box-shadow: 0 2px 8px #0000000a; }
        h2 { margin: 0 0 14px; font-size: 19px; }
        label { display: block; margin: 13px 0 6px; font-weight: 700; }
        input, textarea { width: 100%; padding: 10px 11px; border: 1px solid #b8c5bd; border-radius: 7px; font: inherit; }
        textarea { min-height: 230px; resize: vertical; line-height: 1.5; }
        .help, .muted { color: #64748b; font-size: 13px; line-height: 1.5; }
        .field-list { display: flex; flex-wrap: wrap; gap: 7px; margin: 10px 0 3px; }
        .field-list button { padding: 6px 9px; background: #e0f2fe; color: #0c4a6e; font-size: 12px; }
        .notice { margin: 0 0 14px; padding: 11px 13px; border: 1px solid #86c8a4; border-radius: 7px; background: #effaf3; color: #166534; }
        .notice.error { border-color: #fca5a5; background: #fff1f2; color: #991b1b; }
        .official-list { display: grid; gap: 9px; margin: 12px 0; }
        .official-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: 8px; align-items: end; padding: 10px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
        .official-row label { margin: 0; font-size: 12px; }
        .official-row input { margin-top: 5px; }
        .official-row .remove-official, .secondary-button { padding: 8px 10px; background: #475569; font-size: 12px; }
        .logo-preview { display: flex; align-items: center; gap: 12px; margin: 10px 0; }
        .logo-preview img { width: 68px; height: 68px; object-fit: contain; }
        .checkbox-label { display: flex; align-items: center; gap: 8px; font-weight: 400; }
        .checkbox-label input { width: auto; }
        .template-table { width: 100%; border-collapse: collapse; }
        .template-table th, .template-table td { padding: 10px 8px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        .template-table th { font-size: 12px; text-transform: uppercase; color: #64748b; }
        .template-table td { font-size: 14px; }
        .template-table a { color: #0369a1; font-weight: 700; }
        .preview-letterhead { position: relative; min-height: 92px; padding: 15px 58px 12px; border-bottom: 1px solid #94a3b8; text-align: center; font-family: Georgia, serif; }
        .preview-seal { position: absolute; top: 50%; left: 0; width: 46px; height: 46px; transform: translateY(-50%); object-fit: contain; }
        .preview-seal-right { right: 0; left: auto; }
        .preview-letterhead p { margin: 3px 0; }
        .preview-letterhead .municipality { font-size: 12px; }
        .preview-letterhead .barangay { font-weight: 700; letter-spacing: 1px; }
        .preview-document-layout { display: grid; grid-template-columns: minmax(92px, .7fr) minmax(0, 2fr); gap: 12px; margin-top: 12px; }
        .preview-officials { padding-right: 9px; border-right: 1px solid #334155; font: 7px Arial, sans-serif; text-align: center; }
        .preview-official { margin-bottom: 6px; line-height: 1.2; }
        .preview-official strong, .preview-official span { display: block; }
        .preview-officials-seal { width: 42px; height: 42px; margin-top: 12px; object-fit: contain; filter: grayscale(1); }
        .preview-main { min-width: 0; }
        .preview-title { margin: 0 0 14px; padding: 7px; background: #e7cd60; text-align: center; font: bold 13px Georgia, serif; }
        .preview-body { min-height: 180px; white-space: pre-wrap; line-height: 1.55; font: 12px Georgia, serif; }
        .preview-signatories { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 22px; text-align: center; font-size: 9px; }
        .preview-signatories strong, .preview-signatories span { display: block; margin-top: 3px; }
        .preview-signatory-line { border-top: 1px solid #334155; }
        .preview-footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #cbd5e1; color: #64748b; font-size: 10px; }
        .save-row { display: flex; align-items: center; gap: 10px; margin-top: 16px; }
        @media (max-width: 780px) {
            .layout { grid-template-columns: 1fr; }
            .official-row { grid-template-columns: 1fr; }
            .official-row .remove-official { justify-self: start; }
            .template-table th:nth-child(3), .template-table td:nth-child(3) { display: none; }
        }
    </style>
</head>
<body>
    <header>
        <h1>Document Templates</h1>
        <p>Manage printable document wording, certificate letterhead branding, and barangay officials.</p>
    </header>
    <main>
        <div class="top-actions">
            <a class="button-link" href="admin_dashboard.php">Back to dashboard</a>
            <a class="button-link" href="document_templates.php">New template</a>
        </div>

        <?php if (isset($_GET['saved'])): ?>
            <p class="notice" role="status">Document template saved. Printed drafts will use the latest version.</p>
        <?php endif; ?>
        <?php if (isset($_GET['branding_saved'])): ?>
            <p class="notice" role="status">Letterhead, logo, and barangay officials saved. New printed drafts will use these settings.</p>
        <?php endif; ?>
        <?php if ($page_error !== ''): ?>
            <p class="notice error" role="alert"><?php echo $escape($page_error); ?></p>
        <?php endif; ?>
        <?php if ($branding_error !== ''): ?>
            <p class="notice error" role="alert"><?php echo $escape($branding_error); ?></p>
        <?php endif; ?>
        <?php if ($form_error !== ''): ?>
            <p class="notice error" role="alert"><?php echo $escape($form_error); ?></p>
        <?php endif; ?>

        <section class="panel" style="margin-bottom:18px;">
            <h2>Saved templates</h2>
            <?php if (!$templates): ?>
                <p class="muted">No templates have been saved yet.</p>
            <?php else: ?>
                <table class="template-table">
                    <thead><tr><th>Document type</th><th>Version</th><th>Updated</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($templates as $template): ?>
                            <tr>
                                <td><?php echo $escape($template['document_type']); ?></td>
                                <td><?php echo (int) $template['version']; ?></td>
                                <td><?php echo $escape(date('M j, Y', strtotime($template['updated_at']))); ?></td>
                                <td><a href="document_templates.php?edit=<?php echo (int) $template['id']; ?>">Edit</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <div class="layout">
            <div>
                <section class="panel">
                    <h2>Letterhead and Barangay Officials</h2>
                    <p class="help">These settings apply to document previews and new printed drafts. Changing this logo does not change the website or login logo.</p>
                    <form method="post" action="document_templates.php" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="save_branding">
                        <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                        <h3>Barangay officials</h3>
                        <p class="help">Add, remove, or edit the names and positions shown on document drafts. Maximum 20 officials.</p>
                        <div class="official-list" id="official-list">
                            <?php foreach ($display_officials as $official): ?>
                                <div class="official-row">
                                    <label>Name
                                        <input name="official_name[]" maxlength="150" required value="<?php echo $escape($official['name']); ?>">
                                    </label>
                                    <label>Position or committee
                                        <input name="official_role[]" maxlength="100" required value="<?php echo $escape($official['role']); ?>">
                                    </label>
                                    <button class="remove-official" type="button" aria-label="Remove official">Remove</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="secondary-button" id="add-official" type="button">Add official</button>

                        <label for="barangay-logo">Barangay letterhead logo</label>
                        <input id="barangay-logo" name="barangay_logo" type="file" accept="image/png,image/jpeg,image/webp">
                        <p class="help">PNG, JPEG, or WebP; maximum 5 MB and 24 megapixels.</p>
                        <div class="logo-preview">
                            <img src="../<?php echo $escape($branding_logo_path); ?>" alt="Current barangay letterhead logo">
                            <span class="muted">Current document logo. The municipal seal remains unchanged.</span>
                        </div>
                        <label class="checkbox-label">
                            <input type="checkbox" name="clear_logo" value="1">
                            Restore the original Barangay Baybay seal
                        </label>
                        <div class="save-row">
                            <button type="submit">Save letterhead settings</button>
                        </div>
                    </form>
                    <template id="official-row-template">
                        <div class="official-row">
                            <label>Name
                                <input name="official_name[]" maxlength="150" required>
                            </label>
                            <label>Position or committee
                                <input name="official_role[]" maxlength="100" required>
                            </label>
                            <button class="remove-official" type="button" aria-label="Remove official">Remove</button>
                        </div>
                    </template>
                </section>

            <section class="panel" style="margin-top:18px;">
                <h2><?php echo $form_template['id'] ? 'Edit template' : 'Add a template'; ?></h2>
                <?php if ($form_template['id']): ?>
                    <p class="muted">Editing version <?php echo (int) $form_template['version']; ?>. Saving creates the next version.</p>
                <?php endif; ?>
                <form method="post" action="document_templates.php">
                    <input type="hidden" name="action" value="save_template">
                    <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                    <input type="hidden" name="template_id" value="<?php echo (int) $form_template['id']; ?>">
                    <label for="document-type">Document type</label>
                    <input id="document-type" name="document_type" maxlength="100" required value="<?php echo $escape($form_template['document_type']); ?>" placeholder="e.g. Barangay Clearance">
                    <label for="template-heading">Certificate heading</label>
                    <input id="template-heading" name="heading" maxlength="150" required value="<?php echo $escape($form_template['heading']); ?>" placeholder="e.g. BARANGAY CLEARANCE">
                    <label for="template-body">Document wording</label>
                    <p class="help">Plain text only. Merge fields are replaced for each request and all content is safely escaped when printed.</p>
                    <div class="field-list" aria-label="Insert merge field">
                        <?php foreach ($allowed_merge_fields as $field): ?>
                            <button type="button" data-merge-field="{{<?php echo $escape($field); ?>}}">{{<?php echo $escape($field); ?>}}</button>
                        <?php endforeach; ?>
                    </div>
                    <textarea id="template-body" name="body_text" maxlength="12000" required><?php echo $escape($form_template['body_text']); ?></textarea>
                    <div class="save-row">
                        <button type="submit">Save template</button>
                        <span class="muted">Templates match requests by document type.</span>
                    </div>
                </form>
            </section>
            </div>

            <div>
                <section class="panel" aria-live="polite">
                    <h2>Document preview</h2>
                    <div class="preview-letterhead">
                        <img class="preview-seal" src="../<?php echo $escape($branding_logo_path); ?>" alt="Barangay Baybay letterhead logo">
                        <img class="preview-seal preview-seal-right" src="../assets/img/burgos-seal.png" alt="Burgos municipal seal">
                        <p><?php echo $escape($letterhead['republic']); ?></p>
                        <p class="municipality"><?php echo $escape($letterhead['municipality']); ?></p>
                        <p class="barangay"><?php echo $escape($letterhead['barangay']); ?></p>
                        <p><?php echo $escape($letterhead['office']); ?></p>
                    </div>
                    <div class="preview-document-layout">
                        <aside class="preview-officials" aria-label="Barangay officials">
                            <?php foreach ($display_officials as $official): ?>
                                <div class="preview-official">
                                    <strong><?php echo $escape($official['name']); ?></strong>
                                    <span><?php echo $escape($official['role']); ?></span>
                                </div>
                            <?php endforeach; ?>
                            <img class="preview-officials-seal" src="../<?php echo $escape($branding_logo_path); ?>" alt="">
                        </aside>
                        <div class="preview-main">
                            <h3 id="preview-title" class="preview-title"><?php echo $escape($form_template['heading'] ?: 'DOCUMENT HEADING'); ?></h3>
                            <div id="preview-body" class="preview-body"><?php echo $escape($form_template['body_text']); ?></div>
                            <div class="preview-signatories" aria-label="Certificate signatories">
                                <div>
                                    <div class="preview-signatory-line"></div>
                                    <strong><?php echo $escape($preview_signatories['chair']['name'] ?? 'Authorized official'); ?></strong>
                                    <span><?php echo $escape($preview_signatories['chair']['role'] ?? 'Punong Barangay'); ?></span>
                                </div>
                                <div>
                                    <div class="preview-signatory-line"></div>
                                    <strong><?php echo $escape($preview_signatories['secretary']['name'] ?? 'Authorized official'); ?></strong>
                                    <span><?php echo $escape($preview_signatories['secretary']['role'] ?? 'Barangay Secretary'); ?></span>
                                </div>
                            </div>
                            <p class="preview-footer">Preview values are examples. Resident details and the issue date are merged into each printed draft.</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </main>
    <script>
        const bodyInput = document.getElementById('template-body');
        const headingInput = document.getElementById('template-heading');
        const previewTitle = document.getElementById('preview-title');
        const previewBody = document.getElementById('preview-body');
        const sampleValues = {
            resident_name: 'Juan Dela Cruz',
            resident_id: 'RES-000123',
            purok: 'Purok 1',
            date: new Date().toLocaleDateString(),
            purpose: 'Employment requirement',
            document_type: 'Barangay Clearance',
            request_ref: 'REQ-123'
        };

        function updateTemplatePreview() {
            previewTitle.textContent = headingInput.value || 'DOCUMENT HEADING';
            previewBody.textContent = bodyInput.value.replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (field, name) => (
                Object.prototype.hasOwnProperty.call(sampleValues, name) ? sampleValues[name] : field
            ));
        }

        document.querySelectorAll('[data-merge-field]').forEach((button) => {
            button.addEventListener('click', () => {
                const start = bodyInput.selectionStart;
                const end = bodyInput.selectionEnd;
                const value = button.dataset.mergeField;
                bodyInput.setRangeText(value, start, end, 'end');
                bodyInput.focus();
                updateTemplatePreview();
            });
        });
        bodyInput.addEventListener('input', updateTemplatePreview);
        headingInput.addEventListener('input', updateTemplatePreview);
        updateTemplatePreview();
    </script>
    <script>
        const officialList = document.getElementById('official-list');
        const officialTemplate = document.getElementById('official-row-template');
        document.getElementById('add-official').addEventListener('click', () => {
            if (officialList.children.length >= 20) {
                return;
            }
            officialList.appendChild(officialTemplate.content.cloneNode(true));
        });
        officialList.addEventListener('click', (event) => {
            const removeButton = event.target.closest('.remove-official');
            if (removeButton) {
                removeButton.closest('.official-row').remove();
            }
        });
    </script>
</body>
</html>
