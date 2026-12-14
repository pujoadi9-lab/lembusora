ALTER TABLE session_matras ADD COLUMN session_type VARCHAR(20) DEFAULT 'embu';
ALTER TABLE session_matras ADD COLUMN session_nonce BIGINT DEFAULT 0;
