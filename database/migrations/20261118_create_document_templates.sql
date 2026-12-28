CREATE TABLE IF NOT EXISTS document_templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    document_type VARCHAR(100) NOT NULL,
    heading VARCHAR(150) NOT NULL,
    body_text TEXT NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_document_templates_type (document_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO document_templates (document_type, heading, body_text) VALUES
(
    'Barangay Clearance',
    'BARANGAY CLEARANCE',
    'TO WHOM IT MAY CONCERN:\n\nThis draft is prepared for {{resident_name}}, a resident of {{purok}}, Barangay Baybay, Burgos, Surigao del Norte. Requested purpose: {{purpose}}.\n\nIdentity, residency, and applicable barangay records must be verified before this document is approved and issued.'
),
(
    'Certificate of Residency',
    'CERTIFICATE OF RESIDENCY',
    'TO WHOM IT MAY CONCERN:\n\nThis draft is prepared for {{resident_name}}, whose recorded residence is {{purok}}, Barangay Baybay, Burgos, Surigao del Norte.\n\nResidency details must be verified against barangay records before this document is approved and issued. Requested purpose: {{purpose}}.'
),
(
    'Certificate of Indigency',
    'CERTIFICATE OF INDIGENCY',
    'TO WHOM IT MAY CONCERN:\n\nThis draft application is for {{resident_name}}, residing in {{purok}}, Barangay Baybay, Burgos, Surigao del Norte.\n\nEligibility and supporting information must be verified by the authorized barangay office before any certification is approved. Requested purpose: {{purpose}}.'
),
(
    'Barangay Business Permit',
    'BARANGAY BUSINESS CLEARANCE / PERMIT',
    'BUSINESS DETAILS — TO BE COMPLETED AND VERIFIED\n\nBusiness / Trade Name: ________________________________________________________\nBusiness Address: ____________________________________________________________\nNature of Business: __________________________________________________________\nOwner / Applicant: {{resident_name}}\nOwner Residence: {{purok}}, Barangay Baybay, Burgos, Surigao del Norte\n\nThis draft is subject to verification of business details and applicable requirements. It does not authorize business operation. Requested purpose: {{purpose}}.'
),
(
    'Certificate of Good Moral',
    'CERTIFICATE OF GOOD MORAL CHARACTER',
    'TO WHOM IT MAY CONCERN:\n\nThis draft application is for {{resident_name}}, residing in {{purok}}, Barangay Baybay, Burgos, Surigao del Norte. Any statement regarding character or records must be verified and approved by the authorized barangay official.\n\nRequested purpose: {{purpose}}.\n\nNo finding about character or records is made by this unsigned draft.'
),
(
    'Community Tax Certificate (Cedula)',
    'COMMUNITY TAX CERTIFICATE (CEDULA) — REQUEST WORKSHEET',
    'REQUEST WORKSHEET — NOT A COMMUNITY TAX CERTIFICATE\n\nApplicant name: {{resident_name}}\nResidence: {{purok}}, Barangay Baybay, Burgos, Surigao del Norte\nPurpose / notes: {{purpose}}\n\nA Community Tax Certificate (Cedula) is issued by the authorized city or municipal treasurer, not by this barangay. This pending request worksheet is not a substitute for the official cedula.'
);
