<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * GeoFeature - GeoJSON para rotas
 */
class GeoFeature extends BaseModel
{
    protected array $fillable = [
        'type',
        'properties',
        'geometry'
    ];

    public string $type = 'Feature';
    public array $properties = [];
    public array $geometry = [];

    public function __construct(array $data = [])
    {
        $this->type = $data['type'] ?? 'Feature';
        $this->properties = $data['properties'] ?? [];
        $this->geometry = $data['geometry'] ?? [
            'type' => 'LineString',
            'coordinates' => []
        ];
    }

    public function setLineString(array $coordinates): void
    {
        $this->geometry = [
            'type' => 'LineString',
            'coordinates' => $coordinates
        ];
    }

    public function addPoint(float $lng, float $lat): void
    {
        $this->geometry['coordinates'][] = [$lng, $lat];
    }

    public function setProperties(array $properties): void
    {
        $this->properties = $properties;
    }

    public function setStyle(string $color, float $weight = 3, float $opacity = 0.8, ?string $dashArray = null): void
    {
        $this->properties['style'] = [
            'color' => $color,
            'weight' => $weight,
            'opacity' => $opacity,
            'dashArray' => $dashArray
        ];
    }
}
