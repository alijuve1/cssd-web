ALTER TABLE instruments
    ADD COLUMN request_batch_id VARCHAR(64) NULL AFTER instrument_id,
    ADD COLUMN quantity INT NOT NULL DEFAULT 1 AFTER instrument_name,
    ADD COLUMN item_notes TEXT NULL AFTER quantity,
    ADD INDEX idx_request_batch_id (request_batch_id);
