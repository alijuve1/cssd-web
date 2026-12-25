CREATE TABLE IF NOT EXISTS department_instrument_catalog (
    catalog_id INT NOT NULL AUTO_INCREMENT,
    department_id INT NOT NULL,
    instrument_name VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (catalog_id),
    UNIQUE KEY uq_department_instrument (department_id, instrument_name),
    KEY idx_catalog_department_active (department_id, is_active),
    CONSTRAINT fk_catalog_department FOREIGN KEY (department_id)
        REFERENCES departments(department_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_catalog_created_by FOREIGN KEY (created_by)
        REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
