CREATE TABLE IF NOT EXISTS material_documents (
    document_id INT AUTO_INCREMENT PRIMARY KEY,
    fiscal_year SMALLINT NOT NULL,
    kind VARCHAR(16) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    digest CHAR(64) NOT NULL,
    row_count INT NOT NULL,
    parsed LONGTEXT NOT NULL,
    original MEDIUMBLOB NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY document_version (fiscal_year,digest)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
