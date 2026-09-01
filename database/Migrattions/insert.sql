INSERT INTO system_configs (id, config_key, config_value, description, is_public) VALUES
(UUID(), 'pricing_carro', '{"base": 1000.00, "per_km": 300.00, "extra_passenger": 200.00}', 'Configuração de preços para carro', TRUE),
(UUID(), 'pricing_moto', '{"base": 500.00, "per_km": 200.00}', 'Configuração de preços para moto', TRUE),
(UUID(), 'ride_request_timeout', '{"seconds": 60}', 'Tempo de expiração dos pedidos de corrida', TRUE),
(UUID(), 'vehicle_edit_lock_hours', '{"hours": 48}', 'Tempo de bloqueio para edição de veículo', FALSE),
(UUID(), 'max_passengers', '{"count": 4}', 'Número máximo de passageiros por corrida', TRUE),
(UUID(), 'search_radius', '{"km": 10}', 'Raio máximo de busca de motoristas', TRUE),
(UUID(), 'platform_fee', '{"percentage": 15}', 'Percentual de comissão da plataforma', FALSE);
