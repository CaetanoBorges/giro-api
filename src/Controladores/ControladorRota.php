<?php

/**
 * CONTROLADOR DE ROTAS DE TÁXI
 * 
 * Gerencia operações CRUD (Create, Read) para rotas de táxi armazenadas em GeoJSON.
 * Valida estrutura GeoJSON (Feature/FeatureCollection com LineString/MultiLineString).
 * 
 * Responsabilidades:
 * - Listar: retorna todas as rotas cadastradas
 * - Detalhar: retorna rota específica por ID
 * - Criar: insere nova rota com validação GeoJSON
 * 
 * Endpoints:
 * - GET /routes → listar()
 * - GET /routes/{id} → detalhar()
 * - POST /routes → criar() (requer autenticação)
 * 
 * GeoJSON Suportado:
 * - Feature com geometry LineString → rota simples
 * - Feature com geometry MultiLineString → rota com múltiplos segmentos
 * - FeatureCollection com múltiplas features de linha
 */

declare(strict_types=1);

namespace App\Controladores;

use App\Http\Requisicao;
use App\Http\Resposta;
use PDO;

/**
 * Controlador responsável por gerenciar rotas de táxi em formato GeoJSON.
 * 
 * Uma "rota" é um caminho que um táxi percorre, representado em formato GeoJSON.
 * Pode ser um simples LineString (linha A → B → C) ou MultiLineString (múltiplos segmentos).
 * 
 * Modelo de dados (tabela taxi_routes):
 * - id: identificador único
 * - name: nome da rota (ex: "Zona Centro")
 * - geojson: geometria em formato GeoJSON JSON
 * - created_by: ID do usuário que criou
 * - created_at: timestamp de criação
 * 
 * GeoJSON é um padrão (RFC 7946) para representar features geográficas em JSON.
 * Exemplo de uma rota simples:
 * ```
 * {
 *   "type": "Feature",
 *   "properties": {"name": "Zone A"},
 *   "geometry": {
 *     "type": "LineString",
 *     "coordinates": [
 *       [-43.1729, -22.9068],  // [longitude, latitude] São João
 *       [-43.1894, -22.9129],  // Leblon
 *       [-43.2295, -22.9689]   // Copacabana
 *     ]
 *   }
 * }
 * ```
 */
