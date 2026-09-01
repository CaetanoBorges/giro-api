<?php
namespace App\Models;
use DateTime;
use JsonSerializable;

/**
 * RideFactory - Factory para criar objetos Ride
 */
class RideFactory
{
    public static function createImmediateRide(array $data): Ride
    {
        $ride = new Ride($data);
        $ride->when = 'agora';
        $ride->status = 'searching';
        $ride->setWhenLabel();
        return $ride;
    }

    public static function createScheduledRide(array $data): Ride
    {
        $ride = new Ride($data);
        $ride->when = 'agendar';
        $ride->status = 'pending';
        $ride->setWhenLabel();
        return $ride;
    }

    public static function createFromRequest(RideRequest $request, Driver $driver): Ride
    {
        $ride = new Ride([
            'rota' => $request->rota,
            'pickup' => $request->pickup,
            'pickupCoord' => $request->pickupCoord,
            'destination' => $request->destination,
            'destinationCoord' => $request->destinationCoord,
            'driver' => $driver->toArray()
        ]);
        $ride->status = 'confirmed';
        return $ride;
    }
}