UPDATE document_templates
SET body_text = REPLACE(
    body_text,
    'Barangay Baybay, Municipality of Burgos',
    'Barangay Baybay, Burgos, Surigao del Norte'
)
WHERE body_text LIKE '%Barangay Baybay, Municipality of Burgos%';

UPDATE document_templates
SET body_text = REPLACE(
    body_text,
    'Owner Residence: {{purok}}, Barangay Baybay',
    'Owner Residence: {{purok}}, Barangay Baybay, Burgos, Surigao del Norte'
)
WHERE body_text LIKE '%Owner Residence: {{purok}}, Barangay Baybay%';
