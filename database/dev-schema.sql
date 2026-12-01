-- Esquema base para desarrollo local (XAMPP / MySQL).
-- Se dedujo del codigo: en produccion estas tablas ya existen en la base de WordPress.
-- Las tablas de Finca Raiz, Mercado Libre, usuarios y columnas opcionales las crea la app al arrancar.

CREATE TABLE IF NOT EXISTS inmuebles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  wp_post_id BIGINT UNSIGNED NULL,
  reference_id VARCHAR(191) NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  texto_corto VARCHAR(255) NULL,
  descripcion TEXT NULL,
  tipo_inmueble VARCHAR(120) NOT NULL DEFAULT '',
  categoria VARCHAR(120) NULL,
  destinacion VARCHAR(120) NULL,
  precio_venta DECIMAL(16,2) NULL,
  precio_arriendo DECIMAL(16,2) NULL,
  precio_iva DECIMAL(16,2) NULL,
  precio_admin DECIMAL(16,2) NULL,
  area_construida DECIMAL(12,2) NULL,
  area_privada DECIMAL(12,2) NULL,
  area_terreno DECIMAL(12,2) NULL,
  habitaciones INT NOT NULL DEFAULT 0,
  banos INT NOT NULL DEFAULT 0,
  pisos INT NULL,
  estrato INT NULL,
  parqueaderos INT NOT NULL DEFAULT 0,
  depositos INT NOT NULL DEFAULT 0,
  ano_construccion INT NULL,
  estado ENUM('disponible','no_disponible') NOT NULL DEFAULT 'disponible',
  publicar_proppit TINYINT(1) NOT NULL DEFAULT 1,
  source_payload JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inmuebles_reference (reference_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inmueble_ubicaciones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inmueble_id BIGINT UNSIGNED NOT NULL,
  direccion VARCHAR(255) NOT NULL DEFAULT '',
  barrio VARCHAR(180) NULL,
  ciudad VARCHAR(150) NOT NULL DEFAULT 'Cartagena',
  departamento VARCHAR(150) NULL,
  pais VARCHAR(10) NOT NULL DEFAULT 'CO',
  latitud DECIMAL(11,8) NOT NULL DEFAULT 0,
  longitud DECIMAL(11,8) NOT NULL DEFAULT 0,
  visibilidad VARCHAR(20) NOT NULL DEFAULT 'approximate',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ubicacion_inmueble (inmueble_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inmueble_contactos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inmueble_id BIGINT UNSIGNED NOT NULL,
  tipo VARCHAR(30) NOT NULL,
  nombre VARCHAR(180) NULL,
  celular VARCHAR(60) NULL,
  correo VARCHAR(180) NULL,
  KEY idx_contacto_inmueble (inmueble_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inmueble_caracteristicas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inmueble_id BIGINT UNSIGNED NOT NULL,
  tipo ENUM('interna','externa','servicio','cerca_de') NOT NULL,
  valor VARCHAR(180) NOT NULL,
  KEY idx_caracteristica_inmueble (inmueble_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inmueble_multimedia (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inmueble_id BIGINT UNSIGNED NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  url VARCHAR(500) NOT NULL,
  orden INT NOT NULL DEFAULT 0,
  KEY idx_multimedia_inmueble (inmueble_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proppit_ads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inmueble_id BIGINT UNSIGNED NOT NULL,
  publisher_external_id VARCHAR(120) NOT NULL,
  country VARCHAR(5) NOT NULL DEFAULT 'CO',
  desired_action ENUM('publish','update','delete') NOT NULL DEFAULT 'publish',
  remote_status ENUM('not_sent','published','deleted','error') NOT NULL DEFAULT 'not_sent',
  sync_status ENUM('pending','processing','synced','failed') NOT NULL DEFAULT 'pending',
  payload_hash CHAR(64) NULL,
  last_payload JSON NULL,
  last_response JSON NULL,
  last_error TEXT NULL,
  retry_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_synced_at DATETIME NULL,
  next_sync_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_proppit_inmueble (inmueble_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proppit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inmueble_id BIGINT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  method VARCHAR(10) NOT NULL,
  endpoint VARCHAR(255) NOT NULL,
  request_payload JSON NULL,
  response_payload JSON NULL,
  http_status INT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proppit_accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  country VARCHAR(5) NOT NULL,
  api_user VARCHAR(180) NOT NULL,
  api_password VARCHAR(255) NOT NULL,
  token TEXT NULL,
  token_expires_at DATETIME NULL,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proppit_mapeos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(40) NOT NULL,
  valor_local VARCHAR(180) NOT NULL,
  valor_proppit VARCHAR(180) NOT NULL,
  country VARCHAR(5) NOT NULL DEFAULT 'CO',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_barrios_catalog (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  barrio_nombre VARCHAR(180) NOT NULL,
  barrio_norm VARCHAR(180) NOT NULL,
  latitud VARCHAR(40) NULL,
  longitud VARCHAR(40) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_barrio_norm (barrio_norm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_jet_cct_inmueble (
  _ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(60) NULL,
  barrio VARCHAR(180) NULL,
  ciudad VARCHAR(150) NULL,
  departamento VARCHAR(150) NULL,
  latitud VARCHAR(40) NULL,
  longitud VARCHAR(40) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
