<?php

function get_document_fee_catalog(mysqli $conn): array
{
    $result = $conn->query(
        'SELECT document_type, fee FROM document_fees ORDER BY document_type'
    );
    $catalog = [];

    while ($row = $result->fetch_assoc()) {
        $catalog[(string) $row['document_type']] = (string) $row['fee'];
    }

    if ($catalog === []) {
        throw new RuntimeException('The document fee catalog is empty.');
    }

    return $catalog;
}
