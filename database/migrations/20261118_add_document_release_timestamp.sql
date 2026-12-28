ALTER TABLE document_requests
    ADD COLUMN IF NOT EXISTS released_at DATETIME NULL AFTER claim_date;
