-- Esquema MySQL 8. Seleccione la base de datos antes de ejecutar.
-- Laravel aplica este mismo archivo desde su migración inicial.
CREATE TABLE locations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(80) NOT NULL UNIQUE,
 address VARCHAR(180) NULL,
 camera_url VARCHAR(1000) NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE roles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(80) NOT NULL UNIQUE,
 permissions JSON NOT NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 role ENUM('superadmin','admin','seller') NOT NULL DEFAULT 'seller',
 role_id BIGINT UNSIGNED NULL REFERENCES roles(id),
 active BOOLEAN NOT NULL DEFAULT TRUE,
 must_change_password BOOLEAN NOT NULL DEFAULT TRUE,
 session_marker CHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_user_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE user_locations (
 user_id BIGINT UNSIGNED NOT NULL,
 location_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (user_id,location_id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (location_id) REFERENCES locations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 name VARCHAR(100) NOT NULL DEFAULT 'Angela’s',
 headline VARCHAR(120) NOT NULL DEFAULT 'Tu estilo, a tu manera.',
 welcome VARCHAR(220) NOT NULL DEFAULT 'Moda femenina en Tacna.',
 cover VARCHAR(1000) NOT NULL DEFAULT '/media/tienda.webp',
 accent CHAR(7) NOT NULL DEFAULT '#503932',
 correction_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
 stagnant_days SMALLINT UNSIGNED NOT NULL DEFAULT 7
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE providers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 document VARCHAR(18) NULL,
 contact VARCHAR(180) NULL,
 notes VARCHAR(500) NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE attributes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 kind ENUM('category','size','color','model','material','season') NOT NULL,
 name VARCHAR(80) NOT NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE (kind,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sku VARCHAR(40) NOT NULL UNIQUE,
 name VARCHAR(120) NOT NULL,
 description VARCHAR(1000) NULL,
 category VARCHAR(80) NOT NULL,
 size VARCHAR(40) NOT NULL,
 color VARCHAR(60) NOT NULL,
 model VARCHAR(80) NULL,
 material VARCHAR(80) NULL,
 season VARCHAR(80) NULL,
 image VARCHAR(1000) NULL,
 price INT UNSIGNED NOT NULL,
 min_price INT UNSIGNED NULL,
 max_price INT UNSIGNED NULL,
 cost INT UNSIGNED NOT NULL DEFAULT 0,
 threshold SMALLINT UNSIGNED NOT NULL DEFAULT 3,
 featured_size BOOLEAN NOT NULL DEFAULT FALSE,
 promo_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 public BOOLEAN NOT NULL DEFAULT TRUE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_product_filter (active,category,size,color)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE product_providers (
 product_id BIGINT UNSIGNED NOT NULL,
 provider_id BIGINT UNSIGNED NOT NULL,
 acquisition_cost INT UNSIGNED NOT NULL,
 PRIMARY KEY (product_id,provider_id),
 FOREIGN KEY (product_id) REFERENCES products(id),
 FOREIGN KEY (provider_id) REFERENCES providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE stock (
 location_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,
 reserved INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (location_id,product_id),
 FOREIGN KEY (location_id) REFERENCES locations(id),
 FOREIGN KEY (product_id) REFERENCES products(id),
 CHECK (quantity >= reserved)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE transfers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 from_id BIGINT UNSIGNED NOT NULL,
 to_id BIGINT UNSIGNED NOT NULL,
 requested_by BIGINT UNSIGNED NOT NULL,
 sent_by BIGINT UNSIGNED NULL,
 received_by BIGINT UNSIGNED NULL,
 quantity INT UNSIGNED NOT NULL,
 received INT UNSIGNED NULL,
 state ENUM('requested','sent','received','cancelled') NOT NULL,
 reason VARCHAR(350) NULL,
 requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 sent_at DATETIME NULL,
 received_at DATETIME NULL,
 FOREIGN KEY (product_id) REFERENCES products(id),
 FOREIGN KEY (from_id) REFERENCES locations(id),
 FOREIGN KEY (to_id) REFERENCES locations(id),
 FOREIGN KEY (requested_by) REFERENCES users(id),
 FOREIGN KEY (sent_by) REFERENCES users(id),
 FOREIGN KEY (received_by) REFERENCES users(id),
 CHECK (from_id <> to_id),
 CHECK (received IS NULL OR received <= quantity),
 INDEX (from_id,state),
 INDEX (to_id,state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE payment_methods (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(80) NOT NULL UNIQUE,
 cash BOOLEAN NOT NULL DEFAULT FALSE,
 active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE cash_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 location_id BIGINT UNSIGNED NOT NULL,
 opened_by BIGINT UNSIGNED NOT NULL,
 closed_by BIGINT UNSIGNED NULL,
 opening INT UNSIGNED NOT NULL,
 counted INT UNSIGNED NULL,
 expected BIGINT NULL,
 opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 closed_at DATETIME NULL,
 open_location BIGINT UNSIGNED GENERATED ALWAYS AS (IF(closed_at IS NULL,location_id,NULL)) STORED UNIQUE,
 FOREIGN KEY (location_id) REFERENCES locations(id),
 FOREIGN KEY (opened_by) REFERENCES users(id),
 FOREIGN KEY (closed_by) REFERENCES users(id),
 INDEX (location_id,opened_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE cash_entries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 cash_session_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 kind ENUM('income','outflow','expense') NOT NULL,
 amount INT UNSIGNED NOT NULL,
 reason VARCHAR(350) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX (created_at,cash_session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 doc_type ENUM('dni','ruc','ce','passport') NOT NULL,
 document VARCHAR(15) NOT NULL,
 name VARCHAR(160) NOT NULL,
 address VARCHAR(250) NULL,
 UNIQUE (doc_type,document)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE sales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 request_id CHAR(36) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 location_id BIGINT UNSIGNED NOT NULL,
 cash_session_id BIGINT UNSIGNED NOT NULL,
 payment_method_id BIGINT UNSIGNED NOT NULL,
 payment_name VARCHAR(80) NOT NULL,
 is_cash BOOLEAN NOT NULL,
 customer_id BIGINT UNSIGNED NULL,
 customer_snapshot JSON NULL,
 kind ENUM('note','receipt','invoice') NOT NULL,
 subtotal BIGINT UNSIGNED NOT NULL,
 discount BIGINT UNSIGNED NOT NULL DEFAULT 0,
 total BIGINT UNSIGNED NOT NULL,
 cost BIGINT UNSIGNED NOT NULL,
 cancelled_by BIGINT UNSIGNED NULL,
 cancelled_at DATETIME NULL,
 cancel_reason VARCHAR(350) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (location_id) REFERENCES locations(id),
 FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id),
 FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id),
 FOREIGN KEY (customer_id) REFERENCES customers(id),
 FOREIGN KEY (cancelled_by) REFERENCES users(id),
 UNIQUE (user_id,request_id),
 INDEX (location_id,created_at),
 INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE sale_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sale_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 sku VARCHAR(40) NOT NULL,
 name VARCHAR(240) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 unit_price INT UNSIGNED NOT NULL,
 unit_cost INT UNSIGNED NOT NULL,
 promo_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
 total BIGINT UNSIGNED NOT NULL,
 taxable BIGINT UNSIGNED NOT NULL,
 igv BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (sale_id) REFERENCES sales(id),
 FOREIGN KEY (product_id) REFERENCES products(id),
 INDEX (product_id,sale_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE stock_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 location_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 change_units INT NOT NULL,
 kind ENUM('entry','adjustment','sale','reversal','transfer_in','transfer_out') NOT NULL,
 reference_id BIGINT UNSIGNED NULL,
 reason VARCHAR(350) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (location_id) REFERENCES locations(id),
 FOREIGN KEY (product_id) REFERENCES products(id),
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX (location_id,created_at),
 INDEX (product_id,location_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE sequences (
 series CHAR(4) PRIMARY KEY,
 last_number INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fiscal_documents (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sale_id BIGINT UNSIGNED NOT NULL,
 kind ENUM('receipt','invoice','credit') NOT NULL,
 series CHAR(4) NOT NULL,
 number INT UNSIGNED NOT NULL,
 mode ENUM('demo','nubefact') NOT NULL,
 status ENUM('demo','ready','processing','pending','uncertain','rejected','accepted','cancelled') NOT NULL,
 issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 checked_at DATETIME NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 base_document_id BIGINT UNSIGNED NULL,
 reason VARCHAR(350) NULL,
 message VARCHAR(500) NULL,
 pdf_url VARCHAR(1000) NULL,
 xml_url VARCHAR(1000) NULL,
 cdr_url VARCHAR(1000) NULL,
 FOREIGN KEY (sale_id) REFERENCES sales(id),
 FOREIGN KEY (base_document_id) REFERENCES fiscal_documents(id),
 UNIQUE (series,number),
 UNIQUE (sale_id,kind),
 INDEX (status,checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE audit_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 location_id BIGINT UNSIGNED NULL,
 action VARCHAR(70) NOT NULL,
 detail JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (location_id) REFERENCES locations(id),
 INDEX (created_at),
 INDEX (location_id,created_at),
 INDEX (user_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE sessions (
 id VARCHAR(255) PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 ip_address VARCHAR(45) NULL,
 user_agent TEXT NULL,
 payload LONGTEXT NOT NULL,
 last_activity INT NOT NULL,
 INDEX (user_id),
 INDEX (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE cache (
 `key` VARCHAR(255) PRIMARY KEY,
 value MEDIUMTEXT NOT NULL,
 expiration BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE cache_locks (
 `key` VARCHAR(255) PRIMARY KEY,
 owner VARCHAR(255) NOT NULL,
 expiration BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO settings (id) VALUES (1);
INSERT INTO locations (id,name,address) VALUES (1,'Puesto 1','Tacna'),(2,'Puesto 2','Tacna'),(3,'Puesto 3','Tacna');
INSERT INTO roles (id,name,permissions) VALUES (1,'Ventas',JSON_ARRAY('sales','inventory','transfers','reports'));
INSERT INTO payment_methods (id,name,cash) VALUES (1,'Efectivo',TRUE),(2,'Yape',FALSE),(3,'Plin',FALSE),(4,'Tarjeta',FALSE),(5,'Transferencia',FALSE);
