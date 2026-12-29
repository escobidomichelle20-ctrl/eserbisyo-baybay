<?php
$apiUrl = "http://localhost:8001/api/health";
$response = @file_get_contents($apiUrl);
$data = $response ? json_decode($response, true) : null;

if ($data && ($data['database'] ?? '') === 'connected') {
    echo "FastAPI & Database Connected!";
} else {
    echo "FastAPI service unreachable.";
}
?>