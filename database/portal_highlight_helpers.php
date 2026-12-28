<?php

function portal_highlight_image_options(): array
{
    return [
        'certificate.webp' => 'Barangay Certificate',
        'counter.png' => 'Online Requesting',
        'thumbnail.png' => 'Fast Processing',
    ];
}

function get_portal_highlights(mysqli $conn): array
{
    $image_options = portal_highlight_image_options();
    $result = $conn->query(
        'SELECT highlight_number, title, description, image_file, image_alt
         FROM portal_highlights
         ORDER BY highlight_number'
    );
    $highlights = [];

    while ($row = $result->fetch_assoc()) {
        $highlights[] = $row;
    }

    if (count($highlights) !== 3) {
        throw new RuntimeException('The portal highlights are not configured correctly.');
    }

    foreach ($highlights as $index => $highlight) {
        if (
            (int) $highlight['highlight_number'] !== $index + 1
            || !array_key_exists((string) $highlight['image_file'], $image_options)
        ) {
            throw new RuntimeException('The portal highlights are not configured correctly.');
        }
    }

    return $highlights;
}
