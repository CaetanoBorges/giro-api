<?php

/**
 * CONTROLADOR DE CORRIDAS
 * 
 * Gerencia operações CRUD para corridas (rides) solicitadas por passageiros.
 * Implementa autorização baseada em roles (admin, driver, passenger).
 * Armazena pontos de coleta e entrega em formato GeoJSON Point.
 * 
 * Responsabilidades:
 * - Criar: passageiro solicita corrida especificando rota, coleta e destino
 * - Listar: retorna corridas visíveis ao usuário conforme seu papel
 * - Detalhar: retorna dados detalhados de corrida específica com autorização
 * 
 * Autorização (RBAC - Role Based Access Control):
 * - Admin: vê TODAS as corridas
 * - Driver: vê apenas corridas atribuídas a si (driver_id = seu ID)
 * - Passenger: vê apenas suas próprias corridas (passenger_id = seu ID)
 * 
 * Endpoints:
 * - POST /rides → criar() (requer autenticação)
 * - GET /rides → listar() (requer autenticação)
 * - GET /rides/{id} → detalhar() (requer autenticação + autorização)
 */

declare(strict_types=1);

namespace App\Controladores;

use App\Http\Requisicao;
use App\Http\Resposta;
use PDO;

/**
 * Controlador responsável por gerenciar corridas (rides) de táxi.
 * 
 * Uma "corrida" é uma solicitação de transporte do passageiro que:
 * - É criada por um passageiro autenticado
 * - Referencia uma rota de táxi conhecida
 * - Especifica ponto de coleta (pickup) e destino (dropoff) em GeoJSON
 * - Pode ser atribuída a um motorista
 * - Tem status (requested, accepted, completed, cancelled)
 * 
 * Modelo de dados (tabela rides):
 * - id: identificador único
 * - passenger_id: ID do passageiro que solicitou
 * - driver_id: ID do motorista atribuído (NULL se não atribuído)
 * - route_id: ID da rota de táxi
 * - pickup_geojson: ponto de coleta em GeoJSON Point
 * - dropoff_geojson: ponto de destino em GeoJSON Point
 * - status: estado da corrida (requested, accepted, completed, cancelled)
 * - created_at: timestamp de criação
 * 
 * Exemplo de corrida em JSON:
 * ```
 * {
 *   "id": 1,
 *   "passenger_id": 10,
 *   "driver_id": 20,
 *   "route_id": 5,
 *   "route_name": "Zona Centro",
 *   "pickup_geojson": {
 *     "type": "Point",
 *     "coordinates": [-43.1729, -22.9068]  // [longitude, latitude]
 *   },
 *   "dropoff_geojson": {
 *     "type": "Point",
 *     "coordinates": [-43.2295, -22.9689]
 *   },
 *   "status": "accepted",
 *   "created_at": "2024-01-01 12:00:00"
 * }
 * ```
 */
final class ControladorCorrida
{
    /**
     * Construtor que injeta dependência de banco de dados.
     * 
     * @param PDO $bancoDeDados Conexão PDO com banco MySQL
     */
    public function __construct(private readonly PDO $bancoDeDados)
    {
    }

