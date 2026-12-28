CREATE TABLE IF NOT EXISTS portal_highlights (
    highlight_number TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    description VARCHAR(500) NOT NULL,
    image_file VARCHAR(100) NOT NULL,
    image_alt VARCHAR(150) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO portal_highlights
    (highlight_number, title, description, image_file, image_alt)
VALUES
    (
        1,
        'Verified QR Security',
        'Every issued document is embedded with a secure QR code for official verification.',
        'certificate.webp',
        'Barangay Certificate'
    ),
    (
        2,
        'Easy Online Requesting',
        'Request clearances and permits online anytime, anywhere without queuing.',
        'counter.png',
        'Online Requesting'
    ),
    (
        3,
        'Fast & Transparent Status',
        'Track your document requests in real-time right from your resident portal.',
        'thumbnail.png',
        'Fast Processing'
    );
