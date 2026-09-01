<?php

use App\Controllers\{
    AuthController,
    PassengerRideController,
    DriverRideController,
    VehicleController,
    FavoriteRouteController,
    RouteController,
    ReviewController,
    EarningsController,
    SubscriptionController,
    NotificationController
};
use App\Middlewares\{
    AuthMiddleware,
    CorsMiddleware,
    JsonMiddleware,
    RateLimiterMiddleware,
    RoleMiddleware
};

return function ($router) {
    // Middlewares globais
    $router->middleware(CorsMiddleware::class);
    $router->middleware(JsonMiddleware::class);
    $router->middleware(RateLimiterMiddleware::class);
    
    // Rotas de Autenticação (públicas)
    $router->post('/api/auth/register', [AuthController::class, 'register']);
    $router->post('/api/auth/login', [AuthController::class, 'login']);
    
    // Rotas de Autenticação (protegidas)
    $router->group(['middleware' => AuthMiddleware::class], function ($router) {
        $router->post('/api/auth/logout', [AuthController::class, 'logout']);
        $router->get('/api/auth/me', [AuthController::class, 'me']);
        $router->patch('/api/auth/account', [AuthController::class, 'updateAccount']);
        $router->post('/api/auth/verify/{type}', [AuthController::class, 'verify']);
    });
    
    // Rotas de Corridas - Passageiro
    $router->group(['middleware' => AuthMiddleware::class . ':' . 'passageiro'], function ($router) {
        $router->post('/api/rides', [PassengerRideController::class, 'createRide']);
        $router->get('/api/rides/active', [PassengerRideController::class, 'getActiveRide']);
        $router->delete('/api/rides/active', [PassengerRideController::class, 'cancelActiveRide']);
        $router->get('/api/rides/scheduled', [PassengerRideController::class, 'getScheduledRides']);
        $router->get('/api/rides/scheduled/{id}', [PassengerRideController::class, 'getScheduledRide']);
        $router->delete('/api/rides/scheduled/{id}', [PassengerRideController::class, 'cancelScheduledRide']);
        $router->get('/api/rides/history', [PassengerRideController::class, 'getRideHistory']);
        $router->post('/api/rides/estimate', [PassengerRideController::class, 'estimateRide']);
        $router->post('/api/rides/{id}/review', [ReviewController::class, 'createPassengerReview']);
    });
    
    // Rotas de Corridas - Motorista
    $router->group(['middleware' => AuthMiddleware::class . ':' . 'motorista'], function ($router) {
        $router->get('/api/driver/rides/requests', [DriverRideController::class, 'getNextRequest']);
        $router->post('/api/driver/rides/requests/{id}/accept', [DriverRideController::class, 'acceptRequest']);
        $router->post('/api/driver/rides/requests/{id}/reject', [DriverRideController::class, 'rejectRequest']);
        $router->get('/api/driver/rides/active', [DriverRideController::class, 'getActiveRide']);
        $router->patch('/api/driver/rides/active/status', [DriverRideController::class, 'updateRideStatus']);
        $router->delete('/api/driver/rides/active', [DriverRideController::class, 'cancelActiveRide']);
        $router->get('/api/driver/rides/scheduled', [DriverRideController::class, 'getScheduledRides']);
        $router->get('/api/driver/rides/toschedule', [DriverRideController::class, 'getRidesToSchedule']);
        $router->get('/api/driver/rides/history/{id}', [DriverRideController::class, 'getRideHistoryDetail']);
        $router->post('/api/driver/rides/{id}/review', [ReviewController::class, 'createDriverReview']);
        
        // Veículo
        $router->get('/api/driver/vehicle', [VehicleController::class, 'getVehicle']);
        $router->put('/api/driver/vehicle', [VehicleController::class, 'updateVehicle']);
        $router->get('/api/driver/vehicle/lock-status', [VehicleController::class, 'getLockStatus']);
        
        // Rotas Favoritas
        $router->get('/api/driver/routes/favorites', [FavoriteRouteController::class, 'getFavorites']);
        $router->post('/api/driver/routes/favorites', [FavoriteRouteController::class, 'addFavorite']);
        $router->delete('/api/driver/routes/favorites/{id}', [FavoriteRouteController::class, 'removeFavorite']);
        
        // Ganhos
        $router->get('/api/driver/earnings', [EarningsController::class, 'getEarningsSummary']);
        $router->get('/api/driver/earnings/detail', [EarningsController::class, 'getEarningsDetail']);
        $router->get('/api/driver/earnings/stats', [EarningsController::class, 'getEarningsStats']);
        
        // Subscrição
        $router->get('/api/driver/subscription', [SubscriptionController::class, 'getSubscription']);
        $router->post('/api/driver/subscription', [SubscriptionController::class, 'createOrRenewSubscription']);
        $router->post('/api/driver/subscription/cancel', [SubscriptionController::class, 'cancelSubscription']);
        $router->get('/api/driver/subscription/plans', [SubscriptionController::class, 'getPlans']);
    });
    
    // Rotas de Grafos (protegidas, qualquer role)
    $router->group(['middleware' => AuthMiddleware::class], function ($router) {
        $router->get('/api/routes/graph', [RouteController::class, 'getGraph']);
        $router->get('/api/routes/search', [RouteController::class, 'searchRoutes']);
        $router->get('/api/routes/nearby', [RouteController::class, 'getNearbyRoutes']);
    });
    
    // Rotas de Notificações (protegidas, qualquer role)
    $router->group(['middleware' => AuthMiddleware::class], function ($router) {
        $router->get('/api/notifications', [NotificationController::class, 'getNotifications']);
        $router->post('/api/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        $router->post('/api/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        $router->delete('/api/notifications/read', [NotificationController::class, 'deleteReadNotifications']);
        $router->get('/api/notifications/unread-count', [NotificationController::class, 'getUnreadCount']);
    });
    
    // Rotas de Avaliações (protegidas)
    $router->group(['middleware' => AuthMiddleware::class], function ($router) {
        $router->get('/api/users/{id}/ratings', [ReviewController::class, 'getUserRatings']);
    });
};