    /**
     * Cria uma nova corrida solicitada por passageiro autenticado.
     * 
     * Fluxo de criação:
     * 1. Extrai passageiroId do contexto (JWT autenticado)
     * 2. Lê route_id, pickup_geojson, dropoff_geojson do corpo
     * 3. Valida que todos são preenchidos e GeoJSON pontos são válidos
     * 4. Verifica se rota_id existe no banco
     * 5. Insere corrida com status="requested"
     * 6. Retorna ID da corrida com HTTP 201
     * 
     * Validação de GeoJSON Point:
     * - Deve ser array com field "type": "Point"
     * - Deve ter array "coordinates" com [longitude, latitude]
     * - Ambos devem ser números
     * 
     * Exemplo de requisição:
     * ```
     * POST /rides
     * Authorization: Bearer eyJhbGc...
     * Content-Type: application/json
     * 
     * {
     *   "route_id": 5,
     *   "pickup_geojson": {
     *     "type": "Point",
     *     "coordinates": [-43.1729, -22.9068]
     *   },
     *   "dropoff_geojson": {
     *     "type": "Point",
     *     "coordinates": [-43.2295, -22.9689]
     *   }
     * }
     * ```
     * 
     * Exemplo de resposta (201):
     * ```
     * {
     *   "message": "Corrida criada com sucesso.",
     *   "id": 42
     * }
     * ```
     * 
     * @param Requisicao $requisicao Requisição HTTP com route_id e GeoJSON
     * @param array $contexto Contexto contendo ['user' => ['sub' => passageiro_id, ...]]
     * @return never Esta função sempre encerra com Resposta::json()
     * 
     * @throws HTTP 422 Se dados forem inválidos
     * @throws HTTP 404 Se rota_id não existir
     */
    public function criar(Requisicao $requisicao, array $contexto): never
    {
        // Obtém dados do usuário autenticado do contexto JWT.
        // contexto['user'] é preenchido pelo Roteador após validar JWT.
        // 'sub' é ID do passageiro (claim padrão do JWT).
        $usuario = $contexto['user'] ?? [];
        $passageiroId = (int) ($usuario['sub'] ?? 0);

        // Captura dados enviados pelo cliente no corpo da requisição.
        // route_id: qual rota de táxi será usada
        $rotaId = (int) $requisicao->entrada('route_id', 0);
        // pickup_geojson: ponto de coleta do passageiro (GeoJSON Point)
        $geojsonColeta = $requisicao->entrada('pickup_geojson', []);
        // dropoff_geojson: ponto de destino do passageiro (GeoJSON Point)
        $geojsonDestino = $requisicao->entrada('dropoff_geojson', []);

        // Valida dados mínimos e estruturas GeoJSON.
        // Validações:
        // 1. passageiroId > 0 (usuario autenticado com ID válido)
        // 2. rotaId > 0 (rota especificada)
        // 3. Both GeoJSON points são válidos (verificado por ehPontoGeoJson)
        if ($passageiroId <= 0 || $rotaId <= 0 || !$this->ehPontoGeoJson($geojsonColeta) || !$this->ehPontoGeoJson($geojsonDestino)) {
            // Retorna erro 422 (Unprocessable Entity) com diretrizes.
            Resposta::json([
                'error' => 'validation_error',
                'message' => 'Dados inválidos. Envie route_id, pickup_geojson e dropoff_geojson no formato Point GeoJSON.',
            ], 422);
        }

        // Verifica se a rota informada existe no banco de dados.
        // Garante referência válida antes de criar corrida.
        $consultaRota = $this->bancoDeDados->prepare(
            'SELECT id FROM taxi_routes WHERE id = :id LIMIT 1'
        );
        // execute com route_id parametrizado (seguro contra SQL injection)
        $consultaRota->execute(['id' => $rotaId]);

        // fetch() retorna array da linha ou false se não encontrado
        if (!$consultaRota->fetch()) {
            // Rota não existe, retorna 404.
            Resposta::json([
                'error' => 'not_found',
                'message' => 'Rota não encontrada.',
            ], 404);
        }

        // Insere nova corrida no banco de dados.
        // Status inicial é "requested" (passageiro solicitou, aguarda motorista).
        // Prepared statement para segurança contra SQL injection.
        // NOW() função MySQL retorna timestamp atual.
        $consulta = $this->bancoDeDados->prepare(
            'INSERT INTO rides (passenger_id, route_id, pickup_geojson, dropoff_geojson, status, created_at)
             VALUES (:passenger_id, :route_id, :pickup_geojson, :dropoff_geojson, :status, NOW())'
        );

        // Executa INSERT com valores parametrizados.
        // GeoJSON é codificado novamente em JSON string para armazenamento.
        $consulta->execute([
            'passenger_id' => $passageiroId,
            'route_id' => $rotaId,
            'pickup_geojson' => json_encode($geojsonColeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'dropoff_geojson' => json_encode($geojsonDestino, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => 'requested',
        ]);

        // Responde com HTTP 201 (Created) e ID da corrida inserida.
        // id pode ser usado para GET /rides/{id} e outras operações.
        Resposta::json([
            'message' => 'Corrida criada com sucesso.',
            'id' => (int) $this->bancoDeDados->lastInsertId(),
        ], 201);
    }

    /**
     * Lista corridas visíveis ao usuário autenticado.
     * 
     * Implementa autorização baseada em papel (RBAC):
     * - Admin: vê TODAS as corridas
     * - Driver: vê corridas atribuídas a si (onde driver_id = seu ID)
     * - Passenger: vê apenas suas próprias corridas (onde passenger_id = seu ID)
     * 
     * Exemplo de resposta:
     * ```
     * {
     *   "data": [
     *     {
     *       "id": 1,
     *       "passenger_id": 10,
     *       "driver_id": 20,
     *       "route_id": 5,
     *       "route_name": "Zona Centro",
     *       ...
     *     },
     *     ...
     *   ]
     * }
     * ```
     * 
     * @param array $contexto Contexto contendo ['user' => ['sub' => user_id, 'role' => role_name, ...]]
     * @return never Esta função sempre encerra com Resposta::json()
     */
    public function listar(array $contexto): never
    {
        // Lê identidade e papel do usuário autenticado do contexto JWT.
        $usuario = $contexto['user'] ?? [];
        // 'sub' é ID do usuário (padrão JWT)
        $usuarioId = (int) ($usuario['sub'] ?? 0);
        // 'role' é papel do usuário (admin, driver, passenger)
        $papel = (string) ($usuario['role'] ?? 'passenger');

        // Aplica filtro diferente conforme papel do usuário.
        // Cada papel tem acesso a corridas diferentes.
        
        // Admin vê todas as corridas.
        // Sem clausula WHERE, todos os resultados são retornados.
        if ($papel === 'admin') {
            // Query sem WHERE retorna todas as corridas
            $consulta = $this->bancoDeDados->query($this->consultaBaseListagem());
            $linhas = $consulta->fetchAll();
        } 
        // Motorista vê corridas atribuídas a ele.
        // Filtra WHERE r.driver_id = seu ID.
        elseif ($papel === 'driver') {
            // Query com WHERE retorna apenas corridas onde este motorista é atribuído
            $consulta = $this->bancoDeDados->prepare(
                $this->consultaBaseListagem() . ' WHERE r.driver_id = :id'
            );
            $consulta->execute(['id' => $usuarioId]);
            $linhas = $consulta->fetchAll();
        } 
        // Passageiro vê apenas suas próprias corridas.
        // Filtra WHERE r.passenger_id = seu ID.
        else {
            // Query com WHERE retorna apenas corridas que este passageiro solicitou
            $consulta = $this->bancoDeDados->prepare(
                $this->consultaBaseListagem() . ' WHERE r.passenger_id = :id'
            );
            $consulta->execute(['id' => $usuarioId]);
            $linhas = $consulta->fetchAll();
        }

        // Processa cada linha para normalizar tipos e decodificar GeoJSON.
        // array_map com [$this, 'hidratarCorrida'] chama método em cada linha.
        // hidratarCorrida() converte tipos e decodifica GeoJSON.
        Resposta::json(['data' => array_map([$this, 'hidratarCorrida'], $linhas)]);
    }

    /**
     * Retorna detalhes de uma corrida específica.
     * 
     * Implementa autorização:
     * - Admin pode ver qualquer corrida
     * - Driver pode ver corrida se é o motorista atribuído
     * - Passenger pode ver corrida se é o passageiro
     * 
     * Exemplo de resposta (200):
     * ```
     * {
     *   "data": {
     *     "id": 1,
     *     "passenger_id": 10,
     *     "driver_id": 20,
     *     ...
     *   }
     * }
     * ```
     * 
     * @param int $id ID da corrida a buscar
     * @param array $contexto Contexto contendo ['user' => ['sub' => user_id, 'role' => role_name, ...]]
     * @return never Esta função sempre encerra com Resposta::json()
     * 
     * @throws HTTP 404 Se corrida não for encontrada
     * @throws HTTP 403 Se usuário não tem permissão para ver
     */
    public function detalhar(int $id, array $contexto): never
    {
        // Lê contexto do usuário autenticado.
        $usuario = $contexto['user'] ?? [];
        $usuarioId = (int) ($usuario['sub'] ?? 0);
        $papel = (string) ($usuario['role'] ?? 'passenger');

        // Busca corrida específica por ID.
        // Prepared statement para segurança contra SQL injection.
        // LIMIT 1 para performance.
        $consulta = $this->bancoDeDados->prepare(
            $this->consultaBaseListagem() . ' WHERE r.id = :id LIMIT 1'
        );
        // execute com ID parametrizado
        $consulta->execute(['id' => $id]);
        // fetch() retorna array ou false
        $corrida = $consulta->fetch();

        // Valida que corrida foi encontrada.
        if (!$corrida) {
            // Corrida não existe, retorna 404.
            Resposta::json([
                'error' => 'not_found',
                'message' => 'Corrida não encontrada.',
            ], 404);
        }

        // Implementa autorização para acesso à corrida.
        // Permitido para:
        // 1. Admin (pode ver qualquer corrida)
        // 2. Passageiro da corrida (passenger_id = seu ID)
        // 3. Motorista da corrida (driver_id = seu ID)
        // Rejeitado para outros casos (outro passageiro ou motorista não atribuído).
        if ($papel !== 'admin' 
            && $usuarioId !== (int) $corrida['passenger_id'] 
            && $usuarioId !== (int) ($corrida['driver_id'] ?? 0)) {
            // Usuário não tem permissão, retorna 403.
            Resposta::json([
                'error' => 'forbidden',
                'message' => 'Você não tem permissão para visualizar esta corrida.',
            ], 403);
        }

        // Se chegou aqui, usuário tem permissão.
        // Processa corrida para normalizar tipos e decodificar GeoJSON.
        Resposta::json(['data' => $this->hidratarCorrida($corrida)]);
    }

    /**
     * Valida se um objeto é um GeoJSON Point válido.
     * 
     * Um Point válido deve ter:
     * - type: "Point"
     * - coordinates: [longitude, latitude] (ambos números)
     * 
     * GeoJSON Point (válido):
     * ```
     * {
     *   "type": "Point",
     *   "coordinates": [-43.1729, -22.9068]
     * }
     * ```
     * 
     * @param mixed $geojson Dados a validar (any type)
     * @return bool true se é Point GeoJSON válido, false caso contrário
     */
    private function ehPontoGeoJson(mixed $geojson): bool
    {
        // Exige que seja array (JSON object decodificado).
        if (!is_array($geojson)) {
            return false;
        }

        // Exige que type seja exatamente "Point".
        if (($geojson['type'] ?? null) !== 'Point') {
            return false;
        }

        // Extrai Array de coordenadas.
        // Deve ser array com [longitude, latitude].
        $coordenadas = $geojson['coordinates'] ?? null;

        // Valida structure de coordenadas.
        // Deve ser array com mínimo 2 elementos (longitude, latitude).
        // Ambos devem ser números (int ou float).
        // is_numeric() retorna true para "123" e "45.6", aceitável para coordenadas.
        return is_array($coordenadas)
            && count($coordenadas) >= 2
            && is_numeric($coordenadas[0])
            && is_numeric($coordenadas[1]);
    }

    /**
     * Retorna SELECT base usado em listagem e detalhe.
     * 
     * Joins ride com taxi_routes para incluir nome da rota.
     * Ordena por ID descendente (mais recentes primeiro).
     * 
     * @return string SQL SELECT statement (sem WHERE clause)
     */
    private function consultaBaseListagem(): string
    {
        // SELECT traz todos os campos importantes da corrida mais nome da rota.
        // JOIN com taxi_routes para ligar rota_id ao nome.
        // INNER JOIN garante que apenas corridas com rota válida são retornadas.
        return 'SELECT 
                r.id,
                r.passenger_id,
                r.driver_id,
                r.route_id,
                tr.name AS route_name,
                r.pickup_geojson,
                r.dropoff_geojson,
                r.status,
                r.created_at
            FROM rides r
            INNER JOIN taxi_routes tr ON tr.id = r.route_id
            ORDER BY r.id DESC';
    }

    /**
     * Converte tipos e decodifica GeoJSON de um registro de corrida.
     * 
     * Normaliza:
     * - IDs para integers
     * - driver_id para integer ou null se vazio
     * - GeoJSON strings para arrays (decodificado)
     * 
     * @param array $corrida Linha bruta do banco de dados
     * @return array Corrida normalizada com tipos corretos
     */
    private function hidratarCorrida(array $corrida): array
    {
        // Reconstrói corrida com tipos corretos.
        // PDO retorna tudo como string, precisamos converter.
        return [
            // ID como integer
            'id' => (int) $corrida['id'],
            // Passenger ID como integer
            'passenger_id' => (int) $corrida['passenger_id'],
            // Driver ID como integer ou null se não atribuído yet
            'driver_id' => isset($corrida['driver_id']) ? (int) $corrida['driver_id'] : null,
            // Route ID como integer
            'route_id' => (int) $corrida['route_id'],
            // Route name string (já é string, sem conversão)
            'route_name' => $corrida['route_name'],
            // Pickup point decodificado de JSON string para array
            'pickup_geojson' => json_decode((string) $corrida['pickup_geojson'], true),
            // Dropoff point decodificado de JSON string para array
            'dropoff_geojson' => json_decode((string) $corrida['dropoff_geojson'], true),
            // Status string como é
            'status' => $corrida['status'],
            // Timestamp de criação como string (pode ficar assim ou converter)
            'created_at' => $corrida['created_at'],
        ];
    }
}
