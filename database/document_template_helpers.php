<?php

function documentTemplateLetterhead(): array
{
    return [
        'republic' => 'REPUBLIC OF THE PHILIPPINES',
        'municipality' => 'MUNICIPALITY OF BURGOS, SURIGAO DEL NORTE',
        'barangay' => 'BARANGAY BAYBAY',
        'office' => 'Office of the Punong Barangay',
    ];
}

function documentTemplateOfficials(mysqli $conn): array
{
    $result = $conn->query(
        'SELECT official_name AS name, role_title AS role
         FROM document_template_officials
         WHERE is_active = 1
         ORDER BY sort_order, id'
    );
    $officials = [];
    while ($official = $result->fetch_assoc()) {
        $officials[] = $official;
    }

    return $officials;
}

function documentTemplateLogoPath(mysqli $conn): string
{
    $result = $conn->query(
        'SELECT barangay_logo_path
         FROM document_template_branding
         WHERE id = 1'
    );
    $branding = $result->fetch_assoc();
    if (!$branding) {
        throw new RuntimeException('The document letterhead settings have not been initialized.');
    }

    $path = trim((string) ($branding['barangay_logo_path'] ?? ''));
    if ($path === '') {
        return 'assets/img/barangay-baybay-seal.png';
    }
    if (!preg_match(
        '~\Aassets/uploads/document_templates/barangay-logo-[a-f0-9]{32}\.(?:png|jpg|webp)\z~',
        $path
    )) {
        throw new RuntimeException('The saved document letterhead logo path is invalid.');
    }
    if (!is_file(__DIR__ . '/../' . $path)) {
        throw new RuntimeException('The saved document letterhead logo file is missing.');
    }

    return $path;
}

function documentTemplateSignatories(array $officials): array
{
    $chair = null;
    $secretary = null;
    foreach ($officials as $official) {
        if ($chair === null && stripos($official['role'], 'Punong Barangay') !== false) {
            $chair = $official;
        }
        if ($secretary === null && stripos($official['role'], 'Secretary') !== false) {
            $secretary = $official;
        }
    }

    return [
        'chair' => $chair ?? ($officials[0] ?? null),
        'secretary' => $secretary ?? ($officials[1] ?? null),
    ];
}

function documentTemplateMergeValues(array $record): array
{
    $request_id = (int) ($record['id'] ?? 0);

    return [
        'resident_name' => (string) ($record['resident_name'] ?? ''),
        'resident_id' => (string) ($record['resident_id'] ?? ''),
        'purok' => (string) ($record['purok'] ?? ''),
        'date' => date('F j, Y'),
        'purpose' => (string) ($record['purpose'] ?? ''),
        'document_type' => (string) ($record['document_type'] ?? ''),
        'request_ref' => $request_id > 0 ? 'REQ-' . $request_id : '',
    ];
}

function documentTemplateRenderBody(string $body, array $merge_values): string
{
    $safe_body = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');

    $rendered = preg_replace_callback(
        '/\{\{\s*([a-z_]+)\s*\}\}/',
        static function (array $match) use ($merge_values): string {
            if (!array_key_exists($match[1], $merge_values)) {
                return $match[0];
            }

            return htmlspecialchars((string) $merge_values[$match[1]], ENT_QUOTES, 'UTF-8');
        },
        $safe_body
    );

    return nl2br($rendered ?? $safe_body, false);
}
