<?php
session_start();
require '../database/db.php';
require_once '../database/document_template_helpers.php';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'resident'], true)) {
    header('Location: ../public/index.php');
    exit();
}

$is_resident = $_SESSION['role'] === 'resident';
$resident_id = (string) ($_SESSION['resident_id'] ?? '');
$requests = [];
$saved_templates = [];
$officials = [];
$barangay_logo_path = 'assets/img/barangay-baybay-seal.png';
$load_error = '';
$request_id = filter_var($_GET['request_id'] ?? null, FILTER_VALIDATE_INT);

try {
    if (isset($_GET['request_id'])) {
        if (!$request_id || $request_id < 1) {
            http_response_code(400);
            $load_error = 'A valid request reference is required.';
        } elseif ($is_resident) {
            $pending_requests = $conn->prepare(
                "SELECT id, resident_name, resident_id, purok, document_type, copies,
                        purpose, status, request_date
                 FROM document_requests
                 WHERE id = ? AND resident_id = ? AND status IN ('Ready', 'Released')"
            );
            $pending_requests->bind_param('is', $request_id, $resident_id);
        } else {
            $pending_requests = $conn->prepare(
                'SELECT id, resident_name, resident_id, purok, document_type, copies,
                        purpose, status, request_date
                 FROM document_requests WHERE id = ?'
            );
            $pending_requests->bind_param('i', $request_id);
        }
    } elseif ($is_resident) {
        http_response_code(400);
        $load_error = 'Select one of your ready document requests to print.';
    } else {
        $pending_requests = $conn->prepare(
            "SELECT id, resident_name, resident_id, purok, document_type, copies,
                    purpose, status, request_date
             FROM document_requests
             WHERE status IN ('New', 'Processing', 'Pending', 'In Review')
             ORDER BY request_date ASC, id ASC"
        );
    }

    if ($load_error === '') {
        $pending_requests->execute();
        $result = $pending_requests->get_result();
        while ($request = $result->fetch_assoc()) {
            $requests[] = $request;
        }
        $template_result = $conn->query(
            'SELECT document_type, heading, body_text
             FROM document_templates WHERE is_active = 1'
        );
        while ($saved_template = $template_result->fetch_assoc()) {
            $saved_templates[$saved_template['document_type']] = $saved_template;
        }
        $officials = documentTemplateOfficials($conn);
        $barangay_logo_path = documentTemplateLogoPath($conn);
        if (isset($_GET['request_id']) && !$requests) {
            http_response_code(404);
            $load_error = 'The requested document record could not be found.';
        }
    }
} catch (Throwable $error) {
    error_log('Unable to load pending document requests for printing: ' . $error->getMessage());
    http_response_code(500);
    $load_error = 'Pending document requests could not be loaded. Please return to the dashboard and try again.';
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$signatories = documentTemplateSignatories($officials);

$document_templates = [
    'Barangay Clearance' => [
        'heading' => 'BARANGAY CLEARANCE',
        'body' => static function (array $request) use ($escape): string {
            return '<p>TO WHOM IT MAY CONCERN:</p>'
                . '<p>This is a draft certification for <strong>' . $escape($request['resident_name'])
                . '</strong>, a resident of ' . $escape($request['purok'])
                . ', Barangay Baybay, Burgos, Surigao del Norte, subject to verification of identity, residency, and applicable barangay records.</p>'
                . '<p>The requested purpose is: <strong>' . $escape($request['purpose']) . '</strong>.</p>'
                . '<p>This draft does not certify that the applicant has no pending case or obligation. Such statements must only be included after the appropriate records have been checked and the authorized official has approved the final wording.</p>'
                . '<p>Issued upon request, subject to completion of review and approval.</p>';
        },
    ],
    'Certificate of Residency' => [
        'heading' => 'CERTIFICATE OF RESIDENCY',
        'body' => static function (array $request) use ($escape): string {
            return '<p>TO WHOM IT MAY CONCERN:</p>'
                . '<p>This is a draft certification that <strong>' . $escape($request['resident_name'])
                . '</strong> is recorded as residing in ' . $escape($request['purok'])
                . ', Barangay Baybay, Burgos, Surigao del Norte. The residency information must be verified against barangay records before this certificate is signed.</p>'
                . '<p>Requested purpose: <strong>' . $escape($request['purpose']) . '</strong>.</p>'
                . '<p>Issued upon request, subject to verification and approval by the authorized barangay official.</p>';
        },
    ],
    'Certificate of Indigency' => [
        'heading' => 'CERTIFICATE OF INDIGENCY',
        'body' => static function (array $request) use ($escape): string {
            return '<p>TO WHOM IT MAY CONCERN:</p>'
                . '<p>This application is for a Certificate of Indigency for <strong>' . $escape($request['resident_name'])
                . '</strong>, residing in ' . $escape($request['purok'])
                . ', Barangay Baybay, Burgos, Surigao del Norte. Eligibility and supporting information have not been determined by this pending request and must be verified by the authorized barangay office.</p>'
                . '<p>Requested purpose: <strong>' . $escape($request['purpose']) . '</strong>.</p>'
                . '<p>No certification of indigency is made by this unsigned draft.</p>';
        },
    ],
    'Barangay Business Permit' => [
        'heading' => 'BARANGAY BUSINESS CLEARANCE / PERMIT',
        'body' => static function (array $request) use ($escape): string {
            return '<p>BUSINESS DETAILS — TO BE COMPLETED AND VERIFIED</p>'
                . '<p class="fill-line">Business / Trade Name: ________________________________________________________</p>'
                . '<p class="fill-line">Business Address: ____________________________________________________________</p>'
                . '<p class="fill-line">Nature of Business: __________________________________________________________</p>'
                . '<p class="fill-line">Owner / Applicant: ' . $escape($request['resident_name']) . '</p>'
                . '<p class="fill-line">Owner Residence: ' . $escape($request['purok']) . ', Barangay Baybay, Burgos, Surigao del Norte</p>'
                . '<p>This is a draft application document only. Business details, location, zoning or other applicable requirements, fees, and eligibility must be verified before an authorized official decides whether to issue a barangay business clearance.</p>'
                . '<p>Requested purpose / notes: <strong>' . $escape($request['purpose']) . '</strong>.</p>'
                . '<p>This draft does not authorize the operation of a business.</p>';
        },
    ],
    'Certificate of Good Moral' => [
        'heading' => 'CERTIFICATE OF GOOD MORAL CHARACTER',
        'body' => static function (array $request) use ($escape): string {
            return '<p>TO WHOM IT MAY CONCERN:</p>'
                . '<p>This is a draft application for a Certificate of Good Moral Character for <strong>' . $escape($request['resident_name'])
                . '</strong>, residing in ' . $escape($request['purok'])
                . ', Barangay Baybay, Burgos, Surigao del Norte. Any statement regarding character or records must be independently verified and approved by the authorized barangay official before issuance.</p>'
                . '<p>Requested purpose: <strong>' . $escape($request['purpose']) . '</strong>.</p>'
                . '<p>No finding or certification regarding the applicant\'s character is made by this unsigned draft.</p>';
        },
    ],
    'Community Tax Certificate (Cedula)' => [
        'heading' => 'COMMUNITY TAX CERTIFICATE (CEDULA) — REQUEST WORKSHEET',
        'body' => static function (array $request) use ($escape): string {
            return '<p>REQUEST WORKSHEET — NOT A COMMUNITY TAX CERTIFICATE</p>'
                . '<p>Applicant name: <strong>' . $escape($request['resident_name']) . '</strong></p>'
                . '<p>Residence: <strong>' . $escape($request['purok']) . ', Barangay Baybay, Burgos, Surigao del Norte</strong></p>'
                . '<p>Purpose / notes: <strong>' . $escape($request['purpose']) . '</strong></p>'
                . '<p>A Community Tax Certificate (Cedula) is issued by the authorized city or municipal treasurer, not by this barangay. This pending request worksheet is not a substitute for the official cedula.</p>';
        },
    ],
    'PhilHealth Certificate' => [
        'heading' => 'PHILHEALTH CERTIFICATE',
        'body' => static function (array $request) use ($escape): string {
            return '<p>TO WHOM IT MAY CONCERN:</p>'
                . '<p>This is a draft certificate request for <strong>' . $escape($request['resident_name'])
                . '</strong>, residing in ' . $escape($request['purok'])
                . ', Barangay Baybay, Burgos, Surigao del Norte.</p>'
                . '<p>Requested purpose: <strong>' . $escape($request['purpose']) . '</strong>.</p>'
                . '<p>PhilHealth membership details and eligibility must be verified with the appropriate records and the authorized PhilHealth office before any final certification is issued.</p>'
                . '<p>This unsigned draft is not proof of PhilHealth membership or coverage.</p>';
        },
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $is_resident ? 'Printable Document' : 'Pending Document Drafts'; ?> - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #e2e8f0;
            color: #172033;
            font: 14px Arial, sans-serif;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            max-width: 210mm;
            margin: 0 auto 18px;
            padding: 12px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
        }
        .toolbar p { margin: 0; color: #475569; }
        .actions { display: flex; gap: 8px; }
        .actions a, .actions button {
            padding: 9px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #fff;
            color: #172033;
            font: inherit;
            text-decoration: none;
            cursor: pointer;
        }
        .message {
            max-width: 210mm;
            margin: 0 auto;
            padding: 18px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
        }
        .message.error { border-color: #fca5a5; color: #991b1b; }
        .certificate {
            position: relative;
            display: flex;
            flex-direction: column;
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto 20px;
            padding: 13mm 14mm;
            overflow: hidden;
            border: 1px solid #94a3b8;
            background: #fff;
            box-shadow: 0 2px 12px rgba(15, 23, 42, .12);
            page-break-after: always;
            break-after: page;
        }
        .certificate:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .draft-banner {
            margin: 0 0 14px;
            padding: 8px;
            border: 2px solid #b91c1c;
            color: #991b1b;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 1px;
            text-align: center;
        }
        .office-heading {
            position: relative;
            min-height: 29mm;
            padding: 5px 70px 9px;
            border-bottom: 1px solid #94a3b8;
            text-align: center;
        }
        .office-seal {
            position: absolute;
            top: 50%;
            left: 0;
            width: 58px;
            height: 58px;
            transform: translateY(-50%);
            object-fit: contain;
        }
        .office-seal-right { right: 0; left: auto; }
        .office-heading p { margin: 3px 0; }
        .office-heading .republic { font-size: 11px; }
        .office-heading .municipality { font-size: 11px; }
        .office-heading .barangay { font-size: 16px; font-weight: 800; letter-spacing: .4px; }
        .office-heading .contact { color: #334155; font-size: 13px; font-weight: 700; text-transform: uppercase; }
        .document-columns {
            display: grid;
            flex: 1;
            grid-template-columns: 42mm minmax(0, 1fr);
            min-height: 220mm;
            margin-top: 5mm;
        }
        .officials-sidebar {
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding: 2px 5mm 2px 0;
            border-right: 1.5px solid #334155;
            font-family: Arial, sans-serif;
        }
        .official {
            text-align: center;
        }
        .official strong {
            display: block;
            font-size: 9px;
            line-height: 1.15;
        }
        .official span {
            display: block;
            margin-top: 2px;
            font-size: 8px;
            line-height: 1.15;
        }
        .sidebar-seal {
            width: 20mm;
            height: 20mm;
            margin: auto auto 0;
            object-fit: contain;
            filter: grayscale(1);
        }
        .document-main {
            display: flex;
            min-width: 0;
            flex-direction: column;
            padding-left: 7mm;
        }
        .certificate-title {
            margin: 0 0 7mm;
            padding: 7px 8px;
            background: #e7cd60;
            color: #172033;
            font-family: Georgia, serif;
            font-size: 20px;
            letter-spacing: 1px;
            text-align: center;
        }
        .certificate-content {
            flex: 1;
            font-family: Georgia, 'Times New Roman', serif;
            font-size: 15px;
            line-height: 1.6;
        }
        .certificate-content p { margin: 0 0 14px; text-align: justify; }
        .certificate-content .fill-line { text-align: left; }
        .issue-line { margin-top: 20px !important; font-size: 12px; }
        .cedula-notice {
            margin: 0 0 20px;
            padding: 12px;
            border: 2px solid #b45309;
            background: #fef3c7;
            color: #78350f;
            font-family: Arial, sans-serif;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: .5px;
            text-align: center;
        }
        .cedula-intro { margin: 0 0 20px; font-size: 15px; }
        .cedula-fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px 18px;
            font-family: Arial, sans-serif;
        }
        .cedula-field {
            min-height: 64px;
            padding: 9px 10px;
            border: 1px solid #cbd5e1;
        }
        .cedula-field.wide { grid-column: 1 / -1; }
        .cedula-field-label {
            display: block;
            margin-bottom: 8px;
            color: #475569;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .5px;
            text-transform: uppercase;
        }
        .cedula-field-value { display: block; min-height: 20px; font-size: 14px; font-weight: 700; }
        .cedula-field-value.blank { border-bottom: 1px solid #94a3b8; }
        .cedula-authority-note {
            margin-top: 22px;
            padding-top: 12px;
            border-top: 1px solid #cbd5e1;
            color: #475569;
            font-family: Arial, sans-serif;
            font-size: 12px;
            line-height: 1.5;
        }
        .signatories {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
            margin-top: 30px;
            text-align: center;
            font-size: 11px;
        }
        .signatory-line { margin-bottom: 6px; border-top: 1px solid #172033; }
        .signatory strong { display: block; font-size: 13px; text-transform: uppercase; }
        .signatory span { display: block; margin-top: 3px; }
        .record-footer {
            margin-top: 20px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            color: #475569;
            font-size: 9px;
        }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { padding: 0; background: #fff; }
            .toolbar { display: none; }
            .certificate {
                width: 210mm;
                height: auto;
                min-height: 297mm;
                margin: 0;
                border: 0;
                overflow: visible;
                box-shadow: none;
            }
            .draft-banner { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        }
        @media screen and (max-width: 760px) {
            body { padding: 12px; }
            .certificate {
                width: 100%;
                min-height: 0;
                padding: 20px;
            }
            .office-heading { padding-right: 54px; padding-left: 54px; }
            .office-seal { width: 44px; height: 44px; }
            .document-columns { grid-template-columns: 1fr; }
            .officials-sidebar {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
                padding: 0 0 14px;
                border-right: 0;
                border-bottom: 1px solid #334155;
            }
            .official strong { font-size: 9px; }
            .official span { font-size: 8px; }
            .sidebar-seal { display: none; }
            .document-main { padding: 16px 0 0; }
            .cedula-fields { grid-template-columns: 1fr; }
            .cedula-field.wide { grid-column: auto; }
            .signatories { gap: 14px; }
            .toolbar { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>
    <?php if ($load_error !== ''): ?>
        <p class="message error" role="alert"><?php echo $escape($load_error); ?></p>
    <?php elseif (!$requests): ?>
        <div class="toolbar">
            <p><?php echo $is_resident ? 'This request is not available for printing.' : 'There are no pending document requests to prepare.'; ?></p>
            <div class="actions">
                <a href="<?php echo $is_resident ? '../resident/dashboard.php' : 'admin_dashboard.php'; ?>">Back to <?php echo $is_resident ? 'resident portal' : 'dashboard'; ?></a>
            </div>
        </div>
    <?php else: ?>
        <div class="toolbar">
            <p><?php echo $is_resident ? 'Print-ready letterhead copy. Final issuance remains subject to authorized review and signature.' : count($requests) . ' pending request(s). Each page is an unsigned draft for review.'; ?></p>
            <div class="actions">
                <button type="button" onclick="window.print()">Print document<?php echo count($requests) > 1 ? 's' : ''; ?></button>
                <a href="<?php echo $is_resident ? '../resident/dashboard.php' : 'admin_dashboard.php'; ?>">Back to <?php echo $is_resident ? 'resident portal' : 'dashboard'; ?></a>
            </div>
        </div>

        <?php foreach ($requests as $request): ?>
            <?php
                $document_type = (string) $request['document_type'];
                $is_cedula_worksheet = $document_type === 'Community Tax Certificate (Cedula)';
                if ($is_cedula_worksheet) {
                    $template_heading = 'CEDULA REQUEST WORKSHEET';
                    $template_body_html = '';
                } elseif (isset($saved_templates[$document_type])) {
                    $template_heading = $saved_templates[$document_type]['heading'];
                    $template_body_html = documentTemplateRenderBody(
                        $saved_templates[$document_type]['body_text'],
                        documentTemplateMergeValues($request)
                    );
                } else {
                    $template = $document_templates[$document_type] ?? [
                        'heading' => $document_type,
                        'body' => static function (array $request) use ($escape): string {
                            return '<p>This document type does not have a configured certificate template.</p>'
                                . '<p>Applicant: <strong>' . $escape($request['resident_name']) . '</strong></p>'
                                . '<p>Residence: <strong>' . $escape($request['purok']) . ', Barangay Baybay, Burgos, Surigao del Norte</strong></p>'
                                . '<p>Requested purpose: <strong>' . $escape($request['purpose']) . '</strong></p>'
                                . '<p>Please prepare and verify the appropriate official document before signing.</p>';
                        },
                    ];
                    $template_heading = $template['heading'];
                    $template_body_html = $template['body']($request);
                }
                $letterhead = documentTemplateLetterhead();
            ?>
            <article class="certificate">
                <?php if (!$is_cedula_worksheet && !in_array((string) $request['status'], ['Ready', 'Released'], true)): ?>
                    <p class="draft-banner">DRAFT — PENDING REVIEW — NOT VALID FOR OFFICIAL USE</p>
                <?php endif; ?>
                <header class="office-heading">
                    <img class="office-seal" src="../<?php echo $escape($barangay_logo_path); ?>" alt="Barangay Baybay letterhead logo">
                    <img class="office-seal office-seal-right" src="../assets/img/burgos-seal.png" alt="Burgos municipal seal">
                    <p class="republic"><?php echo $escape($letterhead['republic']); ?></p>
                    <p class="municipality"><?php echo $escape($letterhead['municipality']); ?></p>
                    <p class="barangay"><?php echo $escape($letterhead['barangay']); ?></p>
                    <p class="contact"><?php echo $escape($letterhead['office']); ?></p>
                </header>
                <div class="document-columns">
                    <aside class="officials-sidebar" aria-label="Barangay officials">
                        <?php foreach ($officials as $official): ?>
                            <div class="official">
                                <strong><?php echo $escape($official['name']); ?></strong>
                                <span><?php echo $escape($official['role']); ?></span>
                            </div>
                        <?php endforeach; ?>
                        <img class="sidebar-seal" src="../<?php echo $escape($barangay_logo_path); ?>" alt="">
                    </aside>
                    <div class="document-main">
                        <h1 class="certificate-title"><?php echo $escape($template_heading); ?></h1>
                        <?php if ($is_cedula_worksheet): ?>
                            <section class="certificate-content">
                                <p class="cedula-notice">REQUEST WORKSHEET ONLY — NOT A COMMUNITY TAX CERTIFICATE (CEDULA)</p>
                                <p class="cedula-intro">This worksheet records a resident's request for a Cedula. It is not an official tax certificate and does not determine taxes, eligibility, or issuance.</p>
                                <div class="cedula-fields">
                                    <div class="cedula-field">
                                        <span class="cedula-field-label">Applicant / Requesting Resident</span>
                                        <span class="cedula-field-value"><?php echo $escape($request['resident_name']); ?></span>
                                    </div>
                                    <div class="cedula-field">
                                        <span class="cedula-field-label">Purok</span>
                                        <span class="cedula-field-value"><?php echo $escape($request['purok']); ?></span>
                                    </div>
                                    <div class="cedula-field wide">
                                        <span class="cedula-field-label">Residence</span>
                                        <span class="cedula-field-value"><?php echo $escape($request['purok']); ?>, Barangay Baybay, Burgos, Surigao del Norte</span>
                                    </div>
                                    <div class="cedula-field">
                                        <span class="cedula-field-label">Date of Birth</span>
                                        <span class="cedula-field-value blank" aria-label="To be completed"></span>
                                    </div>
                                    <div class="cedula-field">
                                        <span class="cedula-field-label">Citizenship</span>
                                        <span class="cedula-field-value blank" aria-label="To be completed"></span>
                                    </div>
                                    <div class="cedula-field wide">
                                        <span class="cedula-field-label">Purpose</span>
                                        <span class="cedula-field-value"><?php echo $escape($request['purpose']); ?></span>
                                    </div>
                                    <div class="cedula-field">
                                        <span class="cedula-field-label">Barangay Request Reference</span>
                                        <span class="cedula-field-value">REQ-<?php echo (int) $request['id']; ?></span>
                                    </div>
                                    <div class="cedula-field">
                                        <span class="cedula-field-label">Requested On</span>
                                        <span class="cedula-field-value"><?php echo $escape(date('F j, Y', strtotime($request['request_date']))); ?></span>
                                    </div>
                                </div>
                                <p class="cedula-authority-note">For application and official assessment, present this worksheet to the Municipality of Burgos Treasurer's Office. Only the authorized municipal or city treasurer may complete tax details, assign an official certificate number, and issue a Community Tax Certificate.</p>
                            </section>
                        <?php else: ?>
                            <section class="certificate-content">
                                <?php echo $template_body_html; ?>
                                <p class="issue-line">Prepared as an unsigned draft on <?php echo date('F j, Y'); ?>. Final issuance is subject to verification, completion of required information, and approval by the authorized official.</p>
                            </section>
                            <div class="signatories">
                                <div class="signatory">
                                    <div class="signatory-line"></div>
                                    <strong><?php echo $escape($signatories['chair']['name'] ?? 'Authorized official'); ?></strong>
                                    <span><?php echo $escape($signatories['chair']['role'] ?? 'Punong Barangay'); ?></span>
                                </div>
                                <div class="signatory">
                                    <div class="signatory-line"></div>
                                    <strong><?php echo $escape($signatories['secretary']['name'] ?? 'Authorized official'); ?></strong>
                                    <span><?php echo $escape($signatories['secretary']['role'] ?? 'Barangay Secretary'); ?></span>
                                </div>
                            </div>
                        <?php endif; ?>
                        <footer class="record-footer">
                            <?php if ($is_cedula_worksheet): ?>
                                Barangay request worksheet · REQ-<?php echo (int) $request['id']; ?>
                                · Requested: <?php echo $escape(date('M j, Y', strtotime($request['request_date']))); ?>
                            <?php else: ?>
                                Request reference: REQ-<?php echo (int) $request['id']; ?>
                                · Applicant ID: <?php echo $escape($request['resident_id']); ?>
                                · Copies requested: <?php echo (int) $request['copies']; ?>
                                · Status: <?php echo $escape($request['status']); ?>
                                · Requested: <?php echo $escape(date('M j, Y', strtotime($request['request_date']))); ?>
                            <?php endif; ?>
                        </footer>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
    <script>
        window.addEventListener('load', function() {
            if (document.querySelector('.certificate')
                && new URLSearchParams(window.location.search).get('print') !== '0') {
                window.print();
            }
        });
    </script>
</body>
</html>