final class ControladorRota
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
     * Lista todas as rotas cadastradas no sistema.
     * 
     * Retorna todas as rotas em ordem reversa de criação (mais recentes primeiro).
     * Decodifica campos GeoJSON de string JSON para arrays PHP.
     * Converte IDs e created_by para integers.
     * 
     * Exemplo de resposta:
     * ```
     * {
     *   "data": [
     *     {
     *       "id": 1,
     *       "name": "Zona Centro",
     *       "geojson": {
     *         "type": "Feature",
     *         "geometry": {...}
     *       },
     *       "created_by": 42,
     *       "created_at": "2024-01-01 12:00:00"
     *     },
     *     ...
     *   ]
     * }
     * ```
     * 
     * @return never Esta função sempre encerra com Resposta::json()
     */
    public function listar(): never
    {
        // Consulta todas as rotas do banco, ordenadas por ID descendente.
        // ORDER BY id DESC coloca mais recentes primeiro (IDs maiores).
        // SELECT apenas colunas necessárias para performance.
        $consulta = $this->bancoDeDados->query(
            'SELECT id, name, geojson, created_by, created_at FROM taxi_routes ORDER BY id DESC'
        );
        // fetchAll() retorna array com todas as linhas do resultado.
        $linhas = $consulta->fetchAll();

        // Processa cada linha para normalizar tipos e decodificar GeoJSON.
        // array_map() aplica função anônima a cada elemento.
        // static function garante que não acessa variáveis externas ($this).
        // by-reference array_map não é nativo, então retornamos novo array.
        $rotas = array_map(static function (array $linha): array {
            // Converte IDs para integers (PDO retorna strings como padrão).
            $linha['id'] = (int) $linha['id'];
            $linha['created_by'] = (int) $linha['created_by'];
            
            // Decodifica GeoJSON de string JSON para array associativo.
            // Armazenado como JSON no banco, convertemos para array aqui.
            // Exemplo: '{"type":"Feature",...}' → ['type' => 'Feature', ...]
            $linha['geojson'] = json_decode((string) $linha['geojson'], true);
            
            return $linha;
        }, $linhas);

        // Retorna lista de rotas com code 200 (OK - padrão).
        Resposta::json(['data' => $rotas]);
    }

    /**
     * Retorna detalhes de uma rota específica por ID.
     * 
     * Busca única rota pelo identificador e retorna seus dados.
     * Retorna 404 se rota não for encontrada.
     * 
     * Parâmetro de rota {id} é extraído de URL pelo roteador.
     * Exemplo: GET /routes/42 → $id = 42
     * 
     * Exemplo de resposta (200):
     * ```
     * {
     *   "data": {
     *     "id": 42,
     *     "name": "Zona Centro",
     *     "geojson": {...},
     *     "created_by": 1,
     *     "created_at": "2024-01-01 12:00:00"
     *   }
     * }
     * ```
     * 
     * @param int $id ID da rota a buscar
     * @return never Esta função sempre encerra com Resposta::json()
     * 
     * @throws HTTP 404 Se rota não for encontrada
     */
    public function detalhar(int $id): never
    {
        // Busca rota específica pelo ID.
        // Prepared statement evita SQL injection.
        // LIMIT 1 para performance (assume ID é unique, é chave primária).
        $consulta = $this->bancoDeDados->prepare(
            'SELECT id, name, geojson, created_by, created_at FROM taxi_routes WHERE id = :id LIMIT 1'
        );
        // execute() substitui :id com valor parametrizado.
        $consulta->execute(['id' => $id]);
        // fetch() retorna array da primeira linha ou false se não encontrado.
        $rota = $consulta->fetch();

        // Valida se rota foi encontrada.
        if (!$rota) {
            // Retorna erro 404 (Not Found) em formato JSON padrão.
            Resposta::json([
                'error' => 'not_found',
                'message' => 'Rota não encontrada.',
            ], 404);
        }

        // Normaliza estrutura de resposta (converte tipos).
        // Mesmo processo que em listar(), mas para uma única rota.
        $rota['id'] = (int) $rota['id'];
        $rota['created_by'] = (int) $rota['created_by'];
        // Decodifica GeoJSON de string JSON para array.
        $rota['geojson'] = json_decode((string) $rota['geojson'], true);

        // Retorna rota encontrada com HTTP 200 (OK).
        Resposta::json(['data' => $rota]);
    }

    /**
     * Cria uma nova rota de táxi com validação de GeoJSON.
     * 
     * Fluxo de criação:
     * 1. Lê nome e GeoJSON do corpo da requisição
     * 2. Extrai ID do usuário autenticado do contexto
     * 3. Valida nome não vazio e GeoJSON é Feature/FeatureCollection com LineString/MultiLineString
     * 4. Insere rota no banco de dados
     * 5. Retorna ID da rota criada com HTTP 201
     * 
     * Validação de GeoJSON:
     * - Suporta Feature com geometria LineString (rota simples)
     * - Suporta Feature com geometria MultiLineString (múltiplos segmentos)
     * - Suporta FeatureCollection com múltiplas features de linha
     * - Rejeita tipos não-linear (pontos, polígonos, etc)
     * 
     * Autenticação:
     * - Requer token JWT válido (requer autenticação)
     * - Usuário ID é extraído de contexto['user']['sub']
     * - Criador da rota é registrado em created_by
     * 
     * Exemplo de requisição:
     * ```
     * POST /routes
     * Authorization: Bearer eyJhbGc...
     * Content-Type: application/json
     * 
     * {
     *   "name": "Zona Centro",
     *   "geojson": {
     *     "type": "Feature",
     *     "geometry": {
     *       "type": "LineString",
     *       "coordinates": [
     *         [-43.1729, -22.9068],
     *         [-43.1894, -22.9129],
     *         [-43.2295, -22.9689]
     *       ]
     *     }
     *   }
     * }
     * ```
     * 
     * Exemplo de resposta (201):
     * ```
     * {
     *   "message": "Rota criada com sucesso.",
     *   "id": 42
     * }
     * ```
     * 
     * @param Requisicao $requisicao Requisição HTTP com name e geojson
     * @param array $contexto Contexto a partir do JWT, contém ['user' => [...]]
     *                        user['sub'] = ID do usuário autenticado
     * @return never Esta função sempre encerra com Resposta::json()
     * 
     * @throws HTTP 422 Se dados forem inválidos
     * @throws HTTP 401 Se autenticação falhar (no roteador, não aqui)
     */
    public function criar(Requisicao $requisicao, array $contexto): never
    {
        // Lê dados do corpo da requisição.
        // name: nome descritivo da rota (ex: "Zona Centro")
        $nome = trim((string) $requisicao->entrada('name', ''));
        // geojson: geometria em formato GeoJSON (array ou objeto quando JSON)
        $geojson = $requisicao->entrada('geojson', []);
        
        // Extrai ID do usuário autenticado do contexto.
        // contexto['user'] é preenchido pelo Roteador após validar JWT.
        // contexto['user']['sub'] é a claim "subject" = ID do usuário (convenção JWT).
        // Cast (int) garante que é número, ?? 0 é fallback se não existir (para detecção de erro).
        $criadoPor = (int) (($contexto['user']['sub'] ?? 0));

        // Valida dados de entrada antes de persistir.
        // Validações:
        // 1. criadoPor > 0 (usuário autenticado com ID válido)
        // 2. nome não vazio
        // 3. geojson é array (JSON decodificado)
        // 4. GeoJSON é estruturalmente válido e contém apenas geometrias de linha
        if ($criadoPor <= 0 || $nome === '' || !is_array($geojson) || !$this->ehGeoJsonValido($geojson)) {
            // Retorna erro 422 (Unprocessable Entity) com diretrizes.
            Resposta::json([
                'error' => 'validation_error',
                'message' => 'Dados inválidos. Envie name e geojson válido (Feature/FeatureCollection com LineString ou MultiLineString).',
            ], 422);
        }

        // Insere rota no banco de dados.
        // Prepared statement para segurança contra SQL injection.
        // NOW() função MySQL retorna timestamp atual automaticamente.
        $consulta = $this->bancoDeDados->prepare(
            'INSERT INTO taxi_routes (name, geojson, created_by, created_at) 
             VALUES (:name, :geojson, :created_by, NOW())'
        );

        // Executa INSERT com valores parametrizados.
        // geojson é codificado novamente em JSON string para armazenamento.
        // JSON_UNESCAPED_UNICODE e JSON_UNESCAPED_SLASHES mantêm formato legível.
        $consulta->execute([
            'name' => $nome,
            'geojson' => json_encode($geojson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_by' => $criadoPor,
        ]);

        // Retorna confirmação de criação com HTTP 201 (Created).
        // Inclui ID da rota para que cliente saiba para usar em requisições futuras (GET /routes/{id}).
        Resposta::json([
            'message' => 'Rota criada com sucesso.',
            'id' => (int) $this->bancoDeDados->lastInsertId(),
        ], 201);
    }

    /**
     * Valida se um objeto GeoJSON é aceito pela API.
     * 
     * Validações:
     * - Type é 'Feature' ou 'FeatureCollection'
     * - Se FeatureCollection: contém 1+ features de linha
     * - Se Feature: é Feature de linha (LineString ou MultiLineString)
     * - Rejeita tipos não-suportados (Point, Polygon, MultiPoint, etc)
     * 
     * GeoJSON válido para API:
     * ```
     * // Feature com LineString
     * {
     *   "type": "Feature",
     *   "geometry": {
     *     "type": "LineString",
     *     "coordinates": [[lon, lat], [lon, lat], ...]
     *   }
     * }
     * 
     * // Feature com MultiLineString
     * {
     *   "type": "Feature",
     *   "geometry": {
     *     "type": "MultiLineString",
     *     "coordinates": [[[...]], [[...]], ...]
     *   }
     * }
     * 
     * // FeatureCollection
     * {
     *   "type": "FeatureCollection",
     *   "features": [
     *     {"type": "Feature", "geometry": {...}},
     *     ...
     *   ]
     * }
     * ```
     * 
     * @param array $geojson GeoJSON object (PHP array)
     * @return bool true se GeoJSON é válido para API, false caso contrário
     */
    private function ehGeoJsonValido(array $geojson): bool
    {
        // Exige campo 'type' para identificar tipo do documento GeoJSON.
        // Sem type, não sabemos o que é este objeto.
        if (!isset($geojson['type'])) {
            return false;
        }

        // Valida se é FeatureCollection.
        // FeatureCollection contém array 'features' com múltiplas features.
        // Cada feature deve ser validada como feature de linha.
        // Deve ter pelo menos 1 feature para ser útil.
        if ($geojson['type'] === 'FeatureCollection' && isset($geojson['features']) && is_array($geojson['features'])) {
            // Valida cada feature dentro da coleção.
            // Loop sobre features array e verifica cada uma.
            foreach ($geojson['features'] as $feature) {
                // Se alguma feature NÃO é feature de linha, GeoJSON inteiro é inválido.
                if (!$this->ehFeatureDeLinha($feature)) {
                    return false;
                }
            }

            // FeatureCollection é válido se tem mínimo 1 feature válida.
            return count($geojson['features']) > 0;
        }

        // Valida se é Feature única.
        // Feature deve ser de linha (contém LineString ou MultiLineString).
        if ($geojson['type'] === 'Feature') {
            return $this->ehFeatureDeLinha($geojson);
        }

        // Tipo não reconhecido (FeatureCollection mas sem features, ou outro tipo).
        // Rejeita qualquer outro tipo de GeoJSON.
        return false;
    }

    /**
     * Valida se uma Feature contém geometria de linha válida.
     * 
     * Validações:
     * - type é 'Feature'
     * - geometry existe e é array
     * - geometry.type é 'LineString' ou 'MultiLineString'
     * 
     * Rejeita:
     * - Point (ponto único)
     * - MultiPoint (múltiplos pontos)
     * - Polygon (área/polígono)
     * - MultiPolygon
     * - outros tipos
     * 
     * @param array $feature Feature object (PHP array)
     * @return bool true se Feature contém geometria de linha, false caso contrário
     */
    private function ehFeatureDeLinha(array $feature): bool
    {
        // Exige que type seja exatamente 'Feature'.
        // Sem isto, não é Feature válida.
        if (($feature['type'] ?? null) !== 'Feature') {
            return false;
        }

        // Extrai geometry da feature.
        // Deve ser array (object GeoJSON) e ter field 'type'.
        $geometry = $feature['geometry'] ?? null;
        // Valida que geometry existe, é array, e tem type definido.
        if (!is_array($geometry) || !isset($geometry['type'])) {
            return false;
        }

        // Limita geometrias a LineString e MultiLineString.
        // In_array(..., true) = busca estrita (tipo + valor).
        // LineString: linha simples (A → B → C)
        // MultiLineString: múltiplas linhas (segmentos desconectados)
        return in_array($geometry['type'], ['LineString', 'MultiLineString'], true);
    }
}
