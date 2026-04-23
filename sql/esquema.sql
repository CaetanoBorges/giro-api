-- Cria tabela de usuários do sistema (passageiro, motorista e administrador).
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('passenger', 'driver', 'admin') NOT NULL DEFAULT 'passenger',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Cria tabela de rotas cadastradas em formato GeoJSON.
CREATE TABLE IF NOT EXISTS taxi_routes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    geojson JSON NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_taxi_routes_users FOREIGN KEY (created_by) REFERENCES users(id)
);

-- Cria tabela de corridas associando passageiro, motorista e rota.
CREATE TABLE IF NOT EXISTS rides (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    passenger_id BIGINT UNSIGNED NOT NULL,
    driver_id BIGINT UNSIGNED NULL,
    route_id BIGINT UNSIGNED NOT NULL,
    pickup_geojson JSON NOT NULL,
    dropoff_geojson JSON NOT NULL,
    status ENUM('requested', 'accepted', 'in_progress', 'finished', 'cancelled') NOT NULL DEFAULT 'requested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rides_passenger FOREIGN KEY (passenger_id) REFERENCES users(id),
    CONSTRAINT fk_rides_driver FOREIGN KEY (driver_id) REFERENCES users(id),
    CONSTRAINT fk_rides_route FOREIGN KEY (route_id) REFERENCES taxi_routes(id)
);

-- Insere usuário administrador padrão para primeiro acesso.
INSERT INTO users (name, email, password_hash, role)
VALUES
    ('Administrador', 'admin@giroapi.local', '$2y$10$eQHbc2q8u8oexrytY8HGyuHxuI9AcXV35MAEaxJ.preJvPX/I/0ga', 'admin')
ON DUPLICATE KEY UPDATE email = email;
