<?php

namespace App\Controllers;

use App\Repositories\Interfaces\VehicleRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;

/**
 * Controlador de Veículo do Motorista
 */
class VehicleController extends BaseController
{
    private VehicleRepositoryInterface $vehicleRepository;
    private UserRepositoryInterface $userRepository;

    protected function initialize(): void
    {
        $this->vehicleRepository = $this->container->vehicle();
        $this->userRepository = $this->container->user();
    }

    public function getVehicle(): void
    {
        $user = $this->requireRole('motorista');

        $vehicle = $this->vehicleRepository->findByDriver($user->id);

        if ($vehicle) {
            $this->successResponse(['vehicle' => $vehicle]);
        } else {
            $this->successResponse(['vehicle' => null]);
        }
    }

    public function updateVehicle(array $data): void
    {
        $user = $this->requireRole('motorista');

        $rules = [
            'marca' => 'required|max:100',
            'modelo' => 'required|max:100',
            'ano' => 'required|max:10',
            'matricula' => 'required|max:20',
            'cor' => 'required|max:50',
            'categoria' => 'required|in:Carro,Moto',
            'lugares' => 'required|in:1,2,3,4'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Preencha todos os campos', 400);
        }

        try {
            $vehicle = $this->vehicleRepository->createOrUpdate($user->id, $data);
            $this->successResponse(['vehicle' => $vehicle]);
        } catch (\Exception $e) {
            if (strpos($e->getMessage(), 'verificar a alteração') !== false) {
                $this->errorResponse($e->getMessage(), 423);
            }
            throw $e;
        }
    }

    public function getLockStatus(): void
    {
        $user = $this->requireRole('motorista');

        $isLocked = $this->vehicleRepository->isLockedForEdit($user->id);
        $lockedFields = $this->vehicleRepository->getLockedFields($user->id);

        $this->successResponse([
            'isLocked' => $isLocked,
            'lockedFields' => $lockedFields
        ]);
    }
}
