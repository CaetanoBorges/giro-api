<?php

/**
 * Helper functions para o GIRO Ride
 */

if (!function_exists('env')) {
    function env(string $key, $default = null)
    {
        return $_ENV[$key] ?? $default;
    }
}

if (!function_exists('dd')) {
    function dd(...$vars): void
    {
        foreach ($vars as $var) {
            var_dump($var);
        }
        die();
    }
}

if (!function_exists('debug')) {
    function debug(...$vars): void
    {
        foreach ($vars as $var) {
            print_r($var);
            echo "\n";
        }
    }
}

if (!function_exists('generateUuid')) {
    function generateUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}

if (!function_exists('formatMoney')) {
    function formatMoney(float $value): string
    {
        return 'Kz ' . number_format($value, 2, ',', '.');
    }
}

if (!function_exists('formatDistance')) {
    function formatDistance(float $value): string
    {
        return number_format($value, 1, ',', '.') . ' km';
    }
}

if (!function_exists('formatDuration')) {
    function formatDuration(int $minutes): string
    {
        $hours = floor($minutes / 60);
        $mins = $minutes % 60;
        
        if ($hours > 0) {
            return sprintf('%02d:%02d:00', $hours, $mins);
        }
        return sprintf('00:%02d:00', $mins);
    }
}

if (!function_exists('parseDuration')) {
    function parseDuration(string $duration): int
    {
        if (strpos($duration, ':') !== false) {
            $parts = explode(':', $duration);
            return ($parts[0] ?? 0) * 60 + ($parts[1] ?? 0);
        }
        
        if (preg_match('/(\d+)\s*min/', $duration, $matches)) {
            return (int) $matches[1];
        }
        
        return 0;
    }
}

if (!function_exists('isValidUuid')) {
    function isValidUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid) === 1;
    }
}

if (!function_exists('camelToSnake')) {
    function camelToSnake(string $input): string
    {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $input));
    }
}

if (!function_exists('snakeToCamel')) {
    function snakeToCamel(string $input): string
    {
        return lcfirst(str_replace('_', '', ucwords($input, '_')));
    }
}

if (!function_exists('arraySnakeToCamel')) {
    function arraySnakeToCamel(array $input): array
    {
        $result = [];
        foreach ($input as $key => $value) {
            $newKey = snakeToCamel($key);
            if (is_array($value)) {
                $result[$newKey] = arraySnakeToCamel($value);
            } else {
                $result[$newKey] = $value;
            }
        }
        return $result;
    }
}

if (!function_exists('arrayCamelToSnake')) {
    function arrayCamelToSnake(array $input): array
    {
        $result = [];
        foreach ($input as $key => $value) {
            $newKey = camelToSnake($key);
            if (is_array($value)) {
                $result[$newKey] = arrayCamelToSnake($value);
            } else {
                $result[$newKey] = $value;
            }
        }
        return $result;
    }
}

if (!function_exists('isIso8601')) {
    function isIso8601(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})\.000Z$/', $date) === 1;
    }
}

if (!function_exists('formatIso8601')) {
    function formatIso8601(?string $date): ?string
    {
        if (!$date) return null;
        $dt = new DateTime($date);
        return $dt->format('Y-m-d\TH:i:s.000\Z');
    }
}

if (!function_exists('isValidRideId')) {
    function isValidRideId(string $id): bool
    {
        return preg_match('/^CR-[A-Z0-9]+$/', $id) === 1;
    }
}

if (!function_exists('isValidRequestId')) {
    function isValidRequestId(string $id): bool
    {
        return preg_match('/^REQ-[0-9]+$/', $id) === 1;
    }
}
if (!function_exists('seisDigitosRandom')) {
    function seisDigitosRandom(): string
    {
        return rand(100000, 999999);
    }
}

if (!function_exists('calculateDistance')) {
    function calculateDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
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
}