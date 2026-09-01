<?php

// src/Services/GeohashingService.php

namespace App\Services;

/**
 * Serviço de Geohashing
 * Converte coordenadas em geohashes para busca eficiente por proximidade
 */
class GeohashingService
{
    private const PRECISION_LEVELS = [
        1 => 5000,   // ~5000km
        2 => 1250,   // ~1250km
        3 => 156,    // ~156km
        4 => 39,     // ~39km
        5 => 4.9,    // ~4.9km
        6 => 1.2,    // ~1.2km
        7 => 0.15,   // ~152m
        8 => 0.038,  // ~38m
        9 => 0.0048, // ~4.8m
        10 => 0.0012 // ~1.2m
    ];
    
    private array $base32 = [
        '0', '1', '2', '3', '4', '5', '6', '7',
        '8', '9', 'b', 'c', 'd', 'e', 'f', 'g',
        'h', 'j', 'k', 'm', 'n', 'p', 'q', 'r',
        's', 't', 'u', 'v', 'w', 'x', 'y', 'z'
    ];
    
    private array $bits = [16, 8, 4, 2, 1];
    
    /**
     * Gera geohash a partir de coordenadas
     */
    public function encode(float $lat, float $lng, int $precision = 10): string
    {
        if ($precision < 1 || $precision > 10) {
            $precision = 10;
        }
        
        $latRange = [-90.0, 90.0];
        $lngRange = [-180.0, 180.0];
        
        $geohash = '';
        $bit = 0;
        $isEven = true;
        $ch = 0;
        
        while (strlen($geohash) < $precision) {
            if ($isEven) {
                $mid = ($lngRange[0] + $lngRange[1]) / 2;
                if ($lng > $mid) {
                    $ch |= $this->bits[$bit];
                    $lngRange[0] = $mid;
                } else {
                    $lngRange[1] = $mid;
                }
            } else {
                $mid = ($latRange[0] + $latRange[1]) / 2;
                if ($lat > $mid) {
                    $ch |= $this->bits[$bit];
                    $latRange[0] = $mid;
                } else {
                    $latRange[1] = $mid;
                }
            }
            
            $isEven = !$isEven;
            $bit++;
            
            if ($bit === 5) {
                $geohash .= $this->base32[$ch];
                $bit = 0;
                $ch = 0;
            }
        }
        
        return $geohash;
    }
    
    /**
     * Decodifica geohash para coordenadas
     */
    public function decode(string $geohash): array
    {
        $latRange = [-90.0, 90.0];
        $lngRange = [-180.0, 180.0];
        
        $isEven = true;
        
        for ($i = 0; $i < strlen($geohash); $i++) {
            $ch = array_search($geohash[$i], $this->base32);
            
            for ($j = 0; $j < 5; $j++) {
                $bit = ($ch & $this->bits[$j]) > 0;
                
                if ($isEven) {
                    $mid = ($lngRange[0] + $lngRange[1]) / 2;
                    if ($bit) {
                        $lngRange[0] = $mid;
                    } else {
                        $lngRange[1] = $mid;
                    }
                } else {
                    $mid = ($latRange[0] + $latRange[1]) / 2;
                    if ($bit) {
                        $latRange[0] = $mid;
                    } else {
                        $latRange[1] = $mid;
                    }
                }
                
                $isEven = !$isEven;
            }
        }
        
        return [
            'lat' => ($latRange[0] + $latRange[1]) / 2,
            'lng' => ($lngRange[0] + $lngRange[1]) / 2,
            'lat_min' => $latRange[0],
            'lat_max' => $latRange[1],
            'lng_min' => $lngRange[0],
            'lng_max' => $lngRange[1],
            'precision' => strlen($geohash)
        ];
    }
    
    /**
     * Calcula a precisão do geohash (em km)
     */
    public function getPrecision(int $precision): float
    {
        return $this::PRECISION_LEVELS[$precision] ?? 1.2;
    }
    
    /**
     * Gera geohash com precisão adequada para busca
     */
    public function getSearchHash(float $lat, float $lng, float $radiusKm): string
    {
        $precision = 10;
        
        foreach ($this::PRECISION_LEVELS as $level => $size) {
            if ($size <= $radiusKm) {
                $precision = $level;
                break;
            }
        }
        
        return $this->encode($lat, $lng, $precision);
    }
    
    /**
     * Gera todos os geohashes vizinhos para busca
     */
    public function getNeighborHashes(string $geohash): array
    {
        $neighbors = [];
        $decoded = $this->decode($geohash);
        
        $lat = $decoded['lat'];
        $lng = $decoded['lng'];
        $precision = $decoded['precision'];
        
        // Calcular offset baseado na precisão
        $latOffset = $this->getPrecision($precision) / 2;
        $lngOffset = $this->getPrecision($precision) / 2;
        
        // 8 direções: N, NE, E, SE, S, SW, W, NW
        $directions = [
            ['lat' => $lat + $latOffset, 'lng' => $lng],
            ['lat' => $lat + $latOffset, 'lng' => $lng + $lngOffset],
            ['lat' => $lat, 'lng' => $lng + $lngOffset],
            ['lat' => $lat - $latOffset, 'lng' => $lng + $lngOffset],
            ['lat' => $lat - $latOffset, 'lng' => $lng],
            ['lat' => $lat - $latOffset, 'lng' => $lng - $lngOffset],
            ['lat' => $lat, 'lng' => $lng - $lngOffset],
            ['lat' => $lat + $latOffset, 'lng' => $lng - $lngOffset]
        ];
        
        foreach ($directions as $dir) {
            $neighbors[] = $this->encode($dir['lat'], $dir['lng'], $precision);
        }
        
        // Remover duplicatas
        return array_unique($neighbors);
    }
    
    /**
     * Calcula distância entre dois pontos (Haversine)
     */
    public function calculateDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;
        
        $dlat = deg2rad($lat2 - $lat1);
        $dlng = deg2rad($lng2 - $lng1);
        
        $a = sin($dlat / 2) * sin($dlat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dlng / 2) * sin($dlng / 2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        
        return $earthRadius * $c;
    }
    
    /**
     * Verifica se um ponto está dentro de um raio
     */
    public function isWithinRadius(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2,
        float $radiusKm
    ): bool {
        $distance = $this->calculateDistance($lat1, $lng1, $lat2, $lng2);
        return $distance <= $radiusKm;
    }
    
    /**
     * Gera bounding box para um geohash
     */
    public function getBoundingBox(string $geohash): array
    {
        $decoded = $this->decode($geohash);
        
        return [
            'lat_min' => $decoded['lat_min'],
            'lat_max' => $decoded['lat_max'],
            'lng_min' => $decoded['lng_min'],
            'lng_max' => $decoded['lng_max'],
            'center_lat' => $decoded['lat'],
            'center_lng' => $decoded['lng']
        ];
    }
}